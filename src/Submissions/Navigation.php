<?php
/**
 * Shared browser page transitions and final submission, independent of transport.
 *
 * @package LogicalForms\Submissions
 */

namespace LogicalForms\Submissions;

use LogicalForms\Conditions;
use LogicalForms\Form;
use LogicalForms\Forms;
use LogicalForms\Submissions;
use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate before advancing while reserving entry acceptance for final Submit.
 */
final class Navigation {

	/**
	 * Public form reads.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Final acceptance and scoped validation.
	 *
	 * @var Submissions
	 */
	private Submissions $submissions;

	/**
	 * Reuse the initialized domain services for both HTTP adapters.
	 *
	 * @param Forms       $forms Public form reads.
	 * @param Submissions $submissions Final acceptance and scoped validation.
	 */
	public function __construct( Forms $forms, Submissions $submissions ) {
		$this->forms       = $forms;
		$this->submissions = $submissions;
	}

	/**
	 * Read one envelope and preserve posted values even when validation fails.
	 *
	 * @param array $input Unslashed logical_forms body.
	 * @param array $files Native multipart records.
	 *
	 * @return array Request-local renderer feedback or accepted confirmation.
	 */
	public function process( array $input, array $files = [] ): array {
		$feedback = [
			'request'       => Browser::controls( $input ),
			'values'        => is_array( $input['fields'] ?? null ) ? $input['fields'] : [],
			'confirmations' => is_array( $input['confirmations'] ?? null ) ? $input['confirmations'] : [],
			'page'          => 1,
		];

		try {
			$result = $this->transition( $input, $files, $feedback );
		} catch ( \Throwable $failure ) {
			$result = new \WP_Error( 'logical_forms_navigation_interrupted', __( 'The request could not be completed. Please try again.', 'logical-forms' ), [ 'status' => 503 ] );
		}

		if ( is_wp_error( $result ) ) {
			$feedback['error'] = $result;
		} elseif ( ! empty( $result['accepted'] ) ) {
			// Receipt storage and public responses retain only the safe confirmation.
			return $result;
		} else {
			$feedback = array_replace( $feedback, $result );
		}

		return $feedback;
	}

	/**
	 * Resolve eligible pages using actual field conditions without changing values.
	 *
	 * @param Form  $model Current configured form.
	 * @param array $values Complete browser value context.
	 * @param bool  $initial Whether rendered field defaults are still in effect.
	 *
	 * @return array|\WP_Error Derived pages, eligible display numbers and normalized context.
	 */
	public static function state( Form $model, array $values, bool $initial = false ) {
		$fields = $model->get_fields();

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		foreach ( $fields as $id => $field ) {
			if ( 'internal' === $field->get_visibility() || ( $initial && ! array_key_exists( $id, $values ) ) ) {
				$values[ $id ] = $field->default_value();
			}
		}

		$form     = $model->to_public_array();
		$resolved = Conditions::resolve( $fields, $values, $form );
		$pages    = $model->get_pages();

		if ( is_wp_error( $resolved ) || is_wp_error( $pages ) ) {
			return is_wp_error( $resolved ) ? $resolved : $pages;
		}

		$eligible = [];

		foreach ( $pages as $page ) {
			foreach ( $page['field_ids'] as $id ) {
				$field = $fields[ $id ];

				if ( 'page_break' !== $field->get_type() && 'visible' === $field->get_visibility() && ( $resolved['visibility'][ $id ] ?? false ) ) {
					$eligible[] = $page['number'];
					break;
				}
			}
		}

		return [
			'pages'    => array_values( $pages ),
			'eligible' => $eligible ? $eligible : [ 1 ],
			'fields'   => $fields,
			'resolved' => $resolved,
		];
	}

