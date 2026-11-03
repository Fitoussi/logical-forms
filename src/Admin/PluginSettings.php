<?php
/**
 * Development demonstration: the host adapter lives outside Settings/.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Admin\Settings\UI\Controls;
use LogicalForms\Admin\Settings\Framework;
use LogicalForms\Admin\Builder\FieldDemo;
use LogicalForms\Admin\Builder\DragPrototype;
use LogicalForms\Admin\Builder\FormBuilder;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply product identity, navigation and demo callbacks without editing Framework.
 */
final class PluginSettings extends Framework {

	/**
	 * Demo-owned persistence.
	 *
	 * @var DemoStore
	 */
	private DemoStore $store;

	/**
	 * Optional development panel outside the shared Settings folder.
	 *
	 * @var FieldDemo|null
	 */
	private ?FieldDemo $field_demo;

	/**
	 * Browser-only drag experiment outside the shared Settings module.
	 *
	 * @var DragPrototype|null
	 */
	private ?DragPrototype $drag_prototype;

	/**
	 * Real saved-form listing and creation.
	 *
	 * @var FormsScreen|null
	 */
	private ?FormsScreen $forms_screen;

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
	 * @param DemoStore                               $store      Isolated demo storage.
	 * @param FieldDemo|null                          $field_demo Optional field development panel.
	 * @param DragPrototype|null                      $drag_prototype Optional movement experiment.
	 * @param FormsScreen|null                        $forms_screen Saved-form listing.
	 * @param FormBuilder|null                        $form_builder Working saved-form editor.
	 * @param \LogicalForms\Admin\Entries\Screen|null $entries_screen Entries administration.
	 */
	public function __construct( DemoStore $store, ?FieldDemo $field_demo = null, ?DragPrototype $drag_prototype = null, ?FormsScreen $forms_screen = null, ?FormBuilder $form_builder = null, ?\LogicalForms\Admin\Entries\Screen $entries_screen = null ) {
		$this->store          = $store;
		$this->field_demo     = $field_demo;
		$this->drag_prototype = $drag_prototype;
		$this->forms_screen   = $forms_screen;
		$this->form_builder   = $form_builder;
		$this->entries_screen = $entries_screen;
	}

