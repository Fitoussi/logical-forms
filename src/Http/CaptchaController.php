<?php
/**
 * Protected saved-configuration verification test.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

use LogicalForms\Captcha\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep setup verification independent of visitor entry acceptance.
 */
final class CaptchaController {

	/**
	 * Register through the central REST bootstrap.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			Routes::API_NAMESPACE,
			'/captcha/test',
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => [ $this, 'permission' ],
				'callback'            => [ $this, 'handle' ],
			]
		);
	}

	/**
	 * Require authenticated administrator permissions and the cookie REST nonce.
	 *
	 * @param \WP_REST_Request $request Current request.
	 *
	 * @return bool Whether setup testing is allowed.
	 */
	public function permission( \WP_REST_Request $request ): bool {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		return current_user_can( 'manage_options' ) && is_string( $nonce ) && (bool) wp_verify_nonce( sanitize_text_field( $nonce ), 'wp_rest' );
	}

	/**
	 * Redeem against saved keys and return a safe outcome only.
	 *
	 * @param \WP_REST_Request $request Test token.
	 *
	 * @return \WP_REST_Response|\WP_Error Setup outcome.
	 */
	public function handle( \WP_REST_Request $request ) {
		$token = $request->get_param( 'token' );

		if ( ! is_string( $token ) || strlen( $token ) > 2048 ) {
			return new \WP_Error( 'logical_forms_captcha_token', __( 'Complete verification before testing.', 'logical-forms' ), [ 'status' => 400 ] );
		}

		$provider = Settings::provider();
		$result   = is_wp_error( $provider ) ? $provider : $provider->verify(
			$token,
			[
				'action'   => 'logical_forms_setup',
				'identity' => 'setup|' . get_current_user_id() . '|' . wp_get_session_token(),
			]
		);

		if ( true !== $result ) {
			return is_wp_error( $result ) ? $result : new \WP_Error( 'logical_forms_captcha_invalid', __( 'Verification failed.', 'logical-forms' ) );
		}

		return new \WP_REST_Response( [ 'message' => __( 'Configuration verified successfully.', 'logical-forms' ) ], 200, [ 'Cache-Control' => 'no-store' ] );
	}
}
