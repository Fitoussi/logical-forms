<?php
/**
 * Verified visitor submission workflow, separate from protected entry management.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Entries\Answers;
use LogicalForms\Entries\Creation;
use LogicalForms\Entries\Storage;
use LogicalForms\Fields\Processor;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate once, persist atomically, and publish acceptance after commit.
 */
final class Submissions {

	/**
	 * Receive existing domain services without impersonating a privileged user.
	 *
	 * @param Forms                                 $forms Active form reads.
	 * @param Processor                             $processor Registered field lifecycle.
	 * @param \LogicalForms\Actions\Dispatcher|null $dispatcher Shared response dispatcher.
	 * @param \LogicalForms\Actions\Planner|null    $planner Shared task planner.
	 */
	public function __construct( private Forms $forms, private Processor $processor, private ?\LogicalForms\Actions\Dispatcher $dispatcher = null, private ?\LogicalForms\Actions\Planner $planner = null ) {
	}

	/**
	 * Accept unslashed controls/answers only after browser verification.
	 *
	 * @param array $request Browser controls, including the final complete marker.
	 * @param array $answers Original unslashed answer map.
	 *
	 * @return array|\WP_Error Safe confirmation or field/request failure.
	 */
	public function submit( array $request, array $answers ) {
		$context = Browser::verify( $request );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		if ( Installer::VERSION !== get_option( 'lforms_db_version' ) ) {
			return Storage::error();
		}

		foreach ( $answers as $id => $value ) {
			if ( ! \LogicalForms\Forms\FieldIds::valid( $id ) || ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return $this->arguments();
			}
		}

		ksort( $answers, SORT_NUMERIC );
		$raw = wp_json_encode(
			[
				$context['form_id'],
				$context['form_version'],
				(object) $answers,
			]
		);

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
		$form          = is_wp_error( $configuration ) ? $configuration : $configuration['form'];

		if ( is_wp_error( $form ) ) {
			return Storage::error( 'logical_forms_form_unavailable', __( 'This form is currently unavailable.', 'logical-forms' ), 404 );
		}

		if ( $form['version'] !== $context['form_version'] ) {
			return Storage::error( 'logical_forms_form_conflict', __( 'The form changed. Review your answers against the refreshed form before submitting again.', 'logical-forms' ), 409 );
		}

		try {
			$values = $this->filter( 'logical_forms_submission_values', $answers, $form['id'], $form, $context );

			if ( ! is_array( $values ) ) {
				return $this->arguments();
			}

			$prepared = Answers::prepare( $this->processor, $values, $form );

			if ( is_wp_error( $prepared ) ) {
				if ( 'logical_forms_entry_validation' === $prepared->get_error_code() ) {
					return new \WP_Error( $prepared->get_error_code(), __( 'Please review the highlighted fields.', 'logical-forms' ), $prepared->get_error_data() );
				}

				return $prepared;
			}

			$result = $this->filter( 'logical_forms_submission_validation', true, $form['id'], $prepared['answers'], $form, $context );

			if ( true !== $result ) {
				return is_wp_error( $result ) ? $this->validation_error( $result, $form ) : $this->arguments();
			}

			$spam = $this->filter( 'logical_forms_submission_is_spam', '' !== $request['website'], $form['id'], $prepared['answers'], $form, $context );

			if ( ! is_bool( $spam ) ) {
				return $this->arguments();
			}

			if ( $spam || '' !== $request['website'] ) {
				return Storage::error( 'logical_forms_submission_spam', __( 'This submission could not be accepted.', 'logical-forms' ), 422 );
			}
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_submission_interrupted', __( 'The submission could not be processed. Please try again.', 'logical-forms' ), 503 );
		}

		$task_form                          = $form;
		$task_form['definition']['actions'] = $configuration['actions'];
		$planner                            = $this->planner ?? new \LogicalForms\Actions\Planner( \LogicalForms\Actions\Registry::core() );
		$saved                              = Creation::save(
			$form,
			$prepared,
			[
				'origin'      => 'submission',
				'key'         => $key,
				'fingerprint' => $fingerprint,
				'is_test'     => false,
				'user_id'     => $context['user_id'],
				'created_by'  => $context['user_id'],
			],
			static function ( $entry ) use ( $planner, $task_form, $key, $context ) {
				return $planner->save(
					$entry,
					$task_form,
					[
						'reason' => 'submission',
						'key'    => $key,
					],
					$context
				);
			}
		);

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		if ( ! $saved['created'] ) {
			return $this->success();
		}

		$entry = $saved['entry'];
		Storage::notify( 'logical_forms_entry_created', $entry );

		$hooks = [
			'logical_forms_submission_accepted',
			'logical_forms_submission_accepted_' . $form['id'],
		];

		foreach ( $hooks as $hook ) {
			try {
				do_action( $hook, $entry, $form, $context );
			} catch ( \Throwable $failure ) {
				// Already committed: never tell a visitor the entry was not saved.
				$this->hook_failure( $hook );
			}
		}

		\LogicalForms\Actions\Planner::committed( $saved['runs'] ?? [] );
		$success                 = $this->success();
		$dispatcher              = $this->dispatcher ?? new \LogicalForms\Actions\Dispatcher( \LogicalForms\Actions\Registry::core() );
		$success['confirmation'] = $dispatcher->after_submission( $entry, $form, $context, $configuration['actions'] );

		return $success;
	}

	/**
	 * Apply the global hook before its form-specific variant.
	 *
	 * @param string $hook Base name.
	 * @param mixed  $value Filter value.
	 * @param int    $form_id Form-specific suffix.
	 * @param mixed  ...$args Documented hook arguments.
	 *
	 * @return mixed Extension result.
	 */
	private function filter( string $hook, $value, int $form_id, ...$args ) {
		$value = apply_filters( $hook, $value, ...$args );
		// An additional-validation failure cannot be erased by the scoped variant.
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
				} else {
					$messages[] = sanitize_textarea_field( $message );
				}
			}
		}

		return new \WP_Error(
			'logical_forms_submission_validation',
			__( 'Please review your answers.', 'logical-forms' ),
			[
				'status'   => 422,
				'fields'   => $fields,
				'messages' => $messages,
			]
		);
	}

	/**
	 * Return only a safe response descriptor, never entry answers or metadata.
	 *
	 * @return array Accepted outcome.
	 */
	private function success(): array {
		return [
			'accepted'     => true,
			'confirmation' => [
				'type'    => 'message',
				'message' => __( 'Thank you. Your submission has been received.', 'logical-forms' ),
			],
		];
	}

	/**
	 * Bound operational logging without answers or exception contents.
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
