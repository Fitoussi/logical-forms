<?php
/**
 * Logical Forms dashboard registration and screen callbacks.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\Workspace;
use LogicalForms\Admin\Settings\Page as SettingsPage;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply product identity, navigation and production screen callbacks.
 */
final class Dashboard extends Framework {

	/**
	 * Forms list, builder and per-form settings.
	 *
	 * @var Workspace
	 */
	private Workspace $forms_workspace;

	/**
	 * Explicit blank or starter form creation.
	 *
	 * @var NewForm|null
	 */
	private ?NewForm $new_form;

	/**
	 * Entries administration screen.
	 *
	 * @var Entries\Screen|null
	 */
	private ?Entries\Screen $entries_screen;

	/**
	 * Product site Settings page.
	 *
	 * @var SettingsPage
	 */
	private SettingsPage $site_settings;

	/**
	 * Local add-on catalog and native activation page.
	 *
	 * @var AddOnsPage
	 */
	private AddOnsPage $addons_page;

	/**
	 * Permanent getting-started and help resources.
	 *
	 * @var HelpPage
	 */
	private HelpPage $help_page;

	/**
	 * Receive the host service before Framework reads configuration.
	 *
	 * @param FormsScreen|null    $forms_screen Saved-form listing.
	 * @param FormBuilder|null    $form_builder Working saved-form editor.
	 * @param Entries\Screen|null $entries_screen Entries administration.
	 * @param NewForm|null        $new_form New-form chooser.
	 */
	public function __construct( ?FormsScreen $forms_screen = null, ?FormBuilder $form_builder = null, ?Entries\Screen $entries_screen = null, ?NewForm $new_form = null ) {
		$this->forms_workspace = new Workspace( $forms_screen, $form_builder );
		$this->new_form        = $new_form;
		$this->entries_screen  = $entries_screen;
		$this->site_settings   = new SettingsPage();
		$this->addons_page     = new AddOnsPage();
		$this->help_page       = new HelpPage();
		$this->addons_page->register();
		PreviewActivation::register();
	}

	/**
	 * Share the registered dashboard controls with the site Settings page.
	 *
	 * @return void
	 */
	protected function after_register(): void {
		$this->site_settings->set_controls( $this->ui() );
	}

	/**
	 * Expose the resolved Logical Forms admin screen after its assets are queued.
	 *
	 * @param array $route Resolved dashboard route.
	 * @param array $data Data returned by the page loader.
	 *
	 * @return void
	 */
	protected function enqueue_page_assets( array $route, array $data ): void {
		$brand   = 'build/css/dashboard-brand.min.css';
		$screen  = $route['page'];
		$form_id = $data['form']['id'] ?? 0;
		$section = $data['section'] ?? '';

		wp_enqueue_style( 'logical-forms-dashboard-brand', LFORMS_URL . $brand, [], (string) filemtime( LFORMS_PATH . $brand ) );
		Icons::enqueue();

		if ( 'forms' === $screen && $form_id ) {
			$screen = '' === $section ? 'builder' : 'form_settings';
		}

		$preview_screens = [
			'builder',
			'form_settings',
		];

		if ( in_array( $screen, $preview_screens, true ) || ( 'entries' === $screen && 'detail' === ( $data['context']['surface'] ?? '' ) ) ) {
			ProPreview::enqueue();
		}

		/**
		 * Enqueue add-on assets for the current Logical Forms admin screen.
		 *
		 * @param array $context Screen, form ID, settings section, action editor, entry surface and dashboard tabs.
		 */
		do_action(
			'logical_forms_admin_enqueue_assets',
			[
				'screen'        => $screen,
				'form_id'       => $form_id,
				'section'       => $section,
				'action_editor' => 'form_settings' === $screen && ! empty( $data['item'] ),
				'entry_surface' => 'entries' === $screen ? ( $data['context']['surface'] ?? '' ) : '',
				'tabs'          => $route['tabs'],
			]
		);
	}

