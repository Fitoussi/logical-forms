<?php
/**
 * Register reusable, presentation-only administration dialogs.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share one native dialog while keeping content and actions caller-owned.
 */
final class Modal {

	/**
	 * Request-local, validated presentations keyed by their trigger value.
	 *
	 * @var array
	 */
	private static array $items = [];

	/**
	 * Prevent duplicate output when a host invokes the footer more than once.
	 *
	 * @var bool
	 */
	private static bool $rendered = false;

	/**
	 * Register trusted plugin content before the administration document head.
	 *
	 * Content and visual accept post-safe HTML, including img elements for SVG
	 * assets. Scripts, inline event handlers and inline SVG markup are excluded.
	 *
	 * @param string $key Unique data-logical-forms-modal trigger value.
	 * @param array  $args Title, optional header/label/badge/intro/content/visual/footer and action.
	 * @return bool Whether the presentation was registered.
	 */
	public static function register( string $key, array $args ): bool {
		if ( ! preg_match( '/\A[a-z][a-z0-9_-]{0,63}\z/', $key ) || isset( self::$items[ $key ] ) || ! is_string( $args['title'] ?? null ) || '' === trim( $args['title'] ) ) {
			return false;
		}

		$item = [];
		$text = [
			'title',
			'header',
			'label',
			'badge',
			'intro',
			'footer',
		];

		foreach ( $text as $name ) {
			$item[ $name ] = is_string( $args[ $name ] ?? null ) ? $args[ $name ] : '';
		}

		$item['content'] = is_string( $args['content'] ?? null ) ? wp_kses_post( $args['content'] ) : '';
		$item['visual']  = is_string( $args['visual'] ?? null ) ? wp_kses_post( $args['visual'] ) : '';
		$action          = $args['action'] ?? [];
		$item['action']  = [];

		if ( is_array( $action ) && is_string( $action['url'] ?? null ) && is_string( $action['label'] ?? null ) && '' !== trim( $action['label'] ) ) {
			$url = esc_url_raw( $action['url'], [ 'http', 'https' ] );

			if ( '' !== $url ) {
				$item['action'] = [
					'url'     => $url,
					'label'   => $action['label'],
					'new_tab' => true === ( $action['new_tab'] ?? false ),
				];
				$post           = is_array( $action['post'] ?? null ) ? $action['post'] : [];
				$post_url       = is_array( $post ) && is_string( $post['url'] ?? null ) ? esc_url_raw( $post['url'], [ 'http', 'https' ] ) : '';
				$fields         = is_array( $post['fields'] ?? null ) ? $post['fields'] : [];
				$valid_fields   = count( $fields ) <= 16;

				foreach ( $fields as $name => $value ) {
					if ( ! is_string( $name ) || ! preg_match( '/\A[a-zA-Z][a-zA-Z0-9_]{0,63}\z/', $name ) || ! is_string( $value ) || strlen( $value ) > 4096 ) {
						$valid_fields = false;
						break;
					}
				}

				if ( '' !== $post_url && $valid_fields ) {
					$item['action']['post'] = [
						'url'    => $post_url,
						'fields' => $fields,
					];
				}
			}
		}

		self::$items[ $key ] = $item;
		Icons::enqueue();
		$script = 'build/js/modal.min.js';
		$style  = 'build/css/modal.min.css';
		wp_enqueue_script( 'logical-forms-modal', LFORMS_URL . $script, [ 'jquery' ], (string) filemtime( LFORMS_PATH . $script ), true );
		wp_enqueue_style( 'logical-forms-modal', LFORMS_URL . $style, [], (string) filemtime( LFORMS_PATH . $style ) );
		add_action( 'admin_footer', [ self::class, 'render' ] );
		return true;
	}

	/**
	 * Emit inert templates and one native dialog outside editor/save forms.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( self::$rendered || ! self::$items || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		self::$rendered = true;
		$items          = self::$items;
		require LFORMS_PATH . 'templates/admin/modal.php';
	}
}
