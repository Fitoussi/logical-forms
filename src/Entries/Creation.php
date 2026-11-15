<?php
/**
 * Atomic entry creation shared behind separately verified entry points.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Internal owned writer and request replay reads.

/**
 * Persist only prepared field values; callers own authorization and post-commit events.
 *
 * @internal
 */
final class Creation {

	/**
	 * Insert canonical field values/indexes under the owning form lock.
	 *
	 * @param array         $form Verified form and version.
	 * @param array         $prepared Frozen field value/index candidate.
	 * @param array         $identity Internal origin, actor and request hashes.
	 *
	 * @param callable|null $tasks Internal pure planner/persistence composed by the submission workflow.
	 * @param callable|null $check_availability Read-only final check for a new public entry.
	 *
	 * @return array|\WP_Error Entry and whether this call created it.
	 */
	public static function save( array $form, array $prepared, array $identity, ?callable $tasks = null, ?callable $check_availability = null ) {
		$form_id               = $form['id'];
		$expected_form_version = $form['version'];
		$json                  = $prepared['json'];
		$values                = $prepared['values'];
		$started               = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		try {
			$locked = $wpdb->get_row( $wpdb->prepare( 'SELECT version,status FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $form_id ), ARRAY_A );

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			// A prior keyed attempt may have won while validation ran outside the lock.
			$replay = self::replay( $form_id, $identity['origin'], $identity['key'], $identity['fingerprint'] );

			if ( null !== $replay ) {
				return is_wp_error( $replay ) ? $replay : [
					'entry'   => $replay,
					'created' => false,
				];
			}

			if ( ! $locked || (int) $locked['version'] !== $expected_form_version || ( 'submission' === $identity['origin'] ? 'active' !== $locked['status'] : 'trash' === $locked['status'] ) ) {
				return Storage::error( 'logical_forms_form_conflict', __( 'The form changed. Review it before submitting again.', 'logical-forms' ), 409 );
			}

			if ( $check_availability ) {
				$availability = $check_availability();

				if ( is_wp_error( $availability ) ) {
					return $availability;
				}
			}

			$unique = apply_filters( 'logical_forms_check_duplicate_values', true, $form, $prepared['field_values'], $prepared['unique_fields'] ?? [], (bool) $identity['is_test'], 0, [], true );

			if ( is_wp_error( $unique ) ) {
				return $unique;
			}

			$now = current_time( 'mysql', true );
			$row = [
				'form_id'             => $form_id,
				'form_version'        => $expected_form_version,
				'version'             => 1,
				'schema_version'      => 1,
				'index_version'       => 1,
				'status'              => 'accepted',
				'is_read'             => 0,
				'is_test'             => (int) ( $identity['is_test'] ),
				'origin'              => $identity['origin'],
				'user_id'             => $identity['user_id'],
				'created_by'          => $identity['created_by'],
				'field_values'        => $json,
				'request_key_hash'    => $identity['key'],
				'request_fingerprint' => $identity['fingerprint'],
				'created_at'          => $now,
				'updated_at'          => $now,
			];

			if ( false === $wpdb->insert( Installer::entries_table(), $row ) ) {
				return Storage::error();
			}

			$row['id'] = (int) $wpdb->insert_id;
			$indexed   = Storage::index( $row['id'], $form_id, $values );

			if ( is_wp_error( $indexed ) ) {
				return $indexed;
			}

			$record          = Storage::decode( $row );
			$claimed_uploads = is_wp_error( $record ) ? $record : Uploads::claim( $record, $form, $identity['upload_owner'] ?? '' );

			if ( is_wp_error( $claimed_uploads ) ) {
				return $claimed_uploads;
			}

			if ( ! Activity::created( $record ) ) {
				return Storage::error();
			}

			$runs = $tasks ? $tasks( $record ) : [];

			if ( is_wp_error( $runs ) ) {
				return $runs;
			}

			$committed = Transaction::commit();

			if ( ! $committed ) {
				return Storage::error();
			}
		} catch ( \Throwable $failure ) {
			return Storage::error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		$record = Storage::decode( $row );
		Uploads::committed( $claimed_uploads, $record, $form );
		return is_wp_error( $record ) ? $record : [
			'entry'   => $record,
			'created' => true,
			'runs'    => $runs,
		];
	}

	/**
	 * Read an accepted request before current-definition validation.
	 *
	 * @param int         $form_id Form identity.
	 * @param string      $origin Verified operation origin.
	 * @param string|null $key Scoped hashed attempt identity.
	 * @param string|null $fingerprint Original raw-field value fingerprint.
	 *
	 * @return array|\WP_Error|null Prior record, conflict, failure or no match.
	 */
	public static function replay( int $form_id, string $origin, ?string $key, ?string $fingerprint ) {
		if ( null === $key ) {
			return null;
		}

		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d AND origin=%s AND request_key_hash=%s', Installer::entries_table(), $form_id, $origin, $key ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		if ( ! $row ) {
			return null;
		}

		return hash_equals( $row['request_fingerprint'], $fingerprint ) ? Storage::decode( $row ) : Storage::error( 'logical_forms_request_conflict', __( 'This request key was already used with different entry data.', 'logical-forms' ), 409 );
	}
}
