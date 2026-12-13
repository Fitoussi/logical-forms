<?php
/**
 * Literal entry comparisons on SQLite.
 *
 * @package LogicalForms\Database
 */

namespace LogicalForms\Database;

use LogicalForms\Conditions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep Unicode matching in SQL so counts and pagination use the same predicate.
 *
 * @internal
 */
final class SQLiteText {

	/**
	 * Register only on the active SQLite connection.
	 *
	 * @param bool $unicode Whether the comparison needs the case-fold map.
	 *
	 * @return bool Whether the comparison function is available.
	 */
	public static function register( bool $unicode ): bool {
		global $wpdb;

		try {
			if ( $unicode ) {
				Conditions::case_fold_map();
			}

			$pdo = $wpdb->get_driver()->get_sqlite_pdo();
			return $pdo->sqliteCreateFunction( 'logical_forms_text_match', [ self::class, 'matches' ], 4 );
		} catch ( \Throwable $failure ) {
			return false;
		}
	}

	/**
	 * Fold case only for default matches. Strict matches compare the original bytes.
	 *
	 * @param string|null $text Stored index value.
	 * @param string      $value Validated literal query value.
	 * @param string      $compare Allowlisted comparison.
	 * @param bool        $strict Whether to compare complete bytes.
	 *
	 * @return int SQLite predicate result.
	 */
	public static function matches( $text, string $value, string $compare, bool $strict ): int {
		if ( ! is_string( $text ) ) {
			return 0;
		}

		if ( ! $strict ) {
			$map   = Conditions::case_fold_map();
			$text  = strtr( $text, $map );
			$value = strtr( $value, $map );

			if ( '=' === $compare ) {
				return (int) ( rtrim( $text, ' ' ) === rtrim( $value, ' ' ) );
			}
		}

		if ( '=' === $compare ) {
			return (int) ( $text === $value );
		}

		if ( 'contains' === $compare ) {
			return (int) str_contains( $text, $value );
		}

		return (int) str_starts_with( $text, $value );
	}
}