	/**
	 * Define the dashboard and screen callback map.
	 *
	 * @return array Dashboard configuration.
	 */
	protected function configuration(): array {
		$assets = $this->assets();

		return [
			'prefix'            => LFORMS_PREFIX,
			'ui_prefix'         => LFORMS_SLUG,
			'instance'          => 'main',
			'slug'              => LFORMS_SLUG,
			'title'             => LFORMS_PLUGIN_NAME,
			'description'       => __( 'Forms and plugin settings', 'logical-forms' ),
			'capability'        => 'manage_options',
			'default_page'      => 'forms',
			'show_navigation'   => false,
			'header_navigation' => [ 'forms', 'settings', 'addons' ],
			'show_heading'      => false,
			'show_footer'       => true,
			'header_style'      => 'compact',
			'navigation'        => [
				'sections' => 'header',
				'children' => 'sidebar',
			],
			'branding'          => [ 'logo_url' => LFORMS_URL . 'assets/images/logical-forms-full-charcoal.png' ],
			'footer'            => [
				'version' => LFORMS_VERSION,
				'new_tab' => true,
				'credit'  => [
					'label'    => __( 'By Oddly Logical', 'logical-forms' ),
					'url'      => 'https://oddlylogical.com/',
					'logo_url' => LFORMS_URL . 'assets/images/oddly-logical-symbol-charcoal.png',
				],
				'links'   => [
					[
						'label'      => __( 'Docs', 'logical-forms' ),
						'url'        => 'https://logicalforms.io/docs/',
						'icon_class' => 'logical-forms-icon ' . Icons::EXTERNAL_LINK,
						'aria_label' => __( 'Docs (opens in a new tab)', 'logical-forms' ),
					],
					[
						'label'      => __( 'Support', 'logical-forms' ),
						'url'        => 'https://logicalforms.io/support/',
						'icon_class' => 'logical-forms-icon ' . Icons::EXTERNAL_LINK,
						'aria_label' => __( 'Support (opens in a new tab)', 'logical-forms' ),
					],
				],
			],
			'menu'              => [
				'title'  => LFORMS_PLUGIN_NAME,
				'parent' => null,
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Native menu SVG support encodes trusted local artwork.
				'icon'   => 'data:image/svg+xml;base64,' . base64_encode( file_get_contents( LFORMS_PATH . 'assets/images/logical-forms-menu.svg' ) ),
			],
			'assets'            => $assets,
			'strings'           => $this->strings(),
			'pages'             => [
				'forms'    => [
					'slug'       => LFORMS_SLUG . '-forms',
					'title'      => __( 'Forms', 'logical-forms' ),
					'menu_title' => __( 'Forms', 'logical-forms' ),
					'load'       => [ $this->forms_workspace, 'load' ],
					'render'     => [
						$this,
						'render_forms',
					],
				],
				'new'      => [
					'slug'       => LFORMS_SLUG . '-new',
					'title'      => __( 'New form', 'logical-forms' ),
					'menu_title' => __( 'New form', 'logical-forms' ),
					'load'       => [ $this, 'load_new_form' ],
					'render'     => [ $this, 'render_new_form' ],
				],
				'entries'  => [
					'menu_title' => __( 'Entries', 'logical-forms' ),
					'title'      => __( 'Entries', 'logical-forms' ),
					'load'       => [
						$this,
						'load_entries',
					],
					'render'     => [
						$this,
						'render_entries',
					],
				],
				'settings' => $this->site_settings,
				'addons'   => [
					'title'      => __( 'Add-ons', 'logical-forms' ),
					'menu_title' => __( 'Add-ons', 'logical-forms' ),
					'load'       => [ $this->addons_page, 'load' ],
					'render'     => [ $this->addons_page, 'render' ],
				],
				'tools'    => [
					'title'       => __( 'Tools', 'logical-forms' ),
					'menu_title'  => __( 'Tools', 'logical-forms' ),
					'default_tab' => 'import',
					'navigation'  => [
						'sections' => 'sidebar',
						'children' => 'horizontal',
					],
					'tabs'        => [
						'import'      => [
							'title'  => __( 'Import', 'logical-forms' ),
							'icon'   => 'logical-forms-icon-upload',
							'load'   => [ $this, 'load_tools' ],
							'render' => [ $this, 'render_tools' ],
						],
						'export'      => [
							'title'         => __( 'Export', 'logical-forms' ),
							'icon'          => 'logical-forms-icon-arrow-down',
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
						'maintenance' => [
							'title'  => __( 'Maintenance', 'logical-forms' ),
							'icon'   => 'logical-forms-icon-sliders',
							'load'   => [ $this, 'load_tools' ],
							'render' => [ $this, 'render_tools' ],
						],
					],
				],
				'help'     => [
					'title'      => __( 'Help', 'logical-forms' ),
					'menu_title' => __( 'Help', 'logical-forms' ),
					'load'       => [ $this->help_page, 'load' ],
					'render'     => [ $this->help_page, 'render' ],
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
		$loaded = $this->entries_screen ? $this->entries_screen->load() : new \WP_Error( 'logical_forms_unavailable', __( 'Entries are unavailable.', 'logical-forms' ) );

		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}

		$is_detail              = null !== $loaded['data']['entry'];
		$loaded['presentation'] = [
			'header_style'   => $loaded['data']['form'] ? 'none' : 'compact',
			'render_heading' => false,
			'navigation'     => [ 'children' => $is_detail ? 'horizontal' : 'sidebar' ],
			'width'          => $is_detail ? 'wide' : 'standard',
		];

		return $loaded;
	}

	/**
	 * Render Entries through its own administration classes.
	 *
	 * @param array $view Shared shell data.
	 *
	 * @return void
	 */
	public function render_entries( array $view ): void {
		if ( null !== $this->entries_screen ) {
			$this->entries_screen->render( $view );
		}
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
		if ( null !== $this->new_form ) {
			$this->new_form->render( $view );
		}
	}

	/**
	 * Render the Forms workspace using the dashboard controls.
	 *
	 * @param array $view Loaded shell view.
	 *
	 * @return void
	 */
	public function render_forms( array $view ): void {
		$this->forms_workspace->render( $view, $this->ui() );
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
			/* translators: %s: Label of the selected item. */
			'remove_item'   => __( 'Remove %s', 'logical-forms' ),
			'maker_label'   => __( 'A product by', 'logical-forms' ),
			/* translators: %s: Setting label. */
			'help_for'      => __( 'Help for %s', 'logical-forms' ),
			'required'      => __( '(required)', 'logical-forms' ),
		];
	}

	/**
	 * Prepare native configuration transfer commands before rendering headers.
	 *
	 * @return array Transfer feedback and optional form review.
	 */
	public function load_tools(): array {
		SettingsPage::enqueue();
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
		return $classes . ' logical-forms-tools-screen';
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
}