	/**
	 * Verify context, stage native files and dispatch the requested operation.
	 *
	 * @param array $input Browser envelope.
	 * @param array $files Multipart records.
	 * @param array $feedback Retained values and selected page, updated in place.
	 *
	 * @return array|\WP_Error Navigation or final outcome.
	 */
	private function transition( array $input, array $files, array &$feedback ) {
		$encoded = wp_json_encode( $input );

		if ( false === $encoded || strlen( $encoded ) > 2097152 ) {
			return $this->invalid();
		}

		$context = Browser::verify( $feedback['request'] );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$intent  = isset( $input['review_page'] ) ? 'review' : ( $input['intent'] ?? 'submit' );
		$number  = $input['page'] ?? '1';
		$intents = [ 'next', 'previous', 'submit', 'review' ];
		$maps    = [ 'fields', 'confirmations', 'uploads', 'remove_uploads', 'verification' ];

		if ( ! in_array( $intent, $intents, true ) || ! is_string( $number ) || ! preg_match( '/^[1-9][0-9]{0,3}$/D', $number ) ) {
			return $this->invalid();
		}

		foreach ( $maps as $key ) {
			if ( isset( $input[ $key ] ) && ! is_array( $input[ $key ] ) ) {
				return $this->invalid();
			}
		}

		$model = $this->forms->get_public_object( $context['form_id'] );
		$form  = is_wp_error( $model ) ? null : $model->to_public_array();

		if ( ! $form || $form['version'] !== $context['form_version'] ) {
			// The final workflow checks an existing attempt before availability/version.
			// Do not stage new files against stale settings, or bypass that replay guard.
			if ( 'submit' === $intent ) {
				$values = array_replace( $feedback['values'], $input['uploads'] ?? [] );
				return $this->submissions->submit( $feedback['request'], $values, $feedback['confirmations'], $input['verification'] ?? [] );
			}

			if ( is_wp_error( $model ) ) {
				return $model;
			}

			return new \WP_Error( 'logical_forms_form_conflict', __( 'The form changed. Reload it before continuing.', 'logical-forms' ), [ 'status' => 409 ] );
		}

		$state = self::state( $model, $feedback['values'] );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$number = (int) $number;
		$page   = $state['pages'][ $number - 1 ] ?? null;

		if ( ! $page ) {
			return $this->invalid();
		}

		$upload_context             = $context + [ 'upload_owner' => Browser::key( $feedback['request']['attempt'] ) ];
		$feedback['page']           = $number;
		$feedback['eligible_pages'] = $state['eligible'];
		$uploaded                   = Uploads::receive( $model, $upload_context, $feedback['values'], $files, $input['uploads'] ?? [], $input['remove_uploads'] ?? [], 'submit' === $intent );

		if ( is_wp_error( $uploaded ) ) {
			return $uploaded;
		}

		$state = self::state( $model, $feedback['values'] );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$feedback['eligible_pages'] = $state['eligible'];

		$cache_key = 'lforms_page_errors_' . Browser::key( $input['attempt'] );
		$previous  = get_transient( $cache_key );
		$error     = null;

		if ( 'review' === $intent ) {
			$target = $input['review_page'] ?? '';

			if ( ! is_string( $target ) || ! preg_match( '/^[1-9][0-9]{0,3}$/D', $target ) ) {
				return $this->invalid();
			}

			$target      = (int) $target;
			$target_page = $state['pages'][ $target - 1 ] ?? null;

			if ( ! $target_page || ! in_array( $target, $state['eligible'], true ) || ! array_intersect( $target_page['field_ids'], array_keys( $previous['fields'] ?? [] ) ) ) {
				return $this->invalid();
			}

			$feedback['page'] = $target;
		}

		if ( 'submit' === $intent ) {
			$result = $this->submissions->submit( $feedback['request'], $feedback['values'], $feedback['confirmations'], $input['verification'] ?? [] );

			if ( ! is_wp_error( $result ) ) {
				delete_transient( $cache_key );
				return $result;
			}

			$error    = $result;
			$previous = false;
		} elseif ( 'next' === $intent ) {
			$group   = $page['next_button_logic'];
			$matches = ! $group['enabled'] || Conditions::matches( $group, $state['resolved']['field_values'], $state['fields'], $form );
			$allowed = ! $group['enabled'] || ( 'show' === $group['action'] ? $matches : ! $matches );

			if ( ! $allowed ) {
				return new \WP_Error( 'logical_forms_next_unavailable', __( 'Complete this page before continuing.', 'logical-forms' ), [ 'status' => 422 ] );
			}

			$context['scope']     = 'page';
			$context['page']      = $number;
			$context['page_id']   = $page['id'];
			$context['operation'] = 'page_validate';
			$context['field_ids'] = $page['field_ids'];
			$checked              = $this->submissions->validate_page( $form, $feedback['values'], $feedback['confirmations'], $page, $context );
			$error                = is_wp_error( $checked ) ? $checked : null;
		}

		$rechecked_fields = 'next' === $intent ? $page['field_ids'] : [];
		$validation_error = $this->store_validation_feedback( $cache_key, $previous, $error, $rechecked_fields, $state['resolved']['visibility'], $form['id'], (int) $input['expires'] );

		if ( $validation_error ) {
			$feedback['error'] = $validation_error;
		}

		if ( $error ) {
			if ( 'submit' === $intent ) {
				$details      = null !== $validation_error ? $validation_error->get_error_data() : [];
				$error_fields = array_keys( $details['fields'] ?? [] );

				foreach ( $state['pages'] as $candidate ) {
					if ( array_intersect( $candidate['field_ids'], $error_fields ) && in_array( $candidate['number'], $state['eligible'], true ) ) {
						$feedback['page'] = $candidate['number'];
						break;
					}
				}
			}

			return $feedback['error'] ?? $error;
		}

		if ( 'previous' === $intent && isset( $input['target_page'] ) ) {
			$target = $input['target_page'];

			if ( ! is_string( $target ) || ! preg_match( '/^[1-9][0-9]{0,3}$/D', $target ) || (int) $target >= $number || ! in_array( (int) $target, $state['eligible'], true ) ) {
				return $this->invalid();
			}

			$feedback['page']   = (int) $target;
			$feedback['status'] = 200;
			return [ 'navigated' => true ];
		}

		$candidates = 'previous' === $intent ? array_reverse( $state['eligible'] ) : $state['eligible'];

		foreach ( $candidates as $candidate ) {
			if ( ( 'previous' === $intent && $candidate < $number ) || ( 'next' === $intent && $candidate > $number ) ) {
				$feedback['page'] = $candidate;
				break;
			}
		}

		$feedback['status'] = 200;
		return [ 'navigated' => true ];
	}

