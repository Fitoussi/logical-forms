<?php
/**
 * Internal durable action intent and outcome storage.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Owned transactional intents and fresh worker state.

/**
 * Keep payloads private and expose only bounded run metadata.
 *
 * @internal
 */
final class RunStorage {

	/**
	 * Maximum byte size of a JSON-encoded action payload.
	 */
	public const MAX_PAYLOAD_BYTES = 262144;

	/**
	 * Commit-delayed cancellation markers, without payload data.
	 *
	 * @var array
	 */
	private static array $notices = [];

	/**
	 * Publish cancellation observers after the owning transaction commits.
	 *
	 * Rolled-back markers match no records. Read results with bounded memory.
	 *
	 * @return void
	 */
	public static function flush(): void {
		global $wpdb;
		$markers       = self::$notices;
		self::$notices = [];

		foreach ( $markers as $marker ) {
			$last = 0;
			do {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE last_command_key=%s AND status='canceled' AND id>%d ORDER BY id LIMIT 25", self::table(), $marker, $last ), ARRAY_A );

				foreach ( $rows as $row ) {
					$last = (int) $row['id'];
					Hooks::notify( 'finished', self::decode( $row ) );
				}

				$count = count( $rows );
			} while ( 25 === $count );
		}
	}

	/**
	 * Resolve this site's run table.
	 *
	 * @return string Owned table.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logical_forms_action_runs';
	}

	/**
	 * Current DDL shared by fresh installation and local one-time setup.
	 *
	 * @return string Table declaration.
	 */
	public static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		return "CREATE TABLE {$table} (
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
		) ENGINE=InnoDB {$charset};";
	}

	/**
	 * Decode scalar metadata and the private payload.
	 *
	 * @param array $row Database row.
	 *
	 * @return array Internal run.
	 */
	public static function decode( array $row ): array {
		$integer_columns = [
			'id',
			'form_id',
			'entry_id',
			'action_id',
			'parent_run_id',
			'payload_version',
			'form_version',
			'entry_version',
			'version',
			'attempt_count',
			'recovery_count',
		];

		foreach ( $integer_columns as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		$row['cancel_requested'] = (bool) $row['cancel_requested'];
		$row['payload']          = null === $row['payload'] ? null : json_decode( $row['payload'], true );
		return $row;
	}

	/**
	 * Retrieve a fresh private run, optionally under an already-owned transaction.
	 *
	 * @param int  $id Run identity.
	 * @param bool $lock Lock the run after form and entry locks.
	 *
	 * @return array|\WP_Error Internal run.
	 */
	public static function get( int $id, bool $lock = false ) {
		global $wpdb;
		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', self::table(), $id );
		$row = $wpdb->get_row( $sql . ( $lock ? ' FOR UPDATE' : '' ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed suffix on prepared query.
		return $wpdb->last_error ? Storage::error() : ( $row ? self::decode( $row ) : Storage::error( 'logical_forms_run_not_found', __( 'Action run not found.', 'logical-forms' ), 404 ) );
	}

	/**
	 * Remove mail content, addressing, claim credentials and command receipts.
	 *
	 * @param array $run Internal row.
	 *
	 * @return array Safe metadata.
	 */
	public static function public_record( array $run ): array {
		$run_columns = [
			'id',
			'form_id',
			'entry_id',
			'action_id',
			'reason',
			'parent_run_id',
			'type',
			'payload_version',
			'form_version',
			'entry_version',
			'status',
			'version',
			'attempt_count',
			'recovery_count',
			'next_attempt_at',
			'claimed_at',
			'execution_started_at',
			'payload_expires_at',
			'last_error_code',
			'last_error_summary',
			'cancel_requested',
			'created_at',
			'updated_at',
			'finished_at',
		];

		return [
			'payload_available' => is_array( $run['payload'] ?? null ) && $run['payload_expires_at'] > gmdate( 'Y-m-d H:i:s' ),
		] + array_intersect_key( $run, array_flip( $run_columns ) );
	}

	/**
	 * Persist an intent inside its owning entry/form transaction.
	 *
	 * @param array      $action Action instance.
	 * @param array      $entry Accepted entry.
	 * @param array      $form Accepted form.
	 * @param array|null $payload Frozen validated data.
	 * @param string     $status Initial state.
	 * @param string     $code Safe failure code.
	 * @param array      $trigger Reason, key and optional parent identity.
	 * @param int        $payload_version Provider version.
	 *
	 * @return array|\WP_Error Inserted private run.
	 */
	public static function insert( array $action, array $entry, array $form, ?array $payload, string $status, string $code, array $trigger, int $payload_version ) {
		global $wpdb;
		$json = null === $payload ? null : wp_json_encode( $payload );

		if ( false === $json || ( is_string( $json ) && strlen( $json ) > self::MAX_PAYLOAD_BYTES ) ) {
			return Storage::error();
		}

		$now = gmdate( 'Y-m-d H:i:s' );
		$row = [
			'form_id'            => $form['id'],
			'entry_id'           => $entry['id'],
			'action_id'          => $action['id'],
			'trigger_key'        => $trigger['key'],
			'reason'             => $trigger['reason'],
			'parent_run_id'      => $trigger['parent_run_id'] ?? 0,
			'type'               => $action['type'],
			'payload_version'    => $payload_version,
			'form_version'       => $form['version'],
			'entry_version'      => $entry['version'],
			'status'             => $status,
			'next_attempt_at'    => $now,
			'payload'            => $json,
			'payload_expires_at' => gmdate( 'Y-m-d H:i:s', time() + 7 * DAY_IN_SECONDS ),
			'last_error_code'    => $code,
			'last_error_summary' => self::summary( $code ),
			'created_at'         => $now,
			'updated_at'         => $now,
			'finished_at'        => 'queued' === $status ? null : $now,
		];

		if ( false === $wpdb->insert( self::table(), $row ) ) {
			return Storage::error();
		}

		return self::get( (int) $wpdb->insert_id );
	}

	/**
	 * Resolve one held submission intent while its form and entry are locked.
	 *
	 * @param array      $run Original held intent.
	 * @param array      $entry Current accepted entry, including any proven new owner.
	 * @param array|null $payload Prepared nonsecret task data.
	 * @param string     $status Resolved state.
	 * @param string     $code Safe diagnostic.
	 * @return array|\WP_Error Updated run or conflict.
	 * @internal
	 */
	public static function release_submission( array $run, array $entry, ?array $payload, string $status, string $code ) {
		global $wpdb;
		$now    = gmdate( 'Y-m-d H:i:s' );
		$values = [
			'entry_version'      => $entry['version'],
			'status'             => $status,
			'payload'            => null === $payload ? null : wp_json_encode( $payload ),
			'last_error_code'    => $code,
			'last_error_summary' => self::summary( $code ),
			'finished_at'        => 'queued' === $status ? null : $now,
			'updated_at'         => $now,
			'version'            => $run['version'] + 1,
		];
		$where  = [
			'id'               => $run['id'],
			'entry_id'         => $entry['id'],
			'version'          => $run['version'],
			'status'           => 'blocked',
			'last_error_code'  => 'request_pending',
			'cancel_requested' => 0,
		];

		return 1 === $wpdb->update( self::table(), $values, $where ) ? self::get( $run['id'] ) : Storage::error();
	}

	/**
	 * Use fixed diagnostics; never persist raw exceptions or recipient data.
	 *
	 * @param string $code Known outcome code.
	 *
	 * @return string Safe text.
	 */
	public static function summary( string $code ): string {
		if ( '' === $code ) {
			return '';
		} elseif ( 'request_pending' === $code ) {
			return __( 'Held until the submission action completes. An interrupted request needs administrator review.', 'logical-forms' );
		} elseif ( 'request_failed' === $code ) {
			return __( 'The submission action did not complete. Review its linked result.', 'logical-forms' );
		} elseif ( 'dependency_failed' === $code ) {
			return __( 'A required submission action did not provide its result. This action was not run.', 'logical-forms' );
		} elseif ( 'preparation_failed' === $code ) {
			return __( 'The action could not be prepared. Review its current settings before trying again.', 'logical-forms' );
		} elseif ( 'conditions_not_met' === $code ) {
			return __( 'Conditions not met.', 'logical-forms' );
		} elseif ( 'action_conditions_unavailable' === $code ) {
			return __( 'This conditional action was skipped because Logical Forms Pro is inactive.', 'logical-forms' );
		} elseif ( 'notification_rate_limited' === $code ) {
			return __( 'Visitor notification skipped because a sending limit was reached.', 'logical-forms' );
		} elseif ( 'notification_rate_unavailable' === $code ) {
			return __( 'Visitor notification skipped because its sending limit could not be checked.', 'logical-forms' );
		} elseif ( 'provider_unavailable' === $code ) {
			return __( 'The action provider or payload version is unavailable.', 'logical-forms' );
		} elseif ( 'mail_handoff_failed' === $code ) {
			return __( 'Delivery was not confirmed. Retrying may send duplicate mail.', 'logical-forms' );
		} elseif ( 'execution_unknown' === $code ) {
			return __( 'Delivery is unknown. Mail may already have been sent.', 'logical-forms' );
		} elseif ( 'provider_execution_failed' === $code ) {
			return __( 'The integration could not complete this action.', 'logical-forms' );
		} elseif ( 'provider_execution_unknown' === $code ) {
			return __( 'The integration may already have completed this action. Check the connected service before retrying.', 'logical-forms' );
		} elseif ( 'payload_expired' === $code ) {
			return __( 'The prepared message expired before it could be sent.', 'logical-forms' );
		} elseif ( 'owner_changed' === $code ) {
			return __( 'Canceled because the owning entry, form or action changed.', 'logical-forms' );
		} elseif ( 'execution_veto' === $code ) {
			return __( 'An extension stopped this action before execution.', 'logical-forms' );
		} elseif ( 'recovery_limit' === $code ) {
			return __( 'The worker could not start this action after repeated recoveries.', 'logical-forms' );
		} elseif ( 'manual_cancel' === $code ) {
			return __( 'Canceled by an administrator.', 'logical-forms' );
		} else {
			return __( 'This action could not be completed.', 'logical-forms' );
		}
	}

	/**
	 * Apply a fenced terminal result; preserve cancellation/payload deletion.
	 *
	 * @param array  $run Claimed run.
	 * @param string $status Final status.
	 * @param string $code Fixed diagnostic code.
	 *
	 * @return array|\WP_Error Persisted run or lost claim.
	 */
	public static function finish( array $run, string $status, string $code ) {
		global $wpdb;
		$now            = gmdate( 'Y-m-d H:i:s' );
		$allowed_status = [
			'sent',
			'canceled',
			'expired',
			'skipped',
		];
		$purge          = in_array( $status, $allowed_status, true );
		$sql            = $wpdb->prepare( 'UPDATE %i SET status=%s,last_error_code=%s,last_error_summary=%s,finished_at=%s,updated_at=%s,version=version+1,claim_token=NULL,lease_expires_at=NULL', self::table(), $status, $code, self::summary( $code ), $now, $now );

		if ( $purge ) {
			$sql .= ',payload=NULL';
		}

		$sql .= $wpdb->prepare( " WHERE id=%d AND status='running' AND claim_token=%s AND version=%d", $run['id'], $run['claim_token'], $run['version'] );

		if ( 1 !== $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared clauses and fixed suffix.
			return Storage::error( 'logical_forms_run_conflict', __( 'This action run changed.', 'logical-forms' ), 409 );
		}

		$saved    = self::get( $run['id'] );
		$finished = [
			'status'             => $status,
			'version'            => $run['version'] + 1,
			'last_error_code'    => $code,
			'last_error_summary' => self::summary( $code ),
			'finished_at'        => $now,
			'updated_at'         => $now,
			'payload'            => $purge ? null : $run['payload'],
		];

		if ( ! is_wp_error( $saved ) && $saved['version'] === $finished['version'] ) {
			Hooks::notify( 'finished', $saved );
		} else {
			Hooks::notify( 'finished', $finished + $run );
		}

		return $saved;
	}

	/**
	 * Cancel/purge owned work inside the existing form/entry transaction.
	 *
	 * Running external effects cannot be recalled. Keep their fence while erasing
	 * retained payload; the worker may already hold an in-memory envelope.
	 *
	 * @param string $column Validated ownership column.
	 * @param int    $id Owning identity.
	 * @param bool   $erase Permanently remove run records.
	 * @param array  $actions Optional selected disabled/deleted action IDs.
	 *
	 * @return true|\WP_Error Storage result.
	 */
	public static function cancel_owned( string $column, int $id, bool $erase = false, array $actions = [] ) {
		global $wpdb;

		$allowed_columns = [
			'form_id',
			'entry_id',
		];

		if ( ! in_array( $column, $allowed_columns, true ) ) {
			return Storage::error();
		}

		$where = $wpdb->prepare( '%i=%d', $column, $id );

		if ( $actions ) {
			$where .= ' AND action_id IN (' . implode( ',', array_map( 'intval', $actions ) ) . ')';
		}

		if ( $erase ) {
			$result = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE ', self::table() ) . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared ownership and integer IDs.
		} else {
			$marker          = bin2hex( random_bytes( 32 ) );
			self::$notices[] = $marker;
			$where          .= " AND (payload IS NOT NULL OR status IN ('queued','running','blocked','failed'))";

			$now    = gmdate( 'Y-m-d H:i:s' );
			$result = $wpdb->query( $wpdb->prepare( "UPDATE %i SET payload=NULL,cancel_requested=1,last_command_key=%s,status=CASE WHEN status='running' AND execution_started_at IS NOT NULL THEN status WHEN status IN ('queued','running','blocked','failed') THEN 'canceled' ELSE status END,version=CASE WHEN status='running' AND execution_started_at IS NOT NULL THEN version ELSE version+1 END,last_error_code='owner_changed',last_error_summary=%s,finished_at=COALESCE(finished_at,%s),updated_at=%s WHERE ", self::table(), $marker, self::summary( 'owner_changed' ), $now, $now ) . $where ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared clauses and validated ownership.
		}

		return false === $result ? Storage::error() : true;
	}
}
