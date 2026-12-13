<?php
/**
 * Exact first-party request checks for guest account operations.
 *
 * @package LogicalForms\Submissions
 */

namespace LogicalForms\Submissions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Browser intent is separate from attempt credentials and native account state.
 */
final class Origin {

	/**
	 * Reject unverifiable browser account effects before any account write.
	 *
	 * @return true|\WP_Error Verified origin or a bounded failure.
	 */
	public static function verify() {
		$target = self::normalize( home_url( '/' ), false );
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict parsing below rejects invalid evidence; URL sanitization must not turn it into a valid origin.
		$origin = isset( $_SERVER['HTTP_ORIGIN'] ) ? wp_unslash( $_SERVER['HTTP_ORIGIN'] ) : null;
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Normalize and compare actual header evidence, never a posted referer.
		$referer = isset( $_SERVER['HTTP_REFERER'] ) ? wp_unslash( $_SERVER['HTTP_REFERER'] ) : null;
		$source  = null !== $origin ? self::normalize( $origin, true ) : self::normalize( $referer, false );
		$method  = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );

		if ( 'POST' !== $method || '' === $target || '' === $source || ! hash_equals( $target, $source ) || ( null !== $referer && ! hash_equals( $target, self::normalize( $referer, false ) ) ) ) {
			return new \WP_Error( 'logical_forms_account_origin', __( 'Open this form on the site and submit it again. The account request could not be verified.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		return true;
	}

	/**
	 * Compare exact scheme, host and effective port without trusting posted URLs.
	 *
	 * @param mixed $url Browser header or configured site URL.
	 * @param bool  $origin Whether only an origin, without path/query, is allowed.
	 * @return string Normalized origin, or empty for malformed/opaque evidence.
	 */
	private static function normalize( $url, bool $origin ): string {
		if ( ! is_string( $url ) || '' === $url || preg_match( '/[\s\\\\]/', $url ) ) {
			return '';
		}

		$parts   = wp_parse_url( $url );
		$schemes = [
			'http',
			'https',
		];

		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ), $schemes, true ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}

		if ( $origin && ( ! empty( $parts['path'] ) || isset( $parts['query'] ) || isset( $parts['fragment'] ) ) ) {
			return '';
		}

		$scheme = strtolower( $parts['scheme'] );
		$port   = $parts['port'] ?? ( 'https' === $scheme ? 443 : 80 );
		return $scheme . '://' . strtolower( $parts['host'] ) . ':' . $port;
	}
}
