<?php
/**
 * Native browser-hidden string field with ordinary entry value semantics.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep hidden inputs distinct from private Internal values and CSS visibility.
 */
class Hidden extends Text {

	/**
	 * Hidden values have no visitor-facing text limit controls.
	 *
	 * @var bool
	 */
	protected bool $character_limits = false;

	/**
	 * Stable registered type.
	 *
	 * @var string
	 */
	protected string $type = 'hidden';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 120;

	/**
	 * Shared hidden-field icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-hidden';

	/**
	 * Return the translated palette name.
	 *
	 * @return string Field title.
	 */
	public function get_title(): string {
		return __( 'Hidden', 'logical-forms' );
	}

	/**
	 * Declare the builder/entry identifier and static initial value.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		return $this->prefill_settings() + $this->unique_settings() + [
			'label'   => $this->label_setting( $this->get_title() ),
			'default' => $this->text_setting( [ 'label' => __( 'Default value', 'logical-forms' ) ] ),
		];
	}

	/**
	 * Native hidden controls never occupy public layout space.
	 *
	 * @return string Fixed hidden visibility.
	 */
	public function get_visibility(): string {
		return 'hidden';
	}

	/**
	 * Omit visible input presentation on the public form.
	 *
	 * @return bool Always false.
	 */
	protected function has_input_label(): bool {
		return false;
	}

	/**
	 * Render a text control in Edit entry and a hidden input on the public form.
	 *
	 * @param mixed $value Bounded display string.
	 * @param array $attributes Owned input attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Escaped input HTML.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['type']  = 'entry_edit' === ( $context['surface'] ?? '' ) ? 'text' : 'hidden';
		$attributes['value'] = $value;
		return '<input' . $this->attributes( $attributes ) . '>';
	}

	/**
	 * Keep the configured hidden value visible and selectable in the builder.
	 *
	 * @param mixed $value Bounded display string.
	 * @param array $attributes Owned input attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Disabled text preview.
	 */
	public function render_builder_input( $value, array $attributes, array $context = [] ): string {
		$attributes['type']  = 'text';
		$attributes['value'] = $value;
		return '<input' . $this->attributes( $attributes ) . '>';
	}
}
