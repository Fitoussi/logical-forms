<?php
/**
 * Native field value shapes shared by fields, entry storage and retry identities.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep native field values independent of mutable field configuration.
 */
final class Values {

	/**
	 * Validate strings, selection lists and bounded native structured maps.
	 *
	 * @param mixed $value Candidate native field value.
	 *
	 * @return bool Whether the supported shape is intact.
	 */
	public static function valid( $value ): bool {
		if ( is_string( $value ) ) {
			return 1 === preg_match( '//u', $value );
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		if ( ! array_is_list( $value ) ) {
			return self::json_value( $value );
		}

		foreach ( $value as $item ) {
			if ( ! is_string( $item ) || 1 !== preg_match( '//u', $item ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Check a provider's declared field value shape after normalization.
	 *
	 * @param mixed  $value Normalized field value.
	 * @param string $type Declared value type.
	 *
	 * @return bool Whether the field value matches the declaration.
	 */
	public static function matches( $value, string $type ): bool {
		if ( ! self::valid( $value ) ) {
			return false;
		}

		if ( 'object' === $type ) {
			return is_array( $value ) && ( [] === $value || ! array_is_list( $value ) );
		}

		return ( 'string' === $type && is_string( $value ) ) || ( 'string_list' === $type && is_array( $value ) && array_is_list( $value ) );
	}

	/**
	 * Check JSON-native trees without executing objects or provider code.
	 *
	 * @param mixed $value Native node.
	 * @param int   $depth Current nesting depth.
	 *
	 * @return bool Whether the tree is bounded and encodable.
	 */
	private static function json_value( $value, int $depth = 0 ): bool {
		if ( $depth > 16 ) {
			return false;
		}

		if ( is_array( $value ) ) {
			if ( count( $value ) > 1000 ) {
				return false;
			}

			foreach ( $value as $key => $item ) {
				if ( ( is_string( $key ) && 1 !== preg_match( '//u', $key ) ) || ! self::json_value( $item, $depth + 1 ) ) {
					return false;
				}
			}

			return true;
		}

		return null === $value || is_bool( $value ) || is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) || ( is_string( $value ) && 1 === preg_match( '//u', $value ) );
	}

	/**
	 * Preserve existing selection identity while ordering map keys recursively.
	 *
	 * @param string|array $value Structurally valid field value.
	 *
	 * @return string|array Provider-independent request identity.
	 */
	public static function fingerprint( $value ) {
		if ( ! is_array( $value ) ) {
			return $value;
		}

		return array_is_list( $value ) ? self::selection( $value ) : self::ordered_map( $value );
	}

	/**
	 * Sort named keys while retaining ordered nested list elements and duplicates.
	 *
	 * @param array $value Valid native container.
	 *
	 * @return array Ordered native tree.
	 */
	private static function ordered_map( array $value ): array {
		if ( ! array_is_list( $value ) ) {
			ksort( $value, SORT_STRING );
		}

		foreach ( $value as $key => $item ) {
			if ( is_array( $item ) ) {
				$value[ $key ] = self::ordered_map( $item );
			}
		}

		return $value;
	}

	/**
	 * Canonicalize selection identity independently of choice display order.
	 *
	 * @param array $values Valid flat string list.
	 *
	 * @return array Deduplicated, bytewise ordered string list.
	 */
	public static function selection( array $values ): array {
		$values = array_values( array_unique( $values, SORT_STRING ) );
		sort( $values, SORT_STRING );
		return $values;
	}

	/**
	 * Count actual text bytes inside an already validated native field value.
	 *
	 * @param string|array $value Native field value.
	 *
	 * @return int Combined string bytes.
	 */
	public static function bytes( $value ): int {
		if ( is_array( $value ) && ! array_is_list( $value ) ) {
			return strlen( (string) wp_json_encode( $value ) );
		}

		return is_array( $value ) ? array_sum( array_map( 'strlen', $value ) ) : strlen( $value );
	}

	/**
	 * Retain readable raw values when the registered formatter is unavailable.
	 *
	 * @param mixed $value Stored field value.
	 *
	 * @return string Plain text for destination-owned escaping.
	 */
	public static function text( $value ): string {
		if ( self::valid( $value ) && is_array( $value ) && ! array_is_list( $value ) ) {
			return (string) wp_json_encode( $value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		}

		return self::valid( $value ) ? ( is_array( $value ) ? implode( ', ', $value ) : $value ) : '';
	}
}
