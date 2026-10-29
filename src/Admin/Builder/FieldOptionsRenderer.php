<?php
/**
 * Builder-owned mapping from field option schemas to generic admin controls.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

use LogicalForms\Admin\Settings\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep field binding and transport outside both Fields and shared Settings.
 */
final class FieldOptionsRenderer {

	/**
	 * Decide whether the current renderer can edit a complete schema.
	 *
	 * @param array $schema Validated option declarations.
	 *
	 * @return bool Whether all controls have an adapter.
	 */
	public function supports( array $schema ): bool {
		$allowed_controls = [
			'text',
			'textarea',
			'checkbox',
			'select',
		];

		foreach ( $schema as $option ) {
			if ( ! in_array( $option['control'], $allowed_controls, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Convert only declared native checkbox transport values to booleans.
	 *
	 * @param array $input  Unslashed settings map.
	 * @param array $schema Validated declarations.
	 *
	 * @return array|\WP_Error Native settings or transport error.
	 */
	public function submitted( array $input, array $schema ) {
		if ( ! $this->supports( $schema ) ) {
			return new \WP_Error( 'logical_forms_option_renderer', __( 'An option editor is unavailable. Saved settings have been retained.', 'logical-forms' ) );
		}

		if ( array_diff( array_keys( $input ), array_keys( $schema ) ) ) {
			return new \WP_Error( 'logical_forms_option_input', __( 'Unknown field option.', 'logical-forms' ) );
		}

		$allowed_values = [
			'0',
			'1',
		];

		foreach ( $schema as $key => $option ) {
			if ( 'checkbox' === $option['control'] ) {
				$value = $input[ $key ] ?? '0';

				if ( ! in_array( $value, $allowed_values, true ) ) {
					return new \WP_Error(
						'logical_forms_option_input',
						__( 'Invalid checkbox value.', 'logical-forms' ),
						[
							'fields' => [
								$key => __( 'Choose a valid checkbox value.', 'logical-forms' ),
							],
						]
					);
				}

				$input[ $key ] = '1' === $value;
			}
		}

		return $input;
	}

	/**
	 * Draw declared controls with native names and generic builder bindings.
	 *
	 * @param Controls $ui       Scoped presentation helpers.
	 * @param string   $field_key Stable instance key.
	 * @param array    $schema   Validated declarations.
	 * @param array    $values   Safe-to-project values, possibly failed input.
	 * @param array    $errors   Keyed server messages.
	 *
	 * @return void
	 */
	public function render( Controls $ui, string $field_key, array $schema, array $values, array $errors = [] ): void {
		$allowed_values_2 = [
			true,
			'1',
		];

		foreach ( $schema as $key => $option ) {
			$args = [
				'id'          => $ui->id( ( ctype_digit( $field_key ) ? 'field-' . $field_key : $field_key ) . '-' . $key ),
				'name'        => 'settings[' . $field_key . '][' . $key . ']',
				'label'       => $option['label'],
				'description' => $option['help'],
				'value'       => $values[ $key ] ?? $option['default'],
				'error'       => is_string( $errors[ $key ] ?? null ) ? $errors[ $key ] : '',
				'attributes'  => [
					'data-field-key'   => $field_key,
					'data-setting-key' => $key,
					'data-value-type'  => $option['value_type'],
				],
			];
			switch ( $option['control'] ) {
				case 'checkbox':
					$args['checked'] = in_array( $args['value'], $allowed_values_2, true );
					$args['value']   = '1';
					$ui->checkbox( $args );
					break;
				case 'select':
					$args['options'] = $option['options'];
					$ui->select( $args );
					break;
				case 'textarea':
					$ui->textarea( $args );
					break;
				case 'text':
					$ui->input( $args );
					break;
				default:
					$ui->notice( __( 'This option editor is unavailable. Its saved value is preserved.', 'logical-forms' ), 'warning' );
			}
		}
	}
}
