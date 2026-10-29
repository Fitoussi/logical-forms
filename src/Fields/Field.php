<?php
/**
 * Public field behavior independent of builder UI and persistence.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Base extension methods declare context for subclasses.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Return values explicitly; keep field instances in caller-owned arrays.
 */
abstract class Field {

	/**
	 * Declare identity, value contracts and setting metadata.
	 *
	 * @return array JSON-safe declaration.
	 */
	abstract public function definition(): array;

	/**
	 * Extend the standard settings schema checks.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Configuration outcome.
	 */
	public function validate_settings( array $settings ) {
		return true;
	}

	/**
	 * Normalize an unslashed answer without performing writes.
	 *
	 * @param mixed $raw   Candidate answer.
	 * @param array $field Prepared field instance.
	 *
	 * @return mixed Canonical value or WP_Error.
	 */
	abstract public function normalize_value( $raw, array $field );

	/**
	 * Decide empty-value semantics for canonical values.
	 *
	 * @param mixed $value Canonical answer.
	 *
	 * @return bool Whether the value is empty.
	 */
	abstract public function is_empty( $value ): bool;

	/**
	 * Validate a normalized answer after core required checks.
	 *
	 * @param mixed $value Canonical answer.
	 * @param array $field Prepared field instance.
	 * @param array $form  Form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $field, array $form ) {
		return true;
	}

	/**
	 * Render escaped input markup within a caller-owned wrapper.
	 *
	 * @param array $field      Prepared field instance.
	 * @param mixed $value      Bounded display value.
	 * @param array $attributes Core identity/accessibility attributes.
	 * @param array $context    Rendering surface.
	 *
	 * @return string Input markup.
	 */
	abstract public function render_input( array $field, $value, array $attributes, array $context = [] ): string;

	/**
	 * Format saved values using the caller-supplied current field configuration.
	 *
	 * @param mixed  $value   Saved answer.
	 * @param array  $field   Current field details.
	 * @param string $context Text, email, csv or html.
	 *
	 * @return string Destination-ready string; CSV transport owns cell safety.
	 */
	public function format_value( $value, array $field, string $context = 'text' ): string {
		$text = is_string( $value ) ? $value : '';
		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Describe query values without database columns or SQL.
	 *
	 * @param mixed $value Canonical answer.
	 * @param array $field Prepared field instance.
	 *
	 * @return array|\WP_Error Pure text descriptors for this first value contract.
	 */
	public function get_query_values( $value, array $field ) {
		if ( ! is_string( $value ) ) {
			return new \WP_Error( 'logical_forms_query_shape', __( 'A text query value must be a string.', 'logical-forms' ) );
		}

		return [
			[
				'component' => '',
				'ordinal'   => 0,
				'kind'      => 'text',
				'value'     => $value,
			],
		];
	}

	/**
	 * Escape bounded native input attributes.
	 *
	 * @param array $attributes Caller-owned native/data/ARIA attributes.
	 *
	 * @return string Attribute markup including leading spaces.
	 */
	protected function attributes( array $attributes ): string {
		$html         = '';
		$allowed_keys = [
			'id',
			'name',
			'type',
			'value',
			'placeholder',
			'required',
			'disabled',
			'readonly',
			'class',
			'autocomplete',
			'inputmode',
			'maxlength',
		];

		foreach ( $attributes as $key => $value ) {
			if (
				! is_string( $key )
				|| ( ! in_array( $key, $allowed_keys, true ) && ! preg_match( '/^(aria|data)-[a-z0-9_-]+$/D', $key ) )
				|| false === $value
				|| null === $value
				|| ! is_scalar( $value )
			) {
				continue;
			}

			$html .= ' ' . esc_attr( $key ) . '="' . esc_attr( true === $value ? $key : (string) $value ) . '"';
		}

		return $html;
	}
}
