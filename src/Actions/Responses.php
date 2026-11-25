<?php
/**
 * Bounded response validation shared by providers, filters and transport.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep rich messages passive and static navigation explicit.
 */
final class Responses {

	/**
	 * Retain the existing generic acceptance response.
	 *
	 * @return array Plain-text fallback.
	 */
	public static function fallback(): array {
		return [
			'type'       => 'message',
			'format'     => 'text',
			'appearance' => 'plain',
			'message'    => __( 'Thank you. Your submission has been received.', 'logical-forms' ),
		];
	}

	/**
	 * Bound rich message storage and resolved output without the old small textarea cap.
	 *
	 * @var int
	 */
	public const MAX_MESSAGE_BYTES = 65536;

	/**
	 * Match ordinary WordPress post-content markup and attribute filtering.
	 *
	 * @return array Allowed HTML tags and attributes.
	 */
	public static function tags(): array {
		return wp_kses_allowed_html( 'post' );
	}

	/**
	 * Check an administrator-configured absolute static URL without rewriting it.
	 *
	 * @param mixed $url Candidate destination.
	 *
	 * @return bool Whether navigation is supported and header-safe.
	 */
	public static function url( $url ): bool {
		if ( ! is_string( $url ) || strlen( $url ) > 2048 || preg_match( '/[\x00-\x20\x7f{}\\\\]/', $url ) || preg_match( '/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $url ) ) {
			return false;
		}

		$parts           = wp_parse_url( $url );
		$allowed_schemes = [
			'http',
			'https',
		];

		return is_array( $parts ) && in_array( strtolower( $parts['scheme'] ?? '' ), $allowed_schemes, true ) && ! empty( $parts['host'] ) && ! isset( $parts['user'], $parts['pass'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) && esc_url_raw(
			$url,
			[
				'http',
				'https',
			]
		) === $url;
	}

	/**
	 * Resolve only publicly viewable, unprotected published WordPress pages.
	 *
	 * @param mixed $id Native page identity.
	 *
	 * @return string|false Current safe permalink.
	 */
	public static function page( $id ) {
		$post = is_int( $id ) && $id > 0 ? get_post( $id ) : null;

		if ( ! $post || 'page' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) {
			return false;
		}

		$url = get_permalink( $post );
		return self::url( $url ) ? $url : false;
	}

	/**
	 * Validate a final provider/filter descriptor, supporting plain and HTML messages.
	 *
	 * @param mixed $response Provider/filter result.
	 *
	 * @return array|\WP_Error Safe native response or failure.
	 */
	public static function validate( $response ) {
		if ( ! is_array( $response ) ) {
			return Storage::error( 'logical_forms_response', __( 'Invalid confirmation response.', 'logical-forms' ), 400 );
		}

		$allowed_response_keys = [
			'type',
			'url',
		];

		if ( 'redirect' === ( $response['type'] ?? null ) && ! array_diff( array_keys( $response ), $allowed_response_keys ) && self::url( $response['url'] ?? null ) ) {
			return $response;
		}

		$message                 = $response['message'] ?? null;
		$format                  = $response['format'] ?? null;
		$appearance              = array_key_exists( 'appearance', $response ) ? $response['appearance'] : 'plain';
		$allowed_response_keys_2 = [
			'type',
			'message',
			'format',
			'appearance',
		];
		$allowed_formats         = [
			'text',
			'html',
		];
		$allowed_appearances     = [
			'plain',
			'notice',
		];

		if (
			'message' !== ( $response['type'] ?? null )
			|| array_diff( array_keys( $response ), $allowed_response_keys_2 )
			|| ! is_string( $message )
			|| strlen( $message ) > ( 'html' === $format ? self::MAX_MESSAGE_BYTES : 4000 )
			|| 1 !== preg_match( '//u', $message )
			|| ! in_array( $format, $allowed_formats, true )
			|| ! in_array( $appearance, $allowed_appearances, true )
		) {
			return Storage::error( 'logical_forms_response', __( 'Invalid confirmation response.', 'logical-forms' ), 400 );
		}

		$message = 'html' === $format ? wp_kses(
			$message,
			self::tags(),
			wp_allowed_protocols()
		) : sanitize_textarea_field( $message );

		if ( '' === trim( wp_strip_all_tags( $message ) ) && ! ( 'html' === $format && preg_match( '/<img\b/i', $message ) ) ) {
			return Storage::error( 'logical_forms_response', __( 'Enter a confirmation message.', 'logical-forms' ), 400 );
		}

		return [
			'type'       => 'message',
			'format'     => $format,
			'appearance' => $appearance,
			'message'    => $message,
		];
	}
}
