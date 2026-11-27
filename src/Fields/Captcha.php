<?php
/**
 * Display-only CAPTCHA challenge with no entry value.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Captcha\Settings;
use LogicalForms\Admin\Dashboard\UI\Controls as UI;
use LogicalForms\Admin\HelpLinks;
use LogicalForms\Forms\Layout;
use LogicalForms\Forms\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep verification separate from ordinary submitted field values.
 */
class Captcha extends Field {

	/**
	 * Registered identity.
	 *
	 * @var string
	 */
	protected string $type = 'captcha';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 130;

	/**
	 * One verification challenge per form.
	 *
	 * @var int
	 */
	protected int $max_instances = 1;

	/**
	 * Challenges never become entry values.
	 *
	 * @var bool
	 */
	protected bool $display_only = true;

	/**
	 * Always reserve a complete row for the provider widget.
	 *
	 * @var bool
	 */
	protected bool $full_row = true;

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-check';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Field title.
	 */
	public function get_title(): string {
		return __( 'CAPTCHA', 'logical-forms' );
	}

	/**
	 * Declare presentation only; credentials belong to plugin settings.
	 *
	 * @return array Builder controls.
	 */
	public function get_settings_fields(): array {
		return [
			'label' => $this->label_setting( __( 'Verification', 'logical-forms' ) ),
			'help'  => $this->help_setting(),
			'theme' => $this->select_setting(
				[
					'label'   => __( 'Theme', 'logical-forms' ),
					'default' => 'inherit',
					'group'   => 'appearance',
					'options' => [
						'inherit' => __( 'Use plugin setting', 'logical-forms' ),
						'auto'    => __( 'Automatic', 'logical-forms' ),
						'light'   => __( 'Light', 'logical-forms' ),
						'dark'    => __( 'Dark', 'logical-forms' ),
					],
				]
			),
			'size'  => $this->select_setting(
				[
					'label'   => __( 'Size', 'logical-forms' ),
					'default' => 'flexible',
					'group'   => 'appearance',
					'options' => [
						'flexible' => __( 'Flexible', 'logical-forms' ),
						'normal'   => __( 'Normal', 'logical-forms' ),
						'compact'  => __( 'Compact', 'logical-forms' ),
					],
				]
			),
		];
	}

