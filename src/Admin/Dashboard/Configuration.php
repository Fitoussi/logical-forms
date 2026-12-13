<?php
/**
 * Bounded presentation and routing options for copied Settings modules.
 *
 * @package LogicalForms\Admin\Dashboard
 */

namespace LogicalForms\Admin\Dashboard;

use LogicalForms\Admin\Dashboard\UI\Assets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Normalize optional declarations without accepting arbitrary CSS or routes.
 */
final class Configuration {

	/**
	 * Validate section and child-tab placement independently.
	 *
	 * @param mixed $navigation Trusted navigation declaration.
	 *
	 * @return bool Whether the placement is supported.
	 */
	public static function navigation( $navigation ): bool {
		$keys              = [
			'sections',
			'children',
		];
		$child_positions   = [
			'horizontal',
			'sidebar',
		];
		$section_positions = array_merge( $child_positions, [ 'header' ] );

		return is_array( $navigation ) && ! array_diff( array_keys( $navigation ), $keys )
			&& ( ! array_key_exists( 'sections', $navigation ) || in_array( $navigation['sections'], $section_positions, true ) )
			&& ( ! array_key_exists( 'children', $navigation ) || in_array( $navigation['children'], $child_positions, true ) );
	}

	/**
	 * Validate a product header mode.
	 *
	 * @param mixed $style Trusted header style declaration.
	 *
	 * @return bool Whether the mode is supported.
	 */
	public static function header_style( $style ): bool {
		$styles = [
			'normal',
			'compact',
			'none',
		];

		return in_array( $style, $styles, true );
	}

	/**
	 * Validate optional shell overrides returned by a successful page loader.
	 *
	 * @param mixed $presentation Loader-owned presentation options.
	 *
	 * @return bool Whether all options are supported.
	 */
	public static function presentation( $presentation ): bool {
		$keys   = [
			'header_style',
			'render_heading',
			'show_footer',
			'navigation',
			'width',
		];
		$widths = [
			'standard',
			'wide',
		];

		return is_array( $presentation ) && ! array_diff( array_keys( $presentation ), $keys )
			&& ( ! array_key_exists( 'header_style', $presentation ) || self::header_style( $presentation['header_style'] ) )
			&& ( ! array_key_exists( 'render_heading', $presentation ) || is_bool( $presentation['render_heading'] ) )
			&& ( ! array_key_exists( 'show_footer', $presentation ) || is_bool( $presentation['show_footer'] ) )
			&& ( ! array_key_exists( 'navigation', $presentation ) || self::navigation( $presentation['navigation'] ) )
			&& ( ! array_key_exists( 'width', $presentation ) || in_array( $presentation['width'], $widths, true ) );
	}

