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
	 * Start a short transaction on the current connection.
	 *
	 * SET TRANSACTION fails inside an active MySQL/MariaDB transaction. Unlike
	 * START TRANSACTION alone, it cannot implicitly commit the caller's work.
	 *
	 * @return true|\WP_Error Connection or transaction state failure.
	 */
	public static function begin() {
		global $wpdb;

		if ( '1' !== (string) $wpdb->get_var( 'SELECT @@session.autocommit' ) ) {
			return self::error();
		}

		$previous = $wpdb->suppress_errors();
		$allowed  = $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' );
		$wpdb->suppress_errors( $previous );

		if ( false === $allowed || false === $wpdb->query( 'START TRANSACTION' ) ) {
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
