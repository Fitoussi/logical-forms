<?php
/**
 * Product-owned site Settings page and its tab adapters.
 *
 * @package LogicalForms\Admin\Settings
 */

namespace LogicalForms\Admin\Settings;

use LogicalForms\Admin\Dashboard\Page as DashboardPage;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Messages;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Compose core and extension Settings tabs inside the dashboard shell.
 */
final class Page extends DashboardPage {

	/**
	 * Controls scoped to the registered dashboard.
	 *
	 * @var Controls
	 */
	private Controls $controls;

	/**
	 * Own the General tab and its SDK adapter for this dashboard request.
	 *
	 * @var GeneralTab
	 */
	private GeneralTab $general;

	/**
	 * Prepare the tab before navigation definitions are resolved.
	 */
	public function __construct() {
		$this->general = new GeneralTab();
	}

	/**
	 * Attach the native SDK handlers after runtime election and before admin_init.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->general->register();
	}

	/**
	 * Attach the dashboard's controls after registration.
	 *
	 * @param Controls $controls Scoped control renderer.
	 * @return void
	 */
	public function set_controls( Controls $controls ): void {
		$this->controls = $controls;
	}

	/**
	 * Supply the site Settings title.
	 *
	 * @return string Page title.
	 */
	public function title(): string {
		return __( 'Settings', 'logical-forms' );
	}

	/**
	 * Preserve the Settings menu entry and its default tab.
	 *
	 * @return array Dashboard page options.
	 */
	protected function options(): array {
		return [
			'menu_title'  => $this->title(),
			'default_tab' => 'general',
			'navigation'  => [
				'sections' => 'sidebar',
				'children' => 'horizontal',
			],
		];
	}

	/**
	 * Build the ordered site Settings navigation.
	 *
	 * @return array Ordered dashboard tab definitions.
	 */
	public function tabs(): array {
		$message_tabs = [];

		foreach ( Messages::groups() as $id => $title ) {
			$message_tabs[ $id ] = [
				'title'  => $title,
				'load'   => [ MessagesTab::class, 'load' ],
				'render' => function ( array $view ): void {
					MessagesTab::render( $view, $this->controls );
				},
				'save'   => [ MessagesTab::class, 'save' ],
			];
		}

		$email_tab = new EmailTab();
		$tabs      = [
			'general'  => [
				'title'  => __( 'General', 'logical-forms' ),
				'icon'   => 'logical-forms-icon-settings',
				'load'   => [ $this->general, 'load' ],
				'render' => [ $this->general, 'render' ],
			],
			'captcha'  => [
				'title'  => __( 'Captcha', 'logical-forms' ),
				'icon'   => 'logical-forms-icon-check',
				'load'   => [ CaptchaTab::class, 'load' ],
				'render' => function ( array $view ): void {
					CaptchaTab::render( $view, $this->controls );
				},
			],
			'email'    => [
				'title'  => __( 'Email', 'logical-forms' ),
				'icon'   => 'logical-forms-icon-mail',
				'load'   => [ $email_tab, 'load' ],
				'render' => function ( array $view ): void {
					EmailTab::render( $view, $this->controls );
				},
			],
			'messages' => [
				'title'         => __( 'Messages', 'logical-forms' ),
				'icon'          => 'logical-forms-icon-paragraph',
				'default_child' => 'general',
				'children'      => $message_tabs,
			],
		];
		$positions = [
			'general'  => 0,
			'captcha'  => 10,
			'email'    => 20,
			'messages' => 30,
		];

		foreach ( SiteTabs::all() as $slug => $tab ) {
			$positions[ $slug ] = $tab['position'];
			$tabs[ $slug ]      = [
				'title'      => $tab['title'],
				'icon'       => $tab['icon'],
				'capability' => $tab['capability'],
				'load'       => [ $this, 'load_site_settings' ],
				'render'     => [ $this, 'render_site_settings' ],
				'save'       => [ $this, 'save_site_settings' ],
			];

			if ( isset( $tab['after_render'] ) ) {
				$tabs[ $slug ]['after_render'] = $tab['after_render'];
			}
		}

		asort( $positions, SORT_NUMERIC );
		return array_replace( $positions, $tabs );
	}

	/**
	 * Load an authorized extension tab for the native dashboard form.
	 *
	 * @param array $route Resolved dashboard route.
	 * @return array|\WP_Error Safe view values, credential status and held version, or a read error.
	 */
	public function load_site_settings( array $route ) {
		self::enqueue();
		$slug = $route['tabs'][0];

		if ( ! SiteTabs::can_manage( $slug ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot manage these extension settings.', 'logical-forms' ) );
		}

		$state = SiteTabs::state( $slug );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$fields            = SiteTabs::all()[ $slug ]['fields'];
		$saved_credentials = [];

		foreach ( $fields as $key => $field ) {
			if ( 'password' === $field['type'] ) {
				$saved_credentials[ $key ] = '' !== $state['values'][ $key ];
				unset( $state['values'][ $key ] );
			}
		}

		return [
			'values'  => $state['values'],
			'version' => $state['version'],
			'data'    => [ 'saved_credentials' => $saved_credentials ],
		];
	}

	/**
	 * Apply a native Settings POST after the dashboard checks its route nonce.
	 *
	 * @param array $input   Unslashed request settings.
	 * @param array $context Trusted route and held version.
	 * @return true|\WP_Error Save outcome.
	 */
	public function save_site_settings( array $input, array $context ) {
		return SiteTabs::submit( $context['tabs'][0], $input, $context['version'] );
	}

	/**
	 * Render the registered controls within the dashboard-owned form.
	 *
	 * @param array $view Prepared dashboard view.
	 * @return void
	 */
	public function render_site_settings( array $view ): void {
		$slug = $view['route']['tabs'][0];
		$tab  = SiteTabs::all()[ $slug ];
		$ui   = $this->controls;
		require LFORMS_PATH . 'templates/admin/site-settings-tab.php';
	}

	/**
	 * Enqueue presentation only for the real plugin settings surface.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/css/plugin-settings.min.css';
		wp_enqueue_style( 'logical-forms-plugin-settings', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
		add_filter( 'admin_body_class', [ self::class, 'body_class' ] );
	}

	/**
	 * Scope the lighter global settings canvas to this screen.
	 *
	 * @param string $classes Existing administration classes.
	 *
	 * @return string Administration classes.
	 */
	public static function body_class( string $classes ): string {
		return $classes . ' logical-forms-plugin-settings-screen';
	}
}