	/**
	 * Validate inert navigation metadata and an optional local action anchor.
	 *
	 * @param mixed $attributes Trusted link attributes.
	 *
	 * @return bool Whether the bounded attributes are supported.
	 */
	public static function link_attributes( $attributes ): bool {
		if ( ! is_array( $attributes ) ) {
			return false;
		}

		foreach ( $attributes as $name => $value ) {
			if ( ! is_string( $name ) || ! is_string( $value ) ) {
				return false;
			}

			if ( 'href' === $name ) {
				if ( '#' !== $value ) {
					return false;
				}
			} elseif ( 'class' !== $name && ! preg_match( '/^data-[a-z][a-z0-9_-]*$/D', $name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Validate host-supplied credit and navigation for the optional footer.
	 *
	 * @param mixed $footer Trusted footer declaration.
	 *
	 * @return bool Whether the footer declaration is supported.
	 */
	private static function footer( $footer ): bool {
		$keys = [
			'credit',
			'links',
			'new_tab',
			'version',
		];

		if ( ! is_array( $footer ) || array_diff( array_keys( $footer ), $keys ) || ( array_key_exists( 'new_tab', $footer ) && ! is_bool( $footer['new_tab'] ) ) ) {
			return false;
		}

		if ( array_key_exists( 'credit', $footer ) && ! self::footer_link( $footer['credit'], true ) ) {
			return false;
		}

		if ( array_key_exists( 'version', $footer ) && ! is_string( $footer['version'] ) ) {
			return false;
		}

		if ( array_key_exists( 'links', $footer ) ) {
			if ( ! is_array( $footer['links'] ) || ! array_is_list( $footer['links'] ) ) {
				return false;
			}

			foreach ( $footer['links'] as $link ) {
				if ( ! self::footer_link( $link ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Validate one footer destination and its optional presentation.
	 *
	 * @param mixed $link Link declaration.
	 * @param bool  $credit Whether to allow a logo on the link.
	 *
	 * @return bool Whether the destination can be rendered safely.
	 */
	private static function footer_link( $link, bool $credit = false ): bool {
		$keys = [
			'label',
			'url',
		];

		if ( $credit ) {
			$keys[] = 'logo_url';
		} else {
			$keys[] = 'icon_class';
			$keys[] = 'aria_label';
		}

		return is_array( $link ) && ! array_diff( array_keys( $link ), $keys )
			&& is_string( $link['label'] ?? null ) && '' !== trim( $link['label'] )
			&& is_string( $link['url'] ?? null ) && '' !== esc_url( $link['url'] )
			&& ( ! array_key_exists( 'icon_class', $link ) || ( is_string( $link['icon_class'] ) && '' !== trim( $link['icon_class'] ) ) )
			&& ( ! array_key_exists( 'aria_label', $link ) || ( is_string( $link['aria_label'] ) && '' !== trim( $link['aria_label'] ) ) )
			&& ( ! array_key_exists( 'logo_url', $link ) || ( is_string( $link['logo_url'] ) && '' !== esc_url( $link['logo_url'] ) ) );
	}

	/**
	 * Finish validation after the page hierarchy has been normalized.
	 *
	 * @param array $config Existing normalized core configuration.
	 *
	 * @return array|\WP_Error Complete configuration or a definition error.
	 */
	public static function normalize( array $config ) {
		if ( ! is_array( $config['header_navigation'] ) || ! array_is_list( $config['header_navigation'] ) ) {
			return self::error();
		}

		foreach ( $config['header_navigation'] as $page ) {
			if ( ! is_string( $page ) || ! isset( $config['pages'][ $page ] ) ) {
				return self::error();
			}
		}

		$registrations = [
			'framework',
			'host',
		];
		$policies      = [
			'preserve',
			'filtered',
		];
		$branding_keys = [
			'logo_url',
			'show_maker',
		];
		$routing_keys  = [
			'page_slugs',
			'tab_key',
			'subtab_key',
		];

		if ( ! Assets::valid_theme( $config['theme'] ) || ! self::navigation( $config['navigation'] ) || ! in_array( $config['registration'], $registrations, true ) ) {
			return self::error();
		}

		if ( null === $config['notice_policy'] ) {
			$config['notice_policy'] = 'host' === $config['registration'] ? 'preserve' : 'filtered';
		}

		if (
			! in_array( $config['notice_policy'], $policies, true )
			|| ! is_array( $config['branding'] )
			|| array_diff( array_keys( $config['branding'] ), $branding_keys )
			|| ! self::footer( $config['footer'] )
			|| ! is_array( $config['routing'] )
			|| array_diff( array_keys( $config['routing'] ), $routing_keys )
		) {
			return self::error();
		}

		$navigation_defaults  = [
			'sections' => 'horizontal',
			'children' => 'horizontal',
		];
		$config['navigation'] = array_replace( $navigation_defaults, $config['navigation'] );
		$branding_defaults    = [
			'logo_url'   => '',
			'show_maker' => true,
		];
		$config['branding']   = array_replace( $branding_defaults, $config['branding'] );

		if ( ! is_string( $config['branding']['logo_url'] ) || ! is_bool( $config['branding']['show_maker'] ) ) {
			return self::error();
		}

		$routing_defaults = [
			'page_slugs' => [],
			'tab_key'    => $config['prefix'] . '_tab',
			'subtab_key' => $config['prefix'] . '_subtab',
		];
		$routing          = array_replace( $routing_defaults, $config['routing'] );
		$parameter_keys   = [
			'tab_key',
			'subtab_key',
		];

		foreach ( $parameter_keys as $key ) {
			if ( ! is_string( $routing[ $key ] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,79}$/D', $routing[ $key ] ) || 'page' === $routing[ $key ] ) {
				return self::error();
			}
		}

		if ( $routing['tab_key'] === $routing['subtab_key'] || ! is_array( $routing['page_slugs'] ) || array_diff( array_keys( $routing['page_slugs'] ), array_keys( $config['pages'] ) ) ) {
			return self::error();
		}

		foreach ( $config['pages'] as $id => $page ) {
			if ( array_key_exists( 'routing', $page ) ) {
				if ( ! is_array( $page['routing'] ) || array_diff( array_keys( $page['routing'] ), $parameter_keys ) ) {
					return self::error();
				}

				$page_routing = array_replace( $routing, $page['routing'] );

				foreach ( $parameter_keys as $key ) {
					if ( ! is_string( $page_routing[ $key ] ) || ! preg_match( '/^[a-z][a-z0-9_-]{0,79}$/D', $page_routing[ $key ] ) || 'page' === $page_routing[ $key ] ) {
						return self::error();
					}
				}

				if ( $page_routing['tab_key'] === $page_routing['subtab_key'] ) {
					return self::error();
				}
			}

			if ( array_key_exists( $id, $routing['page_slugs'] ) ) {
				$slug = $routing['page_slugs'][ $id ];

				if ( array_key_exists( 'slug', $page ) && $page['slug'] !== $slug ) {
					return self::error();
				}
			} elseif ( array_key_exists( 'slug', $page ) ) {
				$slug = $page['slug'];
			} else {
				$slug = $config['slug'] . ( $id === $config['default_page'] ? '' : '-' . $id );
			}

			if ( ! is_string( $slug ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $slug ) ) {
				return self::error();
			}

			$routing['page_slugs'][ $id ] = $slug;
		}

		if ( count( array_unique( $routing['page_slugs'] ) ) !== count( $routing['page_slugs'] ) ) {
			return self::error();
		}

		$config['routing'] = $routing;
		return $config;
	}

	/**
	 * Reject unsupported declarations without echoing their values.
	 *
	 * @return \WP_Error Definition error.
	 */
	private static function error(): \WP_Error {
		return new \WP_Error( 'settings_definition', 'Invalid Settings presentation or route configuration.' );
	}
}
