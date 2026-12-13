<?php
/**
 * Supported PHP entry points for Logical Forms.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Forms\FieldInstances;
use LogicalForms\Forms\Identifier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expose a small facade over the same service used by the editor.
 */
final class API {

	/**
	 * Describe selected-form entry export columns without loading entry values.
	 *
	 * @param int $form_id Saved form identity.
	 *
	 * @return array|\WP_Error Column descriptors or protected read failure.
	 */
	public static function get_entry_export_columns( int $form_id ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new Export\Entries( $forms, Loader::entries(), Loader::fields() ) )->columns( $form_id );
	}

	/**
	 * Export matches to a caller-owned CSV stream without HTTP or database writes.
	 *
	 * @param int      $form_id Saved form identity.
	 * @param array    $args Selected columns and entry query filters.
	 * @param resource $stream Caller-owned writable stream.
	 *
	 * @return array|\WP_Error Written row/column counts or failure.
	 */
	public static function export_entries( int $form_id, array $args, $stream ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new Export\Entries( $forms, Loader::entries(), Loader::fields() ) )->run( $form_id, $args, $stream );
	}

	/**
	 * Export selected saved forms as a native JSON-ready configuration bundle.
	 *
	 * @param array $ids Numeric form IDs.
	 *
	 * @return array|\WP_Error Bundle or protected read error.
	 */
	public static function export_forms( array $ids ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new Export\Forms( $forms ) )->data( $ids );
	}

	/**
	 * Inspect form dependencies and resource mappings without writing records.
	 *
	 * @param array $bundle Decoded forms envelope.
	 * @param array $mappings Explicit destination resource mappings.
	 *
	 * @return array|\WP_Error Per-form candidates/issues or failure.
	 */
	public static function inspect_form_import( array $bundle, array $mappings = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new Import\Forms( $forms, Loader::fields(), Loader::action_types() ) )->inspect( $bundle, $mappings );
	}

	/**
	 * Import configuration as new forms without importing entries or jobs.
	 *
	 * @param array $bundle Decoded forms envelope.
	 * @param array $options Selected bundle indexes and explicit resource mappings.
	 *
	 * @return array|\WP_Error Created forms and failures, or rejected request.
	 */
	public static function import_forms( array $bundle, array $options = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new Import\Forms( $forms, Loader::fields(), Loader::action_types() ) )->run( $bundle, $options );
	}

	/**
	 * Read one site's settings group for server-side use.
	 *
	 * The returned values may include credentials. Read registered groups after
	 * the logical_forms_register_site_settings_tabs action.
	 *
	 * @param string $slug Core settings group or registered site tab slug.
	 *
	 * @return array|\WP_Error Setting values or a read failure.
	 */
	public static function get_site_settings( string $slug ) {
		if ( 'captcha' === $slug ) {
			return Captcha\Settings::get();
		}

		if ( 'email' === $slug ) {
			$settings = Notifications\Delivery::settings();
			return is_wp_error( $settings ) ? $settings : [ 'mode' => $settings['mode'] ];
		}

		if ( 'messages' === $slug ) {
			$settings = Messages::settings();
			return is_wp_error( $settings ) ? $settings : $settings['values'];
		}

		return Settings\SiteTabs::values( $slug );
	}

	/**
	 * Export the complete product settings snapshot, including saved keys.
	 *
	 * @return array|\WP_Error Native bundle or authorization/validation failure.
	 */
	public static function export_settings() {
		return ( new Export\Settings() )->data();
	}

	/**
	 * Replace product configuration using the complete settings snapshot.
	 *
	 * @param array $bundle Decoded settings envelope.
	 *
	 * @return array|\WP_Error Applied settings or failure.
	 */
	public static function import_settings( array $bundle ) {
		return ( new Import\Settings() )->run( $bundle );
	}

	/**
	 * Resolve the initialized service without creating a second registry.
	 *
	 * @return Forms|\WP_Error Initialized service or lifecycle error.
	 */
	private static function forms() {
		return Loader::forms() ?? new \WP_Error(
			'logical_forms_not_ready',
			__( 'The forms API is available after field registration during init.', 'logical-forms' ),
			[
				'status' => 503,
			]
		);
	}

	/**
	 * Read the complete saved form configuration from server-side PHP.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Saved record or failure.
	 */
	public static function get_form( int $id ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->get_configuration( $id );
	}

	/**
	 * Load a configured form from the same saved record as get_form.
	 *
	 * @param int $id Saved form identity.
	 *
	 * @return Form|\WP_Error Configured snapshot or read failure.
	 */
	public static function get_form_object( int $id ) {
		$form = self::get_form( $id );
		return is_wp_error( $form ) ? $form : new Form( $form, Loader::fields(), Loader::action_types() );
	}

	/**
	 * Query form metadata with pagination and title search.
	 *
	 * @param array $args Page, per_page and search.
	 *
	 * @return array|\WP_Error Items, total, page and per_page, or failure.
	 */
	public static function query_forms( array $args = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->query( $args );
	}

	/**
	 * Create a form from native configuration values.
	 *
	 * @param array $args Optional title, status and definition.
	 *
	 * @return array|\WP_Error Complete saved record at version one, or failure.
	 */
	public static function create_form( array $args = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->create( $args );
	}

	/**
	 * Save changes against the version originally loaded by the caller.
	 *
	 * @param int   $id               Form identity.
	 * @param array $changes          Title, status and/or complete definition.
	 * @param int   $expected_version Held edit version.
	 * @param array $options Explicit confirm_delete_fields IDs for field value erasure.
	 *
	 * @return array|\WP_Error Exact saved record or failure, including conflicts.
	 */
	public static function update_form( int $id, array $changes, int $expected_version, array $options = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->update( $id, $changes, $expected_version, $options );
	}

	/**
	 * Read form identity, held version and resolved settings from server-side PHP.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Settings projection or failure.
	 */
	public static function get_form_settings( int $id ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->get_settings( $id );
	}

	/**
	 * Patch native General Settings through the shared versioned form writer.
	 *
	 * @param int   $id Form identity.
	 * @param array $patch Optional title/status and partial settings.
	 * @param int   $expected_version Held form version.
	 *
	 * @return array|\WP_Error Complete saved form or failure.
	 */
	public static function update_form_settings( int $id, array $patch, int $expected_version ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->update_settings( $id, $patch, $expected_version );
	}

	/**
	 * Resolve the action configuration service without another provider registry.
	 *
	 * @return Actions\FormActions|\WP_Error Ready service.
	 */
	private static function actions() {
		return Loader::actions() ?? new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}

	/**
	 * Read protected saved action configurations.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $args Optional area/type filters.
	 *
	 * @return array|\WP_Error Versioned collection or failure.
	 */
	public static function get_form_actions( int $form_id, array $args = [] ) {
		$actions = self::actions();
		return is_wp_error( $actions ) ? $actions : $actions->get_all( $form_id, $args );
	}

	/**
	 * Read one protected action instance.
	 *
	 * @param int $form_id Form identity.
	 * @param int $action_id Numeric action identity.
	 *
	 * @return array|\WP_Error Configuration or failure.
	 */
	public static function get_form_action( int $form_id, int $action_id ) {
		$actions = self::actions();
		return is_wp_error( $actions ) ? $actions : $actions->get( $form_id, $action_id );
	}

	/**
	 * Request a new action instance under current provider constraints.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $configuration New instance settings.
	 * @param int   $expected_version Held form version.
	 *
	 * @return array|\WP_Error Allocated task action and saved form, or failure.
	 */
	public static function add_form_action( int $form_id, array $configuration, int $expected_version ) {
		$actions = self::actions();
		return is_wp_error( $actions ) ? $actions : $actions->add( $form_id, $configuration, $expected_version );
	}

	/**
	 * Update one action through the shared versioned form writer.
	 *
	 * @param int   $form_id Form identity.
	 * @param int   $action_id Action identity.
	 * @param array $patch Partial mutable settings.
	 * @param int   $expected_version Held form version.
	 *
	 * @return array|\WP_Error Action identity and saved form, or failure.
	 */
	public static function update_form_action( int $form_id, int $action_id, array $patch, int $expected_version ) {
		$actions = self::actions();
		return is_wp_error( $actions ) ? $actions : $actions->update( $form_id, $action_id, $patch, $expected_version );
	}

	/**
	 * Request action deletion while protecting the required fallback.
	 *
	 * @param int $form_id Form identity.
	 * @param int $action_id Action identity.
	 * @param int $expected_version Held form version.
	 *
	 * @return array|\WP_Error Deleted action identity and saved form, or protected-default failure.
	 */
	public static function delete_form_action( int $form_id, int $action_id, int $expected_version ) {
		$actions = self::actions();
		return is_wp_error( $actions ) ? $actions : $actions->delete( $form_id, $action_id, $expected_version );
	}

	/**
	 * Reorder the exact action identities in one settings area.
	 *
	 * @param int    $form_id Owning form.
	 * @param string $area Action area.
	 * @param array  $ids Complete ordered action IDs.
	 * @param int    $expected_version Held form version.
	 *
	 * @return array|\WP_Error Saved form or validation failure.
	 */
	public static function reorder_form_actions( int $form_id, string $area, array $ids, int $expected_version ) {
		$actions = self::actions();
		return is_wp_error( $actions ) ? $actions : $actions->reorder( $form_id, $area, $ids, $expected_version );
	}

	/**
	 * Render an active saved form for visitors using registered field providers.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $field_values Initial embed values keyed by configured parameter name.
	 *
	 * @return string|\WP_Error Scoped HTML or unavailable/invalid form failure.
	 */
	public static function render_form( int $form_id, array $field_values = [] ) {
		$renderer = Loader::renderer();
		return $renderer ? $renderer->render( $form_id, $field_values ) : new \WP_Error(
			'logical_forms_not_ready',
			__( 'The renderer is available after field registration during init.', 'logical-forms' ),
			[
				'status' => 503,
			]
		);
	}

	/**
	 * Read one stored field from server-side PHP without invoking its provider.
	 *
	 * @param int        $form_id   Form identity.
	 * @param int|string $field_id Stable field identity within the form.
	 *
	 * @return array|\WP_Error Stored field configuration or failure.
	 */
	public static function get_field( int $form_id, $field_id ) {
		$field_id = Identifier::coerce( $field_id );
		$forms    = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms, Loader::fields() ) )->get( $form_id, $field_id );
	}

	/**
	 * Add an instance and its layout position using a generated stable identity.
	 *
	 * @param int   $form_id          Form identity.
	 * @param array $field            Type and optional settings/conditional_logic.
	 * @param array $placement        Empty to append, or row/beside target.
	 * @param int   $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public static function add_field( int $form_id, array $field, array $placement, int $expected_version ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms, Loader::fields() ) )->add( $form_id, $field, $placement, $expected_version );
	}

	/**
	 * Patch a field while preserving unspecified settings and layout.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $field_id        Stable field identity.
	 * @param array      $changes          Field configuration with partial settings.
	 * @param int        $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public static function update_field( int $form_id, $field_id, array $changes, int $expected_version ) {
		$field_id = Identifier::coerce( $field_id );
		$forms    = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms, Loader::fields() ) )->update( $form_id, $field_id, $changes, $expected_version );
	}

	/**
	 * Remove an instance and clean up its field reference and empty row.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $field_id        Stable field identity.
	 * @param int        $expected_version Held form edit version.
	 * @param array      $options          Explicit confirm_delete_fields IDs for field value erasure.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public static function delete_field( int $form_id, $field_id, int $expected_version, array $options = [] ) {
		$field_id = Identifier::coerce( $field_id );
		$forms    = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms, Loader::fields() ) )->delete( $form_id, $field_id, $expected_version, $options );
	}

	/**
	 * Persist a field or complete Section at a main or child layout position.
	 *
	 * @param int   $form_id Owning form identity.
	 * @param int   $field_id Moving field identity.
	 * @param array $placement Row/beside target with optional group identity.
	 * @param int   $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Saved field/form or failure.
	 */
	public static function move_field( int $form_id, int $field_id, array $placement, int $expected_version ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms, Loader::fields() ) )->move( $form_id, $field_id, $placement, $expected_version );
	}

	/**
	 * Resolve the initialized protected entry service.
	 *
	 * @return Entries|\WP_Error Ready service or lifecycle error.
	 */
	private static function entries() {
		return Loader::entries() ?? new \WP_Error(
			'logical_forms_not_ready',
			__( 'The entries API is available after field registration during init.', 'logical-forms' ),
			[
				'status' => 503,
			]
		);
	}

	/**
	 * Stage a PHP HTTP upload for an authorized entry API caller.
	 *
	 * @param int   $form_id Form identity.
	 * @param int   $field_id Upload field identity.
	 * @param array $php_upload Native PHP upload record.
	 * @param int   $expected_form_version Held form version.
	 *
	 * @return array|\WP_Error Staged attachment descriptor.
	 */
	public static function upload_file( int $form_id, int $field_id, array $php_upload, int $expected_form_version ) {
		$target = Uploads::target( $form_id, $field_id, $expected_form_version );
		return is_wp_error( $target ) ? $target : Uploads::stage( $target, $php_upload, Uploads::api_owner() );
	}

	/**
	 * Read safe file metadata through the existing entry permission check.
	 *
	 * @param int $entry_id Entry identity.
	 * @param int $field_id Field identity.
	 *
	 * @return array|\WP_Error File descriptors, including missing-file markers.
	 */
	public static function get_entry_files( int $entry_id, int $field_id ) {
		$entry = self::get_entry( $entry_id );

		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		$form = self::get_form( $entry['form_id'] );

		if ( is_wp_error( $form ) || 'file_upload' !== ( $form['definition']['fields'][ $field_id ]['type'] ?? '' ) ) {
			return is_wp_error( $form ) ? $form : new \WP_Error( 'logical_forms_upload_field', __( 'This is not a File Upload field.', 'logical-forms' ) );
		}

		$files = [];

		foreach ( $entry['field_values'][ $field_id ] ?? [] as $id ) {
			$files[] = Uploads::descriptor( (int) $id ) ?? [
				'id'      => (int) $id,
				'missing' => true,
			];
		}

		return $files;
	}

	/**
	 * Delete only an unclaimed file staged by this API account.
	 *
	 * @param int $attachment_id Attachment identity.
	 * @param int $form_id Form identity.
	 * @param int $field_id Upload field identity.
	 * @param int $expected_form_version Held form version.
	 *
	 * @return true|\WP_Error Removal outcome.
	 */
	public static function delete_temporary_upload( int $attachment_id, int $form_id, int $field_id, int $expected_form_version ) {
		$target = Uploads::target( $form_id, $field_id, $expected_form_version );
		return is_wp_error( $target ) ? $target : Uploads::delete_temporary( $attachment_id, $form_id, $field_id, Uploads::api_owner() );
	}

	/**
	 * Retrieve a complete protected entry by ID.
	 *
	 * @param int $id Entry identity.
	 *
	 * @return array|\WP_Error Entry record.
	 */
	public static function get_entry( int $id ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->get( $id );
	}

	/**
	 * Retrieve a bounded filtered page of entry summaries or full records.
	 *
	 * @param array $args Header/field filters and pagination.
	 *
	 * @return array|\WP_Error Paginated entries.
	 */
	public static function query_entries( array $args = [] ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->query( $args );
	}

	/**
	 * Read an accepted public submission owned by the current signed-in user.
	 *
	 * @param int $id Entry identity.
	 *
	 * @return array|\WP_Error Saved record for trusted PHP callers.
	 */
	public static function get_owned_submission( int $id ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->get_owned_submission( $id );
	}

	/**
	 * List the current user's accepted public submissions for one form.
	 *
	 * @param int $form_id Form identity.
	 * @param int $page Requested page.
	 *
	 * @return array|\WP_Error Paginated owner summaries.
	 */
	public static function query_owned_submissions( int $form_id, int $page = 1 ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->query_owned_submissions( $form_id, $page );
	}

	/**
	 * Apply a trusted extension's field policy to a versioned owner edit.
	 *
	 * @param int      $id Entry identity.
	 * @param array    $input Unslashed extension input.
	 * @param int      $expected_version Held entry version.
	 * @param int      $expected_form_version Held form version.
	 * @param callable $policy Return authorized field values or a WP_Error from raw input, locked form and entry.
	 * @param string   $upload_owner Server-derived owner of staged files for this edit.
	 *
	 * @return array|\WP_Error Saved record or failure.
	 */
	public static function update_owned_submission( int $id, array $input, int $expected_version, int $expected_form_version, callable $policy, string $upload_owner = '' ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->update_owned_submission( $id, $input, $expected_version, $expected_form_version, $policy, $upload_owner );
	}

	/**
	 * Record validated field values without triggering submission actions.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $field_values Numeric field IDs mapped to unslashed strings.
	 * @param int   $expected_form_version Held saved form version.
	 * @param array $options Optional is_test, user_id and request_key.
	 *
	 * @return array|\WP_Error Saved or identically replayed record.
	 */
	public static function create_entry( int $form_id, array $field_values, int $expected_form_version, array $options = [] ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->create( $form_id, $field_values, $expected_form_version, $options );
	}

	/**
	 * Update metadata and explicit field value changes with optimistic concurrency.
	 *
	 * @param int      $id Entry identity.
	 * @param array    $changes Native is_read/status and optional partial field values.
	 * @param int      $expected_version Held entry version.
	 * @param int|null $expected_form_version Current form version, required for field values.
	 *
	 * @return array|\WP_Error Saved record or validation/conflict failure.
	 */
	public static function update_entry( int $id, array $changes, int $expected_version, ?int $expected_form_version = null ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->update( $id, $changes, $expected_version, $expected_form_version );
	}

	/**
	 * Append an integration outcome to an existing entry's activity.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $form_id Owning form identity.
	 * @param string $key Provider-prefixed event identity, stable if the event is retried.
	 * @param string $title Safe display title.
	 * @param string $detail Safe display detail.
	 * @return bool Whether the activity was recorded.
	 */
	public static function record_entry_activity( int $entry_id, int $form_id, string $key, string $title, string $detail ): bool {
		return Entries\Activity::record( $entry_id, $form_id, $key, $title, $detail );
	}

	/**
	 * Move an entry to trash without erasing its data.
	 *
	 * @param int $id Entry identity.
	 * @param int $expected_version Held entry version.
	 *
	 * @return array|\WP_Error Trashed record.
	 */
	public static function trash_entry( int $id, int $expected_version ) {
		return self::update_entry(
			$id,
			[
				'status' => 'trash',
			],
			$expected_version
		);
	}

	/**
	 * Restore a trashed entry to an explicitly chosen classification.
	 *
	 * @param int    $id Entry identity.
	 * @param string $status Target accepted or spam status.
	 * @param int    $expected_version Held entry version.
	 *
	 * @return array|\WP_Error Restored record or invalid-state failure.
	 */
	public static function restore_entry( int $id, string $status, int $expected_version ) {
		$current = self::get_entry( $id );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$allowed_status = [
			'accepted',
			'spam',
		];

		if ( 'trash' !== $current['status'] || ! in_array( $status, $allowed_status, true ) ) {
			return Entries\Storage::error( 'logical_forms_entry_arguments', __( 'Restore a trashed entry to accepted or spam.', 'logical-forms' ), 400 );
		}

		return self::update_entry(
			$id,
			[
				'status' => $status,
			],
			$expected_version
		);
	}

	/**
	 * Permanently erase an entry and all its generated index rows.
	 *
	 * @param int $id Entry identity.
	 * @param int $expected_version Held entry version.
	 *
	 * @return true|\WP_Error Erasure outcome.
	 */
	public static function delete_entry( int $id, int $expected_version ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->delete( $id, $expected_version );
	}

	/**
	 * Query a bounded page of safe action run metadata.
	 *
	 * @param array $args Bounded query filters.
	 *
	 * @return array|\WP_Error Safe result or protected command failure.
	 */
	public static function query_action_runs( array $args = [] ) {
		$service = Loader::runs();
		return $service ? $service->query( $args ) : new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}

	/**
	 * Read safe metadata for one action run.
	 *
	 * @param int $run_id Run identity.
	 *
	 * @return array|\WP_Error Safe result or protected command failure.
	 */
	public static function get_action_run( int $run_id ) {
		$service = Loader::runs();
		return $service ? $service->get( $run_id ) : new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}

	/**
	 * Retry the same retained payload with version and request-key checks.
	 *
	 * @param int   $run_id Run identity.
	 * @param int   $expected_run_version Held run version.
	 * @param array $options Request controls and possible-duplicate acknowledgement.
	 *
	 * @return array|\WP_Error Safe result or protected command failure.
	 */
	public static function retry_action_run( int $run_id, int $expected_run_version, array $options ) {
		$service = Loader::runs();
		return $service ? $service->retry( $run_id, $expected_run_version, $options ) : new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}

	/**
	 * Cancel pending work or request cancellation of an in-progress attempt.
	 *
	 * @param int $run_id Run identity.
	 * @param int $expected_run_version Held run version.
	 *
	 * @return array|\WP_Error Safe result or protected command failure.
	 */
	public static function cancel_action_run( int $run_id, int $expected_run_version ) {
		$service = Loader::runs();
		return $service ? $service->cancel( $run_id, $expected_run_version ) : new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}

	/**
	 * Queue a new run using current entry field values and current action settings.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $action_id Action identity.
	 * @param int    $expected_entry_version Held entry version.
	 * @param int    $expected_form_version Held form version.
	 * @param string $request_key Opaque command deduplication token.
	 * @param array  $options Request controls and possible-duplicate acknowledgement.
	 *
	 * @return array|\WP_Error Safe result or protected command failure.
	 */
	public static function resend_entry_action( int $entry_id, int $action_id, int $expected_entry_version, int $expected_form_version, string $request_key, array $options = [] ) {
		$service = Loader::runs();
		return $service ? $service->resend( $entry_id, $action_id, $expected_entry_version, $expected_form_version, $request_key, $options ) : new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}

	/**
	 * Process a bounded pending batch as authorized maintenance.
	 *
	 * @return array|\WP_Error Safe result or protected command failure.
	 */
	public static function process_pending_actions() {
		$service = Loader::runs();
		return $service ? $service->process_pending() : new \WP_Error( 'logical_forms_not_ready', __( 'The Actions API is available after provider registration during init.', 'logical-forms' ) );
	}
}