	/**
	 * Link setup help only from the administrator's field settings.
	 *
	 * @param UI $ui Existing builder controls.
	 *
	 * @return void
	 */
	public function render_builder_settings_footer( UI $ui ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared field footer signature.
		HelpLinks::render(
			[
				[
					'label' => __( 'Configure CAPTCHA protection', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/captcha-settings/#add-to-form',
				],
			]
		);
	}

	/**
	 * Reject conditional challenges even through direct field API calls.
	 *
	 * @param array $definition Registered type definition.
	 *
	 * @return true|\WP_Error Prepared state or failure.
	 */
	public function prepare( array $definition ) {
		$result = parent::prepare( $definition );

		if ( ! is_wp_error( $result ) && $this->get_conditional_logic()['enabled'] ) {
			return self::placement_error();
		}

		return $result;
	}

	/**
	 * Validate aggregate constraints wherever a complete form is saved.
	 *
	 * @param array $fields Configured field objects.
	 * @param array $layout Prepared layout.
	 * @param array $pagination Pagination settings.
	 *
	 * @return true|\WP_Error Placement outcome.
	 */
	public static function validate_form( array $fields, array $layout, array $pagination = [] ) {
		$id = null;

		foreach ( $fields as $key => $field ) {
			if ( $field instanceof self ) {
				$id = $key;
				break;
			}
		}

		if ( null === $id ) {
			return true;
		}

		$pages  = Pages::derive( $fields, $layout, $pagination );
		$last   = end( $pages );
		$parent = Layout::parent( $layout, (int) $id );

		if (
			! in_array( $id, $last['field_ids'], true )
			|| $fields[ $id ]->get_conditional_logic()['enabled']
			|| ( $last['id'] && $fields[ $last['id'] ]->get_conditional_logic()['enabled'] )
			|| ( null !== $parent && $fields[ $parent ]->get_conditional_logic()['enabled'] )
		) {
			return self::placement_error();
		}

		return true;
	}

	/**
	 * Explain constraints without silently weakening spam protection.
	 *
	 * @return \WP_Error Safe placement error.
	 */
	private static function placement_error(): \WP_Error {
		return new \WP_Error( 'logical_forms_captcha_placement', __( 'Use one CAPTCHA on the final page. Its field, page and Section must be unconditional.', 'logical-forms' ), [ 'status' => 400 ] );
	}

	/**
	 * Never normalize a visitor challenge into an entry value.
	 *
	 * @param mixed $raw Unused candidate.
	 *
	 * @return \WP_Error Display-only error.
	 */
	public function normalize_value( $raw ) {
		return new \WP_Error( 'logical_forms_display_only', __( 'CAPTCHA does not store an entry value.', 'logical-forms' ) );
	}

	/**
	 * Report the absence of a saved value.
	 *
	 * @param mixed $value Unused candidate.
	 *
	 * @return bool Always true.
	 */
	public function is_empty( $value ): bool {
		return true;
	}

	/**
	 * Enqueue the lifecycle script only on protected surfaces.
	 *
	 * @param bool $admin Whether this is the configuration test.
	 *
	 * @return void
	 */
	public static function enqueue( bool $admin = false ): void {
		$file         = 'build/js/captcha.min.js';
		$dependencies = $admin ? [ 'jquery' ] : [ 'logical-forms-frontend' ];
		wp_enqueue_script( 'logical-forms-captcha', LFORMS_URL . $file, $dependencies, LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		wp_localize_script(
			'logical-forms-captcha',
			'logicalFormsCaptcha',
			[
				'loading' => __( 'Loading verification…', 'logical-forms' ),
				'ready'   => __( 'Verification complete.', 'logical-forms' ),
				'error'   => __( 'Verification could not be completed. Please try again.', 'logical-forms' ),
				'expired' => __( 'Verification expired. Please complete it again.', 'logical-forms' ),
			]
		);
	}

	/**
	 * Render a public mount point, leaving the token outside entry inputs.
	 *
	 * @param mixed $value Unused value.
	 * @param array $attributes Field-owned attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Challenge or inert private preview.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$html  = '<div class="logical-forms-label" data-preview-label><span data-preview-label-text>' . esc_html( $this->label ) . '</span></div>';
		$html .= '<div class="logical-forms-field-description" data-preview-description>' . esc_html( $this->get_setting( 'help' ) ) . '</div>';

		if ( 'builder_preview' === ( $context['surface'] ?? '' ) || ! empty( $context['read_only'] ) ) {
			return $html . '<div class="logical-forms-captcha-preview">' . esc_html__( 'Cloudflare Turnstile · verification runs on the public form', 'logical-forms' ) . '</div>';
		}

		$provider = Settings::provider();

		if ( is_wp_error( $provider ) ) {
			return $html . '<div role="alert">' . esc_html( $provider->get_error_message() ) . '</div>';
		}

		self::enqueue();
		$options = $provider->public_options( $this->get_settings() + [ 'action' => 'logical_forms_' . $context['form']['id'] ] );
		$html   .= '<div data-captcha data-captcha-options="' . esc_attr( wp_json_encode( $options ) ) . '"><div data-captcha-widget tabindex="-1" role="group" aria-label="' . esc_attr( '' !== $this->label ? $this->label : $this->get_title() ) . '"></div>';
		$html   .= '<input type="hidden" data-captcha-token name="logical_forms[verification][' . esc_attr( (string) $this->get_id() ) . ']" value="">';
		$html   .= '<div data-captcha-status role="status" aria-live="polite"></div><noscript>' . esc_html__( 'JavaScript is required to complete verification and submit this form.', 'logical-forms' ) . '</noscript></div>';
		return $html;
	}
}
