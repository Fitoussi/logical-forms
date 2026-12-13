<?php
/**
 * Reusable page shell and callback lifecycle for a host-owned settings store.
 *
 * @package LogicalForms\Admin\Dashboard
 */

namespace LogicalForms\Admin\Dashboard;

use LogicalForms\Admin\Dashboard\UI\Assets;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend configuration and callbacks outside this replaceable folder.
 */
abstract class Framework {

	/**
	 * Validated page map.
	 *
	 * @var Navigation|null
	 */
	private $navigation;

	/**
	 * Scoped controls for this host instance.
	 *
	 * @var Controls|null
	 */
	private $controls;

	/**
	 * Failure during registration callbacks. A repeat call cannot safely rerun their side effects.
	 *
	 * @var \WP_Error|null
	 */
	private $registration_error;

	/**
	 * Current request's prepared view.
	 *
	 * @var array
	 */
	private $view = [];

	/**
	 * Successful command's redirect, handled only by the WordPress adapter.
	 *
	 * @var string
	 */
	private $redirect = '';

	/**
	 * Trusted page context selected by WordPress's registered screen hook.
	 *
	 * @var array
	 */
	private array $page_hooks = [];

	/**
	 * Prepared page, preventing repeated command dispatch on one controller.
	 *
	 * @var string|null
	 */
	private $prepared_page;

	/**
	 * Whether this instance has registered its WordPress destinations.
	 *
	 * @var bool
	 */
	private $menus_registered = false;

	/**
	 * Supply trusted identities, menus and ordinary PHP callbacks.
	 *
	 * @return array Product configuration.
	 */
	abstract protected function configuration(): array;

	/**
	 * Validate first, then register the WordPress menu lifecycle once.
	 *
	 * @return true|\WP_Error Registration outcome.
	 */
	final public function register() {
		if ( $this->registration_error ) {
			return $this->registration_error;
		}

		if ( $this->navigation ) {
			return true;
		}

		try {
			$config     = $this->configuration();
			$navigation = Navigation::create( $config );

			if ( is_wp_error( $navigation ) ) {
				return $navigation;
			}

			$this->controls   = new Controls( [ 'prefix' => $navigation->config['ui_prefix'] ] + $navigation->config );
			$this->navigation = $navigation;

			$registered = new \SplObjectStorage();

			foreach ( $config['pages'] as $definition ) {
				$page = $definition;

				if ( is_array( $definition ) ) {
					$page = $definition['page'] ?? null;
				}

				if ( $page instanceof Page && ! $registered->offsetExists( $page ) ) {
					$registered->offsetSet( $page );
					$page->register();
				}
			}

			$this->after_register();
		} catch ( \Throwable $error ) {
			$this->controls           = null;
			$this->navigation         = null;
			$this->registration_error = new \WP_Error( 'settings_definition', 'The settings configuration could not be prepared.' );
			return $this->registration_error;
		}

		if ( 'framework' === $navigation->config['registration'] && ! doing_action( 'admin_menu' ) ) {
			add_action( 'admin_menu', [ $this, 'register_menus' ], $navigation->config['menu']['hook_priority'] );
		}

		return true;
	}

	/**
	 * Register host hooks once configuration and page handlers are ready.
	 *
	 * @return void
	 */
	protected function after_register(): void {
	}

	/**
	 * Build a route without accepting arbitrary requested callbacks.
	 *
	 * @param string $page  Registered page ID.
	 * @param array  $tabs  Parent/child tab path.
	 * @param array  $query Additional query arguments.
	 *
	 * @return string|\WP_Error Local URL or error.
	 */
	final public function url( string $page, array $tabs = [], array $query = [] ) {
		if ( ! $this->navigation ) {
			return new \WP_Error( 'settings_not_ready', 'Register the settings configuration first.' );
		}

		return $this->navigation->url( $page, $tabs, $query );
	}

	/**
	 * Access the same immutable control context from product callbacks.
	 *
	 * @throws \LogicException When registration has not completed.
	 *
	 * @return Controls Scoped rendering API.
	 */
	final protected function ui(): Controls {
		if ( ! $this->controls ) {
			throw new \LogicException( 'Register settings before using their controls.' );
		}

		return $this->controls;
	}

