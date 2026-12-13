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
use LogicalForms\Fields\Registry;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Retention\Runner as RetentionRunner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Owned uncached entry reads and transactional writes.

/**
 * Record validated field values without invoking a visitor submission workflow.
 */
final class Entries {

	/**
	 * Authorized form operations.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Shared field lifecycle.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Receive the existing form and field services.
	 *
	 * @param Forms    $forms Authorized form operations.
	 * @param Registry $fields Shared field lifecycle.
	 */
	public function __construct( Forms $forms, Registry $fields ) {
		$this->forms  = $forms;
		$this->fields = $fields;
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

		return $this->record( $id );
	}

	/**
	 * Decode an entry after the caller has selected an access policy.
	 *
	 * @param int $id Entry identity.
	 *
	 * @return array|\WP_Error Saved record.
	 */
	private function record( int $id ) {
		$row = $this->read( $id );
		return is_wp_error( $row ) ? $row : Storage::decode( $row );
	}

	/**
	 * Read a signed-in owner's accepted public submission.
	 *
	 * @param int $id Entry identity.
	 *
	 * @return array|\WP_Error Saved record for trusted server-side use.
	 */
	public function get_owned_submission( int $id ) {
		if ( ! get_current_user_id() ) {
			return $this->owner_unavailable();
		}

		if ( Installer::VERSION !== get_option( 'lforms_db_version' ) ) {
			return Storage::error();
		}

		$entry = $this->record( $id );
		return ! is_wp_error( $entry ) && $this->is_owned_submission( $entry ) ? $entry : $this->owner_unavailable();
	}

	/**
	 * List the signed-in owner's accepted public submissions for one form.
	 *
	 * @param int $form_id Form identity.
	 * @param int $page Requested page.
	 *
	 * @return array|\WP_Error Owner's summaries and pagination.
	 */
	public function query_owned_submissions( int $form_id, int $page = 1 ) {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return $this->owner_unavailable();
		}

		if ( Installer::VERSION !== get_option( 'lforms_db_version' ) ) {
			return Storage::error();
		}

