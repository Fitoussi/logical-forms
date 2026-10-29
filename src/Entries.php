<?php
/**
 * Protected entry creation, retrieval and lifecycle operations.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Storage;
use LogicalForms\Entries\Query;
use LogicalForms\Fields\Processor;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Owned uncached entry reads and transactional writes.

/**
 * Record validated answers without invoking a visitor submission workflow.
 */
final class Entries {

	/**
	 * Receive the existing form and field services.
	 *
	 * @param Forms     $forms Authorized form operations.
	 * @param Processor $processor Shared field lifecycle.
	 */
	public function __construct( private Forms $forms, private Processor $processor ) {
	}

	/**
	 * Require management permission and installed entry storage on every call.
	 *
	 * @return true|\WP_Error Access result.
	 */
	private function ready() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot manage entries.', 'logical-forms' ), 403 );
		}

		return Installer::VERSION === get_option( 'lforms_db_version' ) ? true : Storage::error();
	}

	/**
	 * Read a complete entry without changing values to match current settings.
	 *
	 * @param int $id Entry identity.
	 *
	 * @return array|\WP_Error Saved record.
	 */
	public function get( int $id ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$row = $this->read( $id );
		return is_wp_error( $row ) ? $row : Storage::decode( $row );
	}

	/**
	 * Query bounded summaries or full entries with header/field filters.
	 *
	 * @param array $args Native query arguments.
	 *
	 * @return array|\WP_Error Items, count and pagination.
	 */
	public function query( array $args = [] ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$args = apply_filters( 'logical_forms_entry_query_args', $args );
		return is_array( $args ) ? ( new Query() )->run( $args ) : $this->arguments();
	}

	/**
	 * Create a canonical entry through the current Field API, without actions.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $answers Unslashed native strings keyed by numeric field ID.
	 * @param int   $expected_form_version Definition actually read by the caller.
	 * @param array $options Optional is_test, attributed user_id and request_key.
	 *
	 * @return array|\WP_Error Saved or identically replayed entry.
	 */
	public function create( int $form_id, array $answers, int $expected_form_version, array $options = [] ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$allowed_options_keys = [
			'is_test',
			'user_id',
			'request_key',
		];

		if (
			$form_id < 1
			|| $expected_form_version < 1
			|| array_diff( array_keys( $options ), $allowed_options_keys )
			|| ( isset( $options['is_test'] ) && ! is_bool( $options['is_test'] ) )
			|| ( array_key_exists( 'is_test', $options ) && null === $options['is_test'] )
			|| ( array_key_exists( 'user_id', $options ) && ( ! is_int( $options['user_id'] ) || $options['user_id'] < 0 ) )
			|| ( array_key_exists( 'request_key', $options ) && ( ! is_string( $options['request_key'] ) || '' === $options['request_key'] || strlen( $options['request_key'] ) > 200 ) )
		) {
			return $this->arguments();
		}

		foreach ( $answers as $id => $value ) {
			if ( ! FieldIds::valid( $id ) || ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return $this->arguments();
			}
		}

		$user_id = $options['user_id'] ?? 0;

		if ( $user_id && ( ! get_userdata( $user_id ) || ! current_user_can( 'edit_user', $user_id ) ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot attribute this entry to that account.', 'logical-forms' ), 403 );
		}

		ksort( $answers, SORT_NUMERIC );
		$fingerprint_json = wp_json_encode(
			[
				$form_id,
				$expected_form_version,
				(object) $answers,
				$options['is_test'] ?? false,
				$user_id,
			]
		);

		if ( false === $fingerprint_json || strlen( $fingerprint_json ) > 1048576 ) {
			return $this->arguments();
		}

		$key         = isset( $options['request_key'] ) ? hash(
			'sha256',
			wp_json_encode(
				[
					get_current_user_id(),
					$options['request_key'],
				]
			)
		) : null;
		$fingerprint = $key ? hash( 'sha256', $fingerprint_json ) : null;
		$replay      = $this->replay( $form_id, $key, $fingerprint );

		if ( null !== $replay ) {
			return $replay;
		}

		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] ) {
			return Storage::error( 'logical_forms_form_unavailable', __( 'Entries cannot be created for a trashed form.', 'logical-forms' ), 404 );
		}

		if ( $form['version'] !== $expected_form_version ) {
			return $this->form_conflict();
		}

		$prepared = $this->prepare_answers( $answers, $form );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$result = \LogicalForms\Entries\Creation::save(
			$form,
			$prepared,
			[
				'origin'      => 'api',
				'key'         => $key,
				'fingerprint' => $fingerprint,
				'is_test'     => $options['is_test'] ?? false,
				'user_id'     => $user_id,
				'created_by'  => get_current_user_id(),
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['created'] ) {
			Storage::notify( 'logical_forms_entry_created', $result['entry'] );
		}

		return $result['entry'];
	}

	/**
	 * Update metadata and explicit answer changes against held versions.
	 *
	 * @param int      $id Entry identity.
	 * @param array    $changes Native metadata and optional partial answers.
	 * @param int      $expected_version Held entry edit version.
	 * @param int|null $expected_form_version Current form version, required for answers.
	 *
	 * @return array|\WP_Error Saved record or validation/conflict failure.
	 */
	public function update( int $id, array $changes, int $expected_version, ?int $expected_form_version = null ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$allowed_changes_keys = [
			'is_read',
			'status',
			'answers',
		];
		$allowed_status       = [
			'accepted',
			'spam',
			'trash',
		];

		if (
			array_diff( array_keys( $changes ), $allowed_changes_keys )
			|| ( array_key_exists( 'is_read', $changes ) && ! is_bool( $changes['is_read'] ) )
			|| ( array_key_exists( 'status', $changes ) && ! in_array( $changes['status'], $allowed_status, true ) )
		) {
			return $this->arguments();
		}

		$has_answers = array_key_exists( 'answers', $changes );
		$patch       = null;

		if ( ( $has_answers && ( ! is_array( $changes['answers'] ) || null === $expected_form_version || $expected_form_version < 1 ) ) || ( ! $has_answers && null !== $expected_form_version ) ) {
			return $this->arguments();
		}

		if ( $has_answers ) {
			$current = $this->get( $id );

			if ( is_wp_error( $current ) ) {
				return $current;
			}

			if ( $expected_version < 1 || $current['version'] !== $expected_version ) {
				return Storage::error( 'logical_forms_entry_conflict', __( 'This entry changed. Reload it before trying again.', 'logical-forms' ), 409 );
			}

			$form = $this->forms->get( $current['form_id'] );

			if ( is_wp_error( $form ) ) {
				return $form;
			}

			if ( 'trash' === $form['status'] ) {
				return Storage::error( 'logical_forms_form_unavailable', __( 'Restore the form before editing its entry answers.', 'logical-forms' ), 404 );
			}

			if ( $form['version'] !== $expected_form_version ) {
				return $this->form_conflict();
			}

			$patch = $this->prepare_answers( $changes['answers'], $form, true );

			if ( is_wp_error( $patch ) ) {
				return $patch;
			}

			unset( $changes['answers'] );
		}

		return $this->write( $id, $changes, $expected_version, false, $patch, $expected_form_version );
	}

	/**
	 * Permanently remove one entry and every derived row.
	 *
	 * @param int $id Entry identity.
	 * @param int $expected_version Held entry edit version.
	 *
	 * @return true|\WP_Error Deletion outcome.
	 */
	public function delete( int $id, int $expected_version ) {
		return $this->write( $id, [], $expected_version, true );
	}

	/**
	 * Share consistent lock order for entry edits and permanent erasure.
	 *
	 * @param int        $id Entry identity.
	 * @param array      $changes Valid metadata accompanying the optional answer patch.
	 * @param int        $expected_version Held edit version.
	 * @param bool       $delete Permanently erase instead of updating.
	 * @param array|null $patch Validated partial answers and projections.
	 * @param int|null   $expected_form_version Held current form version for answers.
	 *
	 * @return array|true|\WP_Error Mutation result.
	 */
	private function write( int $id, array $changes, int $expected_version, bool $delete, ?array $patch = null, ?int $expected_form_version = null ) {
		$current = $this->get( $id );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		try {
			$locked_form = $wpdb->get_row( $wpdb->prepare( 'SELECT version,status FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $current['form_id'] ), ARRAY_A );

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			if ( null !== $patch && ( ! $locked_form || (int) $locked_form['version'] !== $expected_form_version || 'trash' === $locked_form['status'] ) ) {
				return $this->form_conflict();
			}

			$row = $this->read( $id, true );

			if ( is_wp_error( $row ) ) {
				return $row;
			}

			$current = Storage::decode( $row );

			if ( is_wp_error( $current ) ) {
				return $current;
			}

			if ( $expected_version < 1 || $current['version'] !== $expected_version ) {
				return Storage::error( 'logical_forms_entry_conflict', __( 'This entry changed. Reload it before trying again.', 'logical-forms' ), 409 );
			}

			$saved        = array_replace( $current, $changes );
			$answer_write = null;

			if ( null !== $patch ) {
				$answer_write = $this->answer_write( $current, $patch );

				if ( is_wp_error( $answer_write ) ) {
					return $answer_write;
				}

				$saved['answers'] = $answer_write['answers'];
			}

			if ( ! $delete && $saved === $current && empty( $answer_write['index_changes'] ) ) {
				return $current;
			}

			if ( $delete ) {
				$entry_identity = [
					'id'      => $id,
					'version' => $expected_version,
				];

				if ( false === $wpdb->delete( Installer::index_table(), [ 'entry_id' => $id ] ) || 1 !== $wpdb->delete( Installer::entries_table(), $entry_identity ) ) {
					return Storage::error();
				}
			} else {
				++$saved['version'];
				$saved['updated_at'] = current_time( 'mysql', true );

				$data = [
					'is_read'    => (int) $saved['is_read'],
					'status'     => $saved['status'],
					'version'    => $saved['version'],
					'updated_at' => $saved['updated_at'],
				];

				if ( null !== $answer_write ) {
					$data['answers'] = $answer_write['json'];

					foreach ( $answer_write['index_changes'] as $field_id => $values ) {
						$index_identity = [
							'entry_id' => $id,
							'field_id' => $field_id,
						];

						if ( false === $wpdb->delete( Installer::index_table(), $index_identity ) ) {
							return Storage::error();
						}
					}

					$indexed = Storage::index( $id, $current['form_id'], $answer_write['index_changes'] );

					if ( is_wp_error( $indexed ) ) {
						return $indexed;
					}
				}

				$expected_entry = [
					'id'      => $id,
					'version' => $expected_version,
				];

				if ( 1 !== $wpdb->update( Installer::entries_table(), $data, $expected_entry ) ) {
					return Storage::error();
				}
			}

			$allowed_status_2 = [
				'trash',
				'spam',
			];

			if ( $delete || in_array( $saved['status'], $allowed_status_2, true ) ) {
				$canceled = \LogicalForms\Actions\RunStorage::cancel_owned( 'entry_id', $id, $delete );

				if ( is_wp_error( $canceled ) ) {
					return $canceled;
				}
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

		\LogicalForms\Actions\RunStorage::flush();
		Storage::notify( $delete ? 'logical_forms_entry_deleted' : 'logical_forms_entry_updated', $delete ? $current : $saved, $current );
		return $delete ? true : $saved;
	}

	/**
	 * Normalize and validate either a new entry or explicitly patched fields.
	 *
	 * @param array $answers Unslashed native answer strings.
	 * @param array $form Current saved definition.
	 * @param bool  $partial Validate only supplied fields during answer editing.
	 *
	 * @return array|\WP_Error Canonical answers, encoded JSON and query projections.
	 */
	private function prepare_answers( array $answers, array $form, bool $partial = false ) {
		return \LogicalForms\Entries\Answers::prepare( $this->processor, $answers, $form, $partial );
	}

	/**
	 * Merge a validated patch under the entry lock without rebuilding other fields.
	 *
	 * @param array $current Locked saved entry.
	 * @param array $patch Validated canonical patch and current projections.
	 *
	 * @return array|\WP_Error Complete answers and only changed field projections.
	 */
	private function answer_write( array $current, array $patch ) {
		$answers = array_replace( $current['answers'], $patch['answers'] );
		$json    = wp_json_encode( (object) $answers );

		if ( false === $json || strlen( $json ) > 1048576 ) {
			return $this->arguments();
		}

		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id,field_id,component,ordinal,value_kind,value_text FROM %i WHERE entry_id=%d', Installer::index_table(), $current['id'] ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		$existing = [];

		foreach ( $rows as $row ) {
			if ( (int) $row['form_id'] !== $current['form_id'] || 'text' !== $row['value_kind'] ) {
				return Storage::error();
			}

			$existing[ (int) $row['field_id'] ][] = [
				'component' => $row['component'],
				'ordinal'   => (int) $row['ordinal'],
				'kind'      => $row['value_kind'],
				'value'     => $row['value_text'],
			];
		}

		$index_changes = [];

		foreach ( $patch['values'] as $id => $values ) {
			$values = $this->ordered_values( $values );

			if ( $values !== $this->ordered_values( $existing[ $id ] ?? [] ) ) {
				$index_changes[ $id ] = $values;
			}
		}

		$combined    = array_replace( $existing, $patch['values'] );
		$bytes       = array_sum( array_map( 'strlen', $answers ) );
		$descriptors = 0;

		foreach ( $combined as $values ) {
			foreach ( $values as $value ) {
				$bytes += strlen( $value['value'] );
				++$descriptors;
			}
		}

		if ( $bytes > 2097152 || $descriptors > 2000 ) {
			return $this->arguments();
		}

		return [
			'answers'       => $answers,
			'json'          => $json,
			'index_changes' => $index_changes,
		];
	}

	/**
	 * Compare projections by identity/value, independent of provider array order.
	 *
	 * @param array $values Validated or saved text descriptors.
	 *
	 * @return array Deterministically ordered descriptors.
	 */
	private function ordered_values( array $values ): array {
		$ordered = [];

		foreach ( $values as $value ) {
			$ordered[] = [
				'component' => $value['component'],
				'ordinal'   => $value['ordinal'],
				'kind'      => $value['kind'],
				'value'     => $value['value'],
			];
		}

		usort(
			$ordered,
			static function ( $a, $b ) {
				$component = strcmp( $a['component'], $b['component'] );
				return 0 !== $component ? $component : ( $a['ordinal'] <=> $b['ordinal'] );
			}
		);
		return $ordered;
	}

	/**
	 * Read raw internal columns, optionally under a transaction lock.
	 *
	 * @param int  $id Entry identity.
	 * @param bool $lock Lock the row within an owned transaction.
	 *
	 * @return array|\WP_Error Internal row.
	 */
	private function read( int $id, bool $lock = false ) {
		global $wpdb;
		$sql = $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::entries_table(), $id );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared SQL with a fixed internal locking suffix.
		$row = $wpdb->get_row( $sql . ( $lock ? ' FOR UPDATE' : '' ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		return $row ? $row : Storage::error( 'logical_forms_entry_not_found', __( 'Entry not found.', 'logical-forms' ), 404 );
	}

	/**
	 * Resolve accepted request retries before current form validation.
	 *
	 * @param int         $form_id Form identity.
	 * @param string|null $key Scoped hashed request identity.
	 * @param string|null $fingerprint Original input fingerprint.
	 *
	 * @return array|\WP_Error|null Existing result, conflict, or no prior request.
	 */
	private function replay( int $form_id, ?string $key, ?string $fingerprint ) {
		return \LogicalForms\Entries\Creation::replay( $form_id, 'api', $key, $fingerprint );
	}

	/**
	 * Report a stale definition without leaking form data.
	 *
	 * @return \WP_Error Conflict.
	 */
	private function form_conflict(): \WP_Error {
		return Storage::error( 'logical_forms_form_conflict', __( 'The form changed. Read its current version before writing entry answers.', 'logical-forms' ), 409 );
	}

	/**
	 * Reject unsupported input rather than silently dropping API mistakes.
	 *
	 * @return \WP_Error Argument failure.
	 */
	private function arguments(): \WP_Error {
		return Storage::error( 'logical_forms_entry_arguments', __( 'Send valid entry arguments using the supported field IDs and native value types.', 'logical-forms' ), 400 );
	}
}