	/**
	 * Register menus through WordPress's named admin-menu callback.
	 *
	 * @internal
	 *
	 * @return void
	 */
	final public function register_menus(): void {
		if ( $this->menus_registered || ! $this->navigation || 'framework' !== $this->navigation->config['registration'] ) {
			return;
		}

		$this->menus();
		$this->after_menus();
		$this->menus_registered = true;
	}

	/**
	 * Allow the host to finish its integration after framework menus exist.
	 *
	 * @return void
	 */
	protected function after_menus(): void {
	}

	/**
	 * Render through WordPress's named page callback.
	 *
	 * @internal
	 *
	 * @return void
	 */
	final public function render_page(): void {
		$this->render();
	}

	/**
	 * Register root and optional WordPress submenu destinations.
	 *
	 * @return void
	 */
	private function menus(): void {
		$config    = $this->navigation->config;
		$root      = [ $this, 'render_page' ];
		$menu      = $config['menu'];
		$root_slug = $this->navigation->slug( $config['default_page'] );

		if ( null === $menu['parent'] ) {
			$hook = add_menu_page( $config['title'], $menu['title'], $config['capability'], $root_slug, $root, $menu['icon'], $menu['position'] );
		} else {
			$hook = add_submenu_page( $menu['parent'], $config['title'], $menu['title'], $config['capability'], $root_slug, $root );
		}

		$this->hook( $hook, null );

		foreach ( $config['pages'] as $id => $page ) {
			if ( ! isset( $page['menu_title'] ) || ( null !== $menu['parent'] && $id === $config['default_page'] ) ) {
				continue;
			}

			$hook = add_submenu_page(
				null === $menu['parent'] ? $root_slug : $menu['parent'],
				$page['title'],
				$page['menu_title'],
				$page['capability'] ?? $config['capability'],
				$this->navigation->slug( $id ),
				$root
			);

			// WordPress uses the root hook for the default page.
			if ( $id !== $config['default_page'] ) {
				$this->hook( $hook, $id );
			}
		}
	}

	/**
	 * Prepare commands and assets before the admin document head.
	 *
	 * @param string|false $hook WordPress screen hook.
	 * @param string|null  $page Page ID, or the accessible root default.
	 *
	 * @return void
	 */
	private function hook( $hook, $page ): void {
		if ( ! $hook ) {
			return;
		}

		$this->page_hooks[ 'load-' . $hook ] = $page;
		add_action( 'load-' . $hook, [ $this, 'load_page' ] );
	}

	/**
	 * Load the Dashboard shell after the shared controls for this screen.
	 *
	 * @param array $config Validated host configuration.
	 *
	 * @return void
	 */
	private function enqueue_screen_assets( array $config ): void {
		$assets   = $config['assets'];
		$prefix   = $config['ui_prefix'];
		$instance = $config['instance'];
		$theme    = $config['theme'];
		$file     = trailingslashit( $assets['path'] ) . 'css/settings.min.css';

		if ( ! is_readable( $file ) || ! Assets::enqueue( $prefix, $instance, $assets, $theme ) ) {
			return;
		}

		$owner  = $prefix . '-' . $instance;
		$handle = $owner . '-settings-shell';

		if ( ! wp_style_is( $handle, 'registered' ) ) {
			$version = $assets['version'] . '-' . Assets::VERSION . '-' . filemtime( $file );
			wp_register_style( $handle, false, [ $owner . '-settings' ], $version );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the configured local build file.
			$css = str_replace( 'olsettingsprefix', $prefix, file_get_contents( $file ) );

			if ( $theme ) {
				$css .= 'body.' . $owner . '-settings-screen{' . Assets::theme_declarations( $prefix, $theme ) . '}';
			}

			wp_add_inline_style( $handle, $css );
		}

		wp_enqueue_style( $handle );
	}

