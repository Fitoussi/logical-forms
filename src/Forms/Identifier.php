<?php
/**
 * Type normalization for form-local identifier arguments.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the integer or string identity intact before domain validation.
 *
 * @internal
 */
final class Identifier {

	/**
	 * Match weak PHP coercion for integer-or-string identifier parameters.
	 *
	 * @param mixed $id Supplied identifier.
	 *
	 * @return int|string Identifier before domain validation.
	 * @throws \TypeError If the identifier cannot be used as an integer or string.
	 */
	public static function coerce( $id ) {
		if ( is_int( $id ) || is_string( $id ) ) {
			return $id;
		}

		if ( is_bool( $id ) ) {
			return (int) $id;
		}

		if ( is_float( $id ) ) {
			return $id >= PHP_INT_MIN && $id < - (float) PHP_INT_MIN ? (int) $id : (string) $id;
		}

		if ( is_object( $id ) && method_exists( $id, '__toString' ) ) {
			return (string) $id;
		}

		throw new \TypeError( 'A form-local identifier must be an integer or string.' );
	}
}
