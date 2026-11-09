<?php
/**
 * Cloudflare Turnstile public options and server-side verification.
 *
 * @package LogicalForms\Captcha
 */

namespace LogicalForms\Captcha;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Redeem Cloudflare tokens through its fixed HTTPS verification endpoint.
 */
final class Turnstile implements Provider {

	/**
	 * Recognize official dummy credentials without a production verification bypass.
	 *
	 * @param array $settings Provider credentials.
	 *
	 * @return bool Whether either key is a documented development key.
	 */
	public static function test_keys( array $settings ): bool {
		$site_keys   = [
			'1x00000000000000000000AA',
			'2x00000000000000000000AB',
			'1x00000000000000000000BB',
			'2x00000000000000000000BB',
			'3x00000000000000000000FF',
		];
		$secret_keys = [
			'1x0000000000000000000000000000000AA',
			'2x0000000000000000000000000000000AA',
			'3x0000000000000000000000000000000AA',
		];
		return in_array( $settings['site_key'], $site_keys, true ) || in_array( $settings['secret_key'], $secret_keys, true );
	}

	/**
	 * Permit official test keys only in explicitly nonproduction environments.
	 *
	 * @return bool Local or development environment.
	 */
	public static function development(): bool {
		$environments = [ 'local', 'development' ];
		return in_array( wp_get_environment_type(), $environments, true );
	}

	/**
	 * Provide only site key, presentation and the expected form action to JavaScript.
	 *
	 * @param array $options Field widget options.
	 *
	 * @return array Public options.
	 */
	public function public_options( array $options ): array {
		$settings = Settings::get();
		return [
			'sitekey' => $settings['site_key'],
			'theme'   => 'inherit' === ( $options['theme'] ?? 'inherit' ) ? $settings['theme'] : $options['theme'],
			'size'    => $options['size'] ?? 'flexible',
			'action'  => $options['action'],
		];
	}

	/**
	 * Redeem through the fixed HTTPS endpoint, with stable retry identity.
	 *
	 * @param string $token Unstored browser token.
	 * @param array  $context Expected action, retry identity and signed attempt details for public forms.
	 *
	 * @return true|\WP_Error Verification result.
	 */
	public function verify( string $token, array $context ) {
		$settings = Settings::get();
		$testing  = self::test_keys( $settings );

		if ( $testing && ! self::development() ) {
			return $this->error( 'configuration' );
		}

		if ( '' === $token || strlen( $token ) > 2048 ) {
			return $this->error( 'missing' );
		}

		if ( isset( $context['attempt_key'], $context['attempt_expires'] ) ) {
			$reserved = AttemptBudget::reserve( $context['attempt_key'], $context['attempt_expires'] );

			if ( true !== $reserved ) {
				return $this->error( null === $reserved ? 'service' : 'attempt_limit' );
			}
		}

		$hash     = hash_hmac( 'sha256', $context['identity'] . '|' . $token, wp_salt( 'nonce' ) );
		$uuid     = substr( $hash, 0, 8 ) . '-' . substr( $hash, 8, 4 ) . '-4' . substr( $hash, 13, 3 ) . '-8' . substr( $hash, 17, 3 ) . '-' . substr( $hash, 20, 12 );
		$response = wp_remote_post(
			'https://challenges.cloudflare.com/turnstile/v0/siteverify',
			[
				'timeout'     => 8,
				'redirection' => 0,
				'body'        => [
					'secret'          => $settings['secret_key'],
					'response'        => $token,
					'idempotency_key' => $uuid,
				],
			]
		);

		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return $this->error( 'service' );
		}

		$result = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $result ) || ! is_bool( $result['success'] ?? null ) ) {
			return $this->error( 'service' );
		}

		if ( ! $result['success'] ) {
			$configuration_errors = [ 'missing-input-secret', 'invalid-input-secret' ];

			if ( array_intersect( $configuration_errors, (array) ( $result['error-codes'] ?? [] ) ) ) {
				return $this->error( 'configuration' );
			}

			return $this->error( 'invalid' );
		}

		// Official dummy responses do not carry real widget context. Cloudflare's
		// live test endpoint may also omit action and return example.com. This
		// exception is limited to official credentials in a development environment.
		if ( $testing && 'XXXX.DUMMY.TOKEN.XXXX' === $token ) {
			return true;
		}

		$host            = wp_parse_url( home_url(), PHP_URL_HOST );
		$action          = $context['action'];
		$hosts           = apply_filters( 'logical_forms_captcha_hostnames', [ $host ] );
		$received_action = $result['action'] ?? null;

		if ( ! is_array( $hosts ) || ! in_array( $result['hostname'] ?? null, $hosts, true ) || $action !== $received_action ) {
			return $this->error( 'context' );
		}

		return true;
	}

	/**
	 * Map provider failures to safe messages without returning provider payloads.
	 *
	 * @param string $reason Bounded reason code.
	 *
	 * @return \WP_Error Safe error.
	 */
	private function error( string $reason ): \WP_Error {
		$message = 'service' === $reason ? __( 'Verification could not be completed. Please try again.', 'logical-forms' ) : __( 'Please complete verification and try again.', 'logical-forms' );

		if ( 'configuration' === $reason ) {
			$message = __( 'Verification is unavailable. Please contact the site administrator.', 'logical-forms' );
		} elseif ( 'attempt_limit' === $reason ) {
			$message = __( 'Verification cannot continue for this form attempt. Reopen the form page to try again.', 'logical-forms' );
		}

		return new \WP_Error( 'logical_forms_captcha_' . $reason, $message );
	}
}
