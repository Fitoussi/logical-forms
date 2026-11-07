<?php
/**
 * Registered tabs and portable per-form settings owned by extensions.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Admin\SettingControls;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share tab declarations between the native editor and the definition writer.
 */
final class SettingsRegistry {

	/**
	 * Registered tabs and contributions keyed by tab slug.
	 *
	 * @var array
	 */
	private static array $tabs = [];

	/**
	 * Validated settings and capability keyed by extension owner.
	 *
	 * @var array
	 */
	private static array $owners = [];

	/**
	 * Register an owner's settings and their placement across tabs.
	 *
	 * @param string $slug Stable, prefixed extension owner.
	 * @param array  $tabs Tab declarations keyed by tab slug.
	 * @param string $capability Required to edit this owner's settings.
	 *
	 * @return true|\WP_Error Registration outcome.
	 */
	public static function register( string $slug, array $tabs, string $capability = 'manage_options' ) {
		if ( isset( self::$owners[ $slug ] ) ) {
			return Schema::error( __( 'Invalid or duplicate form settings owner.', 'logical-forms' ) );
		}

		return self::add_settings( $slug, $tabs, $capability );
	}

	/**
	 * Collect settings contributed through the filter after direct registrations.
	 *
	 * @return void
	 */
	public static function register_contributions(): void {
		/**
		 * Contribute tab declarations keyed by their settings owner.
		 *
		 * @param array $contributions Tab declarations grouped by owner.
		 * @param array $registered    Core and directly registered tabs.
		 */
		$contributions = apply_filters( 'logical_forms_form_settings_declarations', [], self::all() );

		foreach ( (array) $contributions as $slug => $tabs ) {
			if ( Schema::valid_key( $slug ) && is_array( $tabs ) ) {
				self::add_settings( $slug, $tabs, self::$owners[ $slug ]['capability'] ?? 'manage_options' );
			}
		}
	}

