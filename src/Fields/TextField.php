<?php
/**
 * Shared single-line text behavior and standard field options.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend this type for simple text-derived fields.
 */
class TextField extends Field {

	/**
	 * Declare a string field with ordinary editor settings.
	 *
	 * @return array Field declaration.
	 */
	public function definition(): array {
		return [
			'type'       => 'text',
			'label'      => __( 'Text', 'logical-forms' ),
			'value_type' => 'string',
			'value_kind' => 'text',
			'settings'   => [
				'label'       => FieldOptions::label( __( 'Text', 'logical-forms' ) ),
				'help'        => FieldOptions::help(),
				'required'    => FieldOptions::required(),
				'placeholder' => FieldOptions::placeholder(),
			],
		];
	}

	/**
	 * Normalize plain strings while rejecting incompatible shapes.
	 *
	 * @param mixed $raw   Unslashed answer.
	 * @param array $field Prepared field instance.
	 *
	 * @return string|\WP_Error Single-line string or error.
	 */
	public function normalize_value( $raw, array $field ) {
		return is_string( $raw ) ? sanitize_text_field( $raw ) : new \WP_Error( 'logical_forms_text_shape', __( 'Enter a text value.', 'logical-forms' ) );
	}

	/**
	 * Preserve zero as a valid nonempty string.
	 *
	 * @param mixed $value Canonical string.
	 *
	 * @return bool Whether the answer is empty.
	 */
	public function is_empty( $value ): bool {
		return '' === $value;
	}

	/**
	 * Render a native input without depending on the admin UI.
	 *
	 * @param array $field      Prepared field instance.
	 * @param mixed $value      Bounded display value.
	 * @param array $attributes Core attributes.
	 * @param array $context    Rendering surface.
	 *
	 * @return string Escaped input markup.
	 */
	public function render_input( array $field, $value, array $attributes, array $context = [] ): string {
		$attributes['type']        = $this->input_type();
		$attributes['value']       = is_string( $value ) ? $value : '';
		$attributes['placeholder'] = $field['settings']['placeholder'] ?? '';
		return '<input' . $this->attributes( $attributes ) . '>';
	}

	/**
	 * Select the native HTML type for the shared renderer.
	 *
	 * @return string Input type.
	 */
	protected function input_type(): string {
		return 'text';
	}
}
