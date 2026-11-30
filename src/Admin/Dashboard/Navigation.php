<?php
/**
 * Validate configured pages and resolve only registered navigation paths.
 *
 * @package LogicalForms\Admin\Dashboard
 */

namespace LogicalForms\Admin\Dashboard;

use LogicalForms\Admin\Dashboard\UI\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own navigation structure without reading settings values or posted commands.
 */
final class Navigation {

	/**
	 * Validated configuration.
	 *
	 * @var array
	 */
	public $config;

	/**
	 * Retain one validated page map.
	 *
	 * @param array $config Normalized configuration.
	 */
	private function __construct( array $config ) {
		$this->config = $config;
	}

	/**
	 * Validate trusted PHP configuration before registering any page hooks.
	 *
	 * @param array $input Product configuration.
	 *
	 * @return self|\WP_Error Navigation or definition error.
	 */
	public static function create( array $input ) {
		$defaults = [
			'prefix'            => '',
			'ui_prefix'         => null,
			'instance'          => 'main',
			'slug'              => '',
			'title'             => '',
			'description'       => '',
			'capability'        => '',
			'default_page'      => '',
			'menu'              => [],
			'assets'            => [],
			'strings'           => [],
			'notice_callbacks'  => [],
			'pages'             => [],
			'show_navigation'   => true,
			'header_navigation' => [],
			'show_heading'      => true,
			'show_footer'       => false,
			'header_style'      => 'normal',
			'theme'             => [],
			'branding'          => [],
			'footer'            => [],
			'navigation'        => [],
			'routing'           => [],
			'registration'      => 'framework',
			'notice_policy'     => null,
		];

		if ( array_diff( array_keys( $input ), array_keys( $defaults ) ) ) {
			return self::error( 'Unknown root configuration option.' );
		}

		$config                = array_replace( $defaults, $input );
		$config['ui_prefix'] ??= $config['prefix'];

		if ( ! is_bool( $config['show_navigation'] ) ) {
			return self::error( 'show_navigation must be a boolean.' );
		}

		if ( ! is_bool( $config['show_heading'] ) ) {
			return self::error( 'show_heading must be a boolean.' );
		}

		if ( ! is_bool( $config['show_footer'] ) ) {
			return self::error( 'show_footer must be a boolean.' );
		}

		if ( ! Configuration::header_style( $config['header_style'] ) ) {
			return self::error( 'Invalid header style.' );
		}

		$keys = [
			'prefix',
			'ui_prefix',
			'instance',
			'slug',
			'title',
			'description',
			'capability',
			'default_page',
		];

		foreach ( $keys as $key ) {
			if ( ! is_string( $config[ $key ] ) ) {
				return self::error( 'Expected a string: ' . $key );
			}
		}

		$keys_2 = [
			'prefix',
			'ui_prefix',
			'instance',
			'slug',
		];

		foreach ( $keys_2 as $key ) {
			if ( ! self::key( $config[ $key ] ) ) {
				return self::error( 'Invalid identity: ' . $key );
			}
		}

		if ( '' === trim( $config['title'] ) || '' === $config['capability'] ) {
			return self::error( 'A title and root capability are required.' );
		}

		$keys_3 = [
			'menu',
			'assets',
			'strings',
			'notice_callbacks',
			'pages',
		];

		foreach ( $keys_3 as $key ) {
			if ( ! is_array( $config[ $key ] ) ) {
				return self::error( 'Expected an array: ' . $key );
			}
		}

		if ( ! $config['pages'] ) {
			return self::error( 'At least one page is required.' );
		}

		foreach ( $config['notice_callbacks'] as $callback ) {
			if ( ! is_callable( $callback ) ) {
				return self::error( 'Expected a callable host notice.' );
			}
		}

		$menu_defaults = [
			'title'         => $config['title'],
			'parent'        => null,
			'icon'          => 'dashicons-admin-settings',
			'position'      => null,
			'hook_priority' => 10,
		];

		$config['menu'] = array_replace( $menu_defaults, $config['menu'] );

		$allowed_menu_keys = [
			'title',
			'parent',
			'icon',
			'position',
			'hook_priority',
		];

		if (
			array_diff( array_keys( $config['menu'] ), $allowed_menu_keys )
			|| ! is_string( $config['menu']['title'] )
			|| ! is_string( $config['menu']['icon'] )
			|| ! is_int( $config['menu']['hook_priority'] )
			|| ( null !== $config['menu']['parent'] && ! is_string( $config['menu']['parent'] ) )
			|| ( null !== $config['menu']['position'] && ! is_numeric( $config['menu']['position'] ) )
		) {
			return self::error( 'Invalid WordPress menu configuration.' );
		}

		$keys_4 = [
			'path',
			'url',
			'version',
		];

		foreach ( $keys_4 as $key ) {
			if ( ! isset( $config['assets'][ $key ] ) || ! is_string( $config['assets'][ $key ] ) || '' === $config['assets'][ $key ] ) {
				return self::error( 'Provide the built asset path, URL and version.' );
			}
		}

		$page_strings      = [
			'save'          => 'Save changes',
			'saved'         => 'Settings saved.',
			'unsaved'       => 'Unsaved changes',
			'invalid_nonce' => 'Your settings session expired. Reload the page before trying again.',
			'failed'        => 'Settings could not be saved. Your values are still shown below.',
			'unavailable'   => 'This settings page is unavailable.',
			'maker_label'   => 'A product by',
		];
		$page_overrides    = array_intersect_key( array_filter( $config['strings'], 'is_string' ), $page_strings );
		$config['strings'] = $page_overrides + $page_strings + Assets::strings( $config['strings'] );
		$pages             = self::nodes( $config['pages'], 0 );

		if ( is_wp_error( $pages ) ) {
			return $pages;
		}

		$config['pages'] = $pages;

		if ( '' === $config['default_page'] ) {
			$config['default_page'] = array_key_first( $pages );
		}

		if ( ! isset( $pages[ $config['default_page'] ] ) ) {
			return self::error( 'The default page is not registered.' );
		}

		$config = Configuration::normalize( $config );

		return is_wp_error( $config ) ? $config : new self( $config );
	}