	/**
	 * Validate and add one owner's declarations in a single operation.
	 *
	 * @param string $slug       Stable settings owner.
	 * @param array  $tabs       Tab declarations keyed by tab slug.
	 * @param string $capability Capability for the owner.
	 *
	 * @return true|\WP_Error Registration outcome.
	 */
	private static function add_settings( string $slug, array $tabs, string $capability ) {
		if ( ! self::valid_slug( $slug ) || ! Schema::valid_key( $capability ) || ! $tabs ) {
			return Schema::error( __( 'Invalid form settings owner or declaration.', 'logical-forms' ) );
		}

		$reserved   = [
			'appearance',
			'confirmations',
			'notifications',
		];
		$registered = self::all();
		$fields     = [];
		$used_keys  = [];

		foreach ( $registered as $registered_tab ) {
			foreach ( $registered_tab['sections'] as $registered_section ) {
				$used_keys += $registered_section['fields'];
			}
		}

		foreach ( $tabs as $tab_slug => $tab ) {
			if ( ! Schema::valid_key( $tab_slug ) || in_array( $tab_slug, $reserved, true ) || ! is_array( $tab ) || ! is_array( $tab['sections'] ?? null ) || ! $tab['sections'] ) {
				return Schema::error( __( 'Invalid form settings tab.', 'logical-forms' ) );
			}

			if ( isset( $registered[ $tab_slug ] ) ) {
				if ( array_keys( $tab ) !== [ 'sections' ] ) {
					return Schema::error( __( 'An existing form settings tab accepts section contributions only.', 'logical-forms' ) );
				}
			} else {
				$tab_keys = [
					'title',
					'description',
					'position',
					'sections',
				];

				if (
					array_diff( array_keys( $tab ), $tab_keys )
					|| ! is_string( $tab['title'] ?? null )
					|| '' === trim( $tab['title'] )
					|| ! is_string( $tab['description'] ?? '' )
					|| ! is_int( $tab['position'] ?? 50 )
				) {
					return Schema::error( __( 'Invalid form settings tab.', 'logical-forms' ) );
				}

				$registered[ $tab_slug ] = [
					'title'       => $tab['title'],
					'description' => $tab['description'] ?? '',
					'position'    => $tab['position'] ?? 50,
					'capability'  => $capability,
					'sections'    => [],
				];
			}

			$sections = $registered[ $tab_slug ]['sections'];

			foreach ( $tab['sections'] as $section_slug => $section ) {
				if ( ! Schema::valid_key( $section_slug ) || ! is_array( $section ) || ! is_array( $section['fields'] ?? null ) || ! $section['fields'] ) {
					return Schema::error( __( 'Invalid form settings section.', 'logical-forms' ) );
				}

				if ( isset( $sections[ $section_slug ] ) ) {
					if ( array_keys( $section ) !== [ 'fields' ] ) {
						return Schema::error( __( 'An existing form settings section accepts field contributions only.', 'logical-forms' ) );
					}
				} else {
					$section_keys = [
						'title',
						'priority',
						'fields',
					];

					if ( array_diff( array_keys( $section ), $section_keys ) || ! is_string( $section['title'] ?? null ) || '' === trim( $section['title'] ) || ! is_int( $section['priority'] ?? 50 ) ) {
						return Schema::error( __( 'Invalid form settings section.', 'logical-forms' ) );
					}

					$sections[ $section_slug ] = [
						'title'    => $section['title'],
						'priority' => $section['priority'] ?? 50,
						'fields'   => [],
					];
				}

				$declarations = $section['fields'];
				$callbacks    = [];

				foreach ( $declarations as $key => $field ) {
					if ( ! is_array( $field ) || ! array_key_exists( 'choices_callback', $field ) ) {
						continue;
					}

					$default = $field['default'] ?? null;
					$type    = $field['value_type'] ?? null;

					if (
						'select' !== ( $field['type'] ?? null )
						|| ! is_callable( $field['choices_callback'] )
						|| array_key_exists( 'options', $field )
						|| ! empty( $field['rules']['required'] )
						|| ! ( ( 'string' === $type && '' === $default ) || ( 'integer' === $type && 0 === $default ) )
					) {
						return Schema::error( __( 'A dynamic select requires a choice callback and an empty default.', 'logical-forms' ) );
					}

					if ( array_key_exists( 'empty_option_label', $field ) && ( ! is_string( $field['empty_option_label'] ) || '' === trim( $field['empty_option_label'] ) ) ) {
						return Schema::error( __( 'The empty option label must be a nonempty string.', 'logical-forms' ) );
					}

					$callbacks[ $key ]               = $field['choices_callback'];
					$declarations[ $key ]['options'] = [ $default => $field['empty_option_label'] ?? __( 'None', 'logical-forms' ) ];
					unset( $declarations[ $key ]['choices_callback'] );
				}

				$schema = Schema::declarations( $declarations );

				if ( is_wp_error( $schema ) ) {
					return $schema;
				}

				foreach ( $schema as $key => $field ) {
					if ( isset( $used_keys[ $key ] ) || ! SettingControls::reusable( $field['type'] ) ) {
						return Schema::error( __( 'Unsupported or duplicate form setting.', 'logical-forms' ) );
					}

					if ( isset( $callbacks[ $key ] ) ) {
						$field['choices_callback'] = $callbacks[ $key ];
						unset( $field['options'] );
					}

					$fields[ $key ]                              = $field;
					$used_keys[ $key ]                           = true;
					$field['owner']                              = $slug;
					$sections[ $section_slug ]['fields'][ $key ] = $field;
				}
			}

			$registered[ $tab_slug ]['sections'] = $sections;
		}

		$valid = Schema::field_defaults( $fields );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		self::$tabs            = $registered;
		self::$owners[ $slug ] = [
			'fields'     => ( self::$owners[ $slug ]['fields'] ?? [] ) + $fields,
			'capability' => $capability,
		];
		return true;
	}

	/**
	 * Get a registered tab.
	 *
	 * @param string $slug Tab identity.
	 *
	 * @return array|null Registered declaration.
	 */
	public static function get( string $slug ): ?array {
		return self::all()[ $slug ] ?? null;
	}

	/**
	 * List registered tabs for navigation.
	 *
	 * @return array Registered declarations.
	 */
	public static function all(): array {
		$tabs              = self::$tabs;
		$tabs['general'] ??= Settings::general();
		return $tabs;
	}

	/**
	 * Resolve the ordered sections and controls the current editor can manage.
	 *
	 * @param array $tab Registered tab.
	 *
	 * @return array Visible sections.
	 */
	public static function sections( array $tab ): array {
		$sections = $tab['sections'];

		foreach ( $sections as $key => $section ) {
			foreach ( $section['fields'] as $id => $field ) {
				$owner = $field['owner'] ?? '';

				if ( '' !== $owner && ! current_user_can( self::$owners[ $owner ]['capability'] ) ) {
					unset( $section['fields'][ $id ] );
				}
			}

			if ( ! $section['fields'] ) {
				unset( $sections[ $key ] );
				continue;
			}

			uasort( $section['fields'], [ self::class, 'compare_priority' ] );
			$sections[ $key ] = $section;
		}

		uasort( $sections, [ self::class, 'compare_priority' ] );
		return $sections;
	}

	/**
	 * Compare sibling priorities, retaining declaration order for ties.
	 *
	 * @param array $left First declaration.
	 * @param array $right Second declaration.
	 *
	 * @return int Sort order.
	 */
	public static function compare_priority( array $left, array $right ): int {
		return ( $left['priority'] ?? 50 ) <=> ( $right['priority'] ?? 50 );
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
		$owner = self::$owners[ $slug ] ?? null;

		if ( ! $owner ) {
			return Schema::error( __( 'These form settings are unavailable.', 'logical-forms' ) );
		}

		$values = Schema::values( $form['definition']['settings'][ $slug ] ?? [], $owner['fields'], true );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		$valid = self::validate_choices( $values, $owner['fields'], $form );
		return is_wp_error( $valid ) ? $valid : $values;
	}

