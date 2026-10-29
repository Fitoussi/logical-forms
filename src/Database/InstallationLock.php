<?php
/**
 * Guard current-schema installation against overlapping or ambient transactions.
 *
 * @package LogicalForms\Database
 */

namespace LogicalForms\Database;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Installer advisory locks and transaction-state checks.

/**
 * Serialize current-schema installation without implicitly committing caller work.
 *
 * @internal
 */
final class InstallationLock {

	/**
	 * Name the advisory lock for this database and WordPress site prefix.
	 *
	 * @return string Bounded database lock identity.
	 */
	private static function lock_name(): string {
		global $wpdb;
		return 'logical_forms_schema_' . substr( hash( 'sha256', $wpdb->dbname . '|' . $wpdb->prefix ), 0, 40 );
	}

	/**
	 * Refuse ambient transactions before DDL can implicitly commit them.
	 *
	 * @return true|\WP_Error Lock acquired or safe retryable failure.
	 */
	public static function acquire() {
		global $wpdb;

		if ( '1' !== (string) $wpdb->get_var( 'SELECT @@session.autocommit' ) ) {
			return self::error();
		}

		// SET TRANSACTION fails inside an active transaction without committing it.
		$previous = $wpdb->suppress_errors();
		$idle     = $wpdb->query( 'SET TRANSACTION ISOLATION LEVEL READ COMMITTED' );
		$wpdb->suppress_errors( $previous );

		if ( false === $idle || '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', self::lock_name() ) ) ) {
			return self::error();
		}

		return true;
	}

	/**
	 * Release only the installation lock held by this connection.
	 *
	 * @return void
	 */
	public static function release(): void {
		global $wpdb;
		$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock_name() ) );
	}

	/**
	 * Return bounded diagnostics without exposing database errors.
	 *
	 * @return \WP_Error Installation error.
	 */
	private static function error(): \WP_Error {
		return new \WP_Error(
			'logical_forms_installation_lock',
			__( 'The Logical Forms database installation is busy, unavailable, or inside another transaction. No schema changes were started. Please retry.', 'logical-forms' ),
			[
				'status' => 503,
			]
		);
	}
}
