<?php
/**
 * Isolated development instance storage; this is not production form storage.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Save resolved settings with held versions in one non-autoloaded demo option.
 */
final class FieldDemoStore {

	/**
	 * Shared public field lifecycle.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Owned option, replaceable by integration fixtures.
	 *
	 * @var string
	 */
	private string $option;

	/**
	 * Receive explicit demo dependencies.
	 *
	 * @param Registry $fields Field lifecycle.
	 * @param string   $option    Owned option identity.
	 */
	public function __construct( Registry $fields, string $option = 'lforms_field_api_demo' ) {
		$this->fields = $fields;
		$this->option = $option;
	}

	/**
	 * Supply known, unsaved field instances without writing on page load.
	 *
	 * @return array Seed definitions.
	 */
	public function seeds(): array {
		return [
			'text'      => [
				'type'     => 'text',
				'settings' => [
					'label' => 'Example text',
				],
			],
			'email'     => [
				'type'     => 'email',
				'settings' => [
					'label'    => 'Work email',
					'required' => true,
				],
			],
			'reference' => [
				'type'     => 'acme_reference',
				'settings' => [
					'label'    => 'Case reference',
					'required' => true,
					'prefix'   => 'CASE-',
				],
			],
			'invoice'   => [
				'type'     => 'acme_reference',
				'settings' => [
					'label'    => 'Invoice reference',
					'required' => true,
					'prefix'   => 'INV-',
				],
			],
		];
	}

	/**
	 * Read a fresh JSON snapshot for the value/digest/CAS relationship.
	 *
	 * @return array|\WP_Error Raw snapshot and instances.
	 */
	private function read() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read the exact current demo option for compare-and-swap.
		$raw    = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $wpdb->options, $this->option ) );
		$fields = null === $raw ? [] : json_decode( $raw, true );

		if ( $wpdb->last_error || ! is_array( $fields ) ) {
			return new \WP_Error( 'logical_forms_demo_storage', __( 'The development field settings could not be read.', 'logical-forms' ) );
		}

		return [
			'raw'    => $raw,
			'fields' => $fields,
		];
	}

	/**
	 * Derive a view and version from one snapshot without rewriting unknown data.
	 *
	 * @param array  $snapshot Current option snapshot.
	 * @param string $key      Known instance key.
	 *
	 * @return array|\WP_Error Current configuration, including missing-provider detail.
	 */
	private function project( array $snapshot, string $key ) {
		$seeds = $this->seeds();

		if ( ! isset( $seeds[ $key ] ) ) {
			return new \WP_Error( 'logical_forms_demo_field', __( 'Unknown development field instance.', 'logical-forms' ) );
		}

		$raw = array_key_exists( $key, $snapshot['fields'] ) ? $snapshot['fields'][ $key ] : $seeds[ $key ];

		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'logical_forms_demo_storage', __( 'The saved instance has an unexpected format.', 'logical-forms' ) );
		}

		$instance = $this->fields->create( $key, $raw );
		$prepared = is_wp_error( $instance ) ? $instance : $instance->to_array();
		$field    = is_wp_error( $prepared ) ? $raw : $prepared;
		return [
			'field'          => $field,
			'version'        => hash( 'sha256', wp_json_encode( $field ) ),
			'provider_error' => is_wp_error( $prepared ) ? $prepared : null,
		];
	}

	/**
	 * Load a demo instance without creating its option.
	 *
	 * @param string $key Instance key.
	 *
	 * @return array|\WP_Error Snapshot view or error.
	 */
	public function load( string $key ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_demo_forbidden', __( 'You cannot view the field development panel.', 'logical-forms' ) );
		}

		$snapshot = $this->read();
		return is_wp_error( $snapshot ) ? $snapshot : $this->project( $snapshot, $key );
	}

	/**
	 * Validate and atomically save one instance while preserving other instances.
	 *
	 * @param string $key      Known instance key.
	 * @param array  $settings Complete native options.
	 * @param string $version  Version held by the editor.
	 *
	 * @return true|\WP_Error Save result.
	 */
	public function save( string $key, array $settings, string $version ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_demo_forbidden', __( 'You cannot change these development fields.', 'logical-forms' ) );
		}

		$snapshot = $this->read();

		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}

		$current = $this->project( $snapshot, $key );

		if ( is_wp_error( $current ) || $current['provider_error'] ) {
			return is_wp_error( $current ) ? $current : $current['provider_error'];
		}

		if ( ! hash_equals( $current['version'], $version ) ) {
			return new \WP_Error( 'logical_forms_demo_conflict', __( 'This field changed in another session. Reload before saving.', 'logical-forms' ) );
		}

		$field             = $current['field'];
		$field['settings'] = $settings;
		$instance          = $this->fields->create( $key, $field );
		$field             = is_wp_error( $instance ) ? $instance : $instance->to_array();

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$next         = $snapshot['fields'];
		$next[ $key ] = $field;
		$json         = wp_json_encode( $next );

		if ( false === $json ) {
			return new \WP_Error( 'logical_forms_demo_storage', __( 'The development field could not be encoded.', 'logical-forms' ) );
		}

		if ( $json === $snapshot['raw'] ) {
			return true;
		}

		if ( null === $snapshot['raw'] ) {
			$written = add_option( $this->option, $json, '', false );
		} else {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic write only to the dedicated development option.
			$written = 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s', $wpdb->options, $json, $this->option, $snapshot['raw'] ) );
			wp_cache_delete( $this->option, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		return $written ? true : new \WP_Error( 'logical_forms_demo_storage', __( 'The development field could not be saved. Reload before retrying.', 'logical-forms' ) );
	}
}