	/**
	 * Resolve the available choices for a dynamic select.
	 *
	 * @param array $field Dynamic select declaration.
	 * @param array $form  Current form configuration.
	 *
	 * @return array|\WP_Error Available choice labels or a provider failure.
	 */
	public static function choices( array $field, array $form ) {
		$error = __( 'The available choices could not be loaded.', 'logical-forms' );

		try {
			$options = call_user_func( $field['choices_callback'], $form );
		} catch ( \Throwable $failure ) {
			return Schema::error( $error );
		}

		if ( ! is_array( $options ) ) {
			return Schema::error( $error );
		}

		foreach ( $options as $key => $label ) {
			if ( ! is_string( $label ) || ( 'integer' === $field['value_type'] && ! is_int( $key ) ) || $key === $field['default'] ) {
				return Schema::error( $error );
			}
		}

		return $options;
	}

	/**
	 * Verify selected values against the form's current choices.
	 *
	 * @param array $values   Prepared settings.
	 * @param array $fields   Settings declarations.
	 * @param array $form     Current form configuration.
	 * @param array $previous Retained values to skip during a definition write.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public static function validate_choices( array $values, array $fields, array $form, array $previous = [] ) {
		$errors = [];

		foreach ( $fields as $key => $field ) {
			if ( ! isset( $field['choices_callback'], $values[ $key ] ) || $values[ $key ] === $field['default'] || ( $previous[ $key ] ?? null ) === $values[ $key ] ) {
				continue;
			}

			if ( ! is_int( $values[ $key ] ) && ! is_string( $values[ $key ] ) ) {
				$errors[ $key ] = __( 'The setting has an invalid value type.', 'logical-forms' );
				continue;
			}

			$options = self::choices( $field, $form );

			if ( is_wp_error( $options ) ) {
				$errors[ $key ] = $options->get_error_message();
			} elseif ( ! array_key_exists( $values[ $key ], $options ) ) {
				$errors[ $key ] = __( 'Choose an available option or clear the selection.', 'logical-forms' );
			}
		}

		return $errors ? new \WP_Error( 'logical_forms_settings_invalid', __( 'Check the highlighted settings.', 'logical-forms' ), [ 'fields' => $errors ] ) : true;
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
			if ( ! self::valid_slug( $slug ) || ! is_array( $settings ) ) {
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
	 * Check whether a key is available for a custom settings group.
	 *
	 * @param mixed $slug Candidate group key.
	 *
	 * @return bool Whether it can identify a custom settings group.
	 */
	private static function valid_slug( $slug ): bool {
		$reserved = Settings::core_keys() + [
			'title'      => null,
			'status'     => null,
			'extensions' => null,
		];

		return Schema::valid_key( $slug ) && ! array_key_exists( $slug, $reserved );
	}

	/**
	 * Prepare changed namespaces and retain all others through native form writes.
	 *
	 * @param array      $incoming Incoming namespaces.
	 * @param array|null $previous Previous namespaces, or null for a new form.
	 * @param array      $form     Candidate form with normalized fields.
	 *
	 * @return array|\WP_Error Complete extension settings.
	 */
	public static function prepare( array $incoming, ?array $previous, array $form ) {
		$values = $previous ?? [];

		foreach ( $incoming as $slug => $settings ) {
			if ( isset( $values[ $slug ] ) && $settings === $values[ $slug ] ) {
				continue;
			}

			$owner = self::$owners[ $slug ] ?? null;

			if ( ! $owner && null === $previous ) {
				// A portable copy can carry settings for an extension installed later.
				$values[ $slug ] = $settings;
				continue;
			}

			if ( ! $owner || ! current_user_can( $owner['capability'] ) ) {
				return new \WP_Error( 'logical_forms_extension_settings_forbidden', __( 'You cannot change these form extension settings.', 'logical-forms' ), [ 'status' => 403 ] );
			}

			$settings = Schema::values( $settings, $owner['fields'], true );

			if ( ! is_wp_error( $settings ) ) {
				$valid = self::validate_choices( $settings, $owner['fields'], $form, $values[ $slug ] ?? [] );

				if ( is_wp_error( $valid ) ) {
					$settings = $valid;
				}
			}

			if ( is_wp_error( $settings ) ) {
				$data                   = $settings->get_error_data() ?? [];
				$data['settings_owner'] = $slug;
				$settings->add_data( $data );
				return $settings;
			}

			$values[ $slug ] = $settings;
		}

		return self::readable( $values ) ? $values : Schema::error( __( 'Invalid form extension settings.', 'logical-forms' ) );
	}
}
