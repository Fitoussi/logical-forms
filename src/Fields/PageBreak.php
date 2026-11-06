<?php
/**
 * A page boundary between independently configured form fields.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Configure the following page and preceding Next button without owning values.
 */
class PageBreak extends Field {

	/**
	 * Registered type.
	 *
	 * @var string
	 */
	protected string $type = 'page_break';

	/**
	 * Boundaries have no entry value.
	 *
	 * @var bool
	 */
	protected bool $display_only = true;

	/**
	 * Boundaries cannot share or resize a row.
	 *
	 * @var bool
	 */
	protected bool $full_row = true;

	/**
	 * Layout palette category.
	 *
	 * @var string
	 */
	protected string $category = 'layout';

	/**
	 * Shared page artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-file';

	/**
	 * Return the palette title.
	 *
	 * @return string Translated title.
	 */
	public function get_title(): string {
		return __( 'Page Break', 'logical-forms' );
	}

	/**
	 * Declare following-page settings and the Next button at this boundary.
	 *
	 * @return array Shared Settings UI declarations.
	 */
	public function get_settings_fields(): array {
		return [
			'label'             => $this->text_setting(
				[
					'label'   => __( 'Following page title', 'logical-forms' ),
					'default' => __( 'Page', 'logical-forms' ),
					'rules'   => [ 'required' => false ],
				]
			),
			'next_label'        => $this->text_setting(
				[
					'label'   => __( 'Next button text', 'logical-forms' ),
					'tooltip' => __( 'Text for the Next button before this Page Break. Leave blank to use the form default.', 'logical-forms' ),
				]
			),
			'previous_label'    => $this->text_setting(
				[
					'label'   => __( 'Previous button text', 'logical-forms' ),
					'tooltip' => __( 'Leave blank to use the form default.', 'logical-forms' ),
				]
			),
			'css_class'         => $this->text_setting(
				[
					'label' => __( 'Page CSS classes', 'logical-forms' ),
					'group' => 'appearance',
				]
			),
			'next_button_logic' => [
				'type'       => 'next_button_logic',
				'value_type' => 'object',
				'label'      => __( 'Next button conditional logic', 'logical-forms' ),
				'default'    => \LogicalForms\Conditions::defaults(),
			],
		];
	}

	/**
	 * Validate the navigation group independently of the page visibility rules.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Native group outcome.
	 */
	public function validate_settings( array $settings ) {
		$group = \LogicalForms\Conditions::prepare( $settings['next_button_logic'] );
		return is_wp_error( $group ) ? $group : true;
	}

	/**
	 * Keep the independent navigation trigger beside page logic, outside accordions.
	 *
	 * @return array Ordinary page settings.
	 */
	protected function get_builder_settings_fields(): array {
		$settings = parent::get_builder_settings_fields();
		unset( $settings['next_button_logic'] );
		return $settings;
	}

	/**
	 * Render the shared Next-button editor after the page-visibility trigger.
	 *
	 * @param \LogicalForms\Admin\Dashboard\UI\Controls $ui Builder controls.
	 *
	 * @return void
	 */
	public function render_next_button_settings( \LogicalForms\Admin\Dashboard\UI\Controls $ui ): void {
		$schema = $this->settings_fields ? $this->settings_fields : $this->get_settings_fields();
		$this->render_builder_setting( $ui, 'next_button_logic', $schema['next_button_logic'], $schema, [] );
	}

	/**
	 * Reject attempts to process a page marker as entry data.
	 *
	 * @param mixed $raw Unused value.
	 *
	 * @return \WP_Error Display-only failure.
	 */
	public function normalize_value( $raw ) {
		return new \WP_Error( 'logical_forms_display_only', __( 'Page Breaks do not store values.', 'logical-forms' ) );
	}

	/**
	 * Page boundaries have no value.
	 *
	 * @param mixed $value Unused value.
	 *
	 * @return bool Always empty.
	 */
	public function is_empty( $value ): bool {
		return true;
	}

	/**
	 * Render an inert marker; the Form renderer owns page wrappers/navigation.
	 *
	 * @param mixed $value Unused value.
	 * @param array $attributes Native attributes.
	 * @param array $context Render surface.
	 *
	 * @return string Boundary heading.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		return '<div class="logical-forms-page-break"><span>' . esc_html__( 'Page Break', 'logical-forms' ) . '</span><h3 data-preview-page-title>' . esc_html( $this->label ) . '</h3></div>';
	}
}
