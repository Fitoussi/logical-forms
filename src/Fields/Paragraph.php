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
class Paragraph extends Text {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'paragraph';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 20;

	/**
	 * Preserve multiline text when comparing a live value.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'textarea';

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-paragraph';

	/**
	 * Return the translated type title, not a configured field label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Paragraph', 'logical-forms' );
	}

	/**
	 * Add native textarea height without a competing grid-width setting.
	 *
	 * @return array Inherited settings with the row count.
	 */
	public function get_settings_fields(): array {
		$settings                    = parent::get_settings_fields();
		$settings['default']['type'] = 'textarea';
		$settings['rows']            = $this->text_setting(
			[
				'label'      => __( 'Rows', 'logical-forms' ),
				'value_type' => 'integer',
				'default'    => 5,
				'group'      => 'appearance',
				'attributes' => [
					'type' => 'number',
					'min'  => 1,
					'step' => 1,
				],
			]
		);
		return $settings;
	}

	/**
	 * Check textarea configuration without altering visitor-value validation.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration outcome.
	 */
	public function validate_settings( array $settings ) {
		if ( $settings['rows'] < 1 ) {
			return new \WP_Error( 'logical_forms_settings_invalid', __( 'Enter a positive row count.', 'logical-forms' ), [ 'fields' => [ 'rows' => __( 'Enter a positive row count.', 'logical-forms' ) ] ] );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Normalize plain text while preserving internal line breaks.
	 *
	 * @param mixed $raw   Unslashed field value.
	 *
	 * @return string|\WP_Error Multiline text or incompatible-value error.
	 */
	public function normalize_value( $raw ) {
		return is_string( $raw ) ? sanitize_textarea_field( $raw ) : new \WP_Error( 'logical_forms_paragraph_shape', __( 'Enter a text value.', 'logical-forms' ) );
	}

	/**
	 * Render native multiline input with the same protected identity attributes.
	 *
	 * @param mixed $value      Bounded display value.
	 * @param array $attributes Core identity/accessibility attributes.
	 * @param array $context    Rendering context.
	 *
	 * @return string Escaped textarea markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		unset( $attributes['type'], $attributes['value'] );
		$attributes['placeholder'] = $this->get_setting( 'placeholder' );
		$attributes['rows']        = $this->get_setting( 'rows', 5 );
		return '<textarea' . $this->attributes( $attributes ) . '>' . esc_textarea( is_string( $value ) ? $value : '' ) . '</textarea>';
	}
}