	/**
	 * Validate pages, parent tabs and child tabs with one consistent shape.
	 *
	 * @param array $nodes Items at one level.
	 * @param int   $depth Page zero, parent tab one, child tab two.
	 *
	 * @return array|\WP_Error Normalized nodes.
	 */
	private static function nodes( array $nodes, int $depth ) {
		$result           = [];
		$allowed_values   = [
			'slug',
			'menu_title',
			'width',
			'show_navigation',
			'show_heading',
			'show_footer',
			'header_style',
			'header_actions',
			'section_actions',
			'navigation',
			'routing',
			'tabs',
			'default_tab',
		];
		$allowed_values_2 = [
			'children',
			'default_child',
		];
		$allowed_widths   = [
			'standard',
			'wide',
		];
		$callback_keys    = [
			'render',
			'load',
			'save',
			'after_render',
		];

		foreach ( $nodes as $id => $node ) {
			// Expand page objects once; all forms retain the same validation below.
			if ( 0 === $depth ) {
				try {
					if ( $node instanceof Page ) {
						$node = $node->definition();
					} elseif ( is_array( $node ) && isset( $node['page'] ) && $node['page'] instanceof Page ) {
						$page = $node['page'];
						unset( $node['page'] );
						$node = array_replace( $page->definition(), $node );
					}
				} catch ( \Throwable $error ) {
					return self::error( 'The page definition could not be prepared.' );
				}
			}

			if ( ! self::key( $id ) || ! is_array( $node ) || empty( $node['title'] ) || ! is_string( $node['title'] ) ) {
				return self::error( 'Each item needs a stable ID and title.' );
			}

			$allowed = [
				'title',
				'icon',
				'capability',
				'description',
				'render',
				'load',
				'save',
				'after_render',
				'link_attributes',
			];
			$allowed = array_merge( $allowed, 0 === $depth ? $allowed_values : $allowed_values_2 );

			if ( array_diff( array_keys( $node ), $allowed ) ) {
				return self::error( 'Unknown item option: ' . $id );
			}

			if ( array_key_exists( 'icon', $node ) && ! is_string( $node['icon'] ) ) {
				return self::error( 'Navigation icons must be CSS class strings.' );
			}

			if ( array_key_exists( 'link_attributes', $node ) && ! Configuration::link_attributes( $node['link_attributes'] ) ) {
				return self::error( 'Invalid navigation link attributes.' );
			}

			$keys_5 = [
				'capability',
				'description',
				'menu_title',
			];

			foreach ( $keys_5 as $key ) {
				if ( isset( $node[ $key ] ) && ! is_string( $node[ $key ] ) ) {
					return self::error( 'Item labels and capabilities must be strings.' );
				}
			}

			if ( ( array_key_exists( 'show_navigation', $node ) && ! is_bool( $node['show_navigation'] ) ) || ( isset( $node['header_actions'] ) && ! is_callable( $node['header_actions'] ) ) ) {
				return self::error( 'Use a boolean navigation flag and callable heading actions.' );
			}

			if ( array_key_exists( 'section_actions', $node ) && ! is_callable( $node['section_actions'] ) ) {
				return self::error( 'Section actions require a callable renderer.' );
			}

			if ( array_key_exists( 'show_heading', $node ) && ! is_bool( $node['show_heading'] ) ) {
				return self::error( 'show_heading must be a boolean.' );
			}

			if ( array_key_exists( 'show_footer', $node ) && ! is_bool( $node['show_footer'] ) ) {
				return self::error( 'show_footer must be a boolean.' );
			}

			if ( array_key_exists( 'header_style', $node ) && ! Configuration::header_style( $node['header_style'] ) ) {
				return self::error( 'Invalid header style.' );
			}

			if ( isset( $node['width'] ) && ! in_array( $node['width'], $allowed_widths, true ) ) {
				return self::error( 'Use standard or wide content width.' );
			}

			$collection = 0 === $depth ? 'tabs' : 'children';
			$default    = 0 === $depth ? 'default_tab' : 'default_child';

			if ( array_key_exists( $collection, $node ) ) {
				if ( $depth >= 2 || ! is_array( $node[ $collection ] ) || ! $node[ $collection ] || array_intersect( array_keys( $node ), $callback_keys ) ) {
					return self::error( 'A container requires children and cannot own content callbacks.' );
				}

				$children = self::nodes( $node[ $collection ], $depth + 1 );

				if ( is_wp_error( $children ) ) {
					return $children;
				}

				$node[ $collection ] = $children;

				if ( isset( $node[ $default ] ) && ( ! is_string( $node[ $default ] ) || ! isset( $children[ $node[ $default ] ] ) ) ) {
					return self::error( 'The default child is not registered.' );
				}
			} else {
				if ( ! isset( $node['render'] ) || ! is_callable( $node['render'] ) || isset( $node[ $default ] ) ) {
					return self::error( 'A content item needs a callable renderer.' );
				}

				$callbacks = [
					'load',
					'save',
					'after_render',
				];

				foreach ( $callbacks as $callback ) {
					if ( array_key_exists( $callback, $node ) && ! is_callable( $node[ $callback ] ) ) {
						return self::error( 'Unavailable callback: ' . $callback );
					}
				}

				if ( isset( $node['save'] ) && ! isset( $node['load'] ) ) {
					return self::error( 'A save callback requires a loader.' );
				}
			}

			if ( array_key_exists( 'navigation', $node ) && ! Configuration::navigation( $node['navigation'] ) ) {
				return self::error( 'Invalid section navigation.' );
			}

			$result[ $id ] = $node;
		}

		return $result;
	}

