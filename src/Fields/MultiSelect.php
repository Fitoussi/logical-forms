<?php
/**
 * Native multiple-selection list using the shared choice field value contract.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render one labeled native select while retaining several saved selections.
 */
class MultiSelect extends Choice {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'multiselect';

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-multiselect';

	/**
	 * Native multiple-selection value contract.
	 *
	 * @var string
	 */
	protected string $value_type = 'string_list';

	/**
	 * Return the translated type title, not a configured field label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Multi-select', 'logical-forms' );
	}

	/**
	 * Declare the available settings using inherited helpers.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                         = parent::get_settings_fields();
		$settings['enhanced']             = $this->enhanced_option( true );
		$settings['show_clear_selection'] = $this->checkbox_setting(
			[
				'label'   => __( 'Show clear selection', 'logical-forms' ),
				'tooltip' => __( 'Offer a Clear selection button when this optional field has selected choices. Required fields do not show it.', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Allow several configured defaults and submitted selections.
	 *
	 * @return bool Whether multiple selection is supported.
	 */
	public function allows_multiple(): bool {
		return true;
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
	 * Render exact selected values without an artificial empty choice.
	 *
	 * @param mixed $value Bounded display selections.
	 * @param array $attributes Core attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped native select and optional progressive clear action.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['name']    .= '[]';
		$attributes['multiple'] = true;
		$attributes['size']     = 4;
		$attributes             = $this->enhanced_attributes( $attributes );
		$html                   = '<select' . $this->attributes( $attributes ) . '>';

		foreach ( $this->get_setting( 'choices' ) as $choice ) {
			$option = $this->choice_attributes(
				[
					'value'    => $choice['value'],
					'selected' => in_array( $choice['value'], $value, true ),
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
