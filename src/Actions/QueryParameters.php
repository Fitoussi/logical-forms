<?php
/**
 * Bounded confirmation query templates and value-safe URL assembly.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep destination URLs static while expanding explicitly configured query values.
 *
 * @internal
 */
final class QueryParameters {

	/**
	 * Bound administrator-authored query templates independently of resolved URLs.
	 *
	 * @var int
	 */
	public const MAX_BYTES = 2048;

	/**
	 * Validate and split pairs without PHP's key normalization or input truncation.
	 *
	 * @param mixed $query Optional query template.
	 *
	 * @return array|\WP_Error Ordered decoded keys and raw value templates.
	 */
	private static function pairs( $query ) {
		if ( ! is_string( $query ) || strlen( $query ) > self::MAX_BYTES || 1 !== preg_match( '//u', $query ) || preg_match( '/[\x00-\x1f\x7f]/', $query ) ) {
			return self::invalid();
		}

		$query = str_starts_with( $query, '?' ) ? substr( $query, 1 ) : $query;

		if ( '' === $query ) {
			return [];
		}

		$parts = explode( '&', $query );

		if ( count( $parts ) > 50 ) {
			return self::invalid();
		}

		$pairs = [];

		foreach ( $parts as $part ) {
			$pair  = explode( '=', $part, 2 );
			$key   = urldecode( $pair[0] );
			$value = $pair[1] ?? '';

			if ( '' === $key || strlen( $key ) > 128 || 1 !== preg_match( '//u', $key ) || preg_match( '/[\x00-\x1f\x7f{}]/', $key ) ) {
				return self::invalid();
			}

			$decoded = urldecode( $value );

			if ( 1 !== preg_match( '//u', $decoded ) || preg_match( '/[\x00-\x1f\x7f]/', $decoded ) ) {
				return self::invalid();
			}

			$pairs[] = [
				'key'   => $key,
				'value' => $value,
			];
		}

		return $pairs;
	}

	/**
	 * Expand raw tags separately from already-encoded static text.
	 *
	 * @param string   $template Value template.
	 * @param callable $resolve Canonical plain-text tag resolver.
	 *
	 * @return string Decoded value, ready for one RFC 3986 encoding pass.
	 */
	private static function value( string $template, callable $resolve ): string {
		$parts        = preg_split( '/(\{[^{}]*\})/', $template, -1, PREG_SPLIT_DELIM_CAPTURE );
		$value        = '';
		$allowed_tags = [
			'form_title',
			'entry_id',
		];

		foreach ( $parts as $part ) {
			$tag    = str_starts_with( $part, '{' ) ? substr( $part, 1, -1 ) : '';
			$id     = str_starts_with( $tag, 'field:' ) ? substr( $tag, 6 ) : '';
			$known  = in_array( $tag, $allowed_tags, true ) || ( ctype_digit( $id ) && FieldIds::valid( (int) $id ) && (string) (int) $id === $id );
			$value .= $known ? $resolve( $tag ) : urldecode( $part );
		}

		return $value;
	}

	/**
	 * Preserve unrelated URL parameters/fragments; explicit keys replace old keys.
	 *
	 * Duplicate new keys and bracket notation remain ordered pairs. A submitted
	 * value cannot inject another parameter, fragment, hostname or merge tag.
	 *
	 * @param string   $url Validated static destination URL.
	 * @param mixed    $query Optional query template.
	 * @param callable $resolve Canonical plain-text tag resolver.
	 *
	 * @return string|\WP_Error Final bounded safe URL.
	 */
	public static function append( string $url, $query, callable $resolve ) {
		$pairs = self::pairs( $query );

		if ( is_wp_error( $pairs ) || ! Responses::url( $url ) ) {
			return self::invalid();
		}

		if ( ! $pairs ) {
			return $url;
		}

		$fragment = explode( '#', $url, 2 );
		$target   = explode( '?', $fragment[0], 2 );
		$keys     = array_column( $pairs, 'key' );
		$encoded  = [];

		foreach ( isset( $target[1] ) && '' !== $target[1] ? explode( '&', $target[1] ) : [] as $part ) {
			$key = urldecode( explode( '=', $part, 2 )[0] );

			if ( ! in_array( $key, $keys, true ) ) {
				$encoded[] = $part;
			}
		}

		foreach ( $pairs as $pair ) {
			$value = self::value( $pair['value'], $resolve );

			if ( 1 !== preg_match( '//u', $value ) || preg_match( '/[\x00-\x1f\x7f]/', $value ) ) {
				return self::invalid();
			}

			$encoded[] = rawurlencode( $pair['key'] ) . '=' . rawurlencode( $value );
		}

		$result = $target[0] . '?' . implode( '&', $encoded ) . ( isset( $fragment[1] ) ? '#' . $fragment[1] : '' );
		return Responses::url( $result ) ? $result : self::invalid();
	}

	/**
	 * Report a safe configuration/assembly error without echoing answer data.
	 *
	 * @return \WP_Error Bounded error.
	 */
	private static function invalid(): \WP_Error {
		return Storage::error( 'logical_forms_confirmation_query', __( 'Check the query parameters. Use parameter names with values, such as reference={entry_id}.', 'logical-forms' ), 400 );
	}
}
