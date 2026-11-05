<?php
/**
 * Product settings and screen callbacks outside the reusable Settings framework.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Admin\Settings\Framework;
use LogicalForms\Admin\Builder\FormBuilder;
use LogicalForms\Admin\Forms\NewForm;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply product identity, navigation and production screen callbacks.
 */
final class PluginSettings extends Framework {

	/**
	 * Real saved-form listing and lifecycle commands.
	 *
	 * @var FormsScreen|null
	 */
	private ?FormsScreen $forms_screen;

	/**
	 * Explicit blank or starter form creation.
	 *
	 * @var NewForm|null
	 */
	private ?NewForm $new_form;

	/**
	 * Working editor for saved forms.
	 *
	 * @var FormBuilder|null
	 */
	private ?FormBuilder $form_builder;

	/**
	 * Entries outside the reusable Settings folder.
	 *
	 * @var \LogicalForms\Admin\Entries\Screen|null
	 */
	private ?\LogicalForms\Admin\Entries\Screen $entries_screen;

	/**
	 * Receive the host service before Framework reads configuration.
	 *
	 * @param FormsScreen|null                        $forms_screen Saved-form listing.
	 * @param FormBuilder|null                        $form_builder Working saved-form editor.
	 * @param \LogicalForms\Admin\Entries\Screen|null $entries_screen Entries administration.
	 * @param NewForm|null                            $new_form New-form chooser.
	 */
	public function __construct( ?FormsScreen $forms_screen = null, ?FormBuilder $form_builder = null, ?\LogicalForms\Admin\Entries\Screen $entries_screen = null, ?NewForm $new_form = null ) {
		$this->forms_screen   = $forms_screen;
		$this->new_form       = $new_form;
		$this->form_builder   = $form_builder;
		$this->entries_screen = $entries_screen;
	}

