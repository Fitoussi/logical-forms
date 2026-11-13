<?php
/**
 * Load Settings UI assets and supply control labels for each owner.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

namespace LogicalForms\Admin\Dashboard\UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep style prefixes and script ownership local to each host instance.
 */
final class Assets {

	/**
	 * Asset revision, independent of the host plugin's version.
	 *
	 * @var string
	 */
	const VERSION = '0.4.0-dev.20';

	/**
	 * Registered script handle.
	 *
	 * @var string
	 */
	private $handle;

	/**
	 * Immutable asset owner.
	 *
	 * @var string
	 */
	private $owner;

	/**
	 * Capture script ownership independently for each registered asset handle.
	 *
	 * @param string $handle Registered script handle.
	 * @param string $owner Validated Settings owner.
	 */
	private function __construct( string $handle, string $owner ) {
		$this->handle = $handle;
		$this->owner  = $owner;
	}

	/**
	 * Add the owner attribute only to this instance's script tag.
	 *
	 * @param string $tag Existing script markup.
	 * @param string $script_handle Script currently being rendered.
	 *
	 * @return string Markup with the same owner attribute as before.
	 */
	public function script_loader_tag( $tag, $script_handle ) {
		if ( $script_handle !== $this->handle ) {
			return $tag;
		}

		if ( class_exists( '\WP_HTML_Tag_Processor' ) ) {
			$processor = new \WP_HTML_Tag_Processor( $tag );

			if ( $processor->next_tag( 'SCRIPT' ) ) {
				$processor->set_attribute( 'data-settings-owner', $this->owner );
			}

			return $processor->get_updated_html();
		}

		// Older WordPress versions lack the processor. Only tag this registered script.
		return preg_replace( '/<script\b/i', '<script data-settings-owner="' . esc_attr( $this->owner ) . '"', $tag, 1 );
	}

	/**
	 * Supply fallback control labels that hosts can override with translations.
	 *
	 * @param array $overrides Host-translated strings.
	 *
	 * @return array Plain shared labels.
	 */
	public static function strings( array $overrides ): array {
		$strings = [
			'no_results'  => 'No matching options',
			'search'      => 'Search options',
			'remove'      => 'Remove item',
			'remove_item' => 'Remove %s',
			'help_for'    => 'Help for %s',
			'required'    => '(required)',
		];

		foreach ( $strings as $key => $default ) {
			if ( isset( $overrides[ $key ] ) && is_string( $overrides[ $key ] ) ) {
				$strings[ $key ] = $overrides[ $key ];
			}
		}

		return $strings;
	}

	/**
	 * Validate the supported color overrides for a control theme.
	 *
	 * @param mixed $theme Trusted candidate declaration.
	 *
	 * @return bool Whether every role and color is supported.
	 */
	public static function valid_theme( $theme ): bool {
		$roles = [
			'canvas',
			'surface',
			'input',
			'text',
			'muted',
			'border',
			'input_border',
			'accent',
			'accent_hover',
			'on_accent',
			'link',
			'soft',
		];

		if ( ! is_array( $theme ) || array_diff( array_keys( $theme ), $roles ) ) {
			return false;
		}

		foreach ( $theme as $color ) {
			if ( ! is_string( $color ) || ! preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $color ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Build CSS variable declarations from a validated theme.
	 *
	 * @param string $prefix Validated CSS prefix.
	 * @param array  $theme  Validated color overrides.
	 *
	 * @return string CSS declarations for the caller's scope.
	 */
	public static function theme_declarations( string $prefix, array $theme ): string {
		$declarations = '';

		foreach ( $theme as $role => $color ) {
			$declarations .= '--' . $prefix . '-admin-' . str_replace( '_', '-', $role ) . ':' . $color . ';';
		}

		return $declarations;
	}

	/**
	 * Load the control stylesheet once for this validated UI prefix.
	 *
	 * @param string $prefix Validated CSS prefix.
	 * @param array  $assets Trusted build path and version.
	 *
	 * @return bool Whether the stylesheet is available.
	 */
	public static function enqueue_ui_styles( string $prefix, array $assets ): bool {
		$file   = trailingslashit( $assets['path'] ?? '' ) . 'css/settings-ui.min.css';
		$handle = $prefix . '-settings-ui';

		if ( ! is_readable( $file ) ) {
			return false;
		}

		if ( ! wp_style_is( $handle, 'registered' ) ) {
			$version = (string) ( $assets['version'] ?? '' ) . '-' . self::VERSION . '-' . filemtime( $file );
			wp_register_style( $handle, false, [], $version );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the configured local build file.
			wp_add_inline_style( $handle, str_replace( 'olsettingsprefix', $prefix, file_get_contents( $file ) ) );
		}

		wp_enqueue_style( $handle );
		return true;
	}

	/**
	 * Load the control styles and behavior for one validated owner.
	 *
	 * CSS uses a reserved source token so the class constructor is the only
	 * product prefix setting. No CSS source edit or global JS variable is needed.
	 *
	 * @param string $prefix   Validated host prefix.
	 * @param string $instance Validated instance key.
	 * @param array  $assets   Trusted path, URL and version.
	 * @param array  $theme    Validated semantic color overrides.
	 *
	 * @return bool Whether the required built files are readable.
	 */
	public static function enqueue( string $prefix, string $instance, array $assets, array $theme = [] ): bool {
		$path = trailingslashit( $assets['path'] ?? '' );
		$url  = trailingslashit( $assets['url'] ?? '' );
		$js   = $path . 'js/settings.min.js';

		if ( ! is_readable( $js ) || ! self::enqueue_ui_styles( $prefix, $assets ) ) {
			return false;
		}

		$owner   = $prefix . '-' . $instance;
		$handle  = $owner . '-settings';
		$version = (string) ( $assets['version'] ?? '' ) . '-' . self::VERSION . '-' . filemtime( $js );

		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, [ $prefix . '-settings-ui' ], $version );
		}

		$declarations = self::theme_declarations( $prefix, $theme );

		if ( $declarations ) {
			wp_add_inline_style( $handle, '.' . $prefix . '-app[data-settings-owner="' . $owner . '"]{' . $declarations . '}' );
		}

		wp_enqueue_style( $handle );

		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, $url . 'js/settings.min.js', [], $version, true );
			$owner_filter = new self( $handle, $owner );
			add_filter( 'script_loader_tag', [ $owner_filter, 'script_loader_tag' ], 10, 2 );
		}

		wp_enqueue_script( $handle );
		return true;
	}
}