	/**
	 * Prepare only the page associated with the current registered screen hook.
	 *
	 * @internal
	 *
	 * @return void
	 */
	final public function load_page(): void {
		$hook = current_filter();

		if ( ! array_key_exists( $hook, $this->page_hooks ) ) {
			return;
		}

		$page     = $this->page_hooks[ $hook ];
		$selected = null === $page ? $this->navigation->initial() : $page;

		if ( is_wp_error( $selected ) ) {
			$config     = $this->navigation->config;
			$this->view = $this->empty_view( $selected );
			( new Screen( $config['ui_prefix'], $config['notice_callbacks'], $config['instance'], 'filtered' === $config['notice_policy'] ) )->register();
			$this->enqueue_screen_assets( $config );
			status_header( 403 );
		} else {
			$this->prepare_page( $selected );
		}
	}

	/**
	 * Mount a trusted host page before headers, at most once per controller.
	 *
	 * @param string $page Registered page ID established by the host load hook.
	 *
	 * @return true|\WP_Error Preparation result.
	 */
	final public function prepare_page( string $page ) {
		if ( ! $this->navigation ) {
			return new \WP_Error( 'settings_not_ready', 'Register settings before preparing a page.' );
		}

		if ( null !== $this->prepared_page ) {
			return $page === $this->prepared_page ? true : new \WP_Error( 'settings_already_prepared', 'A different page is already prepared.' );
		}

		$this->prepared_page = $page;
		$config              = $this->navigation->config;
		$routing             = $this->navigation->routing( $page );
		$query_keys          = [
			$routing['tab_key'],
			$routing['subtab_key'],
		];
		$post_keys           = [
			$this->field( 'action' ),
			$this->field( 'version' ),
			$this->field( 'nonce' ),
			'settings',
		];
		( new Screen( $config['ui_prefix'], $config['notice_callbacks'], $config['instance'], 'filtered' === $config['notice_policy'] ) )->register();
		// phpcs:ignore WordPress.Security.NonceVerification -- Inert routing; managed commands verify their own route-bound nonce.
		$this->prepare(
			$page,
			wp_unslash( array_intersect_key( $_GET, array_flip( $query_keys ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Inert routing validated by prepare().
			wp_unslash( array_intersect_key( $_POST, array_flip( $post_keys ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing -- prepare() verifies the selected route's save proof.
			sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? 'GET' ) )
		);
		$this->enqueue_screen_assets( $config );

		if ( $this->redirect ) {
			wp_safe_redirect( $this->redirect );
			exit;
		}

		if ( $this->view['ready'] ) {
			$this->enqueue_page_assets( $this->view['route'], $this->view['data'] );
		}

		if ( is_wp_error( $this->view['error'] ) ) {
			$code = $this->view['error']->get_error_code();

			if ( 'settings_forbidden' === $code ) {
				status_header( 403 );
			} elseif ( 'settings_not_found' === $code ) {
				status_header( 404 );
			}
		}

		return true;
	}

	/**
	 * Allow the host to enqueue page assets after the shared controls.
	 *
	 * @param array $route Resolved dashboard route.
	 * @param array $data Data returned by the page loader.
	 *
	 * @return void
	 */
	protected function enqueue_page_assets( array $route, array $data ): void {
	}

	/**
	 * Run the callback lifecycle without output, redirecting or exiting.
	 *
	 * @param string $page   Registered page ID.
	 * @param array  $query  Unslashed route data.
	 * @param array  $post   Unslashed command data.
	 * @param string $method HTTP method established by the adapter.
	 *
	 * @return void
	 */
	private function prepare( string $page, array $query, array $post, string $method ): void {
		$this->redirect = '';
		$this->view     = $this->empty_view();
		$config         = $this->navigation->config;
		$routing        = $this->navigation->routing( $page );
		$path           = [];
		$route_keys     = [
			$routing['tab_key'],
			$routing['subtab_key'],
		];

		foreach ( $route_keys as $index => $key ) {

			if ( array_key_exists( $key, $query ) ) {
				if ( ! is_string( $query[ $key ] ) || ( 1 === $index && ! isset( $query[ $routing['tab_key'] ] ) ) ) {
					$this->view['error'] = new \WP_Error( 'settings_not_found', 'Invalid settings route.' );
					return;
				}

				$path[] = $query[ $key ];
			}
		}

		$resolved = $this->navigation->resolve( $page, $path );

		if ( is_wp_error( $resolved ) ) {
			$this->view['error'] = $resolved;
			return;
		}

		$this->view['route'] = $resolved['route'];
		$this->view['node']  = $resolved['node'];
		$node                = $resolved['node'];

		try {
			$loaded = isset( $node['load'] ) ? call_user_func( $node['load'], $resolved['route'] ) : [];
		} catch ( \Throwable $error ) {
			$loaded = new \WP_Error( 'settings_load_failed', $config['strings']['unavailable'] );
		}

		if ( is_wp_error( $loaded ) ) {
			$this->view['error'] = $loaded;
			return;
		}

		if (
			! is_array( $loaded )
			|| ( isset( $loaded['values'] ) && ! is_array( $loaded['values'] ) )
			|| ( isset( $loaded['version'] ) && ! is_string( $loaded['version'] ) )
			|| ( isset( $loaded['data'] ) && ! is_array( $loaded['data'] ) )
			|| ( array_key_exists( 'presentation', $loaded ) && ! Configuration::presentation( $loaded['presentation'] ) )
		) {
			$this->view['error'] = new \WP_Error( 'settings_load_failed', 'The settings loader returned invalid view data.' );
			return;
		}

		$keys = [
			'values',
			'version',
			'data',
			'presentation',
		];

		foreach ( $keys as $key ) {
			if ( array_key_exists( $key, $loaded ) ) {
				$this->view[ $key ] = $loaded[ $key ];
			}
		}

		$this->view['ready'] = true;

		if ( 'POST' !== $method || ! isset( $node['save'] ) || 'save' !== ( $post[ $this->field( 'action' ) ] ?? '' ) ) {
			return;
		}

		$input   = $post['settings'] ?? [];
		$version = $post[ $this->field( 'version' ) ] ?? '';
		$nonce   = $post[ $this->field( 'nonce' ) ] ?? '';

		if ( ! is_array( $input ) || ! is_string( $version ) || ! is_string( $nonce ) ) {
			$this->view['error'] = new \WP_Error( 'settings_invalid_input', 'The settings request has an invalid shape.' );
			return;
		}

		$this->view['values']  = $input;
		$this->view['version'] = $version;

		if ( ! wp_verify_nonce( sanitize_text_field( $nonce ), $this->nonce_action() ) ) {
			$this->view['error'] = new \WP_Error( 'settings_nonce', $config['strings']['invalid_nonce'] );
			return;
		}

		$context_values = [
			'prefix'   => $config['prefix'],
			'instance' => $config['instance'],
			'version'  => $version,
		];
		$context        = array_merge( $resolved['route'], $context_values );
		try {
			$result = call_user_func( $node['save'], $input, $context );
		} catch ( \Throwable $error ) {
			$result = new \WP_Error( 'settings_save_failed', $config['strings']['failed'] );
		}

		if ( true === $result ) {
			$url = $this->url(
				$page,
				$resolved['route']['tabs'],
				[
					$config['prefix'] . '_saved' => '1',
				]
			);

			if ( is_string( $url ) ) {
				$this->redirect = $url;
			} else {
				$this->view['error'] = $url;
			}

			return;
		}

		$error = is_wp_error( $result ) ? $result : new \WP_Error( 'settings_save_failed', $config['strings']['failed'] );
		$data  = $error->get_error_data();

		if ( is_array( $data ) ) {
			if ( isset( $data['values'] ) && is_array( $data['values'] ) ) {
				$this->view['values'] = $data['values'];
			}

			if ( isset( $data['fields'] ) && is_array( $data['fields'] ) ) {
				$this->view['errors'] = array_filter( $data['fields'], 'is_string' );
			}
		}

		$this->view['error'] = $error;
	}

	/**
	 * Supply a complete view even when routing or loading fails.
	 *
	 * @param \WP_Error|null $error Optional failure.
	 *
	 * @return array Request-only view state.
	 */
	private function empty_view( $error = null ): array {
		return [
			'route'        => [],
			'node'         => [],
			'values'       => [],
			'version'      => '',
			'data'         => [],
			'presentation' => [],
			'errors'       => [],
			'error'        => $error,
			'ready'        => false,
		];
	}

	/**
	 * Name internal POST metadata independently for each host instance.
	 *
	 * @param string $key Internal metadata key.
	 *
	 * @return string Form field name.
	 */
	private function field( string $key ): string {
		return $this->navigation->config['prefix'] . '_' . $this->navigation->config['instance'] . '_' . $key;
	}

	/**
	 * Bind the save nonce to the exact registered page and tab path.
	 *
	 * @return string Nonce action.
	 */
	private function nonce_action(): string {
		return $this->field( 'save' ) . ':' . $this->view['route']['page'] . ':' . implode( '/', $this->view['route']['tabs'] );
	}

	/**
	 * Render the shared shell around host-owned escaped content.
	 *
	 * @return void
	 */
	private function render(): void {
		if ( ! $this->navigation ) {
			return;
		}

		if ( ! $this->view ) {
			$this->view = $this->empty_view( new \WP_Error( 'settings_not_ready', 'This settings view was not prepared.' ) );
		}

		$config = $this->navigation->config;
		$ui     = $this->controls;
		$view   = $this->view;
		require __DIR__ . '/templates/page.php';
	}

	/**
	 * Render optional page actions within the normal output boundary.
	 *
	 * @param array  $page Registered page definition.
	 * @param string $name Action renderer key.
	 *
	 * @return void
	 */
	private function page_actions( array $page, string $name ): void {
		if ( ! $this->view['ready'] || ! isset( $page[ $name ] ) ) {
			return;
		}

		ob_start();
		try {
			call_user_func( $page[ $name ], $this->view );
			$html = ob_get_clean();
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Registered host callback owns destination escaping.
		} catch ( \Throwable $error ) {
			ob_end_clean();
			$this->controls->notice( $this->navigation->config['strings']['unavailable'], 'error' );
		}
	}

	/**
	 * Render a selected host callback in an output boundary.
	 *
	 * @param string $name Render or after_render.
	 *
	 * @return void
	 */
	private function content( string $name ): void {
		if ( ! $this->view['ready'] || ! isset( $this->view['node'][ $name ] ) ) {
			return;
		}

		ob_start();
		try {
			call_user_func( $this->view['node'][ $name ], $this->view );
			$html = ob_get_clean();
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Registered host render callbacks own escaping; shared wrappers are escaped separately.
			echo $html;
		} catch ( \Throwable $error ) {
			ob_end_clean();
			$this->controls->notice( $this->navigation->config['strings']['unavailable'], 'error' );
		}
	}

	/**
	 * Render one level of active navigation with only accessible URLs.
	 *
	 * @param array $items  Registered siblings.
	 * @param array $base   Parent tab path, or empty for page navigation.
	 * @param bool  $pages  Whether these are top-level pages.
	 * @param bool  $icons  Whether this primary sidebar includes decorative icons.
	 *
	 * @return void
	 */
	private function links( array $items, array $base = [], bool $pages = false, bool $icons = false ): void {
		$route = $this->view['route'];

		foreach ( $items as $id => $item ) {
			if ( ! $this->navigation->permitted( $item ) ) {
				continue;
			}

			$page   = $pages ? $id : $route['page'];
			$path   = $pages ? [] : array_merge(
				$base,
				[ $id ]
			);
			$url    = $this->url( $page, $path );
			$active = $pages ? ( $route['page'] ?? '' ) === $id : ( $route['tabs'][ count( $base ) ] ?? '' ) === $id;

			if ( is_string( $url ) ) {
				$attributes = '';

				foreach ( $item['link_attributes'] ?? [] as $name => $value ) {
					if ( 'href' !== $name ) {
						$attributes .= ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
					}
				}

				$url   = $item['link_attributes']['href'] ?? $url;
				$label = $pages && ! empty( $item['menu_title'] ) ? $item['menu_title'] : $item['title'];
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attribute names and values are individually escaped above.
				echo '<a href="' . esc_url( $url ) . '"' . ( $active ? ' aria-current="page"' : '' ) . $attributes . '>';

				if ( $icons && ! empty( $item['icon'] ) ) {
					echo '<span class="' . esc_attr( $this->navigation->config['ui_prefix'] . '-icon ' . $item['icon'] ) . '" aria-hidden="true"></span>';
				}

				if ( $icons ) {
					echo '<span>' . esc_html( $label ) . '</span>';
				} else {
					echo esc_html( $label );
				}

				echo '</a>';
			}
		}
	}
}
