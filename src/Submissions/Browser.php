<?php
/**
 * Browser-bound, expiring submission context without shared guest nonces.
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
	 * Host-only browser session cookie, shared by forms on this site.
	 *
	 * @var string
	 */
	public const COOKIE = 'lforms_browser';

	/**
	 * Prevent shared form HTML from caching a visitor's credentials.
	 *
	 * @return void
	 */
	public static function no_cache(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}

		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * Establish the browser cookie before theme output starts.
	 *
	 * @return bool Whether credentials can be issued for this response.
	 */
	public static function start(): bool {
		self::no_cache();

		if ( self::session() ) {
			return true;
		}

		if ( headers_sent() ) {
			return false;
		}

		$session = bin2hex( random_bytes( 32 ) );
		$set     = setcookie(
			self::COOKIE,
			$session,
			[
				'expires'  => 0,
				'path'     => '/',
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			]
		);

		if ( $set ) {
			$_COOKIE[ self::COOKIE ] = $session;
		}

		return $set;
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
			! self::session()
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
	 * Derive a site/actor/browser-scoped attempt hash without storing the secret.
	 *
	 * @param string $attempt Verified attempt identity.
	 *
	 * @return string Hashed request identity.
	 */
	public static function key( string $attempt ): string {
		return hash_hmac( 'sha256', get_current_blog_id() . '|' . self::binding() . '|' . $attempt, wp_salt( 'nonce' ) );
	}

	/**
	 * Bind a short-lived receipt to this browser without putting field values in URLs.
	 *
	 * @param string $receipt Random receipt secret.
	 *
	 * @return string Transient identity.
	 */
	public static function receipt_key( string $receipt ): string {
		return 'lforms_receipt_' . self::key( $receipt );
	}

	/**
	 * Read only a well-formed browser cookie.
	 *
	 * @return string Session secret or empty string.
	 */
	private static function session(): string {
		$value = isset( $_COOKIE[ self::COOKIE ] ) && is_string( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return is_string( $value ) && preg_match( '/^[a-f0-9]{64}$/D', $value ) ? $value : '';
	}

	/**
	 * Include authenticated WordPress sessions as well as the guest cookie.
	 *
	 * @return string Private signature context.
	 */
	private static function binding(): string {
		return self::session() . '|' . get_current_user_id() . '|' . wp_get_session_token();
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
	 * Return a safe refresh message without exposing credential details.
	 *
	 * @return \WP_Error Token failure.
	 */
	private static function error(): \WP_Error {
		return Storage::error( 'logical_forms_submission_token', __( 'Your form session expired or could not be verified. Review the form and submit again.', 'logical-forms' ), 403 );
	}
}
