<?php
/**
 * Registered site Settings tabs and their versioned option values.
 *
 * @package LogicalForms\Settings
 */

namespace LogicalForms\Settings;

use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own extension settings independently of their dashboard presentation.
 */
final class SiteTabs {

	/**
	 * Validated tab declarations keyed by extension slug.
	 *
	 * @var array
	 */
	private static array $tabs = [];

	/**
	 * Register a site Settings tab and its portable field allowlist.
	 *
	 * @param string $slug Stable extension slug.
	 * @param array  $tab  Title, optional description/help links, position, capability, fields and portable keys.
	 * @return true|\WP_Error Registration outcome.
	 */
	public static function register( string $slug, array $tab ) {
		$defaults = [
			'description' => '',
			'position'    => 50,
			'capability'  => 'manage_options',
			'portable'    => [],
			'icon'        => 'logical-forms-icon-settings',
			'help_links'  => [],
		];
		$reserved = [
			'general',
			'captcha',
			'email',
			'messages',
		];
		$tab      = array_replace( $defaults, $tab );

		if (
			1 !== preg_match( '/^[a-z][a-z0-9_-]{0,39}$/D', $slug )
			|| in_array( $slug, $reserved, true )
			|| isset( self::$tabs[ $slug ] )
			|| ! is_string( $tab['title'] ?? null )
			|| '' === trim( $tab['title'] )
			|| ! is_string( $tab['description'] )
			|| ! is_string( $tab['icon'] )
			|| ! HelpLinks::valid( $tab['help_links'] )
			|| ! is_int( $tab['position'] )
			|| ! Schema::valid_key( $tab['capability'] )
			|| ! is_array( $tab['fields'] ?? null )
			|| ( ! $tab['fields'] && ! isset( $tab['after_render'] ) )
			|| ! is_array( $tab['portable'] )
			|| ! array_is_list( $tab['portable'] )
			|| ( array_key_exists( 'after_render', $tab ) && ! is_callable( $tab['after_render'] ) )
		) {
			return Schema::error( __( 'Invalid or duplicate site settings tab.', 'logical-forms' ) );
		}

		$schema = Schema::declarations( $tab['fields'] );

		if ( is_wp_error( $schema ) ) {
			return $schema;
		}

		foreach ( $schema as $field ) {
			$valid = 'password' === $field['type']
				? 'string' === $field['value_type'] && '' === ( $field['default'] ?? null )
				: SettingControls::reusable( $field['type'] );

			if ( ! $valid ) {
				return Schema::error( __( 'Unsupported site settings control or default.', 'logical-forms' ) );
			}
		}

		foreach ( $tab['portable'] as $key ) {
			if ( ! is_string( $key ) || ! isset( $schema[ $key ] ) || 'password' === $schema[ $key ]['type'] ) {
				return Schema::error( __( 'Only declared non-password settings can be portable.', 'logical-forms' ) );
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
	 * Withdraw a tab declaration from the current request without changing stored values.
	 *
	 * @param string $slug Extension tab slug.
	 *
	 * @return void
	 */
	public static function unregister( string $slug ): void {
		unset( self::$tabs[ $slug ] );
	}

	/**
	 * List declared tabs keyed by slug.
	 *
	 * @return array Registered tabs.
	 */
	public static function all(): array {
		return self::$tabs;
	}

	/**
	 * Read a tab's effective configuration from trusted PHP.
	 *
	 * @param string $slug Extension tab slug.
	 * @return array|\WP_Error Validated settings, including private values, or a read error.
	 */
	public static function values( string $slug ) {
		$state = self::state( $slug );
		return is_wp_error( $state ) ? $state : $state['values'];
	}

	/**
	 * Read effective values and the stored option used for optimistic concurrency.
	 *
	 * @param string $slug Extension tab slug.
	 * @return array|\WP_Error Values, raw option and held version, or a read error.
	 */
	public static function state( string $slug ) {
		$tab = self::$tabs[ $slug ] ?? null;

		if ( ! $tab ) {
			return Schema::error( __( 'This site settings tab is unavailable.', 'logical-forms' ) );
		}

		$raw = get_option( self::option( $slug ), null );

		if ( null !== $raw && ! is_array( $raw ) ) {
			return Schema::error( __( 'Saved site settings could not be read.', 'logical-forms' ) );
		}

		$fields = $tab['fields'];
		$values = Schema::values( array_intersect_key( $raw ?? [], $fields ), $fields );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		return [
			'values'  => $values,
			'raw'     => $raw,
			'version' => hash_hmac( 'sha256', (string) maybe_serialize( $raw ), wp_salt( 'nonce' ) ),
		];
	}

	/**
	 * Save unslashed input from the dashboard's nonce-checked native form.
	 *
	 * @param string $slug    Extension tab slug.
	 * @param array  $input   Submitted settings and optional password removals.
	 * @param string $version Held version.
	 * @return true|\WP_Error Save outcome.
	 */
	public static function submit( string $slug, array $input, string $version ) {
		if ( ! self::can_manage( $slug ) ) {
			return self::forbidden();
		}

		$fields    = self::$tabs[ $slug ]['fields'];
		$passwords = array_filter( $fields, [ self::class, 'is_password' ] );
		$clear     = array_key_exists( '_clear', $input ) ? $input['_clear'] : [];
		$current   = self::state( $slug );
		unset( $input['_clear'] );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		if ( ! is_array( $clear ) || array_diff_key( $clear, $passwords ) ) {
			return Schema::error( __( 'Invalid credential removal request.', 'logical-forms' ) );
		}

		foreach ( $fields as $key => $field ) {
			if ( ! array_key_exists( $key, $input ) && 'checkbox' !== $field['type'] && 'toggle' !== $field['type'] ) {
				return Schema::error( __( 'The site settings request was incomplete.', 'logical-forms' ) );
			}
		}

		foreach ( $passwords as $key => $field ) {
			if ( array_key_exists( $key, $clear ) && '1' !== $clear[ $key ] ) {
				return Schema::error( __( 'Invalid credential removal request.', 'logical-forms' ) );
			}

			if ( isset( $clear[ $key ] ) ) {
				$input[ $key ] = '';
			} elseif ( '' === $input[ $key ] ) {
				$input[ $key ] = $current['values'][ $key ];
			}
		}

		$values = SettingControls::submitted( array_diff_key( $input, $passwords ), array_diff_key( $fields, $passwords ) );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		return self::write( $slug, $values + array_intersect_key( $input, $passwords ), $version, $current );
	}

	/**
	 * Collect the allowlisted values of tabs the exporter can manage.
	 *
	 * @return array|\WP_Error Portable settings by tab slug, or a read error.
	 */
	public static function export() {
		$settings = [];

		foreach ( self::$tabs as $slug => $tab ) {
			if ( ! $tab['portable'] || ! self::can_manage( $slug ) ) {
				continue;
			}

			$values = self::values( $slug );

			if ( is_wp_error( $values ) ) {
				return $values;
			}

			$settings[ $slug ] = array_intersect_key( $values, array_flip( $tab['portable'] ) );
		}

		return $settings;
	}

	/**
	 * Validate extension data on both sides of site settings transfer.
	 *
	 * @param array $settings Candidate portable settings by tab slug.
	 * @return array|\WP_Error Prepared portable values or an error.
	 */
	public static function prepare_transfer( array $settings ) {
		foreach ( $settings as $slug => $values ) {
			$tab = self::$tabs[ $slug ] ?? null;

			if ( ! $tab ) {
				return Schema::error( __( 'Install the extension required by this site settings file.', 'logical-forms' ) );
			}

			if ( ! self::can_manage( $slug ) ) {
				return self::forbidden();
			}

			if ( ! is_array( $values ) || ! $values || array_diff( array_keys( $values ), $tab['portable'] ) ) {
				return Schema::error( __( 'The site settings file contains unsupported extension settings.', 'logical-forms' ) );
			}

			$values = Schema::values( $values, array_intersect_key( $tab['fields'], $values ), true );

			if ( is_wp_error( $values ) ) {
				return $values;
			}

			$settings[ $slug ] = $values;
		}

		return $settings;
	}

	/**
	 * Prepare extension writes before any part of a site settings import is applied.
	 *
	 * @param array $settings Validated portable settings.
	 * @return array|\WP_Error Portable values and held versions by tab slug, or a read error.
	 */
	public static function import_plan( array $settings ) {
		$plan = [];

		foreach ( $settings as $slug => $values ) {
			$current = self::state( $slug );

			if ( is_wp_error( $current ) ) {
				return $current;
			}

			$plan[ $slug ] = [
				'values'  => $values,
				'version' => $current['version'],
			];
		}

		return $plan;
	}

	/**
	 * Apply one prepared extension import while retaining private destination settings.
	 *
	 * @param string $slug Extension tab slug.
	 * @param array  $edit Prepared portable values and held version.
	 * @return true|\WP_Error Write outcome.
	 */
	public static function import( string $slug, array $edit ) {
		if ( ! self::can_manage( $slug ) ) {
			return self::forbidden();
		}

		$current = self::state( $slug );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		return self::write( $slug, array_replace( $current['values'], $edit['values'] ), $edit['version'], $current );
	}

	/**
	 * Persist an authorized edit only if its option still matches the held state.
	 *
	 * @param string $slug    Extension tab slug.
	 * @param array  $values  Candidate native settings.
	 * @param string $version Held version.
	 * @param array  $current Previously read option state.
	 * @return true|\WP_Error Write outcome.
	 */
	private static function write( string $slug, array $values, string $version, array $current ) {
		$fields = self::$tabs[ $slug ]['fields'];

		if ( ! $fields ) {
			return self::forbidden();
		}

		$values = Schema::values( $values, $fields, true );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$conflict = new \WP_Error( 'logical_forms_site_settings_conflict', __( 'Site settings changed or could not be saved. Reload before retrying.', 'logical-forms' ) );

		if ( ! hash_equals( $current['version'], $version ) ) {
			return $conflict;
		}

		if ( $values === $current['values'] ) {
			return true;
		}

		global $wpdb;
		$option = self::option( $slug );

		// Use an insert that leaves an existing row intact, even on competing first saves.
		if ( null === $current['raw'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic first write to this feature-owned option.
			$written = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, $option, maybe_serialize( $values ), 'off' ) );
		} else {
			$stored = $values + array_diff_key( $current['raw'], $fields );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic comparison prevents overwriting competing edits.
			$written = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s', $wpdb->options, maybe_serialize( $stored ), $option, maybe_serialize( $current['raw'] ) ) );
		}

		wp_cache_delete( $option, 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		return 1 === $written ? true : $conflict;
	}

	/**
	 * Identify a password field in a validated declaration.
	 *
	 * @param array $field Field declaration.
	 * @return bool Whether the field is a password.
	 */
	private static function is_password( array $field ): bool {
		return 'password' === $field['type'];
	}

	/**
	 * Check both the site Settings permission and the extension restriction.
	 *
	 * @param string $slug Extension tab slug.
	 * @return bool Whether the current user may manage the tab.
	 */
	public static function can_manage( string $slug ): bool {
		return isset( self::$tabs[ $slug ] ) && current_user_can( 'manage_options' ) && current_user_can( self::$tabs[ $slug ]['capability'] );
	}

	/**
	 * Build a permission failure for direct writes and transfer.
	 *
	 * @return \WP_Error Permission error.
	 */
	private static function forbidden(): \WP_Error {
		return new \WP_Error( 'logical_forms_site_settings_forbidden', __( 'You cannot manage these extension settings.', 'logical-forms' ), [ 'status' => 403 ] );
	}

	/**
	 * Derive the per-site option name from a registered slug.
	 *
	 * @param string $slug Extension tab slug.
	 * @return string Option name.
	 */
	private static function option( string $slug ): string {
		return 'logical_forms_site_settings_' . $slug;
	}
}
