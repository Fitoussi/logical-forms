<?php
/**
 * Accessible multiple-selection checkbox group.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep selections under one field identity with native list field values.
 */
class Checkboxes extends Choice {

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'checkboxes';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 60;

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-checkboxes';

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
		return __( 'Checkboxes', 'logical-forms' );
	}

	/**
	 * Allow any number of configured defaults and submitted selections.
	 *
	 * @return bool Whether multiple selection is supported.
	 */
	public function allows_multiple(): bool {
		return true;
	}

	/**
	 * Request the shared fieldset and legend wrapper.
	 *
	 * @return bool Whether controls share a group label.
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
		return [ 'logical-forms-checkbox-options' ];
	}

	/**
	 * Render individual labels without requiring every checkbox to be checked.
	 *
	 * @param mixed $value Bounded display selections.
	 * @param array $attributes Core attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped controls within the shared group.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$html = '';

		foreach ( $this->get_render_choices( $context ) as $index => $choice ) {
			$input            = $attributes;
			$input['id']     .= '-choice-' . $index;
			$input['name']   .= '[]';
			$input['type']    = 'checkbox';
			$input['value']   = $choice['value'];
			$input['checked'] = in_array( $choice['value'], $value, true );
			unset( $input['required'] );
			$input = $this->choice_attributes( $input, $choice, $context );
			$html .= '<label class="logical-forms-checkbox-choice" for="' . esc_attr( $input['id'] ) . '"><input' . $this->attributes( $input ) . '><span>' . esc_html( $choice['label'] ) . '</span></label>';
		}

		return $html . $this->render_choices_summary( $context );
	}
}
