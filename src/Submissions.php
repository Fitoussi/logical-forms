<?php
/**
 * Verified visitor submission workflow, separate from protected entry management.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\Planner;
use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Actions\Responses;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\Creation;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Entries\Storage;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Values;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Submissions\Browser;
use LogicalForms\Submissions\Origin;
use LogicalForms\Submissions\Captcha as SubmissionCaptcha;
use LogicalForms\Submissions\Navigation;
use LogicalForms\Submissions\Secrets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate once, persist atomically, and publish acceptance after commit.
 */
final class Submissions {

	/**
	 * Active form reads.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Registered field lifecycle.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Shared response dispatcher.
	 *
	 * @var Dispatcher|null
	 */
	private ?Dispatcher $dispatcher;

	/**
	 * Shared task planner.
	 *
	 * @var Planner|null
	 */
	private ?Planner $planner;

	/**
	 * Receive existing domain services without impersonating a privileged user.
	 *
	 * @param Forms           $forms Active form reads.
	 * @param Registry        $fields Registered field lifecycle.
	 * @param Dispatcher|null $dispatcher Shared response dispatcher.
	 * @param Planner|null    $planner Shared task planner.
	 */
	public function __construct( Forms $forms, Registry $fields, ?Dispatcher $dispatcher = null, ?Planner $planner = null ) {
		$this->forms      = $forms;
		$this->fields     = $fields;
		$this->dispatcher = $dispatcher;
		$this->planner    = $planner;
	}

	/**
	 * Process the shared browser envelope for REST and native POST adapters.
	 *
	 * @param array $input Unslashed logical_forms controls and values.
	 * @param array $files Native logical_forms file records.
	 *
	 * @return array Navigation feedback or final acceptance.
	 */
	public function request( array $input, array $files = [] ): array {
		return ( new Navigation( $this->forms, $this ) )->process( $input, $files );
	}

	/**
	 * Validate an applicable page without final hooks, entries, upload claims or Actions.
	 *
	 * @param array $form Verified current public form.
	 * @param array $values Complete current field context.
	 * @param array $confirmations Repeated browser-only inputs.
	 * @param array $page Derived source page.
	 * @param array $context Verified browser/page context.
	 * @param array $secret_input Dedicated request-only Password inputs.
	 *
	 * @return true|\WP_Error Field or extension errors.
	 */
	public function validate_page( array $form, array $values, array $confirmations, array $page, array $context, array $secret_input = [] ) {
		$access = Forms::check_public_access( $form );

		if ( is_wp_error( $access ) ) {
			return $access;
		}

		try {
			$clean = Secrets::check_answers( $this->fields, $form, $values );

			if ( is_wp_error( $clean ) ) {
				return $clean;
			}

			$values = $this->with_internal_defaults( $values, $form );

			if ( is_wp_error( $values ) ) {
				return $values;
			}

			/**
			 * Filter page values after internal defaults and before field preparation.
			 *
			 * Hooks: logical_forms_page_values and
			 * logical_forms_page_values_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param array $values Submitted page values.
			 * @param array $form Public form projection.
			 * @param array $context Submission context.
			 */
			$values = $this->apply_filters( 'logical_forms_page_values', $values, $form['id'], $form, $context );

			if ( ! is_array( $values ) ) {
				return $this->arguments();
			}

			$prepared = FieldValues::prepare(
				$this->fields,
				$values,
				$form,
				false,
				true,
				$confirmations,
				$page['field_ids'],
				$context
			);

			if ( is_wp_error( $prepared ) ) {
				return $prepared;
			}

			$secrets = Secrets::prepare( $this->fields, $form, $values, $secret_input, $page['field_ids'] );

			if ( is_wp_error( $secrets ) ) {
				return $secrets;
			}

			$secrets->clear();

			if ( ! SubmissionCaptcha::is_required( $form ) ) {
				$duplicate = apply_filters( 'logical_forms_check_duplicate_values', true, $form, $prepared['field_values'], $prepared['unique_fields'], false, 0, [], false );

				if ( is_wp_error( $duplicate ) ) {
					return $duplicate;
				}
			}

			/**
			 * Validate prepared page values before continuing to the next page; return true or WP_Error.
			 *
			 * Hooks: logical_forms_page_validation and
			 * logical_forms_page_validation_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param bool|\WP_Error $result Validation result.
			 * @param array $field_values Prepared page values.
			 * @param array $form Public form projection.
			 * @param array $context Submission context.
			 */
			$result = $this->apply_filters( 'logical_forms_page_validation', true, $form['id'], $prepared['field_values'], $form, $context );
			return true === $result ? true : ( is_wp_error( $result ) ? $this->validation_error( $result, $form ) : $this->arguments() );
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_page_interrupted', __( 'This page could not be checked. Please try again.', 'logical-forms' ), 503 );
		}
	}

