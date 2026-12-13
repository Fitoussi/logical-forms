<?php
/**
 * Resolve initial field values without processing submissions or storing state.
 *
 * @package LogicalForms\Frontend
 */

namespace LogicalForms\Frontend;

use LogicalForms\Form;
use LogicalForms\Fields\Field;
use LogicalForms\Fields\Name;
use LogicalForms\Fields\Number;
use LogicalForms\Fields\Values;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep request and visitor lookup outside configured Field objects.
 */
final class Prefill {

	/**
	 * Populate one initial render; callers must bypass this for recovered values.
	 *
	 * @param Form  $model Loaded form snapshot.
	 * @param array $field_values Explicit unslashed embed values keyed by parameter name.
	 * @param bool  $preview Whether this is the protected frontend Preview.
	 *
	 * @return array|\WP_Error Field-ID map or an unavailable-provider error.
	 */
	public static function resolve( Form $model, array $field_values = [], bool $preview = false ) {
		$fields = $model->get_fields();

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		$form   = $model->to_public_array();
		$values = [];
		$user   = null;

		foreach ( $fields as $id => $field ) {
			$values[ $id ] = $field->default_value();
			$source        = $field->get_setting( 'prefill_source', 'none' );

			if ( ( $field instanceof Number && $field->is_calculated() ) || ! $field->supports_prefill() || $field->is_display_only() || 'internal' === $field->get_visibility() || 'none' === $source ) {
				continue;
			}

			$parameter = $field->get_setting( 'prefill_parameter', '' );
			$context   = [
				'source'    => $source,
				'parameter' => 'parameter' === $source ? $parameter : '',
				'preview'   => $preview,
			];

			try {
				$candidate = null;

				if ( 'parameter' === $source ) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Initial display candidate; the configured provider normalizes it below. Never authorization or a write.
					$candidate = isset( $_GET[ $parameter ] ) ? wp_unslash( $_GET[ $parameter ] ) : null;

					if ( array_key_exists( $parameter, $field_values ) ) {
						$candidate = $field_values[ $parameter ];
					}
				} elseif ( 'current_user' === $source ) {
					$user    ??= wp_get_current_user();
					$candidate = self::user_value( $field, $user );
				}

				$hooks = [
					'logical_forms_prefill_value',
					'logical_forms_prefill_value_' . $form['id'],
					'logical_forms_prefill_value_' . $form['id'] . '_' . $id,
				];

				foreach ( $hooks as $hook ) {
					// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Fixed logical_forms_prefill_value base with form/field identifier suffixes; request values never supply the hook name.
					$candidate = apply_filters( $hook, $candidate, $field, $form, $context );
				}

				if ( null === $candidate ) {
					continue;
				}

				// Match the entry input-size ceiling without running entry validation.
				if ( ! Values::valid( $candidate ) || Values::bytes( $candidate ) > 1048576 ) {
					$value = new \WP_Error( 'logical_forms_prefill_shape', __( 'The initial value has an unsupported shape or size.', 'logical-forms' ) );
				} else {
					$value = $field->normalize_prefill_value( $candidate );
				}

				if ( ! is_wp_error( $value ) && ! $field->accepts_value( $value ) ) {
					$value = new \WP_Error( 'logical_forms_prefill_shape', __( 'The initial value does not match this field.', 'logical-forms' ) );
				}
			} catch ( \Throwable $failure ) {
				$value = new \WP_Error( 'logical_forms_prefill_interrupted', __( 'The initial value could not be prepared.', 'logical-forms' ) );
			}

			if ( is_wp_error( $value ) ) {
				// Diagnostics expose codes and source metadata, never candidate content.
				do_action( 'logical_forms_prefill_invalid', $field, $form, $value->get_error_code(), $context );
				continue;
			}

			$values[ $id ] = $value;
		}

		return apply_filters( 'logical_forms_initial_values', $values, $model, $preview );
	}

	/**
	 * Read supported current-user properties, mapping only enabled Name inputs.
	 *
	 * @param Field    $field Configured public input field.
	 * @param \WP_User $user Current visitor, never an ID supplied by the browser.
	 *
	 * @return string|array|null Native source candidate, or no available user.
	 */
	private static function user_value( Field $field, \WP_User $user ) {
		if ( ! $user->exists() ) {
			return null;
		}

		if ( $field instanceof Name ) {
			$properties = [
				'first' => 'first_name',
				'last'  => 'last_name',
			];
			$value      = [];
			$inputs     = $field->get_inputs();

			foreach ( $properties as $key => $property ) {
				if ( ! empty( $inputs[ $key ]['enabled'] ) ) {
					$value[ $key ] = (string) $user->get( $property );
				}
			}

			return $value ? $value : null;
		}

		$property = $field->get_setting( 'prefill_user_property', '' );
		return isset( $field->get_prefill_user_properties()[ $property ] ) ? (string) $user->get( $property ) : null;
	}
}
