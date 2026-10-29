<?php
/**
 * Multiline text using the existing string field contract and common options.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend the familiar text provider without a separate editor or storage format.
 */
class ParagraphField extends TextField {

	/**
	 * Declare multiline identity with the inherited common option schema.
	 *
	 * @return array Field declaration.
	 */
	public function definition(): array {
		$definition                      = parent::definition();
		$definition['type']              = 'paragraph';
		$definition['label']             = __( 'Paragraph', 'logical-forms' );
		$definition['settings']['label'] = FieldOptions::label( __( 'Paragraph', 'logical-forms' ) );
		return $definition;
	}

	/**
	 * Normalize plain text while preserving internal line breaks.
	 *
	 * @param mixed $raw   Unslashed answer.
	 * @param array $field Prepared configuration.
	 *
	 * @return string|\WP_Error Multiline text or incompatible-value error.
	 */
	public function normalize_value( $raw, array $field ) {
		return is_string( $raw ) ? sanitize_textarea_field( $raw ) : new \WP_Error( 'logical_forms_paragraph_shape', __( 'Enter a text value.', 'logical-forms' ) );
	}

	/**
	 * Render native multiline input with the same protected identity attributes.
	 *
	 * @param array $field      Prepared configuration.
	 * @param mixed $value      Bounded display value.
	 * @param array $attributes Core identity/accessibility attributes.
	 * @param array $context    Rendering context.
	 *
	 * @return string Escaped textarea markup.
	 */
	public function render_input( array $field, $value, array $attributes, array $context = [] ): string {
		unset( $attributes['type'], $attributes['value'] );
		$attributes['placeholder'] = $field['settings']['placeholder'] ?? '';
		return '<textarea rows="5"' . $this->attributes( $attributes ) . '>' . esc_textarea( is_string( $value ) ? $value : '' ) . '</textarea>';
	}
}
