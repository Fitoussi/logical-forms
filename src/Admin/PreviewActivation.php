<?php
/**
 * Activate installed official add-ons from a contextual preview.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse the native Add-ons activation boundary without accepting return URLs.
 */
final class PreviewActivation {

	/**
	 * Register only the signed-in AJAX command.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_ajax_lforms_activate_preview', [ self::class, 'handle' ] );
	}

	/**
	 * Accept activation only; the existing command verifies nonce and authority.
	 *
	 * @param array $input Unslashed POST controls.
	 * @return true|\WP_Error Native activation outcome.
	 */
	public static function activate( array $input ) {
		if ( 'activate' !== ( $input['lforms_addon_action'] ?? null ) ) {
			return new \WP_Error( 'logical_forms_preview_operation', __( 'Only activation is available from this preview.', 'logical-forms' ) );
		}

		return ( new AddOnsPage() )->change_state( $input, false );
	}

	/**
	 * Return a bounded result; the browser reloads its current editor URL.
	 *
	 * @return void
	 */
	public static function handle(): void {
		$keys = [
			'lforms_addon',
			'lforms_addon_action',
			'lforms_addon_nonce',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The shared native command verifies the exact activation/add-on nonce before writing.
		$result = self::activate( wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) ) );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => wp_strip_all_tags( $result->get_error_message() ) ], 400 );
		}

		wp_send_json_success();
	}
}