	/**
	 * Define product settings and the separate development callback map.
	 *
	 * @return array Settings configuration.
	 */
	protected function configuration(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Read-only route flags compared with a fixed string, never rendered; saved-form editors keep their own header.
		$compact_forms = ! isset( $_GET['form_id'] ) && 'settings' !== ( $_GET['view'] ?? '' );
		$message_tabs  = [];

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
			'default_page'    => 'overview',
			'show_navigation' => false,
			'menu'            => [
				'title'  => LFORMS_PLUGIN_NAME,
				'parent' => null,
				'icon'   => 'dashicons-feedback',
			],
			'assets'          => $this->assets(),
			'strings'         => $this->strings(),
			'pages'           => [
				'forms'         => [
					'compact_header' => $compact_forms,
					'title'          => __( 'Forms', 'logical-forms' ),
					'menu_title'     => __( 'Forms', 'logical-forms' ),
					'header_actions' => [
						$this,
						'forms_heading_actions',
					],
					'load'           => [
						$this,
						'load_forms',
					],
					'render'         => [
						$this,
						'render_forms',
					],
				],
				'entries'       => [
					'menu_title' => __( 'Entries', 'logical-forms' ),
					'title'      => __( 'Entries', 'logical-forms' ),
					'width'      => 'wide',
					'load'       => [
						$this,
						'load_entries',
					],
					'render'     => [
						$this,
						'render_entries',
					],
				],
				'settings'      => [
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
				'tools'         => [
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
				'overview'      => [
					'title'       => __( 'Overview', 'logical-forms' ),
					'menu_title'  => __( 'Overview', 'logical-forms' ),
					'description' => __( 'A working preview of the shared Oddly Logical settings interface.', 'logical-forms' ),
					'render'      => [
						$this,
						'render_overview',
					],
				],
				'settings-demo' => [
					'title'       => __( 'Settings demo', 'logical-forms' ),
					'menu_title'  => __( 'Settings demo', 'logical-forms' ),
					'description' => __( 'These are development examples. Saved values do not configure forms or send email.', 'logical-forms' ),
					'default_tab' => 'general',
					'tabs'        => [
						'general'  => $this->form( __( 'General', 'logical-forms' ), 'render_general' ),
						'emails'   => [
							'title'         => __( 'Emails', 'logical-forms' ),
							'default_child' => 'sender',
							'children'      => [
								'sender'        => array_merge(
									$this->form( __( 'Sender', 'logical-forms' ), 'render_sender' ),
									[ 'after_render' => [ $this,  'render_preview' ] ]
								),
								'notifications' => $this->form( __( 'Notifications', 'logical-forms' ), 'render_notifications' ),
							],
						],
						'controls' => $this->form( __( 'Controls', 'logical-forms' ), 'render_controls' ),
					],
				],
				'isolation'     => [
					'title'       => __( 'Isolation demo', 'logical-forms' ),
					'menu_title'  => __( 'Isolation demo', 'logical-forms' ),
					'description' => __( 'Two independently prefixed panels share this page. Their selections and unsaved indicators work separately.', 'logical-forms' ),
					'width'       => 'wide',
					'load'        => [
						$this,
						'load_isolation',
					],
					'render'      => [
						$this,
						'render_isolation',
					],
				],
				'drag'          => [
					'title'       => __( 'Drag prototype', 'logical-forms' ),
					'menu_title'  => __( 'Drag prototype', 'logical-forms' ),
					'description' => __( 'Try adding fields and arranging rows before the full builder.', 'logical-forms' ),
					'width'       => 'wide',
					'load'        => [
						$this,
						'load_drag',
					],
					'render'      => [
						$this,
						'render_drag',
					],
				],
				'fields'        => [
					'title'       => __( 'Field API preview', 'logical-forms' ),
					'menu_title'  => __( 'Field API preview', 'logical-forms' ),
					'description' => __( 'Configure and test individual field instances. The full form builder is a later step.', 'logical-forms' ),
					'load'        => [
						$this,
						'load_fields',
					],
					'render'      => [
						$this,
						'render_fields',
					],
				],
			],
		];
	}

	/**
	 * Add the product-owned Forms action beside the shared page heading.
	 *
	 * @param array $view Prepared screen data.
	 *
	 * @return void
	 */
	public function forms_heading_actions( array $view ): void {
		if ( ! isset( $view['data']['form'] ) ) {
			echo '<a class="button button-primary lforms-button" href="' . esc_url(
				FormsScreen::list_url(
					[
						'lf_new' => '1',
					]
				)
			) . '">' . esc_html__( '+ Add New', 'logical-forms' ) . '</a>';
		}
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
	 * Enqueue the movement experiment without reading or saving any form.
	 *
	 * @param array $route Registered shell route.
	 *
	 * @return array|\WP_Error Empty view or unavailable prototype.
	 */
	public function load_drag( array $route ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared loader contract.
		return $this->drag_prototype ? $this->drag_prototype->load() : new \WP_Error( 'logical_forms_drag_unavailable', __( 'The drag prototype is unavailable.', 'logical-forms' ) );
	}

	/**
	 * Render the browser-only development canvas.
	 *
	 * @param array $view Shared shell view.
	 *
	 * @return void
	 */
	public function render_drag( array $view ): void {

		if ( $this->drag_prototype ) {
			$this->drag_prototype->render( $view );
		}
	}

	/**
	 * Delegate development commands without using the settings save lifecycle.
	 *
	 * @param array $route Registered route.
	 *
	 * @return array|\WP_Error Prepared field view.
	 */
	public function load_fields( array $route ) {
		return $this->field_demo ? $this->field_demo->load( $route ) : new \WP_Error( 'logical_forms_demo_unavailable', __( 'The field development panel is unavailable.', 'logical-forms' ) );
	}

	/**
	 * Supply scoped presentation helpers to the builder-owned adapter.
	 *
	 * @param array $view Shared shell view.
	 *
	 * @return void
	 */
	public function render_fields( array $view ): void {
		if ( $this->field_demo ) {
			$this->field_demo->render( $view, $this->ui() );
		}
	}

	/**
	 * Return one common editable tab definition.
	 *
	 * @param string $title    Translated title.
	 * @param string $renderer Public render method.
	 *
	 * @return array Tab definition.
	 */
	private function form( string $title, string $renderer ): array {
		return [
			'title'  => $title,
			'load'   => [
				$this,
				'load_settings',
			],
			'render' => [
				$this,
				$renderer,
			],
			'save'   => [
				$this,
				'save_settings',
			],
		];
	}

	/**
	 * Supply trusted build locations to every demo instance.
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
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Read-only fixed route comparison for product versus demo labels.
		$product = 'logical-forms-settings' === ( $_GET['page'] ?? '' );
		return [
			'save'          => $product ? __( 'Save settings', 'logical-forms' ) : __( 'Save demo values', 'logical-forms' ),
			'saved'         => $product ? __( 'Settings saved.', 'logical-forms' ) : __( 'Demo values saved.', 'logical-forms' ),
			'unsaved'       => __( 'Unsaved changes', 'logical-forms' ),
			'invalid_nonce' => __( 'Your settings session expired. Reload the page before trying again.', 'logical-forms' ),
			'failed'        => $product ? __( 'Settings could not be saved. Your changes are still shown below.', 'logical-forms' ) : __( 'Demo values could not be saved. Your changes are still shown below.', 'logical-forms' ),
			'unavailable'   => $product ? __( 'These settings are unavailable.', 'logical-forms' ) : __( 'This demo view is unavailable.', 'logical-forms' ),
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
	 * Derive a known demo group from the already registered route.
	 *
	 * @param array $route Prepared route.
	 *
	 * @return string Demo group identity.
	 */
	private function group( array $route ): string {
		return implode( '_', $route['tabs'] );
	}

	/**
	 * Load a group and handle the explicitly separate, nonce-protected preview.
	 *
	 * @param array $route Registered route.
	 *
	 * @return array|\WP_Error Prepared values, digest and optional preview feedback.
	 */
	public function load_settings( array $route ) {
		$view        = $this->store->load( $this->group( $route ) );
		$sender_path = [
			'emails',
			'sender',
		];

		if (
			! is_wp_error( $view )
			&& $sender_path === $route['tabs']
			&& 'POST' === ( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) )
			&& isset( $_POST['lforms_demo_preview'] )
		) {
			$nonce                   = isset( $_POST['lforms_preview_nonce'] ) && is_string( $_POST['lforms_preview_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['lforms_preview_nonce'] ) ) : '';
			$view['data']['preview'] = current_user_can( 'manage_options' ) && wp_verify_nonce( $nonce, 'lforms_demo_preview' )
				? __( 'Preview action completed. This demonstration sends no email and does not save the settings form.', 'logical-forms' )
				: __( 'The preview request could not be verified.', 'logical-forms' );
		}

		return $view;
	}

	/**
	 * Delegate the verified command to the demo's authoritative saving service.
	 *
	 * @param array $input   Untrusted values.
	 * @param array $context Registered route and posted version.
	 *
	 * @return true|\WP_Error Save result.
	 */
	public function save_settings( array $input, array $context ) {
		return $this->store->save( $this->group( $context ), $input, $context['version'] );
	}

	/**
	 * Introduce the review scope with the shared panels and theme.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_overview( array $view ): void {
		$ui = $this->ui();
		$ui->grid_start();
		$ui->panel_start(
			[
				'title' => __( 'One shared settings folder', 'logical-forms' ),
			]
		);
		echo '<p>' . esc_html__( 'The header, navigation, panels, controls, colors and interactions come from the isolated Settings folder.', 'logical-forms' ) . '</p>';
		echo '<p>' . esc_html__( 'The plugin adapter supplies the pages, callbacks and example values.', 'logical-forms' ) . '</p>';
		$url = $this->url( 'settings-demo' );
		echo '<p><a class="button lforms-button" href="' . esc_url( $url ) . '">' . esc_html__( 'Open settings demo', 'logical-forms' ) . '</a></p>';
		$ui->panel_end();
		$ui->panel_start(
			[
				'title' => __( 'What to try', 'logical-forms' ),
			]
		);
		echo '<ul><li>' . esc_html__( 'Change values, save and revisit a tab.', 'logical-forms' ) . '</li><li>' . esc_html__( 'Try an invalid email or an older open form.', 'logical-forms' ) . '</li><li>' . esc_html__( 'Explore Emails → Sender and Notifications.', 'logical-forms' ) . '</li><li>' . esc_html__( 'Compare the two independent panels on Isolation demo.', 'logical-forms' ) . '</li></ul>';
		$ui->panel_end();
		$ui->grid_end();
	}

	/**
	 * Render a known native input through the common control API.
	 *
	 * @param Controls $ui    Scoped controls.
	 * @param array    $view  Values and errors.
	 * @param string   $key   Field key.
	 * @param string   $label Translated label.
	 * @param string   $type  Native input type.
	 * @param array    $attrs Optional native attributes.
	 *
	 * @return void
	 */
	private function input( Controls $ui, array $view, string $key, string $label, string $type = 'text', array $attrs = [] ): void {
		$ui->input(
			[
				'id'         => $ui->id( $key ),
				'name'       => 'settings[' . $key . ']',
				'label'      => $label,
				'type'       => $type,
				'value'      => $view['values'][ $key ] ?? '',
				'error'      => $view['errors'][ $key ] ?? '',
				'attributes' => $attrs,
			]
		);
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
		echo '<section class="lforms-plugin-settings" aria-label="' . esc_attr__( 'Messages', 'logical-forms' ) . '">';
		echo '<h2 class="screen-reader-text">' . esc_html( $title ) . '</h2>';
		echo '<p>' . esc_html__( 'Set validation messages for every form on this site. Leave blank to use the translated default. A field’s custom message takes priority.', 'logical-forms' ) . '</p>';

		foreach ( \LogicalForms\Messages::group_fields( $view['route']['tabs'][1] ) as $key => $field ) {
			if ( $group !== $field['group'] ) {
				$group = $field['group'];

				if ( $group !== $title ) {
					echo '<h3>' . esc_html( $group ) . '</h3>';
				}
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

		echo '</section>';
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
		echo '<section class="lforms-plugin-settings" aria-label="' . esc_attr__( 'Captcha', 'logical-forms' ) . '">';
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
		echo '<section class="lforms-plugin-settings" aria-label="' . esc_attr__( 'Email', 'logical-forms' ) . '">';
		EmailDelivery::render( $view['data'], $this->ui() );
		echo '</section>';
	}

	/**
	 * Render ordinary fields and a checkbox in equal-height panels.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_general( array $view ): void {
		$ui = $this->ui();
		$ui->grid_start();
		$ui->panel_start(
			[
				'title' => __( 'Example contact', 'logical-forms' ),
			]
		);
		$this->input(
			$ui,
			$view,
			'name',
			__( 'Name', 'logical-forms' ),
			'text',
			[
				'required' => true,
			]
		);
		$this->input(
			$ui,
			$view,
			'contact_email',
			__( 'Contact email', 'logical-forms' ),
			'email',
			[
				'required' => true,
			]
		);
		$this->input( $ui, $view, 'website', __( 'Website', 'logical-forms' ), 'url' );
		$ui->panel_end();
		$ui->panel_start(
			[
				'title' => __( 'Example preferences', 'logical-forms' ),
			]
		);
		$ui->select(
			[
				'id'      => $ui->id( 'priority' ),
				'name'    => 'settings[priority]',
				'label'   => __( 'Priority', 'logical-forms' ),
				'value'   => $view['values']['priority'] ?? '',
				'options' => [
					'standard' => __( 'Standard', 'logical-forms' ),
					'priority' => __( 'Priority', 'logical-forms' ),
				],
				'error'   => $view['errors']['priority'] ?? '',
			]
		);
		$ui->checkbox(
			[
				'id'          => $ui->id( 'enabled' ),
				'name'        => 'settings[enabled]',
				'label'       => __( 'Enable this example preference', 'logical-forms' ),
				'checked'     => true === ( $view['values']['enabled'] ?? false ),
				'description' => __( 'This value is stored for the demo only.', 'logical-forms' ),
				'error'       => $view['errors']['enabled'] ?? '',
			]
		);
		$ui->panel_end();
		$ui->grid_end();
	}

	/**
	 * Render the child tab's example sender inputs.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_sender( array $view ): void {
		$ui = $this->ui();
		$ui->grid_start();
		$ui->panel_start(
			[
				'title' => __( 'Example sender', 'logical-forms' ),
			]
		);
		$this->input(
			$ui,
			$view,
			'sender_name',
			__( 'Sender name', 'logical-forms' ),
			'text',
			[
				'required' => true,
			]
		);
		$this->input(
			$ui,
			$view,
			'sender_email',
			__( 'Sender email', 'logical-forms' ),
			'email',
			[
				'required' => true,
			]
		);
		$ui->panel_end();
		$ui->panel_start(
			[
				'title' => __( 'Independent actions', 'logical-forms' ),
			]
		);
		echo '<p>' . esc_html__( 'The preview action below has its own form. It does not submit or save these sender values.', 'logical-forms' ) . '</p>';
		echo '<p>' . esc_html__( 'Save or discard any changes before running the preview action.', 'logical-forms' ) . '</p>';
		$ui->panel_end();
		$ui->grid_end();
	}

	/**
	 * Keep the separate action outside the Framework's automatic form.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_preview( array $view ): void {
		$ui = $this->ui();
		$ui->panel_start(
			[
				'title' => __( 'Preview action', 'logical-forms' ),
				'width' => 'full',
			]
		);

		if ( isset( $view['data']['preview'] ) ) {
			$ui->notice( $view['data']['preview'] );
		}

		echo '<form method="post" action="' . esc_url(
			$this->url(
				'settings',
				[
					'emails',
					'sender',
				]
			)
		) . '">';
		wp_nonce_field( 'lforms_demo_preview', 'lforms_preview_nonce' );
		echo '<button class="button lforms-button" type="submit" name="lforms_demo_preview" value="1" data-settings-disable-when-dirty>' . esc_html__( 'Run preview action', 'logical-forms' ) . '</button></form>';
		$ui->panel_end();
	}

	/**
	 * Render a boolean and multiline message without sending notifications.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_notifications( array $view ): void {
		$ui = $this->ui();
		$ui->grid_start();
		$ui->panel_start(
			[
				'title' => __( 'Example notification', 'logical-forms' ),
				'width' => 'full',
			]
		);
		$ui->checkbox(
			[
				'id'          => $ui->id( 'enabled' ),
				'name'        => 'settings[enabled]',
				'label'       => __( 'Enable this demo notification value', 'logical-forms' ),
				'checked'     => true === ( $view['values']['enabled'] ?? false ),
				'description' => __( 'No emails are sent by this demonstration.', 'logical-forms' ),
				'error'       => $view['errors']['enabled'] ?? '',
			]
		);
		$this->input(
			$ui,
			$view,
			'subject',
			__( 'Subject', 'logical-forms' ),
			'text',
			[
				'required' => true,
			]
		);
		$ui->textarea(
			[
				'id'         => $ui->id( 'message' ),
				'name'       => 'settings[message]',
				'label'      => __( 'Message', 'logical-forms' ),
				'value'      => $view['values']['message'] ?? '',
				'attributes' => [
					'rows'     => 5,
					'required' => true,
				],
				'error'      => $view['errors']['message'] ?? '',
			]
		);
		$ui->panel_end();
		$ui->grid_end();
	}

	/**
	 * Supply labels for the optgroup/select demonstration.
	 *
	 * @return array Native grouped choices.
	 */
	private function categories(): array {
		return [
			__( 'Project work', 'logical-forms' ) => [
				'design'      => __( 'Design', 'logical-forms' ),
				'development' => __( 'Development', 'logical-forms' ),
			],
			__( 'Operations', 'logical-forms' )   => [
				'support'  => __( 'Support', 'logical-forms' ),
				'content'  => __( 'Content', 'logical-forms' ),
				'research' => __( 'Research', 'logical-forms' ),
			],
		];
	}

	/**
	 * Render the optional searchable native multiselect.
	 *
	 * @param Controls $ui    Current controls.
	 * @param array    $view  View values/errors.
	 * @param string   $name  Native name, independent of this UI's prefix.
	 *
	 * @return void
	 */
	private function category_control( Controls $ui, array $view, string $name = 'settings[categories][]' ): void {
		$ui->select(
			[
				'id'          => $ui->id( 'categories' ),
				'name'        => $name,
				'label'       => __( 'Categories', 'logical-forms' ),
				'value'       => $view['values']['categories'] ?? [],
				'options'     => $this->categories(),
				'searchable'  => true,
				'attributes'  => [
					'multiple'                       => true,
					'size'                           => 5,
					'data-settings-ui-enhanced-help' => __( 'Search categories and use × to remove a selected item.', 'logical-forms' ),
				],
				'description' => __( 'Hold Ctrl or Command to select multiple native options.', 'logical-forms' ),
				'error'       => $view['errors']['categories'] ?? '',
			]
		);
	}

	/**
	 * Exercise number/date/password/readonly and multiple-value shapes.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_controls( array $view ): void {
		$ui = $this->ui();
		$ui->grid_start();
		$ui->panel_start(
			[
				'title' => __( 'Native inputs', 'logical-forms' ),
			]
		);
		$this->input(
			$ui,
			$view,
			'amount',
			__( 'Example amount', 'logical-forms' ),
			'number',
			[
				'min'      => 0,
				'max'      => 500,
				'step'     => '0.25',
				'required' => true,
			]
		);
		$this->input( $ui, $view, 'date', __( 'Example date', 'logical-forms' ), 'date' );
		$ui->input(
			[
				'id'          => $ui->id( 'password' ),
				'name'        => 'demo_password',
				'label'       => __( 'Password display example', 'logical-forms' ),
				'type'        => 'password',
				'value'       => 'must-never-render',
				'description' => __( 'This field is always blank and is not saved.', 'logical-forms' ),
				'attributes'  => [
					'autocomplete' => 'new-password',
				],
			]
		);
		$ui->panel_end();
		$ui->panel_start(
			[
				'title' => __( 'Choices and states', 'logical-forms' ),
			]
		);
		echo '<input type="hidden" name="settings[categories]" value="">';
		$this->category_control( $ui, $view );
		$ui->input(
			[
				'id'         => $ui->id( 'readonly' ),
				'name'       => 'demo_readonly',
				'label'      => __( 'Read-only example', 'logical-forms' ),
				'value'      => __( 'Fixed example value', 'logical-forms' ),
				'attributes' => [
					'readonly' => true,
				],
			]
		);
		$ui->input(
			[
				'id'         => $ui->id( 'disabled' ),
				'name'       => 'demo_disabled',
				'label'      => __( 'Disabled example', 'logical-forms' ),
				'value'      => __( 'Unavailable example', 'logical-forms' ),
				'attributes' => [
					'disabled' => true,
				],
			]
		);
		$ui->panel_end();
		$ui->panel_start(
			[
				'title' => __( 'Multiline text', 'logical-forms' ),
				'width' => 'full',
			]
		);
		$ui->textarea(
			[
				'id'         => $ui->id( 'notes' ),
				'name'       => 'settings[notes]',
				'label'      => __( 'Notes', 'logical-forms' ),
				'value'      => $view['values']['notes'] ?? '',
				'error'      => $view['errors']['notes'] ?? '',
				'attributes' => [
					'rows' => 4,
				],
			]
		);
		$ui->panel_end();
		$ui->grid_end();
	}

	/**
	 * Enqueue standalone owners before the admin head.
	 *
	 * @param array $route Registered route.
	 *
	 * @return array Empty data, with no settings reads or writes.
	 */
	public function load_isolation( array $route ): array {
		$prefixes = [
			'alpha',
			'beta',
		];

		foreach ( $prefixes as $prefix ) {
			$ui = new Controls(
				[
					'prefix'   => $prefix,
					'instance' => 'demo',
					'strings'  => $this->strings(),
				]
			);
			$ui->enqueue( $this->assets() );
		}

		return [];
	}

	/**
	 * Render independent ownership roots inside one page.
	 *
	 * @param array $view Prepared view.
	 *
	 * @return void
	 */
	public function render_isolation( array $view ): void {
		$main = $this->ui();
		$main->grid_start();

		$prefix_labels = [
			'alpha' => 'A',
			'beta'  => 'B',
		];

		foreach ( $prefix_labels as $prefix => $label ) {
			$main->panel_start(
				[
					'title' => sprintf( /* translators: %s: Demo instance letter. */ __( 'Instance %s', 'logical-forms' ), $label ),
				]
			);
			$ui = new Controls(
				[
					'prefix'   => $prefix,
					'instance' => 'demo',
					'strings'  => $this->strings(),
				]
			);
			$ui->scope_start( true );
			echo '<form method="post" data-settings-form>';
			$ui->input(
				[
					'id'    => $ui->id( 'email' ),
					'name'  => 'example[email]',
					'label' => __( 'Example email', 'logical-forms' ),
					'value' => strtolower( $label ) . '@example.test',
					'type'  => 'email',
				]
			);
			$this->category_control(
				$ui,
				[
					'values' => [
						'categories' => [
							'design',
						],
					],
				],
				'example[categories][]'
			);
			echo '<p><span data-settings-dirty role="status" hidden>' . esc_html__( 'Unsaved changes', 'logical-forms' ) . '</span></p>';
			echo '<button type="reset" class="button ' . esc_attr( $prefix . '-button' ) . '">' . esc_html__( 'Reset this panel', 'logical-forms' ) . '</button></form>';
			$ui->scope_end();
			$main->panel_end();
		}

		$main->grid_end();
		echo '<p class="lforms-introduction">' . esc_html__( 'These two panels keep their values only in this page. They have no save command or option store.', 'logical-forms' ) . '</p>';
	}
}
