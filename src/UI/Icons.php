<?php
/**
 * Shared decorative icon markup and stylesheet.
 *
 * @package LogicalForms\UI
 */

namespace LogicalForms\UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep artwork in assets and allow any extension-owned CSS class names.
 */
final class Icons {

	/**
	 * Decorative arrow for links that lead outside the current workspace.
	 *
	 * @var string
	 */
	public const EXTERNAL_LINK = 'logical-forms-icon-external-link';

	/**
	 * Load shared icons and Dashicons once through WordPress asset handles.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/css/icons.min.css';
		wp_enqueue_style( 'logical-forms-icons', LFORMS_URL . $file, [ 'dashicons' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ) );
	}

	/**
	 * Render an escaped class string without restricting extension icon names.
	 *
	 * @param string $classes Icon library classes.
	 * @param string $extra   Optional context sizing classes.
	 *
	 * @return string Decorative markup; the enclosing control supplies its label.
	 */
	public static function render( string $classes, string $extra = '' ): string {
		return '<span class="' . esc_attr( trim( 'logical-forms-icon ' . $classes . ' ' . $extra ) ) . '" aria-hidden="true"></span>';
	}
}
