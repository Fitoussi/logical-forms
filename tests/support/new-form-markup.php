<?php
/**
 * Render the actual chooser template with isolated WordPress display helpers.
 *
 * @package LogicalForms\Tests
 */

namespace LogicalForms\Admin\Forms {

	/**
	 * Supply a local native form action without booting WordPress.
	 */
	final class NewForm {

		/**
		 * Return the chooser route.
		 *
		 * @return string Local route.
		 */
		public static function url(): string {
			return '/wp-admin/admin.php?page=logical-forms-new';
		}
	}

	/**
	 * Supply the existing Cancel destination.
	 */
	final class Screen {

		/**
		 * Return the Forms list route.
		 *
		 * @return string Local route.
		 */
		public static function list_url(): string {
			return '/wp-admin/admin.php?page=logical-forms';
		}
	}
}

namespace LogicalForms\Forms {

	/**
	 * Supply a small local category set for the real PHP renderer.
	 */
	final class Templates {

		/**
		 * Return fixture category labels.
		 *
		 * @return array Category labels.
		 */
		public static function categories(): array {
			return [
				'business' => 'Contact & business',
				'feedback' => 'Feedback',
			];
		}
	}
}

namespace {

	if ( 'cli' !== PHP_SAPI ) {
		exit;
	}

	define( 'ABSPATH', __DIR__ . '/' );

	/**
	 * Preserve source text in the isolated template fixture.
	 *
	 * @param string $text Source text.
	 * @param string $domain Translation domain.
	 * @return string Source text.
	 */
	function __( $text, $domain ) {
		return $text;
	}

	/**
	 * Escape fixture text and attribute values.
	 *
	 * @param string $text Source value.
	 * @return string Escaped value.
	 */
	function esc_html( $text ) {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Escape a fixture attribute.
	 *
	 * @param string $text Source value.
	 * @return string Escaped value.
	 */
	function esc_attr( $text ) {
		return esc_html( $text );
	}

	/**
	 * Escape the fixed local fixture URL.
	 *
	 * @param string $text Local URL.
	 * @return string Escaped URL.
	 */
	function esc_url( $text ) {
		return esc_attr( $text );
	}

	/**
	 * Print escaped fixture text.
	 *
	 * @param string $text Source text.
	 * @param string $domain Translation domain.
	 * @return void
	 */
	function esc_html_e( $text, $domain ) {
		echo esc_html( $text );
	}

	/**
	 * Print an escaped fixture attribute.
	 *
	 * @param string $text Source text.
	 * @param string $domain Translation domain.
	 * @return void
	 */
	function esc_attr_e( $text, $domain ) {
		echo esc_attr( $text );
	}

	/**
	 * Retain the native successful-control shape without real credentials.
	 *
	 * @param string $action Nonce action.
	 * @param string $name Control name.
	 * @param bool $referer Whether to include the referer.
	 * @return void
	 */
	function wp_nonce_field( $action, $name, $referer ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="fixture-only-nonce">';
	}

	$data = [
		'title'     => '',
		'error'     => null,
		'templates' => [],
	];
	$names = [
		'blank'    => 'Blank form',
		'contact'  => 'Contact',
		'feedback' => 'Feedback',
	];

	foreach ( $names as $id => $name ) {
		$data['templates'][ $id ] = [
			'title'       => $name,
			'name'        => $name,
			'description' => 'Start with ' . $name . '.',
			'category'    => 'feedback' === $id ? 'feedback' : 'business',
			'definition'  => [ 'fields' => [] ],
		];
	}

	require dirname( __DIR__, 2 ) . '/templates/admin/new-form.php';
}