		$args = [
			'form_id' => $form_id,
			'user_id' => $user_id,
			'origin'  => 'submission',
			'page'    => $page,
		];
		return ( new Query() )->run( $args );
	}

	/**
	 * Check ownership and entry provenance for the current request.
	 *
	 * @param array $entry Decoded entry.
	 *
	 * @return bool Whether owner access is possible.
	 */
	private function is_owned_submission( array $entry ): bool {
		$user_id = get_current_user_id();
		return $user_id > 0 && $user_id === $entry['user_id'] && 'submission' === $entry['origin'] && 'accepted' === $entry['status'] && ! $entry['is_test'];
	}

	/**
	 * Return one response for missing and inaccessible entries.
	 *
	 * @return \WP_Error Access error.
	 */
	private function owner_unavailable(): \WP_Error {
		return Storage::error( 'logical_forms_owner_entry_unavailable', __( 'This submission is unavailable.', 'logical-forms' ), 404 );
	}

	/**
	 * Update a public submission through a trusted extension's field policy.
	 *
	 * The policy receives raw input and the locked form and entry in that order.
	 * It must return only authorized field values, or a WP_Error.
	 *
	 * @param int      $id Entry identity.
	 * @param array    $input Unslashed extension input.
	 * @param int      $expected_version Entry version presented to the owner.
	 * @param int      $expected_form_version Form version presented to the owner.
	 * @param callable $policy Trusted extension's field patch callback.
	 * @param string   $upload_owner Server-derived owner of staged files for this edit.
	 *
	 * @return array|\WP_Error Saved record or failure.
	 */
	public function update_owned_submission( int $id, array $input, int $expected_version, int $expected_form_version, callable $policy, string $upload_owner = '' ) {
		return $this->write( $id, [], $expected_version, false, null, $expected_form_version, $policy, $input, $upload_owner );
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
	 * @param array $field_values Unslashed native strings, lists or maps keyed by numeric field ID.
	 * @param int   $expected_form_version Definition actually read by the caller.
	 * @param array $options Optional is_test, attributed user_id and request_key.
	 *
	 * @return array|\WP_Error Saved or identically replayed entry.
	 */
	public function create( int $form_id, array $field_values, int $expected_form_version, array $options = [] ) {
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

		foreach ( $field_values as $id => $value ) {
			if ( ! FieldIds::valid( $id ) || ! Fields\Values::valid( $value ) ) {
				return $this->arguments();
			}
		}

		$raw_values = wp_json_encode( (object) $field_values );

		if ( false === $raw_values || strlen( $raw_values ) > 1048576 ) {
			return $this->arguments();
		}

		foreach ( $field_values as $id => $value ) {
			$field_values[ $id ] = Fields\Values::fingerprint( $value );
		}

		$user_id = $options['user_id'] ?? 0;

		if ( $user_id && ( ! get_userdata( $user_id ) || ! current_user_can( 'edit_user', $user_id ) ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot attribute this entry to that account.', 'logical-forms' ), 403 );
		}

		ksort( $field_values, SORT_NUMERIC );
		$fingerprint_json = wp_json_encode(
			[
				$form_id,
				$expected_form_version,
				(object) $field_values,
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

		$prepared = $this->prepare_values( $field_values, $form );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		$result = Entries\Creation::save(
			$form,
			$prepared,
			[
				'origin'       => 'api',
				'key'          => $key,
				'fingerprint'  => $fingerprint,
				'is_test'      => $options['is_test'] ?? false,
				'user_id'      => $user_id,
				'created_by'   => get_current_user_id(),
				'upload_owner' => Uploads::api_owner(),
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['created'] ) {
			/**
			 * Publish logical_forms_entry_created after the entry transaction commits.
			 *
			 * @param array $entry Saved entry.
			 * @param null $previous No previous entry.
			 */
			Storage::do_action( 'logical_forms_entry_created', $result['entry'] );
		}

		return $result['entry'];
	}

	/**
	 * Update metadata and explicit field value changes against held versions.
	 *
	 * @param int      $id Entry identity.
	 * @param array    $changes Native metadata and optional partial field values.
	 * @param int      $expected_version Held entry edit version.
	 * @param int|null $expected_form_version Current form version, required for field values.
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
			'field_values',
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

		$has_field_values = array_key_exists( 'field_values', $changes );
		$patch            = null;

		if (
			( $has_field_values && ( ! is_array( $changes['field_values'] ) || null === $expected_form_version || $expected_form_version < 1 ) )
			|| ( ! $has_field_values && null !== $expected_form_version )
		) {
			return $this->arguments();
		}

		if ( $has_field_values ) {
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
				return Storage::error( 'logical_forms_form_unavailable', __( 'Restore the form before editing its entry values.', 'logical-forms' ), 404 );
			}

			if ( $form['version'] !== $expected_form_version ) {
				return $this->form_conflict();
			}

			$patch = $this->prepare_values( $changes['field_values'], $form, true, $current['field_values'] );

			if ( is_wp_error( $patch ) ) {
				return $patch;
			}

			unset( $changes['field_values'] );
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
	 * Erase through the existing transaction with a live privacy policy guard.
	 *
	 * @param int      $id Entry identity.
	 * @param int      $expected_version Expected version.
	 * @param callable $policy Trusted operation-local guard, run under form/entry locks.
	 * @return true|\WP_Error Erasure outcome.
	 */
	public function erase_personal_data( int $id, int $expected_version, callable $policy ) {
		return $this->write( $id, [], $expected_version, true, null, null, null, [], '', $policy );
	}

	/**
	 * Trash an entry under the scheduled service's live eligibility guard.
	 *
	 * @param int      $id Entry identity.
	 * @param int      $expected_version Candidate version.
	 * @param callable $policy Trusted operation-local guard, inside the transaction.
	 * @return array|\WP_Error Saved entry or guarded failure.
	 * @internal
	 */
	public function trash_for_retention( int $id, int $expected_version, callable $policy ) {
		return $this->write( $id, [ 'status' => 'trash' ], $expected_version, false, null, null, null, [], '', $policy );
	}

	/**
	 * Share consistent lock order for entry edits and permanent erasure.
	 *
	 * @param int           $id Entry identity.
	 * @param array         $changes Valid metadata accompanying the optional field value patch.
	 * @param int           $expected_version Held edit version.
	 * @param bool          $delete Permanently erase instead of updating.
	 * @param array|null    $patch Validated partial field values and projections.
	 * @param int|null      $expected_form_version Held current form version for field values.
	 * @param callable|null $owner_policy Optional owner-only field patch callback.
	 * @param array         $owner_input Unslashed input for that callback.
	 * @param string        $upload_owner Server-derived upload owner, or the default API actor.
	 * @param callable|null $erasure_policy Optional trusted privacy guard under the existing locks.
	 *
	 * @return array|true|\WP_Error Mutation result.
	 */
	private function write( int $id, array $changes, int $expected_version, bool $delete, ?array $patch = null, ?int $expected_form_version = null, ?callable $owner_policy = null, array $owner_input = [], string $upload_owner = '', ?callable $erasure_policy = null ) {
		if ( null !== $erasure_policy && RetentionRunner::authorized() ) {
			// The trusted retention adapter supplies its live guard; public reads retain their capability checks.
			$current = Installer::VERSION === get_option( 'lforms_db_version' ) ? $this->record( $id ) : Storage::error();
		} else {
			$current = $owner_policy ? $this->get_owned_submission( $id ) : $this->get( $id );
		}

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed       = false;
		$claimed_uploads = [];
		try {
			$locked_form = $wpdb->get_row( $wpdb->prepare( 'SELECT version,status FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $current['form_id'] ), ARRAY_A );

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			if ( $owner_policy && ( ! $locked_form || 'active' !== $locked_form['status'] ) ) {
				return $this->owner_unavailable();
			}

			if ( ( null !== $patch || $owner_policy ) && ( ! $locked_form || (int) $locked_form['version'] !== $expected_form_version || 'trash' === $locked_form['status'] ) ) {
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

			if ( $owner_policy && ! $this->is_owned_submission( $current ) ) {
				return $this->owner_unavailable();
			}

			if ( $expected_version < 1 || $current['version'] !== $expected_version ) {
				return Storage::error( 'logical_forms_entry_conflict', __( 'This entry changed. Reload it before trying again.', 'logical-forms' ), 409 );
			}

			if ( null !== $erasure_policy ) {
				$allowed = $erasure_policy( $current );

				if ( true !== $allowed ) {
					return is_wp_error( $allowed ) ? $allowed : Storage::error();
				}
			}

			if ( $owner_policy ) {
				$form = $this->forms->get_configuration( $current['form_id'] );

				if ( is_wp_error( $form ) ) {
					return $form;
				}

				$owner_values = call_user_func( $owner_policy, $owner_input, $form, $current );

				if ( is_wp_error( $owner_values ) || [] === $owner_values ) {
					return [] === $owner_values ? $current : $owner_values;
				}

				if ( ! is_array( $owner_values ) ) {
					return $this->arguments();
				}

				$patch = $this->prepare_values( $owner_values, $form, true, $current['field_values'] );

				if ( is_wp_error( $patch ) ) {
					return $patch;
				}
			}

			$saved           = array_replace( $current, $changes );
			$prepared_values = null;

			if ( null !== $patch ) {
				$prepared_values = $this->merge_values( $current, $patch );

				if ( is_wp_error( $prepared_values ) ) {
					return $prepared_values;
				}

				$saved['field_values'] = $prepared_values['field_values'];
			}

			if ( ! $delete && $saved === $current && empty( $prepared_values['index_changes'] ) ) {
				return $current;
			}

			if ( ! $delete && 'accepted' === $saved['status'] && ( null !== $patch || 'accepted' !== $current['status'] ) ) {
				$form = $owner_policy ? $form : $this->forms->get_configuration( $current['form_id'] );

				if ( is_wp_error( $form ) ) {
					return $form;
				}

				$restoring = 'accepted' !== $current['status'];
				$fields    = $restoring ? apply_filters( 'logical_forms_restore_duplicate_fields', [], $this->fields, $form, $saved['field_values'] ) : ( $patch['unique_fields'] ?? [] );

				if ( is_wp_error( $fields ) ) {
					return $fields;
				}

				$unique = apply_filters( 'logical_forms_check_duplicate_values', true, $form, $saved['field_values'], $fields, $saved['is_test'], $id, $restoring ? [] : $current['field_values'], true );

				if ( is_wp_error( $unique ) ) {
					return $unique;
				}
			}

			if ( $delete ) {
				$entry_identity = [
					'id'      => $id,
					'version' => $expected_version,
				];

				if (
					false === $wpdb->delete( Installer::notes_table(), [ 'entry_id' => $id ] )
					|| false === $wpdb->delete( Entries\Activity::table(), [ 'entry_id' => $id ] )
					|| false === $wpdb->delete( Installer::index_table(), [ 'entry_id' => $id ] )
					|| 1 !== $wpdb->delete( Installer::entries_table(), $entry_identity )
				) {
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

				if ( null !== $prepared_values ) {
					$data['field_values'] = $prepared_values['json'];

					foreach ( $prepared_values['index_changes'] as $field_id => $values ) {
						$index_identity = [
							'entry_id' => $id,
							'field_id' => $field_id,
						];

						if ( false === $wpdb->delete( Installer::index_table(), $index_identity ) ) {
							return Storage::error();
						}
					}

					$indexed = Storage::index( $id, $current['form_id'], $prepared_values['index_changes'] );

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

				if ( $saved['field_values'] !== $current['field_values'] && ! Entries\Activity::edited( $saved, get_current_user_id() ) ) {
					return Storage::error();
				}
			}

			$allowed_status_2 = [
				'trash',
				'spam',
			];

			if ( $delete || ( $current['status'] !== $saved['status'] && in_array( $saved['status'], $allowed_status_2, true ) ) ) {
				$canceled = Actions\RunStorage::cancel_owned( 'entry_id', $id, $delete );

				if ( is_wp_error( $canceled ) ) {
					return $canceled;
				}
			}

			if ( null !== $patch ) {
				$upload_form     = $owner_policy ? $form : $this->forms->get_configuration( $current['form_id'] );
				$upload_entry    = array_replace( $saved, [ 'field_values' => $patch['field_values'] ] );
				$claimed_uploads = is_wp_error( $upload_form ) ? $upload_form : Uploads::claim( $upload_entry, $upload_form, '' === $upload_owner ? Uploads::api_owner() : $upload_owner );

				if ( is_wp_error( $claimed_uploads ) ) {
					return $claimed_uploads;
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

		Actions\RunStorage::flush();

		if ( $claimed_uploads ) {
			Uploads::committed( $claimed_uploads, $saved, $upload_form );
		}

		/**
		 * Publish logical_forms_entry_deleted or logical_forms_entry_updated after commit.
		 *
		 * @param array $entry Deleted or saved entry, respectively.
		 * @param array $previous Previous entry.
		 */
		Storage::do_action( $delete ? 'logical_forms_entry_deleted' : 'logical_forms_entry_updated', $delete ? $current : $saved, $current );
		return $delete ? true : $saved;
	}

	/**
	 * Normalize and validate either a new entry or explicitly patched fields.
	 *
	 * @param array $field_values Unslashed native field value strings, lists or maps.
	 * @param array $form Current saved definition.
	 * @param bool  $partial Validate only supplied fields during field value editing.
	 * @param array $existing Stored values for calculation dependencies.
	 *
	 * @return array|\WP_Error Canonical field values, encoded JSON and query projections.
	 */
	private function prepare_values( array $field_values, array $form, bool $partial = false, array $existing = [] ) {
		return Entries\FieldValues::prepare(
			$this->fields,
			$field_values,
			$form,
			$partial,
			false,
			[],
			null,
			[],
			$existing
		);
	}

	/**
	 * Merge a validated patch under the entry lock without rebuilding other fields.
	 *
	 * @param array $current Locked saved entry.
	 * @param array $patch Validated canonical patch and current projections.
	 *
	 * @return array|\WP_Error Complete field values and only changed field projections.
	 */
	private function merge_values( array $current, array $patch ) {
		$field_values = array_replace( $current['field_values'], $patch['field_values'] );
		$json         = wp_json_encode( (object) $field_values );

		if ( false === $json || strlen( $json ) > 1048576 ) {
			return $this->arguments();
		}

		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT form_id,field_id,component,ordinal,row_path,value_kind,value_text FROM %i WHERE entry_id=%d', Installer::index_table(), $current['id'] ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		$existing = [];
		$kinds    = [ 'text', 'number' ];

		foreach ( $rows as $row ) {
			if ( (int) $row['form_id'] !== $current['form_id'] || ! in_array( $row['value_kind'], $kinds, true ) ) {
				return Storage::error();
			}

			$existing[ (int) $row['field_id'] ][] = [
				'component' => $row['component'],
				'ordinal'   => (int) $row['ordinal'],
				'row_path'  => $row['row_path'],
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
		$bytes       = array_sum( array_map( [ Fields\Values::class, 'bytes' ], $field_values ) );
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
			'field_values'  => $field_values,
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
				'row_path'  => $value['row_path'] ?? '',
				'kind'      => $value['kind'],
				'value'     => $value['value'],
			];
		}

		usort(
			$ordered,
			static function ( $a, $b ) {
				$path = strcmp( $a['row_path'], $b['row_path'] );

				if ( 0 !== $path ) {
					return $path;
				}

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
		return Entries\Creation::replay( $form_id, 'api', $key, $fingerprint );
	}

	/**
	 * Report a stale definition without leaking form data.
	 *
	 * @return \WP_Error Conflict.
	 */
	private function form_conflict(): \WP_Error {
		return Storage::error( 'logical_forms_form_conflict', __( 'The form changed. Read its current version before writing entry values.', 'logical-forms' ), 409 );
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
