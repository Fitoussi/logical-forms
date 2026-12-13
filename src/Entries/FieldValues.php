<?php
/**
 * Canonical field values and query projections from the existing Field API.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Conditions;
use LogicalForms\Fields\Number;
use LogicalForms\Fields\Registry;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Fields\Consent;
use LogicalForms\Fields\RepeaterField;
use LogicalForms\Fields\Values;
use LogicalForms\Forms\Layout;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared validated field value preparation for protected APIs and browser submissions.
 *
 * @internal
 */
final class FieldValues {

	/**
	 * Prepare canonical values and projections before opening a transaction.
	 *
	 * @param Registry   $registry Registered field types and configured-object factory.
	 * @param array      $field_values Unslashed native strings, lists or maps keyed by numeric field ID.
	 * @param array      $form Current definition.
	 * @param bool       $partial Process only explicit field value changes.
	 * @param bool       $submission Resolve applicability for a browser submission only.
	 * @param array      $confirmations Browser-only repeated values; never indexed or stored.
	 * @param array|null $scope Field IDs to validate on a page, or null for the whole form.
	 * @param array      $validation_context Page context supplied by the verified navigation service.
	 * @param array      $existing Stored values available to a partial entry edit.
	 *
	 * @return array|\WP_Error Frozen candidate or field errors.
	 */
	public static function prepare( Registry $registry, array $field_values, array $form, bool $partial = false, bool $submission = false, array $confirmations = [], ?array $scope = null, array $validation_context = [], array $existing = [] ) {
		if ( array_diff_key( $field_values, $form['definition']['fields'] ) ) {
			return self::arguments();
		}

		$plan = apply_filters( 'logical_forms_calculation_plan', [], $form['definition']['fields'], $form['definition']['layout'] );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$calculated   = array_filter( $form['definition']['fields'], [ Number::class, 'has_saved_formula' ] );
		$field_values = array_diff_key( $field_values, $calculated );

		foreach ( $field_values as $id => $value ) {
			$parent = Layout::parent( $form['definition']['layout'], (int) $id );

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] ) {
				return self::arguments();
			}

			$provider = $registry->get( $form['definition']['fields'][ $id ]['type'] );

			if ( $provider && $provider->is_sensitive() ) {
				return Storage::error( 'logical_forms_secret_storage', __( 'Passwords cannot be saved as entry answers.', 'logical-forms' ), 400 );
			}

			if ( $provider && $provider->is_display_only() ) {
				if ( ! $submission ) {
					return Storage::error( 'logical_forms_display_only', __( 'This field does not store a value.', 'logical-forms' ), 400 );
				}

				unset( $field_values[ $id ] );
				continue;
			}

