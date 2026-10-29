<?php
/**
 * Supported PHP entry points for form configuration.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Forms\FieldInstances;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Expose a small facade over the same service used by the editor.
 */
final class API {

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
	 * Read an administrator-visible form with its complete definition.
	 *
	 * @param int $id Form identity.
	 *
	 * @return array|\WP_Error Saved record or failure.
	 */
	public static function get_form( int $id ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->get( $id );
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
	 * @param array $options Explicit confirm_delete_fields IDs for answer erasure.
	 *
	 * @return array|\WP_Error Exact saved record or failure, including conflicts.
	 */
	public static function update_form( int $id, array $changes, int $expected_version, array $options = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : $forms->update( $id, $changes, $expected_version, $options );
	}

	/**
	 * Read form identity, held version and resolved General Settings.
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
	 * @return \LogicalForms\Actions\FormActions|\WP_Error Ready service.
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
	 * Render an active saved form for visitors using registered field providers.
	 *
	 * @param int $form_id Form identity.
	 *
	 * @return string|\WP_Error Scoped HTML or unavailable/invalid form failure.
	 */
	public static function render_form( int $form_id ) {
		$renderer = Loader::renderer();
		return $renderer ? $renderer->render( $form_id ) : new \WP_Error(
			'logical_forms_not_ready',
			__( 'The renderer is available after field registration during init.', 'logical-forms' ),
			[
				'status' => 503,
			]
		);
	}

	/**
	 * Read one stored field instance without invoking its provider.
	 *
	 * @param int        $form_id   Form identity.
	 * @param int|string $field_id Stable field identity within the form.
	 *
	 * @return array|\WP_Error Stored field configuration or failure.
	 */
	public static function get_field( int $form_id, int|string $field_id ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms ) )->get( $form_id, $field_id );
	}

	/**
	 * Add an instance and its layout position using a generated stable identity.
	 *
	 * @param int   $form_id          Form identity.
	 * @param array $field            Type and optional settings/visible_when.
	 * @param array $placement        Empty to append, or row/beside target.
	 * @param int   $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public static function add_field( int $form_id, array $field, array $placement, int $expected_version ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms ) )->add( $form_id, $field, $placement, $expected_version );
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
	public static function update_field( int $form_id, int|string $field_id, array $changes, int $expected_version ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms ) )->update( $form_id, $field_id, $changes, $expected_version );
	}

	/**
	 * Remove an instance and clean up its field reference and empty row.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $field_id        Stable field identity.
	 * @param int        $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 * @param array      $options Explicit confirm_delete_fields IDs for answer erasure.
	 */
	public static function delete_field( int $form_id, int|string $field_id, int $expected_version, array $options = [] ) {
		$forms = self::forms();
		return is_wp_error( $forms ) ? $forms : ( new FieldInstances( $forms ) )->delete( $form_id, $field_id, $expected_version, $options );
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
	 * Record validated answers without triggering submission actions.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $answers Numeric field IDs mapped to unslashed strings.
	 * @param int   $expected_form_version Held saved form version.
	 * @param array $options Optional is_test, user_id and request_key.
	 *
	 * @return array|\WP_Error Saved or identically replayed record.
	 */
	public static function create_entry( int $form_id, array $answers, int $expected_form_version, array $options = [] ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->create( $form_id, $answers, $expected_form_version, $options );
	}

	/**
	 * Update metadata and explicit answer changes with optimistic concurrency.
	 *
	 * @param int      $id Entry identity.
	 * @param array    $changes Native is_read/status and optional partial answers.
	 * @param int      $expected_version Held entry version.
	 * @param int|null $expected_form_version Current form version, required for answers.
	 *
	 * @return array|\WP_Error Saved record or validation/conflict failure.
	 */
	public static function update_entry( int $id, array $changes, int $expected_version, ?int $expected_form_version = null ) {
		$entries = self::entries();
		return is_wp_error( $entries ) ? $entries : $entries->update( $id, $changes, $expected_version, $expected_form_version );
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
			return \LogicalForms\Entries\Storage::error( 'logical_forms_entry_arguments', __( 'Restore a trashed entry to accepted or spam.', 'logical-forms' ), 400 );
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
	 * Queue a new run using current entry answers and current action settings.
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
