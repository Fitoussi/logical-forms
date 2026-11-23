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
	 * Site flag for the first visit to the Forms list.
	 *
	 * @var string
	 */
	public const WELCOME_PENDING = 'lforms_welcome_pending';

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
	 * Check installation when an authorized administrator encounters a noncurrent marker.
	 *
	 * @return true|\WP_Error Installation outcome.
	 */
	public static function maybe_install() {
		if ( self::VERSION === get_option( 'lforms_db_version' ) ) {
			return true;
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
	 * Verify or install storage under the current site's installation lock.
	 *
	 * @return true|\WP_Error Storage outcome.
	 */
	private static function prepare_storage() {
		$locked = InstallationLock::acquire();

		if ( is_wp_error( $locked ) ) {
			return $locked;
		}

		try {
			// Another installer may have finished while this request was starting.
			wp_cache_delete( 'lforms_db_version', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			$installed                 = (string) get_option( 'lforms_db_version', '0' );
			$supported_schema_versions = [
				'0',
				self::VERSION,
			];

			if ( ! in_array( $installed, $supported_schema_versions, true ) ) {
				return new \WP_Error(
					'logical_forms_storage_version',
					__( 'This storage version is unsupported. No schema changes were made.', 'logical-forms' ),
					[
						'status' => 503,
					]
				);
			}

			return self::install_schema( self::VERSION === $installed );
		} finally {
			InstallationLock::release();
		}
	}

	/**
	 * Install the current schema directly and verify it before recording completion.
	 *
	 * @param bool $installed Whether completed current storage must already exist.
	 *
	 * @return true|\WP_Error Schema outcome under the caller's installation lock.
	 */
	private static function install_schema( bool $installed ) {
		global $wpdb;

		$fresh    = ! $installed;
		$required = [
			self::table()         => 'id title status schema_version version next_field_id definition created_by created_at updated_at',
			self::entries_table() => 'id form_id form_version version schema_version index_version status is_read is_test origin user_id created_by field_values request_key_hash request_fingerprint created_at updated_at',
			RunStorage::table()   => 'id form_id entry_id action_id trigger_key status version payload claim_token execution_started_at payload_expires_at',
			self::index_table()   => 'id entry_id form_id field_id component ordinal row_path value_kind value_text value_number value_hash',
			self::notes_table()   => 'id entry_id form_id user_id body request_key created_at',
			Activity::table()     => 'id entry_id form_id event_key kind data created_at',
		];

		foreach ( $required as $table => $columns ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Refuse unrelated storage before DDL.
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );

			if ( $wpdb->last_error || ( null !== $engine && 'InnoDB' !== $engine ) ) {
				return new \WP_Error( 'logical_forms_entry_storage', __( 'Logical Forms requires InnoDB storage. Existing tables were not converted.', 'logical-forms' ) );
			}

			if ( null === $engine ) {
				if ( $installed ) {
					return new \WP_Error( 'logical_forms_entry_storage', __( 'Expected storage is missing. Existing data was retained.', 'logical-forms' ) );
				}

				continue;
			}

			$fresh = false;

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify existing owned columns before installation.
			$existing = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );

			if ( $wpdb->last_error || array_diff( explode( ' ', $columns ), $existing ) ) {
				return new \WP_Error( 'logical_forms_entry_storage', __( 'Existing storage does not match the current schema. No conversion was attempted.', 'logical-forms' ) );
			}
		}

		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		$schema  = Definition::VERSION;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL DEFAULT '',
			status varchar(20) NOT NULL DEFAULT 'active',
			schema_version int(10) unsigned NOT NULL DEFAULT '{$schema}',
			version bigint(20) unsigned NOT NULL DEFAULT 1,
			next_field_id bigint(20) unsigned NOT NULL DEFAULT 1,
			definition longtext NOT NULL,
			created_by bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY status_updated (status,updated_at)
		) ENGINE=InnoDB {$charset};"
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify our own schema before recording its version.
		$columns               = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
		$required_form_columns = [
			'id',
			'title',
			'status',
			'schema_version',
			'next_field_id',
			'version',
			'definition',
			'created_by',
			'created_at',
			'updated_at',
		];

		if ( $wpdb->last_error || array_diff( $required_form_columns, $columns ) ) {
			return new \WP_Error(
				'logical_forms_storage',
				__( 'Form storage could not be installed.', 'logical-forms' ),
				[
					'status' => 503,
				]
			);
		}

		$result = self::install_entries();

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_option( 'lforms_db_version', self::VERSION, false );

		if ( self::VERSION !== get_option( 'lforms_db_version' ) ) {
			return new \WP_Error( 'logical_forms_storage', __( 'The storage version could not be recorded.', 'logical-forms' ), [ 'status' => 503 ] );
		}

		if ( $fresh ) {
			add_option( self::WELCOME_PENDING, '1', '', false );
		}

		return true;
	}

	/**
	 * Add entry tables and verify required columns, indexes and engines.
	 *
	 * @return true|\WP_Error Schema outcome without advancing the version on failure.
	 */
	private static function install_entries() {
		global $wpdb;
		$entries = self::entries_table();
		$index   = self::index_table();
		$notes   = self::notes_table();
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			"CREATE TABLE {$entries} (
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
		) ENGINE=InnoDB {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$index} (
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
		) ENGINE=InnoDB {$charset};"
		);
		dbDelta( RunStorage::schema() );
		dbDelta( Activity::schema() );
		dbDelta(
			"CREATE TABLE {$notes} (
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
			) ENGINE=InnoDB {$charset};"
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Numeric precision is part of the query contract, not just the column's name.
		$number_column = $wpdb->get_row( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $index, $wpdb->esc_like( 'value_number' ) ), ARRAY_A );

		if ( ! $number_column || 'decimal(65,30)' !== strtolower( $number_column['Type'] ) || 'YES' !== $number_column['Null'] ) {
			return new \WP_Error( 'logical_forms_entry_storage', __( 'Numeric entry storage did not pass precision verification.', 'logical-forms' ) );
		}

		$required = [
			RunStorage::table() => [
				'columns' => 'id form_id entry_id action_id trigger_key reason parent_run_id type payload_version form_version entry_version status version attempt_count recovery_count next_attempt_at claim_token claimed_at execution_started_at lease_expires_at payload payload_expires_at last_command_key last_error_code last_error_summary cancel_requested created_at updated_at finished_at',
				'indexes' => 'PRIMARY intent due owner retention leases',
			],
			$entries            => [
				'columns' => 'id form_id form_version version schema_version index_version status is_read is_test retention_trashed origin user_id created_by field_values request_key_hash request_fingerprint created_at updated_at',
				'indexes' => 'PRIMARY request_identity form_status_created status_created user_created',
			],
			$index              => [
				'columns' => 'id entry_id form_id field_id component ordinal row_path value_kind value_text value_number value_hash',
				'indexes' => 'PRIMARY entry_component exact_value text_prefix numeric_value',
			],
			$notes              => [
				'columns' => 'id entry_id form_id user_id body request_key created_at',
				'indexes' => 'PRIMARY note_request entry_notes form_id',
			],
			Activity::table()   => [
				'columns' => 'id entry_id form_id event_key kind data created_at',
				'indexes' => 'PRIMARY event_identity entry_timeline form_id',
			],
			self::table()       => [
				'columns' => 'id title status schema_version version next_field_id definition created_by created_at updated_at',
				'indexes' => 'PRIMARY status_updated',
			],
		];

		foreach ( $required as $table => $contract ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify installed owned schema, not dbDelta's text output.
			$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check required key names and unique constraints below.
			$indexes = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i', $table ), ARRAY_A );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Verify rollback support.
			$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) );

			if (
				$wpdb->last_error
				|| 'InnoDB' !== $engine
				|| array_diff( explode( ' ', $contract['columns'] ), $columns )
				|| array_diff( explode( ' ', $contract['indexes'] ), array_column( $indexes, 'Key_name' ) )
			) {
				return new \WP_Error( 'logical_forms_entry_storage', __( 'Entry storage did not pass schema verification. The installed version was not advanced.', 'logical-forms' ) );
			}

			$required_index_names = [
				'PRIMARY',
				'request_identity',
				'entry_component',
				'intent',
				'note_request',
				'event_identity',
			];

			foreach ( $indexes as $key ) {
				if ( in_array( $key['Key_name'], $required_index_names, true ) && 0 !== (int) $key['Non_unique'] ) {
					return new \WP_Error( 'logical_forms_entry_storage', __( 'Required entry uniqueness constraints are unavailable.', 'logical-forms' ) );
				}
			}
		}

		return true;
	}
}
