<?php
/**
 * Load one copied module's assets without global theme or JavaScript state.
 *
 * @package LogicalForms\Admin\Dashboard
 */

namespace LogicalForms\Admin\Dashboard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep style prefixes and script ownership local to each host instance.
 */
final class Assets {

	/**
	 * Module revision, independent of the host plugin's version.
	 *
	 * @var string
	 */
	const VERSION = '0.4.0-dev.19';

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
	 * Supply fallback copy; hosts can pass translated versions of these labels.
	 *
	 * @param array $overrides Host-translated strings.
	 *
	 * @return array Plain shared labels.
	 */
	public static function strings( array $overrides ): array {
		$strings = [
			'save'          => 'Save changes',
			'saved'         => 'Settings saved.',
			'unsaved'       => 'Unsaved changes',
			'invalid_nonce' => 'Your settings session expired. Reload the page before trying again.',
			'failed'        => 'Settings could not be saved. Your values are still shown below.',
			'unavailable'   => 'This settings page is unavailable.',
			'no_results'    => 'No matching options',
			'search'        => 'Search options',
			'remove'        => 'Remove item',
			'remove_item'   => 'Remove %s',
			'maker_label'   => 'A product by',
			'help_for'      => 'Help for %s',
		];

		foreach ( $strings as $key => $default ) {
			if ( isset( $overrides[ $key ] ) && is_string( $overrides[ $key ] ) ) {
				$strings[ $key ] = $overrides[ $key ];
			}
		}

		return $strings;
	}

	/**
	 * Bind generated styles and the external script to one validated owner.
	 *
	 * CSS uses a reserved source token so the class constructor is the only
	 * product prefix setting. No CSS source edit or global JS variable is needed.
	 *
	 * @param string $prefix   Validated host prefix.
	 * @param string $instance Validated instance key.
	 * @param array  $assets   Trusted path, URL and version.
	 * @param array  $theme    Validated semantic color overrides.
	 *
	 * @return bool Whether both built files are readable.
	 */
	public static function enqueue( string $prefix, string $instance, array $assets, array $theme = [] ): bool {
		$path = trailingslashit( $assets['path'] ?? '' );
		$url  = trailingslashit( $assets['url'] ?? '' );
		$css  = $path . 'css/settings.min.css';
		$js   = $path . 'js/settings.min.js';

		if ( ! is_readable( $css ) || ! is_readable( $js ) ) {
			return false;
		}

		$owner   = $prefix . '-' . $instance;
		$handle  = $owner . '-settings';
		$version = (string) ( $assets['version'] ?? '' ) . '-' . self::VERSION . '-' . max( filemtime( $css ), filemtime( $js ) );

		if ( ! wp_style_is( $handle, 'registered' ) ) {
			wp_register_style( $handle, false, [], $version );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the configured local build file.
			$styles = file_get_contents( $css );
			wp_add_inline_style( $handle, str_replace( 'olsettingsprefix', $prefix, $styles ) );
		}

		$declarations = '';

		foreach ( $theme as $role => $color ) {
			$declarations .= '--' . $prefix . '-admin-' . str_replace( '_', '-', $role ) . ':' . $color . ';';
		}

		if ( $declarations ) {
			wp_add_inline_style( $handle, 'body.' . $owner . '-settings-screen,.' . $prefix . '-app[data-settings-owner="' . $owner . '"]{' . $declarations . '}' );
		}

		wp_enqueue_style( $handle );

		if ( ! wp_script_is( $handle, 'registered' ) ) {
			wp_register_script( $handle, $url . 'js/settings.min.js', [], $version, true );
			$owner_filter = new self( $handle, $owner );
			add_filter(
				'script_loader_tag',
				[ $owner_filter, 'script_loader_tag' ],
				10,
				2
			);
		}

		wp_enqueue_script( $handle );
		return true;
	}
}