	/**
	 * Test machine keys without silently renaming stable IDs.
	 *
	 * @param mixed $key Candidate key.
	 *
	 * @return bool Whether the key is valid.
	 */
	private static function key( $key ): bool {
		return is_string( $key ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $key );
	}

	/**
	 * Decide whether a node has any accessible content under its own gate.
	 *
	 * @param array $node Registered node.
	 *
	 * @return bool Whether the current actor may enter the branch.
	 */
	public function permitted( array $node ): bool {
		if ( ! current_user_can( $this->config['capability'] ) || ( ! empty( $node['capability'] ) && ! current_user_can( $node['capability'] ) ) ) {
			return false;
		}

		$children = $node['tabs'] ?? $node['children'] ?? [];

		if ( ! $children ) {
			return true;
		}

		foreach ( $children as $child ) {
			if ( $this->permitted( $child ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Choose an accessible initial page without treating unknown IDs as defaults.
	 *
	 * @return string|\WP_Error Initial page ID.
	 */
	public function initial() {
		$preferred = $this->config['default_page'];

		if ( $this->permitted( $this->config['pages'][ $preferred ] ) ) {
			return $preferred;
		}

		foreach ( $this->config['pages'] as $id => $node ) {
			if ( $this->permitted( $node ) ) {
				return $id;
			}
		}

		return new \WP_Error( 'settings_forbidden', $this->config['strings']['unavailable'] );
	}

	/**
	 * Resolve a registered leaf, enforcing every ancestor's permission.
	 *
	 * @param string $page Requested page key.
	 * @param array  $path Explicit parent/child tab path.
	 *
	 * @return array|\WP_Error Registered route and content node.
	 */
	public function resolve( string $page, array $path = [] ) {
		if ( ! isset( $this->config['pages'][ $page ] ) ) {
			return new \WP_Error( 'settings_not_found', 'This settings destination is not registered.' );
		}

		$node     = $this->config['pages'][ $page ];
		$selected = [];
		$level    = 0;

		while ( true ) {
			if ( ! $this->permitted( $node ) ) {
				return new \WP_Error( 'settings_forbidden', $this->config['strings']['unavailable'] );
			}

			$children = 0 === $level ? ( $node['tabs'] ?? [] ) : ( $node['children'] ?? [] );

			if ( ! $children ) {
				break;
			}

			if ( array_key_exists( $level, $path ) ) {
				$id = $path[ $level ];

				if ( ! is_string( $id ) || ! isset( $children[ $id ] ) ) {
					return new \WP_Error( 'settings_not_found', 'This settings tab is not registered.' );
				}
			} else {
				$preferred = $node[ 0 === $level ? 'default_tab' : 'default_child' ] ?? array_key_first( $children );
				$id        = $preferred;

				if ( ! $this->permitted( $children[ $id ] ) ) {
					foreach ( $children as $candidate => $child ) {
						if ( $this->permitted( $child ) ) {
							$id = $candidate;
							break;
						}
					}
				}
			}

			$selected[] = $id;
			$node       = $children[ $id ];
			++$level;
		}

		if ( count( $path ) > count( $selected ) ) {
			return new \WP_Error( 'settings_not_found', 'This destination has no further tabs.' );
		}

		return [
			'route' => [
				'page' => $page,
				'tabs' => $selected,
			],
			'node'  => $node,
		];
	}

	/**
	 * Map one page to its permanent WordPress menu slug.
	 *
	 * @param string $page Registered page key.
	 *
	 * @return string WordPress menu slug.
	 */
	public function slug( string $page ): string {
		return $this->config['routing']['page_slugs'][ $page ];
	}

	/**
	 * Resolve a page's optional tab parameter overrides against dashboard defaults.
	 *
	 * @param string $page Registered page ID.
	 *
	 * @return array Effective routing, retaining the dashboard's permanent slugs.
	 */
	public function routing( string $page ): array {
		return array_replace( $this->config['routing'], $this->config['pages'][ $page ]['routing'] ?? [] );
	}

	/**
	 * Build a URL using only registered, permitted destinations.
	 *
	 * @param string $page  Page ID.
	 * @param array  $path  Tab path.
	 * @param array  $query Additional ordinary query data.
	 *
	 * @return string|\WP_Error Local URL or route error.
	 */
	public function url( string $page, array $path = [], array $query = [] ) {
		$resolved = $this->resolve( $page, $path );

		if ( is_wp_error( $resolved ) ) {
			return $resolved;
		}

		$routing  = $this->routing( $page );
		$reserved = [
			'page',
			$routing['tab_key'],
			$routing['subtab_key'],
		];

		if ( array_intersect( array_keys( $query ), $reserved ) ) {
			return self::error( 'Additional arguments cannot replace route keys.' );
		}

		$args = [
			'page' => $this->slug( $page ),
		];

		foreach ( $resolved['route']['tabs'] as $index => $id ) {
			$args[ $routing[ 0 === $index ? 'tab_key' : 'subtab_key' ] ] = $id;
		}

		return add_query_arg( array_merge( $query, $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Return a definition error without exposing submitted values.
	 *
	 * @param string $message Configuration problem.
	 *
	 * @return \WP_Error Definition error.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'settings_definition', $message );
	}
}
