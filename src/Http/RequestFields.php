<?php
/**
 * Read named fields from WordPress-slashed browser requests.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preserve exact submitted strings for the consuming handler's validation.
 */
final class RequestFields {

	/**
	 * Read one query string without coercing arrays or missing fields.
	 *
	 * @param string $name Query field used by the handler.
	 * @return string|null Unslashed value when present as a string.
	 */
	public static function query( string $name ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The caller validates the selected field, including exact bearer keys.
		return isset( $_GET[ $name ] ) && is_string( $_GET[ $name ] ) ? wp_unslash( $_GET[ $name ] ) : null;
	}

	/**
	 * Read one submitted string without altering commands or proofs.
	 *
	 * @param string $name POST field used by the handler.
	 * @return string|null Unslashed value when present as a string.
	 */
	public static function post( string $name ): ?string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The handler verifies its action and validates the value according to its purpose.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? wp_unslash( $_POST[ $name ] ) : null;
	}

	/**
	 * Read a named query string using WordPress text sanitization.
	 *
	 * @param string $name Field used by the handler.
	 * @return string Sanitized text or an empty string for a missing or non-string value.
	 */
	public static function query_text( string $name ): string {
		$value = self::query( $name );
		return null === $value ? '' : sanitize_text_field( $value );
	}

	/**
	 * Read a named POST string using WordPress text sanitization.
	 *
	 * @param string $name Field used by the handler.
	 * @return string Sanitized text or an empty string for a missing or non-string value.
	 */
	public static function post_text( string $name ): string {
		$value = self::post( $name );
		return null === $value ? '' : sanitize_text_field( $value );
	}

	/**
	 * Read one POST nonce as normalized text for the caller to verify.
	 *
	 * @param string $name Nonce field used by the handler.
	 * @return string Nonce text or an empty string.
	 */
	public static function post_nonce( string $name = '_wpnonce' ): string {
		return self::post_text( $name );
	}
}
