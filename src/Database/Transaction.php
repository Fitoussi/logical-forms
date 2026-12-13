<?php
/**
 * Owned transaction boundaries for related form and entry writes.
 *
 * @package LogicalForms\Database
 */

namespace LogicalForms\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Transaction state must be read from the current connection.

/**
 * Refuse an ambient transaction rather than committing another caller's work.
 */
final class Transaction {

	/**
	 * Check the current connection before starting a transaction or installing tables.
	 *
	 * @return bool Whether the caller can take ownership of a new transaction.
	 */
	public static function connection_is_idle(): bool {
		global $wpdb;

		if ( $wpdb instanceof \WP_SQLite_DB ) {
			if ( ! is_callable( [ $wpdb, 'get_driver' ] ) ) {
				return false;
			}

			try {
				$driver = $wpdb->get_driver();

				if ( ! is_callable( [ $driver, 'inTransaction' ] ) || ! is_callable( [ $driver, 'get_sqlite_pdo' ] ) || $driver->inTransaction() ) {
					return false;
				}

				// Older PDO versions cannot reliably detect a BEGIN issued directly as SQL.
				$pdo = $driver->get_sqlite_pdo();
				return $pdo->beginTransaction() && $pdo->rollBack();
			} catch ( \Throwable $error ) {
				return false;
			}
		}

		if ( '1' !== (string) $wpdb->get_var( 'SELECT @@session.autocommit' ) ) {
			return false;
		}

		// MySQL refuses this statement in an open transaction without committing it.
		$previous = $wpdb->suppress_errors();
		$idle     = $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' );
		$wpdb->suppress_errors( $previous );
		return false !== $idle;
	}

	/**
	 * Start a short transaction on the current connection.
	 *
	 * SET TRANSACTION fails inside an active MySQL/MariaDB transaction. Unlike
	 * START TRANSACTION alone, it cannot implicitly commit the caller's work.
	 *
	 * @return true|\WP_Error Connection or transaction state failure.
	 */
	public static function begin() {
		global $wpdb;

		if ( ! self::connection_is_idle() || false === $wpdb->query( 'START TRANSACTION' ) ) {
			return self::error();
		}

		return true;
	}

	/**
	 * Commit only the transaction opened by the calling service.
	 *
	 * @return bool Whether the server acknowledged commit.
	 */
	public static function commit(): bool {
		global $wpdb;
		return false !== $wpdb->query( 'COMMIT' );
	}

	/**
	 * Roll back an owned failed transaction.
	 *
	 * @return void
	 */
	public static function rollback(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK' );
	}

	/**
	 * Avoid leaking SQL, database names or personal data.
	 *
	 * @return \WP_Error Safe storage error.
	 */
	private static function error(): \WP_Error {
		return new \WP_Error(
			'logical_forms_entry_storage',
			__( 'Transactional storage is unavailable or another transaction is active. No changes were made.', 'logical-forms' ),
			[
				'status' => 503,
			]
		);
	}
}