	/**
	 * Accept unslashed controls/field values only after browser verification.
	 *
	 * @param array $request Browser controls, including the final complete marker.
	 * @param array $field_values Original unslashed field value map.
	 * @param array $confirmations Browser-only repeated inputs keyed by field ID.
	 * @param array $verification Browser-only CAPTCHA tokens, never persisted.
	 * @param array $secret_input Request-only passwords and confirmations, never ordinary answers.
	 *
	 * @return array|\WP_Error Safe confirmation or field/request failure.
	 */
	public function submit( array $request, array $field_values, array $confirmations = [], array $verification = [], array $secret_input = [] ) {
		$context = Browser::verify( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		if ( Installer::VERSION !== get_option( 'lforms_db_version' ) ) {
			return Storage::error();
		}

		foreach ( $field_values as $id => $value ) {
			if ( ! FieldIds::valid( $id ) || ! Values::valid( $value ) ) {
				return $this->arguments();
			}
		}

		foreach ( $confirmations as $id => $value ) {
			if ( ! FieldIds::valid( $id ) || ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return $this->arguments();
			}
		}

		$raw_values = wp_json_encode( (object) $field_values );

		if ( false === $raw_values || strlen( $raw_values ) > 1048576 ) {
			return $this->arguments();
		}

		$identity_values = [];

		foreach ( $field_values as $id => $value ) {
			$identity_values[ $id ] = Values::fingerprint( $value );
		}

		ksort( $identity_values, SORT_NUMERIC );
		$identity = [
			$context['form_id'],
			$context['form_version'],
			(object) $identity_values,
		];

		if ( $confirmations ) {
			ksort( $confirmations, SORT_NUMERIC );
			$identity[] = (object) $confirmations;
		}

		$raw = wp_json_encode( $identity );

		if ( false === $raw || strlen( $raw ) > 1048576 ) {
			return $this->arguments();
		}

		$key         = Browser::key( $request['attempt'] );
		$fingerprint = hash( 'sha256', $raw );
		$replay      = Creation::replay( $context['form_id'], 'submission', $key, $fingerprint );

		if ( is_wp_error( $replay ) ) {
			return $replay;
		}

		if ( null !== $replay ) {
			// A receipt remains generic if the form was edited or deactivated later.
			return $this->success();
		}

		$configuration = $this->forms->submission_configuration( $context['form_id'] );
		$model         = is_wp_error( $configuration ) ? $configuration : $configuration['form'];

		if ( is_wp_error( $model ) ) {
			$availability_codes = [
				'logical_forms_form_closed',
				'logical_forms_availability_error',
			];

			if ( in_array( $model->get_error_code(), $availability_codes, true ) ) {
				$replay = Creation::replay( $context['form_id'], 'submission', $key, $fingerprint );
				return null === $replay ? $model : ( is_wp_error( $replay ) ? $replay : $this->success() );
			}

			if ( 'logical_forms_login_required' === $model->get_error_code() ) {
				return $model;
			}

			return Storage::error( 'logical_forms_form_unavailable', __( 'This form is currently unavailable.', 'logical-forms' ), 404 );
		}

		if ( $model->get_version() !== $context['form_version'] ) {
			return Storage::error( 'logical_forms_form_conflict', __( 'The form has changed. Review the refreshed form and submit again.', 'logical-forms' ), 409 );
		}

		$form     = $model->to_public_array();
		$honeypot = $form['definition']['settings']['honeypot'];

		if ( $honeypot && ! is_string( $request['website'] ?? null ) ) {
			return $this->arguments();
		}

		$honeypot_spam = $honeypot && '' !== $request['website'];

		try {
			$clean = Secrets::check_answers( $this->fields, $form, $field_values );

			if ( is_wp_error( $clean ) ) {
				return $clean;
			}

			$values = $this->with_internal_defaults( $field_values, $form );

			if ( is_wp_error( $values ) ) {
				return $values;
			}

			/**
			 * Filter final values after internal defaults and before field preparation.
			 *
			 * Hooks: logical_forms_submission_values and
			 * logical_forms_submission_values_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param array $values Submitted values.
			 * @param array $form Public form projection.
			 * @param array $context Submission context.
			 */
			$values = $this->apply_filters( 'logical_forms_submission_values', $values, $form['id'], $form, $context );

			if ( ! is_array( $values ) ) {
				return $this->arguments();
			}

			$prepared = FieldValues::prepare( $this->fields, $values, $form, false, true, $confirmations );

			if ( is_wp_error( $prepared ) ) {
				if ( 'logical_forms_entry_validation' === $prepared->get_error_code() ) {
					$message = __( 'Please review the highlighted fields.', 'logical-forms' );

					foreach ( $prepared->get_error_data()['fields'] as $id => $error ) {
						if ( 'visible' !== ( $form['definition']['fields'][ $id ]['settings']['visibility'] ?? 'visible' ) ) {
							$message = __( 'The form could not be submitted. Review any highlighted fields or contact the site administrator.', 'logical-forms' );
							break;
						}
					}

					return new \WP_Error( $prepared->get_error_code(), $message, $prepared->get_error_data() );
				}

				return $prepared;
			}

			$secrets = Secrets::prepare( $this->fields, $form, $values, $secret_input );

			if ( is_wp_error( $secrets ) ) {
				return $secrets;
			}

			/**
			 * Validate prepared final values before persistence; only true permits submission.
			 *
			 * Hooks: logical_forms_submission_validation and
			 * logical_forms_submission_validation_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param bool|\WP_Error $result Validation result.
			 * @param array $field_values Prepared values.
			 * @param array $form Public form projection.
			 * @param array $context Submission context.
			 */
			$result = $this->apply_filters( 'logical_forms_submission_validation', true, $form['id'], $prepared['field_values'], $form, $context );

			if ( true !== $result ) {
				return is_wp_error( $result ) ? $this->validation_error( $result, $form ) : $this->arguments();
			}

			/**
			 * Classify prepared values before persistence; the honeypot remains authoritative.
			 *
			 * Hooks: logical_forms_submission_is_spam and
			 * logical_forms_submission_is_spam_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param bool|\WP_Error $spam Spam decision.
			 * @param array $field_values Prepared values.
			 * @param array $form Public form projection.
			 * @param array $context Submission context.
			 */
			$spam = $this->apply_filters( 'logical_forms_submission_is_spam', $honeypot_spam, $form['id'], $prepared['field_values'], $form, $context );

			if ( ! is_bool( $spam ) ) {
				return $this->arguments();
			}

			if ( $spam || $honeypot_spam ) {
				return Storage::error( 'logical_forms_submission_spam', __( 'This submission could not be accepted.', 'logical-forms' ), 422 );
			}
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_submission_interrupted', __( 'The submission could not be processed. Please try again.', 'logical-forms' ), 503 );
		}

		// Protected forms check uniqueness only in the locked save after verification.
		if ( ! SubmissionCaptcha::is_required( $form ) ) {
			$duplicate = apply_filters( 'logical_forms_check_duplicate_values', true, $form, $prepared['field_values'], $prepared['unique_fields'], false, 0, [], false );

			if ( is_wp_error( $duplicate ) ) {
				return $duplicate;
			}
		}

		try {
			$verified = SubmissionCaptcha::verify( $this->fields, $form, $verification, $key . '|' . $fingerprint, $key, (int) $request['expires'] );
		} catch ( \Throwable $failure ) {
			$verified = Storage::error( 'logical_forms_captcha_interrupted', __( 'Verification could not be completed. Please try again.', 'logical-forms' ), 503 );
		}

		if ( is_wp_error( $verified ) ) {
			// A concurrent identical request may already have accepted this attempt.
			$replay = Creation::replay( $context['form_id'], 'submission', $key, $fingerprint );
			return null !== $replay && ! is_wp_error( $replay ) ? $this->success() : $verified;
		}

		$task_form                          = $form;
		$task_form['definition']['actions'] = $configuration['actions'];
		$planner                            = $this->planner ?? new Planner( ActionRegistry::core() );
		try {
			$request_action = $planner->request_action( $task_form, $prepared['field_values'], $context );
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_request_validation', __( 'The submission action could not be validated.', 'logical-forms' ), 503 );
		}

		if ( is_wp_error( $request_action ) ) {
			return $request_action;
		}

		if ( $request_action ) {
			$origin = 0 === $context['user_id'] ? Origin::verify() : true;

			if ( is_wp_error( $origin ) ) {
				return $origin;
			}

			$valid = $request_action->validate_secrets( $secrets, $prepared['field_values'], $task_form, $context );

			if ( true !== $valid ) {
				$secrets->clear();
				return is_wp_error( $valid ) ? $valid : $this->arguments();
			}
		}

		$saved = Creation::save(
			$form,
			$prepared,
			[
				'origin'       => 'submission',
				'key'          => $key,
				'fingerprint'  => $fingerprint,
				'is_test'      => false,
				'user_id'      => $context['user_id'],
				'created_by'   => $context['user_id'],
				'upload_owner' => Browser::key( $request['attempt'] ),
			],
			static function ( $entry ) use ( $planner, $task_form, $key, $context, $request_action ) {
				return $planner->save(
					$entry,
					$task_form,
					[
						'reason' => 'submission',
						'key'    => $key,
					],
					$context,
					null,
					null !== $request_action
				);
			},
			static function () use ( $configuration ) {
				return Forms::check_availability( $configuration['saved_form'] );
			}
		);

		if ( is_wp_error( $saved ) ) {
			if ( 'logical_forms_duplicate_value' === $saved->get_error_code() ) {
				foreach ( $saved->get_error_data()['fields'] as $id => $error ) {
					if ( 'hidden' === $form['definition']['fields'][ $id ]['type'] || 'visible' !== ( $form['definition']['fields'][ $id ]['settings']['visibility'] ?? 'visible' ) ) {
						return new \WP_Error( $saved->get_error_code(), __( 'The form could not be submitted. Review any highlighted fields or contact the site administrator.', 'logical-forms' ), $saved->get_error_data() );
					}
				}
			}

			return $saved;
		}

		if ( ! $saved['created'] ) {
			return $this->success();
		}

		$entry = $saved['entry'];

		if ( $request_action ) {
			$owner = 0;
			try {
				$result    = $request_action->submit( $secrets, $entry, $task_form, $context );
				$owner     = is_int( $result ) && $result > 0 ? $result : 0;
				$completed = $planner->complete_request(
					$entry,
					$task_form,
					[
						'reason' => 'submission',
						'key'    => $key,
					],
					$context,
					$saved['runs'],
					$owner
				);

				if ( ! is_wp_error( $completed ) ) {
					$entry         = $completed['entry'];
					$saved['runs'] = $completed['runs'];
				}
			} catch ( \Throwable $failure ) {
				// The entry is accepted. Held intents must never escape into a worker.
				$this->hook_failure( 'logical_forms_request_action' );
			}
		}

		try {
			/**
			 * Consume request-only credentials after acceptance, before ordinary dispatch.
			 *
			 * Consumers must use native account APIs and must not persist the container.
			 * A replay never invokes this hook. Account orchestration belongs to its add-on.
			 *
			 * @param Secrets $secrets One-use Password values, accessed with take( field_id ).
			 * @param array $entry Accepted entry, containing no passwords.
			 * @param array $form Current public form definition.
			 * @param array $context Verified nonsecret submission context.
			 */
			do_action( 'logical_forms_submission_secrets', $secrets, $entry, $form, $context );
		} catch ( \Throwable $failure ) {
			$this->hook_failure( 'logical_forms_submission_secrets' );
		} finally {
			$secrets->clear();
		}

		/**
		 * Publish logical_forms_entry_created after accepting the committed submission.
		 *
		 * @param array $entry Accepted entry.
		 * @param null $previous No previous entry.
		 */
		Storage::do_action( 'logical_forms_entry_created', $entry );

		$hooks = [
			'logical_forms_submission_accepted',
			'logical_forms_submission_accepted_' . $form['id'],
		];

		foreach ( $hooks as $hook ) {
			try {
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Both logical_forms_submission_accepted tags are fixed immediately above, with only the form identifier appended.
				do_action( $hook, $entry, $form, $context );
			} catch ( \Throwable $failure ) {
				// Already committed: never tell a visitor the entry was not saved.
				$this->hook_failure( $hook );
			}
		}

		Planner::committed( $saved['runs'] ?? [] );
		$success                 = $this->success();
		$dispatcher              = $this->dispatcher ?? new Dispatcher( ActionRegistry::core() );
		$success['confirmation'] = $dispatcher->after_submission( $entry, $form, $context, $configuration['actions'] );

		return $success;
	}

	/**
	 * Use saved defaults for internal fields before trusted value filters run.
	 *
	 * @param array $values Incoming field values.
	 * @param array $form Current public form.
	 *
	 * @return array|\WP_Error Field values with server defaults or a provider error.
	 */
	private function with_internal_defaults( array $values, array $form ) {
		foreach ( $form['definition']['fields'] as $id => $configuration ) {
			if ( 'internal' !== ( $configuration['settings']['visibility'] ?? 'visible' ) ) {
				continue;
			}

			$field = $this->fields->create_from_saved( $id, $configuration );

			if ( is_wp_error( $field ) ) {
				return $field;
			}

			$values[ $id ] = $field->default_value();
		}

		return $values;
	}

	/**
	 * Apply a WordPress submission filter before its form-specific variant.
	 *
	 * The second tag is {$hook}_{$form_id}, including a zero form ID. It receives
	 * the global result and the same positional context. A global WP_Error stops
	 * scoped dispatch. Exceptions propagate to the existing submission boundary.
	 * Each caller documents the hook tags, payload and point in the lifecycle.
	 *
	 * @param string $hook Reviewed logical_forms_* base name.
	 * @param mixed  $value Filter value.
	 * @param int    $form_id Form-specific suffix.
	 * @param mixed  ...$args Documented hook arguments.
	 *
	 * @return mixed Extension result.
	 */
	private function apply_filters( string $hook, $value, int $form_id, ...$args ) {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Reviewed logical_forms_* base names are documented at their callers.
		$value = apply_filters( $hook, $value, ...$args );
		// An additional-validation failure cannot be erased by the scoped variant.
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Only the typed form ID is appended; explicit global failures are retained.
		return is_wp_error( $value ) ? $value : apply_filters( $hook . '_' . $form_id, $value, ...$args );
	}

	/**
	 * Normalize additional validation errors to the existing field-error shape.
	 *
	 * @param \WP_Error $error Extension business-rule errors.
	 * @param array     $form Current field definitions.
	 *
	 * @return \WP_Error Field/global errors with a fixed HTTP status.
	 */
	private function validation_error( \WP_Error $error, array $form ): \WP_Error {
		$fields   = [];
		$messages = [];

		foreach ( $error->get_error_codes() as $code ) {
			$data = $error->get_error_data( $code );
			$id   = is_array( $data ) ? ( $data['field_id'] ?? null ) : null;

			foreach ( $error->get_error_messages( $code ) as $message ) {
				if ( isset( $form['definition']['fields'][ $id ?? '' ] ) ) {
					$fields[ $id ] = [
						'code'    => (string) $code,
						'message' => sanitize_textarea_field( $message ),
					];

					if ( is_array( $data['inputs'] ?? null ) ) {
						$fields[ $id ]['inputs'] = $data['inputs'];
					}
				} else {
					$messages[] = sanitize_textarea_field( $message );
				}
			}
		}

		return new \WP_Error(
			'logical_forms_submission_validation',
			__( 'Please review the form.', 'logical-forms' ),
			[
				'status'   => 422,
				'fields'   => $fields,
				'messages' => $messages,
			]
		);
	}

	/**
	 * Return only a safe response descriptor, never entry field values or metadata.
	 *
	 * @return array Accepted outcome.
	 */
	private function success(): array {
		return [
			'accepted'     => true,
			'confirmation' => Responses::fallback(),
		];
	}

	/**
	 * Bound operational logging without field values or exception contents.
	 *
	 * @param string $hook Known internal hook name.
	 *
	 * @return void
	 */
	private function hook_failure( string $hook ): void {
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Bounded operational detail only.
		error_log( 'Logical Forms post-commit hook interrupted: ' . $hook );
	}

	/**
	 * Reject malformed input or unsupported filter results.
	 *
	 * @return \WP_Error Safe request error.
	 */
	private function arguments(): \WP_Error {
		return Storage::error( 'logical_forms_submission_arguments', __( 'The submitted values could not be read. Review the form and try again.', 'logical-forms' ), 400 );
	}
}
