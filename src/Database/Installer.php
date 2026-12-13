<?php
/**
 * Versioned installation for owned form and entry storage.
 *
 * @package LogicalForms\Database
 */

namespace LogicalForms\Database;

use LogicalForms\Actions\RunStorage;
use LogicalForms\Entries\Activity;
use LogicalForms\Forms\Definition;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Installation requires live metadata and DDL on the current connection.

/**
 * Install owned form/entry tables without altering roles or sibling plugin data.
 */
final class Installer {

	/**
	 * Database structure version, independent of individual form edit versions.
	 *
	 * @var string
	 */
	const VERSION = '8';

	/**
	 * Resolve complete entry storage for the current site.
	 *
	 * @return string Owned entry table.
	 */
	public static function entries_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logical_forms_entries';
	}

	/**
	 * Resolve derived field-value storage for the current site.
	 *
	 * @return string Owned index table.
	 */
	public static function index_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logical_forms_entry_index';
	}

	/**
	 * Resolve the current site's internal note storage.
	 *
	 * @return string Owned entry notes table.
	 */
	public static function notes_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logical_forms_entry_notes';
	}

	/**
	 * List tables participating in related writes.
	 *
	 * @return array Current-site table names.
	 */
	public static function tables(): array {
		return [
			self::table(),
			self::entries_table(),
			self::index_table(),
			self::notes_table(),
			Activity::table(),
			RunStorage::table(),
		];
	}

	/**
	 * Resolve the current site's table rather than a cached multisite prefix.
	 *
	 * @return string Owned table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logical_forms_forms';
	}

	/**
	 * Defer automatic setup on AJAX requests until a regular admin visit.
	 *
	 * @return true|\WP_Error Installation outcome.
	 */
	public static function maybe_install() {
		if ( self::VERSION === get_option( 'lforms_db_version' ) ) {
			return true;
		}

		if ( wp_doing_ajax() ) {
			return new \WP_Error( 'logical_forms_storage', __( 'Form storage is not ready. Open the Forms administration screen to install it.', 'logical-forms' ), [ 'status' => 503 ] );
		}

		return self::install();
	}

	/**
	 * Complete storage setup during WordPress-authorized plugin activation.
	 *
	 * @return void
	 */
	public static function activate(): void {
		$result = self::prepare_storage();

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[
					'response'  => 503,
					'back_link' => true,
				]
			);
		}
	}

	/**
	 * Create or verify current storage without replacing existing rows.
	 *
	 * @return true|\WP_Error Installation outcome.
	 */
	public static function install() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'logical_forms_forbidden',
				__( 'You cannot install form storage.', 'logical-forms' ),
				[
					'status' => 403,
				]
			);
		}

		return self::prepare_storage();
	}

	/**
	 * Create only missing tables and record completion after checking the full schema.
	 *
	 * @return true|\WP_Error Storage outcome.
	 */
	private static function prepare_storage() {
		global $wpdb;

		if ( ! Transaction::connection_is_idle() ) {
			return new \WP_Error( 'logical_forms_installation_lock', __( 'The Logical Forms database installation is busy, unavailable, or inside another transaction. No schema changes were started. Please retry.', 'logical-forms' ), [ 'status' => 503 ] );
		}

		wp_cache_delete( 'lforms_db_version', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		$installed = (string) get_option( 'lforms_db_version', '0' );

		if ( '0' !== $installed && self::VERSION !== $installed ) {
			return new \WP_Error( 'logical_forms_storage_version', __( 'This storage version is unsupported. No schema changes were made.', 'logical-forms' ), [ 'status' => 503 ] );
		}

		$contracts = self::schema_contracts();
		$missing   = [];

		foreach ( $contracts as $table => $contract ) {
			$engine = self::table_engine( $table );

			if ( $wpdb->last_error || ( null !== $engine && 'InnoDB' !== $engine ) ) {
				return new \WP_Error( 'logical_forms_entry_storage', __( 'Logical Forms requires InnoDB storage. Existing tables were not converted.', 'logical-forms' ) );
			}

			if ( null === $engine ) {
				if ( self::VERSION === $installed ) {
					return new \WP_Error( 'logical_forms_entry_storage', __( 'Expected storage is missing. Existing data was retained.', 'logical-forms' ) );
				}

				$missing[ $table ] = true;
			} elseif ( ! self::valid_table( $table, $contract ) ) {
				return self::schema_error();
			}
		}

		foreach ( self::tables() as $table ) {
			if ( ! isset( $missing[ $table ] ) ) {
				continue;
			}

			if ( ! self::create_table( $table ) || 'InnoDB' !== self::table_engine( $table ) || ! self::valid_table( $table, $contracts[ $table ] ) ) {
				return self::schema_error();
			}
		}

		update_option( 'lforms_db_version', self::VERSION, false );
		wp_cache_delete( 'lforms_db_version', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		if ( self::VERSION !== get_option( 'lforms_db_version' ) ) {
			return new \WP_Error( 'logical_forms_storage', __( 'The storage version could not be recorded.', 'logical-forms' ), [ 'status' => 503 ] );
		}

		return true;
	}

	/**
	 * Create a missing table with its indexes. A concurrent creator can win.
	 *
	 * @param string $table Current-site table name from the schema contracts.
	 *
	 * @return bool Whether the statement succeeded.
	 */
	private static function create_table( string $table ): bool {
		global $wpdb;

		if ( self::table() === $table ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"CREATE TABLE IF NOT EXISTS %i (
						id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						title varchar(255) NOT NULL DEFAULT '',
						status varchar(20) NOT NULL DEFAULT 'active',
						schema_version int(10) unsigned NOT NULL DEFAULT %d,
						version bigint(20) unsigned NOT NULL DEFAULT 1,
						next_field_id bigint(20) unsigned NOT NULL DEFAULT 1,
						definition longtext NOT NULL,
						created_by bigint(20) unsigned NOT NULL DEFAULT 0,
						created_at datetime NOT NULL,
						updated_at datetime NOT NULL,
						PRIMARY KEY  (id),
						KEY status_updated (status,updated_at)
					) ENGINE=InnoDB",
					$table,
					Definition::VERSION
				) . ' ' . $wpdb->get_charset_collate()
			);
		}

		if ( self::entries_table() === $table ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"CREATE TABLE IF NOT EXISTS %i (
						id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						form_id bigint(20) unsigned NOT NULL,
						form_version bigint(20) unsigned NOT NULL,
						version bigint(20) unsigned NOT NULL DEFAULT 1,
						schema_version int(10) unsigned NOT NULL DEFAULT 1,
						index_version int(10) unsigned NOT NULL DEFAULT 1,
						status varchar(20) NOT NULL DEFAULT 'accepted',
						is_read tinyint(1) unsigned NOT NULL DEFAULT 0,
						is_test tinyint(1) unsigned NOT NULL DEFAULT 0,
						retention_trashed tinyint(1) unsigned NOT NULL DEFAULT 0,
						origin varchar(20) NOT NULL,
						user_id bigint(20) unsigned NOT NULL DEFAULT 0,
						created_by bigint(20) unsigned NOT NULL DEFAULT 0,
						field_values longtext NOT NULL,
						request_key_hash char(64) DEFAULT NULL,
						request_fingerprint char(64) DEFAULT NULL,
						created_at datetime NOT NULL,
						updated_at datetime NOT NULL,
						PRIMARY KEY  (id),
						UNIQUE KEY request_identity (form_id,origin,request_key_hash),
						KEY form_status_created (form_id,status,is_test,created_at,id),
						KEY status_created (status,is_test,created_at,id),
						KEY user_created (user_id,created_at,id)
					) ENGINE=InnoDB",
					$table
				) . ' ' . $wpdb->get_charset_collate()
			);
		}

		if ( self::index_table() === $table ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"CREATE TABLE IF NOT EXISTS %i (
						id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						entry_id bigint(20) unsigned NOT NULL,
						form_id bigint(20) unsigned NOT NULL,
						field_id bigint(20) unsigned NOT NULL,
						row_path varchar(128) NOT NULL DEFAULT '',
						component varchar(64) NOT NULL DEFAULT '',
						ordinal int(10) unsigned NOT NULL DEFAULT 0,
						value_kind varchar(12) NOT NULL DEFAULT 'text',
						value_text longtext NOT NULL,
						value_number decimal(65,30) DEFAULT NULL,
						value_hash char(64) NOT NULL,
						PRIMARY KEY  (id),
						UNIQUE KEY entry_component (entry_id,field_id,component,ordinal,row_path),
						KEY exact_value (form_id,field_id,component(32),value_hash,entry_id),
						KEY text_prefix (form_id,field_id,component(32),value_text(120),entry_id),
						KEY numeric_value (form_id,field_id,component(32),value_number,entry_id)
					) ENGINE=InnoDB",
					$table
				) . ' ' . $wpdb->get_charset_collate()
			);
		}

		if ( RunStorage::table() === $table ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					"CREATE TABLE IF NOT EXISTS %i (
						id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						form_id bigint(20) unsigned NOT NULL,
						entry_id bigint(20) unsigned NOT NULL,
						action_id bigint(20) unsigned NOT NULL,
						trigger_key char(64) NOT NULL,
						reason varchar(20) NOT NULL,
						parent_run_id bigint(20) unsigned NOT NULL DEFAULT 0,
						type varchar(64) NOT NULL,
						payload_version int(10) unsigned NOT NULL,
						form_version bigint(20) unsigned NOT NULL,
						entry_version bigint(20) unsigned NOT NULL,
						status varchar(20) NOT NULL,
						version bigint(20) unsigned NOT NULL DEFAULT 1,
						attempt_count int(10) unsigned NOT NULL DEFAULT 0,
						recovery_count int(10) unsigned NOT NULL DEFAULT 0,
						next_attempt_at datetime NOT NULL,
						claim_token char(64) DEFAULT NULL,
						claimed_at datetime DEFAULT NULL,
						execution_started_at datetime DEFAULT NULL,
						lease_expires_at datetime DEFAULT NULL,
						payload longtext DEFAULT NULL,
						payload_expires_at datetime NOT NULL,
						last_command_key char(64) DEFAULT NULL,
						last_error_code varchar(64) NOT NULL DEFAULT '',
						last_error_summary varchar(255) NOT NULL DEFAULT '',
						cancel_requested tinyint(1) unsigned NOT NULL DEFAULT 0,
						created_at datetime NOT NULL,
						updated_at datetime NOT NULL,
						finished_at datetime DEFAULT NULL,
						PRIMARY KEY  (id),
						UNIQUE KEY intent (entry_id,action_id,trigger_key),
						KEY due (status,next_attempt_at,id),
						KEY owner (form_id,entry_id,id),
						KEY retention (status,finished_at),
						KEY leases (status,lease_expires_at)
					) ENGINE=InnoDB",
					$table
				) . ' ' . $wpdb->get_charset_collate()
			);
		}

		if ( Activity::table() === $table ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					'CREATE TABLE IF NOT EXISTS %i (
						id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						entry_id bigint(20) unsigned NOT NULL,
						form_id bigint(20) unsigned NOT NULL,
						event_key char(30) NOT NULL,
						kind varchar(20) NOT NULL,
						data text NOT NULL,
						created_at datetime NOT NULL,
						PRIMARY KEY  (id),
						UNIQUE KEY event_identity (entry_id,event_key),
						KEY entry_timeline (entry_id,form_id,created_at,id),
						KEY form_id (form_id)
					) ENGINE=InnoDB',
					$table
				) . ' ' . $wpdb->get_charset_collate()
			);
		}

		if ( self::notes_table() === $table ) {
			return false !== $wpdb->query(
				$wpdb->prepare(
					'CREATE TABLE IF NOT EXISTS %i (
						id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
						entry_id bigint(20) unsigned NOT NULL,
						form_id bigint(20) unsigned NOT NULL,
						user_id bigint(20) unsigned NOT NULL,
						body text NOT NULL,
						request_key char(32) NOT NULL,
						created_at datetime NOT NULL,
						PRIMARY KEY  (id),
						UNIQUE KEY note_request (entry_id,request_key),
						KEY entry_notes (entry_id,id),
						KEY form_id (form_id)
					) ENGINE=InnoDB',
					$table
				) . ' ' . $wpdb->get_charset_collate()
			);
		}

		return false;
	}

	/**
	 * Read the engine from live metadata (also exposed by WordPress SQLite integration).
	 *
	 * @param string $table Current-site table name.
	 * @return string|null Storage engine, or null when no table was found.
	 */
	private static function table_engine( string $table ): ?string {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );
	}

	/**
	 * List required columns and ordered index columns for each owned table.
	 *
	 * @return array Storage contracts keyed by the current site's table names.
	 */
	private static function schema_contracts(): array {
		return [
			RunStorage::table()   => [
				'columns' => 'id form_id entry_id action_id trigger_key reason parent_run_id type payload_version form_version entry_version status version attempt_count recovery_count next_attempt_at claim_token claimed_at execution_started_at lease_expires_at payload payload_expires_at last_command_key last_error_code last_error_summary cancel_requested created_at updated_at finished_at',
				'indexes' => [
					'PRIMARY'   => 'id',
					'intent'    => 'entry_id,action_id,trigger_key',
					'due'       => 'status,next_attempt_at,id',
					'owner'     => 'form_id,entry_id,id',
					'retention' => 'status,finished_at',
					'leases'    => 'status,lease_expires_at',
				],
			],
			self::entries_table() => [
				'columns' => 'id form_id form_version version schema_version index_version status is_read is_test retention_trashed origin user_id created_by field_values request_key_hash request_fingerprint created_at updated_at',
				'indexes' => [
					'PRIMARY'             => 'id',
					'request_identity'    => 'form_id,origin,request_key_hash',
					'form_status_created' => 'form_id,status,is_test,created_at,id',
					'status_created'      => 'status,is_test,created_at,id',
					'user_created'        => 'user_id,created_at,id',
				],
			],
			self::index_table()   => [
				'columns' => 'id entry_id form_id field_id component ordinal row_path value_kind value_text value_number value_hash',
				'indexes' => [
					'PRIMARY'         => 'id',
					'entry_component' => 'entry_id,field_id,component,ordinal,row_path',
					'exact_value'     => 'form_id,field_id,component(32),value_hash,entry_id',
					'text_prefix'     => 'form_id,field_id,component(32),value_text(120),entry_id',
					'numeric_value'   => 'form_id,field_id,component(32),value_number,entry_id',
				],
			],
			self::notes_table()   => [
				'columns' => 'id entry_id form_id user_id body request_key created_at',
				'indexes' => [
					'PRIMARY'      => 'id',
					'note_request' => 'entry_id,request_key',
					'entry_notes'  => 'entry_id,id',
					'form_id'      => 'form_id',
				],
			],
			Activity::table()     => [
				'columns' => 'id entry_id form_id event_key kind data created_at',
				'indexes' => [
					'PRIMARY'        => 'id',
					'event_identity' => 'entry_id,event_key',
					'entry_timeline' => 'entry_id,form_id,created_at,id',
					'form_id'        => 'form_id',
				],
			],
			self::table()         => [
				'columns' => 'id title status schema_version version next_field_id definition created_by created_at updated_at',
				'indexes' => [
					'PRIMARY'        => 'id',
					'status_updated' => 'status,updated_at',
				],
			],
		];
	}

	/**
	 * Verify the table on disk, including the ordered identity keys used for retries.
	 *
	 * @param string $table Current-site table name.
	 * @param array  $contract Expected columns and indexes.
	 * @return bool Whether the table can be adopted without altering data.
	 */
	private static function valid_table( string $table, array $contract ): bool {
		global $wpdb;
		$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), OBJECT_K );

		if ( $wpdb->last_error || ! $columns || array_diff( explode( ' ', $contract['columns'] ), array_keys( $columns ) ) ) {
			return false;
		}

		if ( self::index_table() === $table && ( 'decimal(65,30)' !== strtolower( $columns['value_number']->Type ) || 'YES' !== $columns['value_number']->Null ) ) {
			return false;
		}

		$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
		$unique  = [
			'PRIMARY',
			'request_identity',
			'entry_component',
			'intent',
			'note_request',
			'event_identity',
		];
		$keys    = [];

		if ( $wpdb->last_error || ! $indexes ) {
			return false;
		}

		foreach ( $indexes as $row ) {
			$name = $row['Key_name'];

			if ( ! isset( $contract['indexes'][ $name ] ) ) {
				continue;
			}

			if ( in_array( $name, $unique, true ) !== ( 0 === (int) $row['Non_unique'] ) ) {
				return false;
			}

			$column = $row['Column_name'];

			if ( null !== $row['Sub_part'] ) {
				$column .= '(' . (int) $row['Sub_part'] . ')';
			}

			$keys[ $name ][ (int) $row['Seq_in_index'] ] = $column;
		}

		foreach ( $contract['indexes'] as $name => $expected ) {
			if ( empty( $keys[ $name ] ) ) {
				return false;
			}

			ksort( $keys[ $name ] );

			if ( implode( ',', $keys[ $name ] ) !== $expected ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Return a retryable installation error without exposing database errors.
	 *
	 * @return \WP_Error Incomplete or incompatible storage.
	 */
	private static function schema_error(): \WP_Error {
		return new \WP_Error( 'logical_forms_entry_storage', __( 'Entry storage did not pass schema verification. The installed version was not advanced.', 'logical-forms' ), [ 'status' => 503 ] );
	}
}
