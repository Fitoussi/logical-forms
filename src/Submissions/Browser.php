<?php
/**
 * Expiring attempt credentials and native signed-in session binding.
 *
 * @package LogicalForms\Submissions
 */

namespace LogicalForms\Submissions;

use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep browser credentials out of field value filters and public entry APIs.
 *
 * @internal
 */
final class Browser {

	/**
	 * Retired cookie identifier, retained for diagnostics and negative tests only.
	 *
	 * No runtime path reads or issues this cookie.
	 *
	 * @var string
	 */
	public const COOKIE = 'lforms_browser';

	/**
	 * Extract signed request metadata from the single public form envelope.
	 *
	 * @param array $input Native logical_forms body.
	 *
	 * @return array Browser controls, without field or navigation values.
	 */
	public static function controls( array $input ): array {
		$keys = [ 'form_id', 'version', 'attempt', 'expires', 'preview', 'token', 'complete', 'website' ];
		return array_intersect_key( $input, array_flip( $keys ) );
	}

	/**
	 * Prevent shared form HTML from caching a visitor's credentials.
	 *
	 * @return void
	 */
	public static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared page-cache convention; a plugin-prefixed name would not be recognized by caching integrations.
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * Keep private responses and authenticated markup out of shared caches.
	 *
	 * @return bool Whether the current native actor can issue controls.
	 */
	public static function start(): bool {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Only exact POST matches; no raw value is used or emitted.
		if ( is_user_logged_in() || 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			self::no_cache();
		}

		return '' !== self::binding();
	}

	/**
	 * Mint independent, signed credentials for this form instance.
	 *
	 * @param array $form Public form identity/version.
	 * @param bool  $preview Whether this request starts in the authorized saved-form preview.
	 *
	 * @return array|\WP_Error Native hidden controls or refresh notice.
	 */
	public static function issue( array $form, bool $preview = false ) {
		self::no_cache();
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );

		if ( ! is_user_logged_in() && 'POST' !== $method ) {
			return self::error();
		}

		if ( ! self::start() ) {
			return self::error();
		}

		$request = [
			'form_id' => (string) $form['id'],
			'version' => (string) $form['version'],
			'attempt' => bin2hex( random_bytes( 16 ) ),
			'expires' => (string) ( time() + 2 * HOUR_IN_SECONDS ),
		];

		if ( $preview ) {
			$request['preview'] = '1';
		}

		$request['token'] = self::signature( $request );
		do_action( 'logical_forms_browser_issued', $request, $form );
		return $request;
	}

	/**
	 * Verify exact scalar controls, expiry, actor and complete POST parsing.
	 *
	 * @param array $request Unslashed browser controls, never field value values.
	 *
	 * @return array|\WP_Error Bounded verified context or rejection.
	 */
	public static function verify( array $request ) {
		$names = [
			'form_id',
			'version',
			'attempt',
			'expires',
			'token',
			'complete',
		];

		foreach ( $names as $name ) {
			if ( ! isset( $request[ $name ] ) || ! is_string( $request[ $name ] ) ) {
				return self::error();
			}
		}

		$names_2 = [
			'form_id',
			'version',
			'expires',
		];

		foreach ( $names_2 as $name ) {
			if ( ! preg_match( '/^[1-9][0-9]{0,15}$/D', $request[ $name ] ) ) {
				return self::error();
			}
		}

		$preview = $request['preview'] ?? '';

		if (
			'' === self::binding()
			|| ( '' !== $preview && '1' !== $preview )
			|| ! preg_match( '/^[a-f0-9]{32}$/D', $request['attempt'] )
			|| ! preg_match( '/^[a-f0-9]{64}$/D', $request['token'] )
			|| (int) $request['expires'] < time()
			|| (int) $request['expires'] > time() + 2 * HOUR_IN_SECONDS
			|| ! hash_equals( $request['token'], $request['complete'] )
			|| ! hash_equals( self::signature( $request ), $request['token'] )
		) {
			return self::error();
		}

		return [
			'form_id'      => (int) $request['form_id'],
			'form_version' => (int) $request['version'],
			'origin'       => 'submission',
			'user_id'      => get_current_user_id(),
			'attempt_key'  => self::key( $request['attempt'] ),
			'preview'      => '1' === $preview,
		];
	}

	/**
	 * Derive a site/actor-scoped key from a privately issued random attempt.
	 *
	 * @param string $attempt Verified attempt identity.
	 *
	 * @return string Hashed request identity.
	 */
	public static function key( string $attempt ): string {
		return hash_hmac( 'sha256', get_current_blog_id() . '|' . self::binding() . '|' . $attempt, wp_salt( 'nonce' ) );
	}

	/**
	 * Keep authenticated WordPress sessions independent of the guest cookie.
	 *
	 * @return string Mode-specific private context, or empty when unavailable.
	 */
	private static function binding(): string {
		if ( is_user_logged_in() ) {
			$token = wp_get_session_token();
			return '' !== $token ? 'user|' . get_current_user_id() . '|' . $token : '';
		}

		// REST resets the current user when its native nonce is absent. A valid
		// incoming auth cookie must not thereby become a guest registration/login.
		return wp_validate_auth_cookie( '', 'logged_in' ) ? '' : 'guest';
	}

	/**
	 * Sign only immutable transport controls and the verified browser context.
	 *
	 * @param array $request Scalar controls.
	 *
	 * @return string Signature.
	 */
	private static function signature( array $request ): string {
		// Use explicit order rather than relying on the submitted map's order.
		$data = $request['form_id'] . '|' . $request['version'] . '|' . $request['attempt'] . '|' . $request['expires'];

		if ( '1' === ( $request['preview'] ?? '' ) ) {
			$data .= '|preview';
		}

		return hash_hmac( 'sha256', get_current_blog_id() . '|' . $data . '|' . self::binding(), wp_salt( 'nonce' ) );
	}

	/**
	 * Share actionable session recovery guidance across native and AJAX failures.
	 *
	 * @return string Plain-text visitor guidance without credential details.
	 */
	public static function error_message(): string {
		return __( 'This form could not be verified or has expired. Refresh the page and try again.', 'logical-forms' );
	}

	/**
	 * Return a safe refresh message without exposing credential details.
	 *
	 * @return \WP_Error Token failure.
	 */
	private static function error(): \WP_Error {
		return Storage::error( 'logical_forms_submission_token', self::error_message(), 403 );
	}
}
