<?php
/**
 * Authorized form access, validation and atomic persistence.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Actions\Configuration as ActionConfiguration;
use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Fields\Number;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Activity;
use LogicalForms\Entries\Storage;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\FieldIds;
use LogicalForms\Forms\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Own form table; uncached reads and compare-and-swap writes are intentional.

/**
 * Keep one form record authoritative without an ORM or a second write path.
 */
final class Forms {

	/**
	 * Shared document validator.
	 *
	 * @var Definition
	 */
	private Definition $definition;

	/**
	 * Shared field catalog for configured form objects.
	 *
	 * @var Fields\Registry
	 */
	private Fields\Registry $fields;

	/**
	 * Shared action catalog for configured form objects.
	 *
	 * @var ActionRegistry
	 */
	private ActionRegistry $actions;

	/**
	 * Receive the form validator without querying or installing storage.
	 *
	 * @param Definition      $definition Canonical document contract.
	 * @param Fields\Registry $fields     Existing field providers.
	 * @param ActionRegistry  $actions    Existing action providers.
	 */
	public function __construct( Definition $definition, Fields\Registry $fields, ActionRegistry $actions ) {
		$this->definition = $definition;
		$this->fields     = $fields;
		$this->actions    = $actions;
	}

	/**
	 * Require capability and an installed storage version for management operations.
	 *
	 * @return true|\WP_Error Access/storage result.
	 */
	private function ready() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error(
				'logical_forms_forbidden',
				__( 'You cannot manage forms.', 'logical-forms' ),
				[ 'status' => 403 ]
			);
		}

		return $this->storage_ready();
	}

	/**
	 * Check installed storage independently of administrative read permissions.
	 *
	 * @return true|\WP_Error Storage availability.
	 */
	private function storage_ready() {
		return Installer::VERSION === get_option( 'lforms_db_version' ) ? true : new \WP_Error(
			'logical_forms_storage',
			__( 'Form storage is not ready. Open the Forms administration screen to install it.', 'logical-forms' ),
			[ 'status' => 503 ]
		);
	}

	/**
	 * Read a fresh record without invoking field providers or altering saved data.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Form record, including its native definition.
	 */
	public function get( int $id ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		return $this->read( $id );
	}

	/**
	 * Read the stored configuration for trusted PHP callers.
	 *
	 * @internal Use API::get_form() or API::get_form_settings() from integrations.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Saved record or read failure.
	 */
	public function get_configuration( int $id ) {
		$ready = $this->storage_ready();
		return is_wp_error( $ready ) ? $ready : $this->read( $id );
	}

	/**
	 * Load a protected configured object through the same authorized read path.
	 *
	 * @param int $id Saved form identity.
	 *
	 * @return Form|\WP_Error Loaded snapshot or access/read failure.
	 */
	public function get_object( int $id ) {
		$form = $this->get( $id );
		return is_wp_error( $form ) ? $form : new Form( $form, $this->fields, $this->actions );
	}

	/**
	 * Load an active render object without private action configuration.
	 *
	 * @param int $id Saved form identity.
	 *
	 * @return Form|\WP_Error Public snapshot or unavailable form.
	 */
	public function get_public_object( int $id ) {
		$result = $this->submission_configuration( $id );
		return is_wp_error( $result ) ? $result : $result['form'];
	}

	/**
	 * Read form settings with additive defaults and a held edit version for trusted PHP callers.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Settings projection or read failure.
	 */
	public function get_settings( int $id ) {
		$form = $this->get_configuration( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$settings = Settings::prepare_saved( $form['definition']['settings'] );
		return is_wp_error( $settings ) ? $settings : [
			'id'       => $form['id'],
			'version'  => $form['version'],
			'title'    => $form['title'],
			'status'   => $form['status'],
			'settings' => $settings,
		];
	}

	/**
	 * Patch General Settings without replacing fields, layout or allocation data.
	 *
	 * @param int   $id Form identity.
	 * @param array $patch Optional title/status and partial native settings.
	 * @param int   $expected_version Version held by the editor.
	 *
	 * @return array|\WP_Error Complete saved form or validation/conflict error.
	 */
	public function update_settings( int $id, array $patch, int $expected_version ) {
		$form = $this->get( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( $form['version'] !== $expected_version ) {
			return Storage::error( 'logical_forms_conflict', __( 'This form changed in another session. Your edits are retained. Reload before saving again.', 'logical-forms' ), 409 );
		}

		$summary_columns = [
			'title',
			'status',
			'settings',
		];
		$allowed_status  = [
			'active',
			'inactive',
		];

		if (
			'trash' === $form['status']
			|| array_diff_key( $patch, array_flip( $summary_columns ) )
			|| ( array_key_exists( 'settings', $patch ) && ! is_array( $patch['settings'] ) )
			|| ( array_key_exists( 'status', $patch ) && ! in_array( $patch['status'], $allowed_status, true ) )
		) {
			return Storage::error( 'logical_forms_settings_invalid', __( 'Invalid General Settings command. Restore trashed forms before editing.', 'logical-forms' ), 400 );
		}

		$saved_settings = $form['definition']['settings'];
		$current        = Settings::prepare_saved( $saved_settings );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$settings = Settings::prepare( array_replace( $current, $patch['settings'] ?? [] ), $saved_settings );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		try {
			$valid = apply_filters( 'logical_forms_form_settings_validation', true, $patch, $form );
		} catch ( \Throwable $error ) {
			$valid = false;
		}

		if ( true !== $valid ) {
			return is_wp_error( $valid ) ? $valid : Storage::error( 'logical_forms_settings_validation', __( 'An extension could not validate these settings. Nothing was saved.', 'logical-forms' ), 400 );
		}

		$metadata_columns = [
			'title',
			'status',
		];
		$changes          = array_intersect_key( $patch, array_flip( $metadata_columns ) );

		if ( $settings !== $current ) {
			$changes['definition']             = $form['definition'];
			$changes['definition']['settings'] = $settings;
		}

		return $this->update( $id, $changes, $expected_version );
	}

	/**
	 * Read active configuration for rendering, excluding administrative metadata.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Bounded active-form rendering context or failure.
	 */
	public function get_public( int $id ) {
		$form = $this->get_public_object( $id );
		return is_wp_error( $form ) ? $form : $form->to_array();
	}

	/**
	 * Read a server-only action snapshot beside the public renderable form.
	 *
	 * @internal
	 *
	 * @param int $id Active form identity.
	 *
	 * @return array|\WP_Error Public Form object and private action configuration.
	 */
	public function submission_configuration( int $id ) {
		$ready = $this->storage_ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$form = $this->read( $id, true );

		if ( ! is_wp_error( $form ) ) {
			$access = self::check_public_access( $form );

			if ( is_wp_error( $access ) ) {
				return $access;
			}

			$availability = self::check_availability( $form );

			if ( is_wp_error( $availability ) ) {
				return $availability;
			}
		}

		return is_wp_error( $form ) ? $form : [
			'actions'    => $form['definition']['actions'],
			'form'       => ( new Form( $form, $this->fields, $this->actions ) )->for_frontend( true ),
			'saved_form' => $form,
		];
	}

	/**
	 * Apply availability rules to a full saved snapshot without exposing its settings.
	 *
	 * @param array $form Full saved form.
	 * @return true|\WP_Error Public availability result.
	 */
	public static function check_availability( array $form ) {
		try {
			/**
			 * Check enabled availability rules for a new public submission.
			 *
			 * Called during public reads and again under the form row lock before
			 * entry insertion. Callbacks must only read state.
			 *
			 * @param true|\WP_Error $available Current result.
			 * @param array          $form Full saved form, including private settings.
			 */
			$available = apply_filters( 'logical_forms_check_availability', true, $form );
		} catch ( \Throwable $failure ) {
			$available = null;
		}

		if ( true === $available || is_wp_error( $available ) ) {
			return $available;
		}

		return new \WP_Error( 'logical_forms_availability_error', __( 'Form availability could not be checked. Please try again.', 'logical-forms' ), [ 'status' => 503 ] );
	}

	/**
	 * Enforce visitor access independently of protected form and entry APIs.
	 *
	 * @param array $form Current saved form or public projection.
	 *
	 * @return true|\WP_Error Access result for the current WordPress user.
	 */
	public static function check_public_access( array $form ) {
		$access = apply_filters( 'logical_forms_public_access', true, $form );

		if ( is_wp_error( $access ) ) {
			return $access;
		}

		if ( ! empty( $form['definition']['settings']['hide_signed_in'] ) && is_user_logged_in() ) {
			$message = trim( $form['definition']['settings']['signed_in_message'] ?? '' );
			return new \WP_Error( 'logical_forms_signed_in', '' !== $message ? $message : __( 'You’re already signed in.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		if ( empty( $form['definition']['settings']['require_login'] ) || is_user_logged_in() ) {
			return true;
		}

		$message = trim( $form['definition']['settings']['login_message'] ?? '' );
		return new \WP_Error(
			'logical_forms_login_required',
			'' !== $message ? $message : __( 'Please log in to use this form.', 'logical-forms' ),
			[ 'status' => 403 ]
		);
	}

	/**
	 * Read fresh stored data after its caller applies the intended access policy.
	 *
	 * @param int  $id          Form identity.
	 * @param bool $active_only Limit public reads before decoding configuration.
	 *
	 * @return array|\WP_Error Decoded record or retained-data/read failure.
	 */
	private function read( int $id, bool $active_only = false ) {
		if ( $id < 1 ) {
			return new \WP_Error(
				'logical_forms_not_found',
				__( 'Form not found.', 'logical-forms' ),
				[ 'status' => 404 ]
			);
		}

		global $wpdb;

		if ( $active_only ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND status = %s', Installer::table(), $id, 'active' ), ARRAY_A );
		} else {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Installer::table(), $id ), ARRAY_A );
		}

		if ( $wpdb->last_error ) {
			return $this->storage_error();
		}

		if ( ! $row ) {
			return new \WP_Error(
				'logical_forms_not_found',
				__( 'Form not found.', 'logical-forms' ),
				[ 'status' => 404 ]
			);
		}

		$document = json_decode( $row['definition'], true );

		if ( Definition::VERSION !== (int) $row['schema_version'] || ! Definition::readable( $document ) ) {
			return new \WP_Error(
				'logical_forms_storage_format',
				__( 'This saved form uses an unsupported or unreadable definition. Its data has been retained.', 'logical-forms' ),
				[ 'status' => 422 ]
			);
		}

		$integer_columns = [
			'id',
			'version',
			'schema_version',
			'next_field_id',
			'created_by',
		];

		foreach ( $integer_columns as $key ) {
			$row[ $key ] = (int) $row[ $key ];
		}

		$row['definition'] = $document;
		return $row;
	}

	/**
	 * List metadata with bounded pagination and literal title search.
	 *
	 * @param array $args Optional page, per_page, search and status (all excludes trash).
	 *
	 * @return array|\WP_Error Items, total and pagination, without definitions.
	 */
	public function query( array $args = [] ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$args_values       = [
			'page'     => 1,
			'per_page' => 20,
			'search'   => '',
			'status'   => 'all',
		];
		$args              = array_replace( $args_values, $args );
		$allowed_args_keys = [
			'page',
			'per_page',
			'search',
			'status',
		];
		$allowed_status_2  = [
			'all',
			'active',
			'inactive',
			'trash',
		];

		if (
			array_diff( array_keys( $args ), $allowed_args_keys )
			|| ! is_int( $args['page'] )
			|| $args['page'] < 1
			|| ! is_int( $args['per_page'] )
			|| $args['per_page'] < 1
			|| $args['per_page'] > 100
			|| ! is_string( $args['search'] )
			|| ! in_array( $args['status'], $allowed_status_2, true )
		) {
			return new \WP_Error(
				'logical_forms_query',
				__( 'Invalid form query.', 'logical-forms' ),
				[ 'status' => 400 ]
			);
		}

		global $wpdb;
		$search = '%' . $wpdb->esc_like( sanitize_text_field( $args['search'] ) ) . '%';
		$status = 'all' === $args['status'] ? 'status <> \'trash\'' : $wpdb->prepare( 'status=%s', $args['status'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed or prepared status fragment.
		$total = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$status} AND title LIKE %s", Installer::table(), $search ) );

		if ( $wpdb->last_error ) {
			return $this->storage_error();
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed or prepared status fragment.
		$items = $wpdb->get_results( $wpdb->prepare( "SELECT id,title,status,version,schema_version,created_by,created_at,updated_at FROM %i WHERE {$status} AND title LIKE %s ORDER BY updated_at DESC,id DESC LIMIT %d OFFSET %d", Installer::table(), $search, $args['per_page'], ( $args['page'] - 1 ) * $args['per_page'] ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return $this->storage_error();
		}

		foreach ( $items as &$item ) {
			$identity_columns = [
				'id',
				'version',
				'schema_version',
				'created_by',
			];

			foreach ( $identity_columns as $key ) {
				$item[ $key ] = (int) $item[ $key ];
			}
		}

		unset( $item );
		return [
			'items'    => $items,
			'total'    => (int) $total,
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		];
	}

	/**
	 * Create a form only on an explicit authorized operation.
	 *
	 * @param array $args Optional title, status and definition.
	 * @param bool  $portable Retain portable settings with unavailable declarations on import.
	 *
	 * @return array|\WP_Error Saved record at version one.
	 */
	public function create( array $args = [], bool $portable = false ) {
		return $this->create_record( $args, $portable );
	}

	/**
	 * Duplicate a saved form as an inactive record.
	 *
	 * @internal
	 *
	 * @param array $form Saved source record verified by the Forms screen.
	 *
	 * @return array|\WP_Error Created form or failure.
	 */
	public function duplicate( array $form ) {
		$definition = $form['definition'];

		foreach ( $definition['actions']['items'] as $id => $action ) {
			if ( 'integrations' === $action['area'] ) {
				$definition['actions']['items'][ $id ]['enabled'] = false;
			}
		}

		return $this->create_record(
			[
				'title'      => mb_substr( $form['title'], 0, 240 ) . __( ' (copy)', 'logical-forms' ),
				'status'     => 'inactive',
				'definition' => $definition,
			],
			false,
			$form['definition']
		);
	}

	/**
	 * Validate and insert a new form through the shared creation lifecycle.
	 *
	 * @param array      $args Form metadata and definition.
	 * @param bool       $portable Retain portable settings with unavailable declarations on import.
	 * @param array|null $source Saved definition used when duplicating.
	 *
	 * @return array|\WP_Error Saved record at version one.
	 */
	private function create_record( array $args, bool $portable, ?array $source = null ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$form_defaults = [
			'title'      => __( 'Untitled form', 'logical-forms' ),
			'status'     => 'active',
			'definition' => [
				'fields' => [],
				'layout' => [
					'rows' => [],
				],
			],
		];
		$candidate     = array_replace( $form_defaults, $args );
		$prepared      = $this->prepare( $candidate, null, $portable, $source );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		global $wpdb;
		$now               = current_time( 'mysql', true );
		$row_values        = [
			'schema_version' => Definition::VERSION,
			'version'        => 1,
			'next_field_id'  => $prepared['definition']['fields'] ? max( array_keys( $prepared['definition']['fields'] ) ) + 1 : 1,
			'created_by'     => get_current_user_id(),
			'created_at'     => $now,
			'updated_at'     => $now,
		];
		$row               = array_merge( $prepared, $row_values );
		$record            = $row;
		$row['definition'] = Definition::json( $row['definition'] );

		if ( false === $row['definition'] || false === $wpdb->insert( Installer::table(), $row ) ) {
			return $this->storage_error();
		}

		$record['id'] = (int) $wpdb->insert_id;
		/**
		 * Publish logical_forms_form_created after cancellation/configuration observers.
		 *
		 * @param array $form Newly saved form.
		 * @param null $previous No prior form.
		 */
		$this->after_save( 'logical_forms_form_created', $record, null );
		return $record;
	}

	/**
	 * Update metadata and definition in one conditional database statement.
	 *
	 * @param int   $id               Form identity.
	 * @param array $changes          Title, status and/or complete definition.
	 * @param int   $expected_version Version originally loaded by the caller.
	 * @param array $options Explicit confirm_delete_fields IDs for field value erasure.
	 *
	 * @return array|\WP_Error Exact saved record or a validation/conflict failure.
	 */
	public function update( int $id, array $changes, int $expected_version, array $options = [] ) {
		$current = $this->get( $id );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$confirmed            = $options['confirm_delete_fields'] ?? [];
		$allowed_options_keys = [ 'confirm_delete_fields' ];

		if (
			array_diff( array_keys( $options ), $allowed_options_keys )
			|| ! is_array( $confirmed )
			|| ! array_is_list( $confirmed )
			|| count( array_filter( $confirmed, [ FieldIds::class, 'valid' ] ) ) !== count( $confirmed )
			|| count( array_unique( $confirmed ) ) !== count( $confirmed )
			|| ( array_key_exists( 'confirm_delete_fields', $options ) && null === $options['confirm_delete_fields'] )
		) {
			return Storage::error( 'logical_forms_entry_arguments', __( 'Confirm field deletion using the exact removed numeric field IDs.', 'logical-forms' ), 400 );
		}

		if ( $expected_version !== $current['version'] ) {
			return self::version_conflict();
		}

		if ( isset( $changes['definition'] ) && is_array( $changes['definition'] ) && ! array_key_exists( 'actions', $changes['definition'] ) ) {
			return Storage::error( 'logical_forms_definition_reload', __( 'Reload this editor before saving. Its definition is missing the retained action configuration.', 'logical-forms' ), 409 );
		}

		$tokens = $changes['field_tokens'] ?? [];
		unset( $changes['field_tokens'] );

		if ( ! is_array( $tokens ) ) {
			return new \WP_Error(
				'logical_forms_field_id',
				__( 'Invalid field allocation proof.', 'logical-forms' ),
				[ 'status' => 400 ]
			);
		}

		$definition_columns = [
			'title',
			'status',
			'definition',
		];
		$candidate          = array_replace( array_intersect_key( $current, array_flip( $definition_columns ) ), $changes );
		$prepared           = $this->prepare( $candidate, $current );

		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}

		foreach ( $prepared['definition']['fields'] as $field_id => $field ) {
			if ( ! isset( $current['definition']['fields'][ $field_id ] ) && ( $field_id >= $current['next_field_id'] || ! FieldIds::verified( $id, $field_id, $tokens[ $field_id ] ?? null ) ) ) {
				return new \WP_Error(
					'logical_forms_field_id',
					__( 'Create new field IDs through the Field API or builder before saving.', 'logical-forms' ),
					[ 'status' => 400 ]
				);
			}
		}

		if ( $prepared['title'] === $current['title'] && $prepared['status'] === $current['status'] && $prepared['definition'] === $current['definition'] ) {
			return $current;
		}

		global $wpdb;
		$json = Definition::json( $prepared['definition'] );
		$now  = current_time( 'mysql', true );

		if ( false === $json ) {
			return $this->storage_error();
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		$committed = false;
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT version FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $id ) );

			if ( $wpdb->last_error ) {
				return $this->storage_error();
			}

			if ( (int) $locked !== $expected_version ) {
				return Storage::error( 'logical_forms_conflict', __( 'This form changed while saving. Your edits have been retained.', 'logical-forms' ), 409 );
			}

			$cleanup = Storage::remove_fields( $current, $prepared['definition'], $confirmed );

			if ( is_wp_error( $cleanup ) ) {
				return $cleanup;
			}

			$disabled = [];

			foreach ( $current['definition']['actions']['items'] as $action_id => $action ) {
				if ( ! ( $prepared['definition']['actions']['items'][ $action_id ]['enabled'] ?? false ) ) {
					$disabled[] = $action_id;
				}
			}

			if ( 'trash' === $prepared['status'] || $disabled ) {
				$canceled = RunStorage::cancel_owned( 'form_id', $id, false, 'trash' === $prepared['status'] ? [] : $disabled );

				if ( is_wp_error( $canceled ) ) {
					return $canceled;
				}
			}

			$written = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET title=%s,status=%s,definition=%s,schema_version=%d,version=version+1,updated_at=%s WHERE id=%d AND version=%d', Installer::table(), $prepared['title'], $prepared['status'], $json, Definition::VERSION, $now, $id, $expected_version ) );

			if ( 1 !== $written ) {
				return $this->storage_error();
			}

			$committed = Transaction::commit();

			if ( ! $committed ) {
				return $this->storage_error();
			}
		} catch ( \Throwable $failure ) {
			return $this->storage_error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		$saved_values = [
			'version'        => $expected_version + 1,
			'schema_version' => Definition::VERSION,
			'updated_at'     => $now,
		];
		$saved        = array_replace( $current, $prepared, $saved_values );
		/**
		 * Publish logical_forms_form_updated after cancellation/configuration observers.
		 *
		 * @param array $saved Saved form.
		 * @param array $previous Previous form.
		 */
		$this->after_save( 'logical_forms_form_updated', $saved, $current );
		return $saved;
	}

	/**
	 * Count every entry owned by a form for permanent deletion.
	 *
	 * @param int $id Form identity.
	 *
	 * @return int|\WP_Error Entry count or storage failure.
	 *
	 * @internal
	 */
	public function deletion_entry_count( int $id ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		global $wpdb;
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) );

		return null === $count ? $this->storage_error() : (int) $count;
	}

	/**
	 * Permanently delete a confirmed trash form and its owned data.
	 *
	 * @param int $id Form identity.
	 * @param int $version Confirmed version.
	 * @param int $entry_count Confirmed entry count.
	 *
	 * @return array|\WP_Error Cleanup result or failure.
	 *
	 * @internal
	 */
	public function delete_trashed( int $id, int $version, int $entry_count ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;

		try {
			$form = $wpdb->get_row( $wpdb->prepare( 'SELECT status,version FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $id ), ARRAY_A );

			if ( $wpdb->last_error ) {
				return $this->storage_error();
			}

			if ( ! $form || 'trash' !== $form['status'] || (int) $form['version'] !== $version ) {
				return Storage::error( 'logical_forms_conflict', __( 'This form is no longer in Trash at the confirmed version. Reload before trying again.', 'logical-forms' ), 409 );
			}

			$count = $this->deletion_entry_count( $id );

			if ( is_wp_error( $count ) ) {
				return $count;
			}

			if ( $count !== $entry_count ) {
				return Storage::error( 'logical_forms_conflict', __( 'The entry count changed. Review the form in Trash before trying again.', 'logical-forms' ), 409 );
			}

			$uploads = Uploads::queue_form_deletion( $id );

			if ( is_wp_error( $uploads ) ) {
				return $uploads;
			}

			$runs = RunStorage::cancel_owned( 'form_id', $id, true );

			if ( is_wp_error( $runs ) ) {
				return $runs;
			}

			if (
				false === $wpdb->delete( Installer::notes_table(), [ 'form_id' => $id ] )
				|| false === $wpdb->delete( Activity::table(), [ 'form_id' => $id ] )
				|| false === $wpdb->delete( Installer::index_table(), [ 'form_id' => $id ] )
				|| false === $wpdb->delete( Installer::entries_table(), [ 'form_id' => $id ] )
				|| 1 !== $wpdb->delete( Installer::table(), [ 'id' => $id ] )
			) {
				return $this->storage_error();
			}

			$committed = Transaction::commit();

			if ( ! $committed ) {
				return $this->storage_error();
			}
		} catch ( \Throwable $failure ) {
			return $this->storage_error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		/**
		 * Publish logical_forms_form_deleted only after permanent deletion commits.
		 *
		 * @param array $record Deleted form ID only.
		 * @param null $previous No previous-record payload.
		 */
		Storage::do_action( 'logical_forms_form_deleted', [ 'id' => $id ] );
		return [ 'uploads_pending' => Uploads::finish_form_deletion( $uploads ) ];
	}

	/**
	 * Validate new instance settings before spending a field identity.
	 *
	 * @param array $field Candidate instance.
	 *
	 * @return array|\WP_Error Canonical field or permission/configuration failure.
	 */
	public function prepare_field( array $field ) {
		$ready  = $this->ready();
		$result = is_wp_error( $ready ) ? $ready : $this->definition->field( $field );

		if ( is_wp_error( $result ) && ! is_wp_error( $ready ) ) {
			$result->add_data(
				array_merge(
					(array) $result->get_error_data(),
					[ 'status' => 400 ]
				)
			);
		}

		return $result;
	}

	/**
	 * Reserve one field ID without saving or versioning the draft definition.
	 *
	 * Read back the incremented counter while the reservation transaction still
	 * owns the write. Abandoned reservations intentionally leave gaps.
	 *
	 * @param int $id Form identity.
	 * @param int $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Numeric field ID and allocation proof.
	 */
	public function allocate_field_id( int $id, int $expected_version ) {
		$form = $this->get( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] || $expected_version !== $form['version'] ) {
			return new \WP_Error(
				'logical_forms_conflict',
				__( 'Reload the saved form before adding fields.', 'logical-forms' ),
				[ 'status' => 409 ]
			);
		}

		global $wpdb;
		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		$committed = false;
		try {
			$table   = Installer::table();
			$written = $wpdb->query( $wpdb->prepare( "UPDATE %i SET next_field_id=next_field_id+1 WHERE id=%d AND version=%d AND status <> 'trash' AND next_field_id < %d", $table, $id, $expected_version, FieldIds::MAX ) );

			if ( false === $written ) {
				return $this->storage_error();
			}

			if ( 1 !== $written ) {
				return new \WP_Error(
					'logical_forms_conflict',
					__( 'The form changed or its ID space is exhausted. Reload before trying again.', 'logical-forms' ),
					[ 'status' => 409 ]
				);
			}

			$field_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT next_field_id FROM %i WHERE id=%d', $table, $id ) ) - 1;

			if ( $wpdb->last_error || ! FieldIds::valid( $field_id ) ) {
				return $this->storage_error();
			}

			$committed = Transaction::commit();

			if ( ! $committed ) {
				return $this->storage_error();
			}
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		return [
			'field_id' => $field_id,
			'token'    => FieldIds::token( $id, $field_id ),
		];
	}

	/**
	 * Apply a documented extension filter and validate every resulting value.
	 *
	 * @param array      $candidate Title, status and definition.
	 * @param array|null $previous  Previous record, or null during creation.
	 * @param bool       $portable Retain portable settings with unavailable declarations on import.
	 * @param array|null $source    Saved definition used when duplicating.
	 *
	 * @return array|\WP_Error Canonical candidate.
	 */
	private function prepare( array $candidate, ?array $previous, bool $portable = false, ?array $source = null ) {
		try {
			$candidate = apply_filters( 'logical_forms_form_before_save', $candidate, $previous );
		} catch ( \Throwable $error ) {
			return new \WP_Error(
				'logical_forms_save_interrupted',
				__( 'An extension could not prepare the form. Nothing was saved.', 'logical-forms' ),
				[ 'status' => 400 ]
			);
		}

		$allowed_candidate_keys = [
			'title',
			'status',
			'definition',
		];
		$allowed_status_3       = [
			'inactive',
			'active',
			'trash',
		];

		if (
			! is_array( $candidate )
			|| array_diff( array_keys( $candidate ), $allowed_candidate_keys )
			|| ! isset( $candidate['title'], $candidate['status'], $candidate['definition'] )
			|| ! is_string( $candidate['title'] )
			|| ! is_string( $candidate['status'] )
			|| ! in_array( $candidate['status'], $allowed_status_3, true )
			|| ! is_array( $candidate['definition'] )
			|| 1 !== preg_match( '//u', $candidate['title'] )
		) {
			return new \WP_Error(
				'logical_forms_form_invalid',
				__( 'Invalid form metadata.', 'logical-forms' ),
				[ 'status' => 400 ]
			);
		}

		$title = sanitize_text_field( $candidate['title'] );

		if ( '' === trim( $title ) || preg_match_all( '/./us', $title ) > 255 ) {
			return new \WP_Error(
				'logical_forms_title_invalid',
				__( 'Enter a form name of at most 255 characters.', 'logical-forms' ),
				[ 'status' => 400 ]
			);
		}

		$definition = $this->definition->prepare(
			$candidate['definition'],
			$previous['definition'] ?? null,
			array_replace(
				$candidate,
				[ 'id' => $previous['id'] ?? 0 ]
			),
			$portable,
			$source
		);
		return is_wp_error( $definition ) ? $definition : [
			'title'      => $title,
			'status'     => $candidate['status'],
			'definition' => $definition,
		];
	}

	/**
	 * Check a calculated Number in the current builder draft without saving.
	 *
	 * @internal
	 *
	 * @param int   $id Form identity.
	 * @param int   $expected_version Version held by the builder.
	 * @param int   $field_id Selected Number field.
	 * @param array $definition Unsaved form definition.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate_calculation( int $id, int $expected_version, int $field_id, array $definition ) {
		$current = $this->get( $id );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		if ( $expected_version !== $current['version'] ) {
			return self::version_conflict();
		}

		$fields = $definition['fields'] ?? null;
		$layout = $definition['layout'] ?? null;

		if ( ! is_array( $fields ) || ! is_array( $layout ) ) {
			return Storage::error( 'logical_forms_form_invalid', __( 'Invalid form definition.', 'logical-forms' ), 400 );
		}

		$field = $fields[ $field_id ] ?? null;

		if ( ! is_array( $field ) || ! Number::has_saved_formula( $field ) || ! has_filter( 'logical_forms_calculation_formula' ) ) {
			return Storage::error( 'logical_forms_calculation_disabled', __( 'Enable calculation on this Number field first.', 'logical-forms' ), 400 );
		}

		return apply_filters( 'logical_forms_calculation_formula', true, $field_id, $fields, $layout );
	}

	/**
	 * Report that a builder is working from an older version of the form.
	 *
	 * @return \WP_Error Version conflict.
	 */
	private static function version_conflict(): \WP_Error {
		return Storage::error(
			'logical_forms_conflict',
			__( 'This form changed in another session. Your edits are still here. Reload the saved form before trying again.', 'logical-forms' ),
			409
		);
	}

	/**
	 * Finish a saved form's lifecycle without misreporting its committed write.
	 *
	 * Flush cancellation observers first, then action-configuration changes, then
	 * the caller's literal created/updated form hook. Preserve the saved/previous
	 * payload and bounded after-save diagnostic if the final observer fails.
	 *
	 * @param string     $hook     Created or updated hook.
	 * @param array      $form     Saved record.
	 * @param array|null $previous Previous record when updating.
	 *
	 * @return void
	 */
	private function after_save( string $hook, array $form, ?array $previous ): void {
		RunStorage::flush();
		ActionConfiguration::after_form_save( $form, $previous );

		try {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Only literal logical_forms_form_created/updated tags from the two successful save callers reach this private method.
			do_action( $hook, $form, $previous );
		} catch ( \Throwable $error ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Safe diagnostic; the committed save must still return success.
			error_log( 'Logical Forms: an after-save callback failed; the form is already saved.' );
		}
	}

	/**
	 * Return a storage failure without exposing SQL or stored field content.
	 *
	 * @return \WP_Error Safe diagnostic.
	 */
	private function storage_error(): \WP_Error {
		return new \WP_Error(
			'logical_forms_storage',
			__( 'The form could not be read or saved. Your current edits have been retained.', 'logical-forms' ),
			[ 'status' => 503 ]
		);
	}
}
