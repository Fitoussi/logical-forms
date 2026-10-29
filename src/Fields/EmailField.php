<?php
/**
 * Email normalization and validation with inherited options/rendering.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the core type extendable by other plugins.
 */
class EmailField extends TextField {

	/**
	 * Declare email identity and the default label.
	 *
	 * @return array Field declaration.
	 */
	public function definition(): array {
		$definition                      = parent::definition();
		$definition['type']              = 'email';
		$definition['label']             = __( 'Email', 'logical-forms' );
		$definition['settings']['label'] = FieldOptions::label( __( 'Email', 'logical-forms' ) );
		return $definition;
	}

	/**
	 * Preserve malformed email syntax for validation and safe redisplay.
	 *
	 * @param mixed $raw   Unslashed candidate.
	 * @param array $field Prepared field instance.
	 *
	 * @return string|\WP_Error Trimmed candidate or error.
	 */
	public function normalize_value( $raw, array $field ) {
		return is_string( $raw ) ? trim( $raw ) : new \WP_Error( 'logical_forms_email_shape', __( 'Enter an email address.', 'logical-forms' ) );
	}

	/**
	 * Validate a normalized answer after the core required check.
	 *
	 * @param string $value Normalized answer.
	 * @param array  $field Prepared field instance.
	 * @param array  $form  Form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $field, array $form ) {
		$result = parent::validate( $value, $field, $form );

		if ( is_wp_error( $result ) || '' === $value ) {
			return $result;
		}

		return is_email( $value ) ? true : new \WP_Error( 'logical_forms_email_invalid', __( 'Enter a valid email address.', 'logical-forms' ) );
	}

	/**
	 * Reuse the text renderer with native email semantics.
	 *
	 * @return string HTML input type.
	 */
	protected function input_type(): string {
		return 'email';
	}
}
