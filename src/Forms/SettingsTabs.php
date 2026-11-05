<?php
/**
 * Registered tabs and portable per-form settings owned by extensions.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share tab declarations between the native editor and the definition writer.
 */
final class SettingsTabs {

	/**
	 * Registered tabs keyed by extension slug.
	 *
	 * @var array
	 */
	private static array $tabs = [];

	/**
	 * Register one tab with an ordered set of standard settings controls.
	 *
	 * @param string $slug Stable, prefixed extension slug.
	 * @param array  $tab  Title, optional description, position, capability and fields.
	 *
	 * @return true|\WP_Error Registration outcome.
	 */
	public static function register( string $slug, array $tab ) {
		$defaults = [
			'description' => '',
			'position'    => 50,
			'capability'  => 'manage_options',
		];
		$reserved = [
			'general',
			'appearance',
			'confirmations',
			'notifications',
		];
		$controls = [
			'text',
			'textarea',
			'number',
			'select',
			'checkbox',
			'toggle',
		];
		$tab      = array_replace( $defaults, $tab );

		if (
			! Schema::valid_key( $slug )
			|| in_array( $slug, $reserved, true )
			|| isset( self::$tabs[ $slug ] )
			|| ! is_string( $tab['title'] ?? null )
			|| '' === trim( $tab['title'] )
			|| ! is_string( $tab['description'] )
			|| ! is_int( $tab['position'] )
			|| ! Schema::valid_key( $tab['capability'] )
			|| ! is_array( $tab['fields'] ?? null )
			|| ! $tab['fields']
		) {
			return Schema::error( __( 'Invalid or duplicate form settings tab.', 'logical-forms' ) );
		}

		$schema = Schema::declarations( $tab['fields'] );

		if ( is_wp_error( $schema ) ) {
			return $schema;
		}

		foreach ( $schema as $field ) {
			if ( ! in_array( $field['type'], $controls, true ) ) {
				return Schema::error( __( 'Unsupported form settings control.', 'logical-forms' ) );
			}
		}

		$valid = Schema::field_defaults( $schema );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$tab['fields']       = $schema;
		self::$tabs[ $slug ] = $tab;
		return true;
	}

	/**
	 * Get a registered tab.
	 *
	 * @param string $slug Extension identity.
	 *
	 * @return array|null Registered declaration.
	 */
	public static function get( string $slug ): ?array {
		return self::$tabs[ $slug ] ?? null;
	}

	/**
	 * List registered tabs for navigation.
	 *
	 * @return array Registered declarations.
	 */
	public static function all(): array {
		return self::$tabs;
	}

	/**
	 * Resolve effective settings for a loaded form using the current declaration.
	 *
	 * @param string $slug Extension identity.
	 * @param array  $form Loaded form record.
	 *
	 * @return array|\WP_Error Validated values with defaults, or a configuration error.
	 */
	public static function values( string $slug, array $form ) {
		$tab = self::get( $slug );

		if ( ! $tab ) {
			return Schema::error( __( 'This form settings tab is unavailable.', 'logical-forms' ) );
		}

		return Schema::values( $form['definition']['settings']['extensions'][ $slug ] ?? [], $tab['fields'], true );
	}

	/**
	 * Check the stored envelope independently of extension availability.
	 *
	 * @param mixed $values Extension namespaces and settings.
	 *
	 * @return bool Whether the data can be retained in a form document.
	 */
	public static function readable( $values ): bool {
		if ( ! is_array( $values ) || ! Schema::json_value( $values ) || strlen( (string) wp_json_encode( $values ) ) > 65536 ) {
			return false;
		}

		foreach ( $values as $slug => $settings ) {
			if ( ! Schema::valid_key( $slug ) || ! is_array( $settings ) ) {
				return false;
			}

			foreach ( array_keys( $settings ) as $key ) {
				if ( ! Schema::valid_key( $key ) ) {
					return false;
				}
			}
		}

		return true;
	}

	/**
	 * Prepare changed namespaces and retain all others through native form writes.
	 *
	 * @param array      $incoming Incoming namespaces.
	 * @param array|null $previous Previous namespaces, or null for a new form.
	 *
	 * @return array|\WP_Error Complete extension settings.
	 */
	public static function prepare( array $incoming, ?array $previous ) {
		$values = $previous ?? [];

		foreach ( $incoming as $slug => $settings ) {
			if ( isset( $values[ $slug ] ) && $settings === $values[ $slug ] ) {
				continue;
			}

			$tab = self::get( $slug );

			if ( ! $tab && null === $previous ) {
				// A portable copy can carry settings for an extension installed later.
				$values[ $slug ] = $settings;
				continue;
			}

			if ( ! $tab || ! current_user_can( $tab['capability'] ) ) {
				return new \WP_Error( 'logical_forms_extension_settings_forbidden', __( 'You cannot change these form extension settings.', 'logical-forms' ), [ 'status' => 403 ] );
			}

			$settings = Schema::values( $settings, $tab['fields'], true );

			if ( is_wp_error( $settings ) ) {
				return $settings;
			}

			$values[ $slug ] = $settings;
		}

		return self::readable( $values ) ? $values : Schema::error( __( 'Invalid form extension settings.', 'logical-forms' ) );
	}
}
