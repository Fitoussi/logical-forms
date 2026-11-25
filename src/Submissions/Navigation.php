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
use LogicalForms\Forms\Pages;
use LogicalForms\Loader;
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

		// Even a forged ordinary value map must never echo a Password as feedback.
		$model = $this->forms->get_public_object( (int) ( $feedback['request']['form_id'] ?? 0 ) );

		if ( ! is_wp_error( $model ) ) {
			$fields = $model->get_fields();

			if ( ! is_wp_error( $fields ) ) {
				foreach ( $fields as $id => $field ) {
					if ( $field->is_sensitive() ) {
						unset( $feedback['values'][ $id ], $feedback['confirmations'][ $id ] );
					}
				}
			}

			if ( ! isset( $feedback['error'] ) && ! empty( $feedback['navigated'] ) && is_array( $input['secrets'] ?? null ) ) {
				$carry = Secrets::prepare( Loader::fields(), $model->to_public_array(), $feedback['values'], $input['secrets'], [] );

				if ( ! is_wp_error( $carry ) ) {
					$feedback['secrets'] = $carry;
				}
			}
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

		return [
			'pages'    => array_values( $pages ),
			'eligible' => self::eligible_pages( $pages, $fields, $resolved['visibility'] ),
			'fields'   => $fields,
			'resolved' => $resolved,
		];
	}

	/**
	 * List the pages that contain visible controls or a final action.
	 *
	 * @param array $pages Current saved pages.
	 * @param array $fields Configured providers.
	 * @param array $visibility Resolved field visibility.
	 * @param bool  $owner_edit Whether to skip submission verification controls.
	 * @return int[] Eligible page numbers.
	 */
	public static function eligible_pages( array $pages, array $fields, array $visibility, bool $owner_edit = false ): array {
		$eligible = [];

		foreach ( $pages as $page ) {
			if ( Pages::is_empty_final_page( $page, $pages ) && ( $visibility[ $page['id'] ] ?? false ) ) {
				$eligible[] = $page['number'];
				continue;
			}

			foreach ( $page['field_ids'] as $id ) {
				$field = $fields[ $id ];
				$type  = $field->get_type();

				if ( $owner_edit && ( 'captcha' === $type || $field->is_sensitive() ) ) {
					continue;
				}

				if ( 'page_break' !== $type && 'visible' === $field->get_visibility() && ( $visibility[ $id ] ?? false ) ) {
					$eligible[] = $page['number'];
					break;
				}
			}
		}

		return $eligible ? $eligible : [ 1 ];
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

		$intent  = $input['intent'] ?? 'submit';
		$number  = $input['page'] ?? '1';
		$intents = [ 'next', 'previous', 'submit', 'review', 'edit_review', 'return_review' ];
		$maps    = [ 'fields', 'confirmations', 'uploads', 'remove_uploads', 'upload_proofs', 'verification', 'secrets' ];

		if ( isset( $input['edit_review_step'] ) ) {
			$intent = 'edit_review';
		} elseif ( isset( $input['review_page'] ) ) {
			$intent = 'review';
		}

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
			// The final workflow checks existing receipts before availability and version.
			if ( 'submit' === $intent ) {
				$values = array_replace( $feedback['values'], $input['uploads'] ?? [] );
				return $this->submissions->submit( $feedback['request'], $values, $feedback['confirmations'], $input['verification'] ?? [], $input['secrets'] ?? [] );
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
		$uploaded                   = Uploads::receive( $model, $upload_context, $feedback['values'], $files, $input['uploads'] ?? [], $input['remove_uploads'] ?? [], 'submit' === $intent, $input['upload_proofs'] ?? [] );

		if ( is_wp_error( $uploaded ) ) {
			return $uploaded;
		}

		$state = self::state( $model, $feedback['values'] );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$feedback['eligible_pages'] = $state['eligible'];
		$return                     = $this->page_number( $input['review_return'] ?? '' );

		if ( $return > $number && isset( $state['pages'][ $return - 1 ]['review_id'] ) && in_array( $return, $state['eligible'], true ) ) {
			$feedback['review_return'] = $return;
		}

		$cache_key        = 'lforms_page_errors_' . Browser::key( $input['attempt'] );
		$previous         = get_transient( $cache_key );
		$error            = null;
		$rechecked_fields = [];

		if ( 'edit_review' === $intent ) {
			$target = $this->page_number( $input['edit_review_step'] ?? '' );

			if ( ! isset( $page['review_id'] ) || ! in_array( $number, $state['eligible'], true ) || $target >= $number || ! in_array( $target, $state['eligible'], true ) ) {
				return $this->invalid();
			}

			$feedback['page']          = $target;
			$feedback['review_return'] = $number;
		}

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
			$result = $this->submissions->submit( $feedback['request'], $feedback['values'], $feedback['confirmations'], $input['verification'] ?? [], $input['secrets'] ?? [] );

			if ( ! is_wp_error( $result ) ) {
				delete_transient( $cache_key );
				return $result;
			}

			$error    = $result;
			$previous = false;
		} elseif ( 'next' === $intent || 'return_review' === $intent ) {
			if ( 'return_review' === $intent && empty( $feedback['review_return'] ) ) {
				return $this->invalid();
			}

			$limit = 'next' === $intent ? $number + 1 : $return;

			foreach ( $state['pages'] as $candidate ) {
				if ( $candidate['number'] < $number || $candidate['number'] >= $limit || ( $candidate['number'] !== $number && ! in_array( $candidate['number'], $state['eligible'], true ) ) ) {
					continue;
				}

				$group   = $candidate['next_button_logic'];
				$matches = ! $group['enabled'] || Conditions::matches( $group, $state['resolved']['field_values'], $state['fields'], $form );
				$allowed = ! $group['enabled'] || ( 'show' === $group['action'] ? $matches : ! $matches );

				if ( ! $allowed ) {
					$feedback['page'] = $candidate['number'];
					$error            = new \WP_Error( 'logical_forms_next_unavailable', __( 'Complete this page before continuing.', 'logical-forms' ), [ 'status' => 422 ] );
					break;
				}

				$context['scope']     = 'page';
				$context['page']      = $candidate['number'];
				$context['page_id']   = $candidate['id'];
				$context['operation'] = 'page_validate';
				$context['field_ids'] = $candidate['field_ids'];
				$checked              = $this->submissions->validate_page( $form, $feedback['values'], $feedback['confirmations'], $candidate, $context, $input['secrets'] ?? [] );
				$rechecked_fields     = array_merge( $rechecked_fields, $candidate['field_ids'] );

				if ( is_wp_error( $checked ) ) {
					$feedback['page'] = $candidate['number'];
					$error            = $checked;
					break;
				}
			}
		}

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

		if ( 'edit_review' === $intent || 'return_review' === $intent ) {
			if ( 'return_review' === $intent ) {
				$feedback['page'] = $return;
				unset( $feedback['review_return'] );
			}

			$feedback['status'] = 200;
			return [ 'navigated' => true ];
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

		if ( $feedback['page'] >= ( $feedback['review_return'] ?? PHP_INT_MAX ) ) {
			unset( $feedback['review_return'] );
		}

		$feedback['status'] = 200;
		return [ 'navigated' => true ];
	}

	/**
	 * Read a submitted one-based page number.
	 *
	 * @param mixed $value Untrusted page number.
	 * @return int Valid page number, or zero.
	 */
	private function page_number( $value ): int {
		return is_string( $value ) && preg_match( '/^[1-9][0-9]{0,3}$/D', $value ) ? (int) $value : 0;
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
