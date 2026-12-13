<?php
/**
 * Internal entry encoding, index writes and saved-field cleanup.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Database\Installer;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Fields\Values;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Internal owned storage; callers enforce capabilities and transaction boundaries.

/**
 * Share storage rules without creating a second public entry API.
 *
 * @internal
 */
final class Storage {

	/**
	 * Decode an entry without looking up or validating today's field definitions.
	 *
	 * @param array $row Fresh database record.
	 *
	 * @return array|\WP_Error Public native record or retained-data error.
	 */
	public static function decode( array $row ) {
		$field_values = json_decode( $row['field_values'], true );
		$document     = json_decode( $row['field_values'] );

		if ( 1 !== (int) $row['schema_version'] || ! is_array( $field_values ) || ! is_object( $document ) ) {
			return self::error();
		}

		foreach ( $field_values as $id => $value ) {
			if ( ! FieldIds::valid( $id ) || ! Values::valid( $value ) ) {
				return self::error();
			}

			// A numeric JSON object must not silently become a selection list.
			if ( is_object( $document->{ $id } ) && [] !== $value && array_is_list( $value ) ) {
				return self::error();
			}
		}

		$integer_columns = [
			'id',
			'form_id',
			'form_version',
			'version',
			'schema_version',
			'index_version',
			'user_id',
			'created_by',
		];

		foreach ( $integer_columns as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		$row['is_read']      = (bool) $row['is_read'];
		$row['is_test']      = (bool) $row['is_test'];
		$row['field_values'] = $field_values;
		unset( $row['request_key_hash'], $row['request_fingerprint'], $row['retention_trashed'] );
		return $row;
	}

	/**
	 * Insert validated query descriptors under the writer's transaction.
	 *
	 * @param int   $entry_id Entry identity.
	 * @param int   $form_id Form identity.
	 * @param array $values Field IDs mapped to descriptors.
	 *
	 * @return true|\WP_Error Write outcome.
	 */
	public static function index( int $entry_id, int $form_id, array $values ) {
		global $wpdb;

		foreach ( $values as $field_id => $rows ) {
			foreach ( $rows as $row ) {
				$written = $wpdb->insert(
					Installer::index_table(),
					[
						'entry_id'     => $entry_id,
						'form_id'      => $form_id,
						'field_id'     => $field_id,
						'component'    => $row['component'],
						'ordinal'      => $row['ordinal'],
						'row_path'     => $row['row_path'] ?? '',
						'value_kind'   => $row['kind'],
						'value_text'   => $row['value'],
						'value_number' => 'number' === $row['kind'] && '' !== $row['value'] ? $row['value'] : null,
						'value_hash'   => hash( 'sha256', $row['value'] ),
					]
				);

				if ( false === $written ) {
					return self::error();
				}
			}
		}

		return true;
	}

	/**
	 * Confirm and erase removed fields while the owning form row is locked.
	 *
	 * Entry writers also lock that form first, preventing a submission from
	 * arriving between the affected-value check and the committed cleanup.
	 *
	 * @param array $previous Previously saved form.
	 * @param array $definition Prepared candidate definition.
	 * @param array $confirmed Removed IDs with explicit field value-erasure approval.
	 *
	 * @return true|\WP_Error Cleanup result or structured confirmation request.
	 */
	public static function remove_fields( array $previous, array $definition, array $confirmed ) {
		$removed = array_values( array_diff( array_keys( $previous['definition']['fields'] ), array_keys( $definition['fields'] ) ) );
		sort( $removed, SORT_NUMERIC );
		sort( $confirmed, SORT_NUMERIC );
		$unconfirmed = (bool) array_diff( $confirmed, $removed );

		if ( ! $removed ) {
			return true;
		}

		global $wpdb;
		$last     = 0;
		$affected = 0;
		// Bound memory while inspecting canonical field values, including values with no index descriptors.
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d AND id>%d ORDER BY id LIMIT 25 FOR UPDATE', Installer::entries_table(), $previous['id'], $last ), ARRAY_A );

			if ( $wpdb->last_error ) {
				return self::error();
			}

			foreach ( $rows as $row ) {
				$last    = (int) $row['id'];
				$decoded = self::decode( $row );

				if ( is_wp_error( $decoded ) ) {
					return $decoded;
				}

				$field_values       = array_diff_key( $decoded['field_values'], array_flip( $removed ) );
				$affected_field_ids = array_keys( array_intersect_key( $decoded['field_values'], array_flip( $removed ) ) );

				// Repeating children live under their collection, not at the entry root.
				foreach ( $previous['definition']['fields'] as $parent_id => $field ) {
					if ( 'repeater' !== $field['type'] || ! isset( $field_values[ $parent_id ]['rows'] ) ) {
						continue;
					}

					foreach ( $field_values[ $parent_id ]['rows'] as &$repeated_row ) {
						$affected_field_ids     = array_merge( $affected_field_ids, array_keys( array_intersect_key( $repeated_row['fields'], array_flip( $removed ) ) ) );
						$repeated_row['fields'] = array_diff_key( $repeated_row['fields'], array_flip( $removed ) );
					}

					unset( $repeated_row );
				}

				if ( $field_values === $decoded['field_values'] ) {
					continue;
				}

				++$affected;

				if ( array_diff( $affected_field_ids, $confirmed ) ) {
					$unconfirmed = true;
				}

				if ( $unconfirmed ) {
					continue;
				}

				$canceled = RunStorage::cancel_owned( 'entry_id', $last );

				if ( is_wp_error( $canceled ) ) {
					return $canceled;
				}

				$json = wp_json_encode( (object) $field_values );

				if (
					false === $json
					|| 1 !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET field_values=%s,version=version+1,updated_at=%s WHERE id=%d AND version=%d', Installer::entries_table(), $json, current_time( 'mysql', true ), $last, $decoded['version'] ) )
				) {
					return self::error();
				}
			}

			$batch_size = count( $rows );
		} while ( 25 === $batch_size );

		if ( $affected && $unconfirmed ) {
			$fields = [];

			foreach ( $removed as $id ) {
				$fields[] = [
					'id'    => $id,
					'label' => $previous['definition']['fields'][ $id ]['settings']['label'],
				];
			}

			return new \WP_Error(
				'logical_forms_field_deletion_confirmation',
				__( 'Saving will permanently delete the removed fields’ values from existing entries. Continue?', 'logical-forms' ),
				[
					'status'                => 409,
					'fields_to_delete'      => $fields,
					'affected_entries'      => $affected,
					'confirm_delete_fields' => $removed,
				]
			);
		}

		foreach ( $removed as $id ) {
			$index_identity = [
				'form_id'  => $previous['id'],
				'field_id' => $id,
			];

			if ( false === $wpdb->delete( Installer::index_table(), $index_identity ) ) {
				return self::error();
			}
		}

		return true;
	}

