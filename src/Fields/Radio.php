<?php
/**
 * Accessible native radio-button group.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep one field identity while naming and labeling individual radio controls.
 */
class Radio extends Choice {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'radio';

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-radio';

	/**
	 * Return the translated type title, not a configured field label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Radio buttons', 'logical-forms' );
	}

	/**
	 * Let the form owner explicitly offer clearing an optional radio selection.
	 *
	 * @return array Native settings with an opt-in clear control.
	 */
	public function get_settings_fields(): array {
		$settings                         = parent::get_settings_fields();
		$settings['show_clear_selection'] = $this->checkbox_setting(
			[
				'label'   => __( 'Show clear selection', 'logical-forms' ),
				'tooltip' => __( 'Offer a Clear selection button when this optional field has a selected choice. Required fields do not show it.', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Request the processor's fieldset/legend wrapper.
	 *
	 * @return bool Whether inputs share a group label.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Identify the shared provider control container.
	 *
	 * @return array Provider styling classes.
	 */
	public function control_classes(): array {
		return [ 'logical-forms-radio-options' ];
	}

	/**
	 * Render unique per-instance labels and an optional clear control.
	 *
	 * @param mixed $value Display value.
	 * @param array $attributes Core attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped controls within the caller-owned group.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$html = '';

		foreach ( $this->get_render_choices( $context ) as $index => $choice ) {
			$input            = $attributes;
			$input['id']     .= '-choice-' . $index;
			$input['type']    = 'radio';
			$input['value']   = $choice['value'];
			$input['checked'] = $value === $choice['value'];
			$input            = $this->choice_attributes( $input, $choice, $context );
			$html            .= '<label class="logical-forms-radio-choice" for="' . esc_attr( $input['id'] ) . '"><input' . $this->attributes( $input ) . '><span>' . esc_html( $choice['label'] ) . '</span></label>';
		}

		if ( $this->get_setting( 'show_clear_selection', false ) && ! $this->get_setting( 'required' ) ) {
			$html .= '<button type="button" class="logical-forms-clear-choice" data-clear-choice' . ( ! empty( $attributes['disabled'] ) ? ' disabled' : ' hidden' ) . '>' . esc_html__( 'Clear selection', 'logical-forms' ) . '</button>';
		}

		return $html . $this->render_choices_summary( $context );
	}
}
