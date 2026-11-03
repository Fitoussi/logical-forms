<?php
/**
 * Native single-selection dropdown.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render explicit values with a separate unselected placeholder.
 */
class Select extends Choice {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'select';

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-select';

	/**
	 * Return the translated type title, not a configured field label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Dropdown', 'logical-forms' );
	}

	/**
	 * Declare the available settings using inherited helpers.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                         = parent::get_settings_fields();
		$settings['placeholder']          = $this->text_setting(
			[
				'group'   => 'appearance',
				'label'   => __( 'Placeholder', 'logical-forms' ),
				'default' => __( 'Select an option', 'logical-forms' ),
			]
		);
		$settings['enhanced']             = $this->enhanced_option( false );
		$settings['show_clear_selection'] = $this->checkbox_setting(
			[
				'label'   => __( 'Show clear selection', 'logical-forms' ),
				'tooltip' => __( 'Offer a Clear selection button when this optional field has a selected choice. Required fields do not show it.', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Identify the shared provider control container.
	 *
	 * @return array Provider styling classes.
	 */
	public function control_classes(): array {
		return [ 'logical-forms-choice-select' ];
	}

	/**
	 * Render safely with exact selected-value comparisons.
	 *
	 * @param mixed $value Display value.
	 * @param array $attributes Core attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped native select.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['multiple'] = false;
		$attributes             = $this->enhanced_attributes( $attributes );
		$html                   = '<select' . $this->attributes( $attributes ) . '><option value=""' . ( '' === $value || null === Choices::label( $value, $this->get_setting( 'choices' ) ) ? ' selected' : '' ) . '>' . esc_html( $this->get_setting( 'placeholder' ) ) . '</option>';

		foreach ( $this->get_setting( 'choices' ) as $choice ) {
			$option = $this->choice_attributes(
				[
					'value'    => $choice['value'],
					'selected' => $value === $choice['value'],
				],
				$choice,
				$context
			);
			$html  .= '<option' . $this->attributes( $option ) . '>' . esc_html( $choice['label'] ) . '</option>';
		}

		$html .= '</select>';

		if ( $this->get_setting( 'show_clear_selection', false ) && ! $this->get_setting( 'required' ) ) {
			$html .= '<button type="button" class="logical-forms-clear-choice" data-clear-choice' . ( ! empty( $attributes['disabled'] ) ? ' disabled' : ' hidden' ) . '>' . esc_html__( 'Clear selection', 'logical-forms' ) . '</button>';
		}

		return $html;
	}
}