	/**
	 * Define the product settings and screen callback map.
	 *
	 * @return array Settings configuration.
	 */
	protected function configuration(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Read-only route flags compared with a fixed string, never rendered; saved-form editors keep their own header.
		$compact_forms = ! isset( $_GET['form_id'] ) && 'settings' !== ( $_GET['view'] ?? '' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag controls presentation; the Entries controller validates the route.
		$compact_entries = ! isset( $_GET['entry_id'] );
		$message_tabs    = [];

		foreach ( \LogicalForms\Messages::groups() as $id => $title ) {
			$message_tabs[ $id ] = [
				'title'  => $title,
				'load'   => [ $this, 'load_messages' ],
				'render' => [ $this, 'render_messages' ],
				'save'   => [ $this, 'save_messages' ],
			];
		}

		return [
			'prefix'          => LFORMS_PREFIX,
			'instance'        => 'main',
			'slug'            => LFORMS_SLUG,
			'title'           => LFORMS_PLUGIN_NAME,
			'description'     => __( 'Forms and plugin settings', 'logical-forms' ),
			'capability'      => 'manage_options',
			'default_page'    => 'forms',
			'show_navigation' => false,
			'menu'            => [
				'title'  => LFORMS_PLUGIN_NAME,
				'parent' => null,
				'icon'   => 'dashicons-feedback',
			],
			'assets'          => $this->assets(),
			'strings'         => $this->strings(),
			'pages'           => [
				'forms'    => [
					'slug'           => LFORMS_SLUG . '-forms',
					'compact_header' => $compact_forms,
					'title'          => __( 'Forms', 'logical-forms' ),
					'menu_title'     => __( 'Forms', 'logical-forms' ),
					'load'           => [
						$this,
						'load_forms',
					],
					'render'         => [
						$this,
						'render_forms',
					],
				],
				'new'      => [
					'slug'           => LFORMS_SLUG . '-new',
					'compact_header' => true,
					'title'          => __( 'New form', 'logical-forms' ),
					'menu_title'     => __( 'New form', 'logical-forms' ),
					'load'           => [ $this, 'load_new_form' ],
					'render'         => [ $this, 'render_new_form' ],
				],
				'entries'  => [
					'compact_header' => $compact_entries,
					'menu_title'     => __( 'Entries', 'logical-forms' ),
					'title'          => __( 'Entries', 'logical-forms' ),
					'width'          => $compact_entries ? 'standard' : 'wide',
					'load'           => [
						$this,
						'load_entries',
					],
					'render'         => [
						$this,
						'render_entries',
					],
				],
				'settings' => [
					'compact_header' => true,
					'title'          => __( 'Settings', 'logical-forms' ),
					'menu_title'     => __( 'Settings', 'logical-forms' ),
					'default_tab'    => 'captcha',
					'tabs'           => [
						'captcha'  => [
							'title'  => __( 'Captcha', 'logical-forms' ),
							'load'   => [ $this, 'load_plugin_settings' ],
							'render' => [ $this, 'render_captcha' ],
						],
						'email'    => [
							'title'  => __( 'Email', 'logical-forms' ),
							'load'   => [ $this, 'load_email_settings' ],
							'render' => [ $this, 'render_email_settings' ],
						],
						'messages' => [
							'title'         => __( 'Messages', 'logical-forms' ),
							'default_child' => 'general',
							'children'      => $message_tabs,
						],
					],
				],
				'tools'    => [
					'compact_header' => true,
					'title'          => __( 'Tools', 'logical-forms' ),
					'menu_title'     => __( 'Tools', 'logical-forms' ),
					'default_tab'    => 'import',
					'tabs'           => [
						'import' => [
							'title'  => __( 'Import', 'logical-forms' ),
							'load'   => [ $this, 'load_tools' ],
							'render' => [ $this, 'render_tools' ],
						],
						'export' => [
							'title'         => __( 'Export', 'logical-forms' ),
							'default_child' => 'forms',
							'children'      => [
								'forms'    => [
									'title'  => __( 'Forms', 'logical-forms' ),
									'load'   => [ $this, 'load_tools' ],
									'render' => [ $this, 'render_tools' ],
								],
								'entries'  => [
									'title'  => __( 'Entries', 'logical-forms' ),
									'load'   => [ $this, 'load_tools' ],
									'render' => [ $this, 'render_tools' ],
								],
								'settings' => [
									'title'  => __( 'Site settings', 'logical-forms' ),
									'load'   => [ $this, 'load_tools' ],
									'render' => [ $this, 'render_tools' ],
								],
							],
						],
					],
				],
			],
		];
	}


	/**
	 * Load authorized Entries data before output.
	 *
	 * @return array|\WP_Error Prepared screen.
	 */
	public function load_entries() {
		return $this->entries_screen ? $this->entries_screen->load() : new \WP_Error( 'logical_forms_unavailable', __( 'Entries are unavailable.', 'logical-forms' ) );
	}

	/**
	 * Render Entries through its own administration classes.
	 *
	 * @param array $view Shared shell data.
	 *
	 * @return void
	 */
	public function render_entries( array $view ): void {
		$this->entries_screen?->render( $view );
	}

	/**
	 * Prepare the chooser before the shared shell emits output.
	 *
	 * @return array|\WP_Error New-form controls or unavailable error.
	 */
	public function load_new_form() {
		return $this->new_form ? $this->new_form->load() : new \WP_Error( 'logical_forms_unavailable', __( 'Form creation is unavailable.', 'logical-forms' ) );
	}

	/**
	 * Render native starter cards inside the shared shell.
	 *
	 * @param array $view Prepared screen data.
	 *
	 * @return void
	 */
	public function render_new_form( array $view ): void {
		$this->new_form?->render( $view );
	}

	/**
	 * Load saved-form metadata through the shared service.
	 *
	 * @param array $route Shell route.
	 *
	 * @return array|\WP_Error Loaded listing or failure.
	 */
	public function load_forms( array $route ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared shell contract.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing; FormSettings verifies POST independently.
		if ( isset( $_GET['view'] ) && 'settings' === $_GET['view'] ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Raw section is only compared with fixed strings; each adapter verifies native POST.
			$section = $_GET['section'] ?? '';

			if ( 'confirmations' === $section ) {
				return ( new Confirmations() )->load();
			} elseif ( 'notifications' === $section ) {
				return ( new Notifications() )->load();
			} elseif ( 'appearance' === $section ) {
				return ( new FormSettings( 'appearance' ) )->load();
			} elseif ( is_string( $section ) && \LogicalForms\Forms\SettingsTabs::get( $section ) ) {
				return ( new FormSettings( $section ) )->load();
			} else {
				return ( new FormSettings() )->load();
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only editor subview; service checks capability.
		if ( isset( $_GET['form_id'] ) ) {
			return $this->load_builder( $route );
		}

		return $this->forms_screen ? $this->forms_screen->load() : new \WP_Error( 'logical_forms_unavailable', __( 'Forms are unavailable.', 'logical-forms' ) );
	}

	/**
	 * Render the native forms listing.
	 *
	 * @param array $view Loaded shell view.
	 *
	 * @return void
	 */
	public function render_forms( array $view ): void {
		if ( ! empty( $view['data']['notification_settings'] ) ) {
			( new Notifications() )->render( $view, $this->ui() );
			return;
		}

		if ( ! empty( $view['data']['confirmation_settings'] ) ) {
			( new Confirmations() )->render( $view, $this->ui() );
			return;
		}

		if ( ! empty( $view['data']['general_settings'] ) ) {
			( new FormSettings() )->render( $view, $this->ui() );
			return;
		}

		if ( isset( $view['data']['form'] ) ) {
			$this->render_builder( $view );
			return;
		}

		$this->forms_screen?->render( $view );
	}

	/**
	 * Load an authorized saved form for the editor.
	 *
	 * @param array $route Shell route.
	 *
	 * @return array|\WP_Error Saved record or failure.
	 */
	public function load_builder( array $route ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared shell contract.
		return $this->form_builder ? $this->form_builder->load() : new \WP_Error( 'logical_forms_unavailable', __( 'The form builder is unavailable.', 'logical-forms' ) );
	}

	/**
	 * Render the saved-form editor without changing shared Settings.
	 *
	 * @param array $view Loaded form record.
	 *
	 * @return void
	 */
	public function render_builder( array $view ): void {
		$this->form_builder?->render( $view );
	}

	/**
	 * Supply trusted build locations to the product settings shell.
	 *
	 * @return array Asset context.
	 */
	private function assets(): array {
		return [
			'path'    => LFORMS_PATH . 'build/',
			'url'     => LFORMS_URL . 'build/',
			'version' => LFORMS_VERSION,
		];
	}

	/**
	 * Keep translations in the host rather than hardcoding a product text domain.
	 *
	 * @return array Shared translated labels.
	 */
	private function strings(): array {
		return [
			'save'          => __( 'Save settings', 'logical-forms' ),
			'saved'         => __( 'Settings saved.', 'logical-forms' ),
			'unsaved'       => __( 'Unsaved changes', 'logical-forms' ),
			'invalid_nonce' => __( 'Your settings session expired. Reload the page before trying again.', 'logical-forms' ),
			'failed'        => __( 'Settings could not be saved. Your changes are still shown below.', 'logical-forms' ),
			'unavailable'   => __( 'These settings are unavailable.', 'logical-forms' ),
			'no_results'    => __( 'No matching options', 'logical-forms' ),
			'search'        => __( 'Search options', 'logical-forms' ),
			'remove'        => __( 'Remove item', 'logical-forms' ),
			/* translators: %s: Selected option label. */
			'remove_item'   => __( 'Remove %s', 'logical-forms' ),
			'maker_label'   => __( 'A product by', 'logical-forms' ),
			/* translators: %s: Setting label. */
			'help_for'      => __( 'Help for %s', 'logical-forms' ),
		];
	}

	/**
	 * Load the plugin-wide CAPTCHA surface and its existing credentials command.
	 *
	 * @return array|\WP_Error Page feedback.
	 */
	public function load_plugin_settings() {
		$this->prepare_plugin_settings();
		return CaptchaSettings::load();
	}

	/**
	 * Load the existing site-wide sending preference on its own tab.
	 *
	 * @return array Prepared email feedback.
	 */
	public function load_email_settings(): array {
		$this->prepare_plugin_settings();
		$file = 'build/js/email-delivery.min.js';
		wp_enqueue_script( 'logical-forms-email-delivery', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
		return [ 'data' => ( new EmailDelivery() )->load() ];
	}

	/**
	 * Load global message preferences through the existing native Settings flow.
	 *
	 * @param array $route Trusted registered sidebar route.
	 *
	 * @return array|\WP_Error Section messages and held version.
	 */
	public function load_messages( array $route ) {
		$this->prepare_plugin_settings();
		$settings = \LogicalForms\Messages::settings();

		if ( ! is_wp_error( $settings ) ) {
			$settings['values'] = array_intersect_key( $settings['values'], \LogicalForms\Messages::group_fields( $route['tabs'][1] ) );
		}

		return $settings;
	}

	/**
	 * Save authorized message edits; Framework verifies the route-bound nonce.
	 *
	 * @param array $input Unslashed message settings.
	 * @param array $context Trusted route and held version.
	 *
	 * @return true|\WP_Error Save outcome.
	 */
	public function save_messages( array $input, array $context ) {
		$fields = \LogicalForms\Messages::group_fields( $context['tabs'][1] );

		if ( ! $fields || array_diff_key( $input, $fields ) || array_diff_key( $fields, $input ) ) {
			return new \WP_Error( 'logical_forms_messages_settings', __( 'The message settings request was incomplete or contained another section. Nothing was saved.', 'logical-forms' ) );
		}

		$current = \LogicalForms\Messages::settings();

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		return \LogicalForms\Messages::save( array_replace( $current['values'], $input ), $context['version'] );
	}

	/**
	 * Render grouped plain-text messages without a new editor or nested form.
	 *
	 * @param array $view Shared Settings state.
	 *
	 * @return void
	 */
	public function render_messages( array $view ): void {
		$ui    = $this->ui();
		$group = '';
		$title = \LogicalForms\Messages::groups()[ $view['route']['tabs'][1] ];
		echo '<section class="lforms-plugin-settings lforms-messages-settings" aria-label="' . esc_attr__( 'Messages', 'logical-forms' ) . '">';
		echo '<h2 class="lforms-plugin-title">' . esc_html( $title ) . '</h2>';
		echo '<p>' . esc_html__( 'Set validation messages for every form on this site. Leave blank to use the translated default. A field’s custom message takes priority.', 'logical-forms' ) . '</p>';
		echo '<div class="lforms-plugin-sections">';

		foreach ( \LogicalForms\Messages::group_fields( $view['route']['tabs'][1] ) as $key => $field ) {
			if ( $group !== $field['group'] ) {
				if ( '' !== $group ) {
					echo '</div></section>';
				}

				$group         = $field['group'];
				$group_id      = $ui->id( 'message-group-' . $key );
				$heading_class = 'file-upload' === $field['section'] ? 'screen-reader-text' : '';
				echo '<section class="lforms-plugin-section" aria-labelledby="' . esc_attr( $group_id ) . '"><h3 class="' . esc_attr( $heading_class ) . '" id="' . esc_attr( $group_id ) . '">' . esc_html( $group ) . '</h3><div>';
			}

			$ui->input(
				[
					'id'          => $ui->id( 'message-' . $key ),
					'name'        => 'settings[' . $key . ']',
					'label'       => $field['label'],
					'value'       => $view['values'][ $key ] ?? '',
					'error'       => $view['errors'][ $key ] ?? '',
					'attributes'  => [ 'placeholder' => $field['example'] ],
					/* translators: %s: Supported literal placeholders, for example {min}. */
					'description' => $field['tokens'] ? sprintf( __( 'Available placeholders: %s', 'logical-forms' ), $field['tokens'] ) : '',
				]
			);
		}

		if ( '' !== $group ) {
			echo '</div></section>';
		}

		echo '</div></section>';
	}

	/**
	 * Prepare native configuration transfer commands before rendering headers.
	 *
	 * @return array Transfer feedback and optional form review.
	 */
	public function load_tools(): array {
		$this->prepare_plugin_settings();
		add_filter( 'admin_body_class', [ $this, 'tools_body_class' ] );
		return [ 'data' => Tools::load() ];
	}

	/**
	 * Limit the working-panel presentation to the real Tools screen.
	 *
	 * @param string $classes Existing administration classes.
	 *
	 * @return string Scoped administration classes.
	 */
	public function tools_body_class( string $classes ): string {
		return $classes . ' lforms-tools-screen';
	}

	/**
	 * Render product-owned Tools controls in the shared shell.
	 *
	 * @param array $view Prepared page state.
	 *
	 * @return void
	 */
	public function render_tools( array $view ): void {
		Tools::render( $view );
	}

	/**
	 * Enqueue presentation only for the real plugin settings surface.
	 *
	 * @return void
	 */
	private function prepare_plugin_settings(): void {
		$file = 'build/css/plugin-settings.min.css';
		wp_enqueue_style( 'logical-forms-plugin-settings', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
		add_filter( 'admin_body_class', [ $this, 'plugin_settings_body_class' ] );
	}

	/**
	 * Scope the lighter global settings canvas to this screen.
	 *
	 * @param string $classes Existing administration classes.
	 *
	 * @return string Administration classes.
	 */
	public function plugin_settings_body_class( string $classes ): string {
		return $classes . ' lforms-plugin-settings-screen';
	}

	/**
	 * Render product-owned CAPTCHA settings through shared controls.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_captcha( array $view ): void {
		echo '<section class="lforms-plugin-settings lforms-captcha-settings" aria-label="' . esc_attr__( 'Captcha', 'logical-forms' ) . '">';
		echo '<h2 class="lforms-plugin-title">' . esc_html__( 'Captcha', 'logical-forms' ) . '</h2>';
		CaptchaSettings::render( $this->ui(), $view );
		echo '</section>';
	}

	/**
	 * Render global email controls without a form-action editor or nested form.
	 *
	 * @param array $view Prepared state.
	 *
	 * @return void
	 */
	public function render_email_settings( array $view ): void {
		echo '<section class="lforms-plugin-settings lforms-email-settings" aria-label="' . esc_attr__( 'Email', 'logical-forms' ) . '">';
		echo '<h2 class="lforms-plugin-title">' . esc_html__( 'Email', 'logical-forms' ) . '</h2>';
		EmailDelivery::render( $view['data'], $this->ui() );
		echo '</section>';
	}
}
