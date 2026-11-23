<?php
/**
 * Durable, entry-owned activity records.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Actions\Hooks;
use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Activity uses the plugin's private event storage.

/**
 * Store system events for each entry.
 *
 * @internal
 */
final class Activity {

	/**
	 * Number of events shown at a time.
	 *
	 * @var int
	 */
	public const PAGE_SIZE = 5;

	/**
	 * Resolve the current site's activity table.
	 *
	 * @return string Owned activity table.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'logical_forms_entry_activity';
	}

	/**
	 * Declare the current activity schema for the installer.
	 *
	 * @return string Activity table definition.
	 */
	public static function schema(): string {
		global $wpdb;
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();

		return "CREATE TABLE {$table} (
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
		) ENGINE=InnoDB {$charset};";
	}

	/**
	 * Record creation inside the entry transaction.
	 *
	 * @param array $entry New entry.
	 * @return bool Whether the event was saved.
	 */
	public static function created( array $entry ): bool {
		return self::insert( $entry['id'], $entry['form_id'], 'created', $entry['created_at'], [ 'kind' => $entry['origin'] ] );
	}

	/**
	 * Record an entry value change inside its transaction.
	 *
	 * @param array $entry Updated entry.
	 * @param int   $user_id WordPress account that made the change.
	 *
	 * @return bool Whether the event was saved.
	 */
	public static function edited( array $entry, int $user_id ): bool {
		$event = [
			'kind'    => 'edited',
			'user_id' => $user_id,
		];
		return self::insert( $entry['id'], $entry['form_id'], 'edited:' . $entry['version'], $entry['updated_at'], $event );
	}

	/**
	 * Record a committed outcome before notifying external observers.
	 *
	 * @param array $run Safe run metadata.
	 * @return void
	 */
	public static function finished( array $run ): void {
		$statuses = [
			'sent',
			'unknown',
			'failed',
			'blocked',
			'skipped',
			'canceled',
			'expired',
		];

		if ( ! in_array( $run['status'], $statuses, true ) || empty( $run['finished_at'] ) ) {
			return;
		}

		$form         = API::get_form( $run['form_id'] );
		$action       = is_array( $form ) ? ( $form['definition']['actions']['items'][ $run['action_id'] ] ?? [] ) : [];
		$notification = 'email' === $run['type'] || 'notifications' === ( $action['area'] ?? '' );
		$event        = [
			'kind'   => $notification ? 'notification' : 'action',
			'title'  => $action['name'] ?? '',
			'status' => $run['status'],
		];

		/**
		 * Customize the saved activity title, detail and URL for a finished action.
		 *
		 * @param array $event Safe display metadata for the event.
		 * @param array $run Safe action-run metadata.
		 */
		try {
			$display = Hooks::filter( 'logical_forms_action_activity_event', $event, $run['form_id'], $run );
		} catch ( \Throwable $failure ) {
			$display = [];
		}

		if ( is_array( $display ) ) {
			$display_keys = [ 'title', 'detail', 'url' ];

			foreach ( $display_keys as $key ) {
				if ( isset( $display[ $key ] ) && is_string( $display[ $key ] ) ) {
					$event[ $key ] = 'url' === $key ? esc_url_raw( $display[ $key ], [ 'http', 'https' ] ) : sanitize_text_field( $display[ $key ] );
				}
			}
		}

		self::append( $run['entry_id'], $run['form_id'], 'run:' . $run['id'] . ':' . $run['version'], $run['updated_at'], $event );
	}

	/**
	 * Record an integration outcome that originated outside the action runner.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $form_id Owning form identity.
	 * @param string $key Provider-prefixed event identity.
	 * @param string $title Safe display title.
	 * @param string $detail Safe display detail.
	 * @return bool Whether the activity was recorded.
	 */
	public static function record( int $entry_id, int $form_id, string $key, string $title, string $detail ): bool {
		if ( $entry_id < 1 || $form_id < 1 || ! preg_match( '/^[a-z0-9_:-]{1,160}$/D', $key ) || '' === $title ) {
			return false;
		}

		$event = [
			'kind'   => 'action',
			'title'  => sanitize_text_field( $title ),
			'detail' => sanitize_text_field( $detail ),
		];

		return self::append( $entry_id, $form_id, 'integration:' . $key, current_time( 'mysql', true ), $event );
	}

	/**
	 * Lock the parent records before adding a post-commit activity event.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $form_id Owning form identity.
	 * @param string $key Event identity.
	 * @param string $timestamp UTC timestamp.
	 * @param array  $event Safe display data.
	 * @return bool Whether the activity was recorded.
	 */
	private static function append( int $entry_id, int $form_id, string $key, string $timestamp, array $event ): bool {
		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return false;
		}

		global $wpdb;
		$committed = false;

		try {
			$form_exists  = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $form_id ) );
			$entry_exists = $form_exists ? $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND form_id=%d FOR UPDATE', Installer::entries_table(), $entry_id, $form_id ) ) : null;

			if ( $entry_exists && self::insert( $entry_id, $form_id, $key, $timestamp, $event ) ) {
				$committed = Transaction::commit();
			}
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		return $committed;
	}

	/**
	 * Append one system event, deduplicating an observed transition.
	 *
	 * @param int    $entry_id Owning entry.
	 * @param int    $form_id Owning form.
	 * @param string $key Stable event identity.
	 * @param string $timestamp UTC timestamp.
	 * @param array  $event Safe display data.
	 * @return bool Whether storage accepted the event.
	 */
	private static function insert( int $entry_id, int $form_id, string $key, string $timestamp, array $event ): bool {
		global $wpdb;
		$kind      = $event['kind'];
		$event_key = substr( hash( 'sha256', $key ), 0, 30 );
		unset( $event['kind'] );
		$data = wp_json_encode( $event );

		if ( false === $data ) {
			return false;
		}

		return false !== $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (entry_id,form_id,event_key,kind,data,created_at) VALUES (%d,%d,%s,%s,%s,%s) ON DUPLICATE KEY UPDATE id=id', self::table(), $entry_id, $form_id, $event_key, $kind, $data, $timestamp ) );
	}

	/**
	 * Read a bounded page for the authorized entry screen.
	 *
	 * @param int $entry_id Entry identity.
	 * @param int $form_id Owning form.
	 * @param int $page Requested page.
	 * @return array|\WP_Error Rows, current page and whether older events exist.
	 */
	public static function for_entry( int $entry_id, int $form_id, int $page ) {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot view entry activity.', 'logical-forms' ), 403 );
		}

		$table = self::table();
		$total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND form_id=%d', $table, $entry_id, $form_id ) );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		$pages = max( 1, (int) ceil( (int) $total / self::PAGE_SIZE ) );
		$page  = min( max( 1, $page ), $pages );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT id,kind,data,created_at FROM %i WHERE entry_id=%d AND form_id=%d ORDER BY created_at DESC,id DESC LIMIT %d OFFSET %d', $table, $entry_id, $form_id, self::PAGE_SIZE, ( $page - 1 ) * self::PAGE_SIZE ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		return [
			'rows'  => $rows,
			'page'  => $page,
			'older' => $page < $pages,
		];
	}

	/**
	 * Remove only an event with the supplied entry and form identity.
	 *
	 * @param int $entry_id Entry identity.
	 * @param int $form_id Owning form.
	 * @param int $event_id Event identity.
	 * @return true|\WP_Error Deletion result.
	 */
	public static function delete( int $entry_id, int $form_id, int $event_id ) {
		global $wpdb;

		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot delete entry activity.', 'logical-forms' ), 403 );
		}

		$identity = [
			'id'       => $event_id,
			'entry_id' => $entry_id,
			'form_id'  => $form_id,
		];
		$deleted  = $wpdb->delete( self::table(), $identity );

		if ( false === $deleted ) {
			return Storage::error();
		}

		return 1 === $deleted ? true : Storage::error( 'logical_forms_activity_missing', __( 'This activity event could not be found.', 'logical-forms' ), 404 );
	}
}