	/**
	 * Report a stable safe failure, never a raw SQL message or a field value.
	 *
	 * @param string $code Machine code.
	 * @param string $message Safe user-facing message.
	 * @param int    $status Adapter status.
	 *
	 * @return \WP_Error Structured failure.
	 */
	public static function error( string $code = 'logical_forms_entry_storage', string $message = '', int $status = 503 ): \WP_Error {
		return new \WP_Error(
			$code,
			'' !== $message ? $message : __( 'The entry operation could not be completed. No partial changes were accepted.', 'logical-forms' ),
			[
				'status' => $status,
			]
		);
	}

	/**
	 * Dispatch a complete WordPress hook after commit without undoing the write.
	 *
	 * Callers document the literal form/entry lifecycle tag and its payload. There
	 * is no scoped variant added here. Observer exceptions retain the bounded
	 * diagnostic below and cannot change the accepted operation's result.
	 *
	 * @param string     $hook Supported lifecycle hook.
	 * @param array      $record Saved or deleted record.
	 * @param array|null $previous Previous record when applicable.
	 *
	 * @return void
	 */
	public static function do_action( string $hook, array $record, ?array $previous = null ): void {
		try {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Reviewed Core callers supply complete logical_forms_* lifecycle tags to this trusted PHP dispatcher.
			do_action( $hook, $record, $previous );
		} catch ( \Throwable $failure ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Bounded operational diagnostic without personal data.
			error_log( 'Logical Forms: an entry callback failed after commit.' );
		}
	}
}