	/**
	 * Merge outstanding errors and store feedback for this browser attempt.
	 *
	 * The transient holds error feedback only so Previous and Next can retain
	 * errors from other pages after Submit.
	 *
	 * @param string         $cache_key Attempt-scoped transient key.
	 * @param mixed          $previous Previously cached errors or a cache miss.
	 * @param \WP_Error|null $error Current operation error, if any.
	 * @param array          $rechecked_fields Field IDs whose prior errors should be replaced.
	 * @param array          $visibility Current conditional visibility by field ID.
	 * @param int            $form_id Verified form identity.
	 * @param int            $expires Signed attempt expiration.
	 *
	 * @return \WP_Error|null Feedback to render, if any.
	 */
	private function store_validation_feedback( string $cache_key, $previous, ?\WP_Error $error, array $rechecked_fields, array $visibility, int $form_id, int $expires ): ?\WP_Error {
		$details = null !== $error ? $error->get_error_data() : [];
		$errors  = is_array( $previous ) ? $previous : [];

		foreach ( $rechecked_fields as $id ) {
			unset( $errors['fields'][ $id ] );
		}

		$errors['fields']   = array_replace( $errors['fields'] ?? [], $details['fields'] ?? [] );
		$errors['messages'] = $details['messages'] ?? [];

		foreach ( $errors['fields'] as $id => $field_error ) {
			if ( ! ( $visibility[ $id ] ?? false ) ) {
				unset( $errors['fields'][ $id ] );
			}
		}

		if ( ! $errors['fields'] && ! $errors['messages'] ) {
			delete_transient( $cache_key );
			return null;
		}

		set_transient( $cache_key, array_replace( $errors, [ 'form_id' => $form_id ] ), max( 1, $expires - time() ) );
		return new \WP_Error( 'logical_forms_navigation_validation', __( 'Please review the highlighted fields.', 'logical-forms' ), array_replace( $errors, [ 'status' => $details['status'] ?? 422 ] ) );
	}

	/**
	 * Reject invalid navigation arguments without entering final acceptance.
	 *
	 * @return \WP_Error Safe request failure.
	 */
	private function invalid(): \WP_Error {
		return new \WP_Error( 'logical_forms_navigation_arguments', __( 'The form request could not be read. Please try again.', 'logical-forms' ), [ 'status' => 400 ] );
	}
}
