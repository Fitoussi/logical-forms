<?php
/**
 * A full-row Section containing independent child fields.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Group the layout without changing child field identities or stored values.
 */
class Section extends Group {

	/**
	 * Stable registered type.
	 *
	 * @var string
	 */
	protected string $type = 'section';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 10;

	/**
	 * Sections never collect entry data.
	 *
	 * @var bool
	 */
	protected bool $display_only = true;

	/**
	 * Builder palette group.
	 *
	 * @var string
	 */
	protected string $category = 'layout';

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-section';

	/**
	 * Return the translated palette name.
	 *
	 * @return string Field title.
	 */
	public function get_title(): string {
		return __( 'Section', 'logical-forms' );
	}

	/**
	 * Keep heading, description and divider controls together.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = $this->common_settings( $this->get_title() );
		unset( $settings['required'], $settings['hide_label'], $settings['admin_label'], $settings['visibility'] );
		$settings['label']['label']             = __( 'Heading', 'logical-forms' );
		$settings['label']['rules']['required'] = false;
		$settings['divider']                    = $this->checkbox_setting(
			[
				'label'   => __( 'Show divider', 'logical-forms' ),
				'default' => true,
				'group'   => 'appearance',
			]
		);
		return $settings;
	}

	/**
	 * Reject direct value processing just like other presentation fields.
	 *
	 * @param mixed $raw Unused visitor candidate.
	 *
	 * @return \WP_Error Display-only failure.
	 */
	public function normalize_value( $raw ) {
		return new \WP_Error( 'logical_forms_display_only', __( 'This field does not store a value.', 'logical-forms' ) );
	}

	/**
	 * Report that the presentation has no entry value.
	 *
	 * @param mixed $value Unused candidate.
	 *
	 * @return bool Always empty as an entry value.
	 */
	public function is_empty( $value ): bool {
		return true;
	}

	/**
	 * Render escaped presentation without a named input or shortcode execution.
	 *
	 * @param mixed $value Unused candidate.
	 * @param array $attributes Unused control attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Section HTML within the form-owned grid span.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$heading_id = $attributes['id'] . '-heading';
		$heading    = '<h3 class="logical-forms-section-heading" id="' . esc_attr( $heading_id ) . '"' . ( '' === $this->label ? ' hidden' : '' ) . '>' . esc_html( $this->label ) . '</h3>';
		$children   = $context['children_html'] ?? '';
		return '<div class="logical-forms-section" data-section-preview><hr class="logical-forms-section-divider"' . ( $this->get_setting( 'divider' ) ? '' : ' hidden' ) . '>' . $heading . '<div class="logical-forms-section-description">' . esc_html( $this->get_setting( 'help' ) ) . '</div></div><div class="logical-forms-fields logical-forms-section-fields" data-group-fields' . ( '' === $this->label ? '' : ' role="group" aria-labelledby="' . esc_attr( $heading_id ) . '"' ) . '>' . $children . '</div>';
	}
}