			if ( ! FieldIds::valid( $id ) || ! $registry->accepts_input( $form['definition']['fields'][ $id ], $value ) ) {
				return self::arguments();
			}
		}

		$raw_json = wp_json_encode( (object) $field_values );

		if ( false === $raw_json || strlen( $raw_json ) > 1048576 ) {
			return self::arguments();
		}

		if ( $partial ) {
			$plan = apply_filters( 'logical_forms_affected_calculations', $plan, $field_values, $existing );
		}

		$instances = [];
		$resolved  = null;
		$derived   = [];
		$row_logic = false;

		foreach ( $form['definition']['fields'] as $id => $field ) {
			$parent = Layout::parent( $form['definition']['layout'], $id );

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] && $field['conditional_logic']['enabled'] ) {
				$row_logic = true;
				break;
			}
		}

		if ( $submission || $plan || $row_logic ) {
			$evaluation_form = $form;

			if ( $partial ) {
				foreach ( $form['definition']['fields'] as $id => $field ) {
					if ( $registry->get( $field['type'] ) ) {
						continue;
					}

					$layout                                  = $evaluation_form['definition']['layout'];
					$omitted                                 = Layout::ids( $layout, $id );
					$evaluation_form['definition']['layout'] = Layout::remove( $layout, $id );
					unset( $evaluation_form['definition']['fields'][ $id ] );

					foreach ( $omitted as $child_id ) {
						unset( $evaluation_form['definition']['fields'][ $child_id ] );
					}
				}
			}

			foreach ( $evaluation_form['definition']['fields'] as $id => $field ) {
				$instances[ $id ] = $registry->create_from_saved( $id, $field, $evaluation_form );

				if ( is_wp_error( $instances[ $id ] ) ) {
					return $instances[ $id ];
				}
			}

			$resolved = Conditions::resolve( $instances, array_replace( $existing, $field_values ), $evaluation_form );

			if ( is_wp_error( $resolved ) ) {
				return $resolved;
			}

			if ( $partial && $row_logic ) {
				foreach ( Conditions::affected_repeaters( $instances, $evaluation_form['definition']['layout'], $field_values ) as $parent => $affected ) {
					if ( isset( $resolved['field_values'][ $parent ] ) ) {
						$derived[ $parent ] = $resolved['field_values'][ $parent ];
					}
				}
			}
		}

		if ( $plan ) {
			$derived = array_replace( $derived, apply_filters( 'logical_forms_evaluate_calculations', [], array_intersect_key( $plan, $instances ), $resolved, $instances, $evaluation_form ) );
		}

		$provided = $field_values + $derived;
		$fields   = $partial ? array_intersect_key( $form['definition']['fields'], $provided ) : $form['definition']['fields'];

		if ( null !== $scope ) {
			$fields = array_intersect_key( $fields, array_flip( $scope ) );
		}

		$canonical     = [];
		$values        = [];
		$unique_fields = [];
		$errors        = [];
		$bytes         = 0;
		$descriptors   = 0;

		foreach ( $fields as $id => $field ) {
			$parent = Layout::parent( $form['definition']['layout'], $id );

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] ) {
				continue;
			}

			if ( isset( $calculated[ $id ] ) && ! isset( $plan[ $id ] ) ) {
				continue;
			}

			$provider = $registry->get( $field['type'] );

			if ( null !== $provider && ( $provider->is_display_only() || $provider->is_sensitive() ) ) {
				continue;
			}

			if ( $submission && ! $resolved['visibility'][ $id ] ) {
				continue;
			}

			$instance = $instances[ $id ] ?? $registry->create_from_saved( $id, $field, $form );
			$context  = [
				'field_id'  => $id,
				'operation' => $partial ? 'entry_update' : 'entry_create',
			];

			if ( $submission ) {
				$context['submission'] = true;
			}

			$context = array_replace( $context, $validation_context );

			if ( $instance instanceof RepeaterField && null !== $resolved ) {
				$context['row_conditions'] = $resolved['rows'][ $id ] ?? [];
				$context['existing_value'] = $existing[ $id ] ?? $instance->empty_value();
			}

			if ( is_wp_error( $instance ) ) {
				$result = $instance;
			} elseif ( $submission || array_key_exists( $id, $derived ) || ( $instance instanceof RepeaterField && isset( $resolved['field_values'][ $id ] ) ) ) {
				$value  = $derived[ $id ] ?? $resolved['field_values'][ $id ];
				$result = is_wp_error( $value ) ? $instance->validation_error( $value ) : $instance->process_normalized( $value, $form, $context );

				if ( $submission && ! is_wp_error( $result ) && 'visible' === $instance->get_visibility() ) {
					$confirmed = $instance->validate_confirmation( $result['value'], $confirmations[ $id ] ?? null );

					if ( true !== $confirmed ) {
						$result = is_wp_error( $confirmed ) ? $instance->validation_error( $confirmed ) : new \WP_Error( 'logical_forms_validation_result', __( 'The field returned an invalid confirmation result.', 'logical-forms' ) );
					}
				}
			} else {
				$result = $instance->process( array_key_exists( $id, $field_values ) ? $field_values[ $id ] : $instance->empty_value(), $form, $context );
			}

			if ( is_wp_error( $result ) ) {
				$errors[ $id ] = [
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				];

				$details = $result->get_error_data();

				if ( is_array( $details ) && isset( $details['rows'] ) ) {
					$errors[ $id ]['rows'] = $details['rows'];
				}

				if ( is_array( $details ) && is_array( $details['inputs'] ?? null ) ) {
					$errors[ $id ]['inputs'] = $details['inputs'];
				}

				continue;
			}

			// An unchecked Consent still records which wording was presented.
			if ( ! array_key_exists( $id, $provided ) && [] !== $result['value'] && ! ( $instance instanceof Consent ) ) {
				continue;
			}

			$canonical[ $id ] = $result['value'];
			$values[ $id ]    = $result['query_values'];

			if ( $instance instanceof RepeaterField ) {
				foreach ( Layout::ids( $form['definition']['layout'], $id, false ) as $child_id ) {
					$values[ $child_id ] = $result['child_query_values'][ $child_id ] ?? [];
				}
			}

			if ( $instance->supports_unique_values() && $instance->get_setting( 'unique', false ) ) {
				$unique_fields[ $id ] = $instance;
			}

			$bytes += Values::bytes( $result['value'] );

			$projected = $result['query_values'];

			foreach ( $result['child_query_values'] ?? [] as $child_values ) {
				$projected = array_merge( $projected, $child_values );
			}

			foreach ( $projected as $descriptor ) {
				$bytes += strlen( $descriptor['value'] );
				++$descriptors;
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'logical_forms_entry_validation',
				__( 'Some entry values are invalid.', 'logical-forms' ),
				[
					'status' => 422,
					'fields' => $errors,
				]
			);
		}

		if ( $submission && null === $scope ) {
			$group   = $form['definition']['settings']['submit_button_logic'] ?? Conditions::defaults();
			$matches = Conditions::matches( $group, $resolved['field_values'], $instances, $form );
			$allowed = ! $group['enabled'] || ( 'show' === $group['action'] ? $matches : ! $matches );

			if ( ! $allowed ) {
				return Storage::error( 'logical_forms_submit_unavailable', __( 'The conditions for submitting this form have not been met.', 'logical-forms' ), 422 );
			}
		}

		$json = wp_json_encode( (object) $canonical );

		if ( false === $json || strlen( $json ) > 1048576 || $bytes > 2097152 || $descriptors > 2000 ) {
			return self::arguments();
		}

		return [
			'field_values'  => $canonical,
			'values'        => $values,
			'json'          => $json,
			'unique_fields' => $unique_fields,
		];
	}


	/**
	 * Reject unsupported native field value shapes.
	 *
	 * @return \WP_Error Argument failure.
	 */
	private static function arguments(): \WP_Error {
		return Storage::error( 'logical_forms_entry_arguments', __( 'Send valid entry arguments using the supported field IDs and native value types.', 'logical-forms' ), 400 );
	}
}
