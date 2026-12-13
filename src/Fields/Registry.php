<?php
/**
 * Public field registration and immutable declaration catalog.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Forms\Identifier;
use LogicalForms\Forms\Layout;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store behavior providers independently of their configured instances.
 */
final class Registry {

	/**
	 * Providers keyed by type.
	 *
	 * @var array
	 */
	private array $types = [];

	/**
	 * Validated declarations, copied by PHP array value semantics.
	 *
	 * @var array
	 */
	private array $definitions = [];

	/**
	 * Registration diagnostics.
	 *
	 * @var array
	 */
	private array $errors = [];

	/**
	 * Register one provider after checking its complete declaration/defaults.
	 *
	 * @param Field $field Provider without current-instance state.
	 *
	 * @return true|\WP_Error Registration outcome.
	 */
	public function register( Field $field ) {
		try {
			$definition                  = $field->definition();
			$definition['display_only']  = $field->is_display_only();
			$definition['sensitive']     = $field->is_sensitive();
			$definition['max_instances'] = $field->get_max_instances();
			$definition['category']    ??= $field->get_category();
			$definition['priority']      = $field->get_priority();
			$type                        = $definition['type'] ?? '';
			$title                       = $definition['label'] ?? null;
			$allowed_definition_keys     = [
				'type',
				'label',
				'icon',
				'category',
				'priority',
				'value_type',
				'value_kind',
				'display_only',
				'sensitive',
				'full_row',
				'max_instances',
				'supports_children',
				'settings',
			];
			$allowed_value_types         = [
				'string',
				'string_list',
				'object',
			];
			$allowed_value_kinds         = [ 'text', 'number' ];

			/**
			 * Filter the settings shared by the field builder and save validation.
			 *
			 * @param array  $settings Field option declarations.
			 * @param string $type     Registered field type key.
			 */
			$definition['settings'] = apply_filters( 'logical_forms_field_settings_declarations', $definition['settings'] ?? [], $type );

			if (
				! Schema::valid_key( $type )
				|| isset( $this->types[ $type ] )
				|| array_diff( array_keys( $definition ), $allowed_definition_keys )
				|| ! is_string( $title )
				|| '' === trim( $title )
				|| ! Schema::valid_key( $definition['category'] ?? '' )
				|| ! in_array( $definition['value_type'] ?? null, $allowed_value_types, true )
				|| ! in_array( $definition['value_kind'] ?? null, $allowed_value_kinds, true )
				|| $definition['max_instances'] < 0
				|| ! is_array( $definition['settings'] )
				|| ! array_key_exists( 'label', $definition['settings'] )
				|| false === wp_json_encode( $definition )
			) {
				return $this->failed( new \WP_Error( 'logical_forms_field_registration', __( 'Invalid or duplicate field declaration. Supported value types are string, string_list and object with text or number query values.', 'logical-forms' ) ) );
			}

			$prepared_schema = Schema::declarations( $definition['settings'] );

			if ( is_wp_error( $prepared_schema ) ) {
				return $this->failed( $prepared_schema );
			}

			$definition['settings'] = $prepared_schema;
			$schema                 = Schema::field_defaults( $prepared_schema );

			if ( is_wp_error( $schema ) ) {
				return $this->failed( $schema );
			}

			$kinds = [
				'label'    => 'string',
				'help'     => 'string',
				'required' => 'boolean',
			];

			foreach ( $kinds as $key => $kind ) {
				if ( isset( $definition['settings'][ $key ] ) && $kind !== $definition['settings'][ $key ]['value_type'] ) {
					return $this->failed( new \WP_Error( 'logical_forms_field_registration', __( 'The common field options have incompatible value types.', 'logical-forms' ) ) );
				}
			}

			$defaults = [];

			foreach ( $definition['settings'] as $key => $option ) {
				$defaults[ $key ] = $option['default'];
			}

			$defaults = Schema::values( $field->normalize_settings( $defaults ), $definition['settings'], true );

			if ( is_wp_error( $defaults ) ) {
				return $this->failed( $defaults );
			}

			$result = $field->validate_settings( $defaults );

			if ( true !== $result ) {
				return $this->failed( is_wp_error( $result ) ? $result : new \WP_Error( 'logical_forms_settings_result', __( 'A field returned an invalid settings-validation result.', 'logical-forms' ) ) );
			}

			$this->types[ $type ]       = $field;
			$this->definitions[ $type ] = $definition;
			return true;
		} catch ( \Throwable $error ) {
			return $this->failed( new \WP_Error( 'logical_forms_field_registration', __( 'A field declaration could not be registered.', 'logical-forms' ) ) );
		}
	}

	/**
	 * Read a registered behavior provider.
	 *
	 * @param string $type Stable type identity.
	 *
	 * @return Field|null Provider or unavailable type.
	 */
	public function get( string $type ): ?Field {
		return $this->types[ $type ] ?? null;
	}

	/**
	 * Read the validated catalog without calling providers again.
	 *
	 * @return array JSON-safe definitions.
	 */
	public function definitions(): array {
		return $this->definitions;
	}

	/**
	 * Enforce type limits on a complete prepared field map before allocation/save.
	 *
	 * @param array $fields Native field configurations, including proposed additions.
	 *
	 * @return true|\WP_Error Whether every registered type remains within its limit.
	 */
	public function validate_instance_limits( array $fields ) {
		$counts = [];

		foreach ( $fields as $field ) {
			$type            = $field['type'];
			$definition      = $this->definitions[ $type ] ?? [];
			$maximum         = $definition['max_instances'] ?? 0;
			$counts[ $type ] = ( $counts[ $type ] ?? 0 ) + 1;

			if ( $maximum && $counts[ $type ] > $maximum ) {
				$message = 1 === $maximum
					/* translators: %s: Field type title. */
					? sprintf( __( 'Only one %s field is allowed per form.', 'logical-forms' ), $definition['label'] )
					/* translators: 1: Maximum instances, 2: Field type title. */
					: sprintf( __( 'This form allows a maximum of %1$d %2$s fields.', 'logical-forms' ), $maximum, $definition['label'] );
				return new \WP_Error(
					'logical_forms_field_limit',
					$message,
					[
						'status'        => 400,
						'type'          => $type,
						'max_instances' => $maximum,
					]
				);
			}
		}

		return true;
	}

	/**
	 * Inspect registration diagnostics without mutating them.
	 *
	 * @return array Registration errors.
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Record and return a registration failure.
	 *
	 * @param \WP_Error $error Safe diagnostic.
	 *
	 * @return \WP_Error Same error.
	 */
	private function failed( \WP_Error $error ): \WP_Error {
		$this->errors[] = $error;
		return $error;
	}

	/**
	 * Create one configured field and prepare its candidate settings once.
	 *
	 * @param int|string $id    Form-local identity or development preview key.
	 * @param array      $field Candidate field definition.
	 * @param array      $form Optional owning snapshot for configured child collections.
	 *
	 * @return Field|\WP_Error Independent configured field or error.
	 */
	public function create( $id, array $field, array $form = [] ) {
		return $this->create_instance( $id, $field, $form, false );
	}

	/**
	 * Configure a field from saved data using only currently declared options.
	 *
	 * @param int|string $id Form-local field identity.
	 * @param array      $field Saved or prepared field definition.
	 * @param array      $form Optional owning snapshot for configured child collections.
	 *
	 * @return Field|\WP_Error Independent configured field or error.
	 */
	public function create_from_saved( $id, array $field, array $form = [] ) {
		return $this->create_instance( $id, $field, $form, true );
	}

	/**
	 * Validate a configuration before publishing the field instance.
	 *
	 * @param int|string $id Form-local field identity.
	 * @param array      $field Candidate field definition.
	 * @param array      $form Optional owning snapshot for configured child collections.
	 * @param bool       $saved Whether to accept bounded, unavailable options.
	 *
	 * @return Field|\WP_Error Independent configured field or error.
	 */
	private function create_instance( $id, array $field, array $form, bool $saved ) {
		$id      = Identifier::coerce( $id );
		$allowed = [ 'type', 'settings', 'conditional_logic' ];

		if ( array_diff( array_keys( $field ), $allowed ) || ! is_string( $field['type'] ?? null ) || ( array_key_exists( 'settings', $field ) && ! is_array( $field['settings'] ) ) ) {
			return new \WP_Error( 'logical_forms_field_shape', __( 'Invalid field configuration.', 'logical-forms' ) );
		}

		$type = $this->get( $field['type'] );

		if ( ! $type ) {
			return new \WP_Error( 'logical_forms_missing_provider', __( 'The required field provider is unavailable. Saved data has been retained.', 'logical-forms' ) );
		}

		$definition = $this->definitions[ $field['type'] ];

		if ( $saved && isset( $field['settings'] ) ) {
			$unavailable = array_diff_key( $field['settings'], $definition['settings'] );

			if ( ! Schema::json_value( $unavailable ) ) {
				return Schema::error( __( 'Invalid unavailable field settings.', 'logical-forms' ) );
			}

			foreach ( array_keys( $unavailable ) as $key ) {
				if ( ! Schema::valid_key( $key ) ) {
					return Schema::error( __( 'Invalid unavailable field settings.', 'logical-forms' ) );
				}
			}

			$field['settings'] = array_diff_key( $field['settings'], $unavailable );
		}

		try {
			$class    = get_class( $type );
			$instance = new $class( $id, $field );
			$result   = $instance->prepare( $definition );

			if ( ! is_wp_error( $result ) && $instance instanceof RepeaterField && $form ) {
				$children = [];

				foreach ( Layout::ids( $form['definition']['layout'], (int) $id, false ) as $child_id ) {
					$child = $this->create_instance( $child_id, $form['definition']['fields'][ $child_id ], [], $saved );

					if ( is_wp_error( $child ) ) {
						return $child;
					}

					$children[ $child_id ] = $child;
				}

				$instance->set_children( $children );
			}

			return is_wp_error( $result ) ? $result : $instance;
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_settings_interrupted', __( 'The field could not prepare these settings.', 'logical-forms' ) );
		}
	}

	/**
	 * Prepare active options and keep unavailable options in the saved configuration.
	 *
	 * @param int|string $id Form-local identity.
	 * @param array      $field Candidate field definition.
	 * @param array      $stored_fields Saved fields from this form.
	 * @param bool       $portable Whether this is an import or whole-form copy.
	 *
	 * @return array|\WP_Error Configured instance and the complete field definition.
	 */
	public function prepare_configuration( $id, array $field, array $stored_fields = [], bool $portable = false ) {
		$id          = Identifier::coerce( $id );
		$type        = $field['type'] ?? null;
		$schema      = is_string( $type ) ? ( $this->definitions[ $type ]['settings'] ?? null ) : null;
		$settings    = $field['settings'] ?? [];
		$unavailable = [];

		if ( null !== $schema && is_array( $settings ) ) {
			$unavailable = array_diff_key( $settings, $schema );
			$stored      = $stored_fields[ $id ] ?? null;

			if ( ( $stored['type'] ?? null ) === $type ) {
				$retained = array_diff_key( $stored['settings'], $schema );

				foreach ( $unavailable as $key => $value ) {
					if ( ! array_key_exists( $key, $retained ) || $retained[ $key ] !== $value ) {
						return Schema::error( __( 'An unavailable field option cannot be changed.', 'logical-forms' ) );
					}
				}

				$unavailable = $retained;
			} elseif ( $unavailable && ! $portable ) {
				// A builder duplicate may carry the same unavailable options as a saved field.
				$copy    = false;
				$sources = null === $stored ? $stored_fields : [];

				foreach ( $sources as $source ) {
					if ( $type !== $source['type'] ) {
						continue;
					}

					$original = array_intersect_key( $source['settings'], $unavailable );
					$merged   = array_replace( $original, $unavailable );

					if ( $original === $merged ) {
						$copy = true;
						break;
					}
				}

				if ( ! $copy ) {
					return Schema::error( __( 'Unknown setting.', 'logical-forms' ) );
				}
			}

			$field['settings'] = $settings + $unavailable;
		}

		$instance = $this->create_from_saved( $id, $field );

		if ( is_wp_error( $instance ) ) {
			return $instance;
		}

		$prepared              = $instance->to_array();
		$prepared['settings'] += $unavailable;

		return [
			'instance' => $instance,
			'field'    => $prepared,
		];
	}

	/**
	 * Build the field used to read a historical entry value.
	 *
	 * @param int   $id Field identity in the saved form.
	 * @param array $field Saved field configuration.
	 * @param array $form Optional owning snapshot for collection formatting.
	 *
	 * @return Field|null Field with active settings, or null if unavailable.
	 */
	public function for_saved_value( int $id, array $field, array $form = [] ): ?Field {
		$type = $this->get( $field['type'] ?? '' );

		if ( 'repeater' === ( $field['type'] ?? '' ) && $form ) {
			if ( $type instanceof RepeaterField ) {
				$instance = $this->create_from_saved( $id, $field, $form );

				if ( ! is_wp_error( $instance ) ) {
					return $instance;
				}
			}

			$repeater = new SavedRepeater( $id, $field );
			$children = [];

			foreach ( Layout::ids( $form['definition']['layout'], $id, false ) as $child_id ) {
				$child = $this->for_saved_value( $child_id, $form['definition']['fields'][ $child_id ] );

				if ( $child ) {
					$children[ $child_id ] = $child;
				}
			}

			$repeater->set_children( $children );
			return $repeater;
		}

		if ( ! $type ) {
			return null;
		}

		if ( $type instanceof RepeaterField ) {
			$instance = $this->create_from_saved( $id, $field, $form );
			return is_wp_error( $instance ) ? null : $instance;
		}

		// Historical formatting accepts previously valid values and skips current settings validation.
		$class             = get_class( $type );
		$field['settings'] = array_intersect_key( $field['settings'] ?? [], $this->definitions[ $field['type'] ]['settings'] );
		return new $class( $id, $field );
	}

	/**
	 * Format saved values without validating them as new submissions.
	 *
	 * @param mixed  $value   Stored native value.
	 * @param array  $field   Current bounded field configuration.
	 * @param string $context Formatting context.
	 * @param array  $form Optional owning snapshot for collection formatting.
	 * @param int    $id Field identity within that snapshot.
	 *
	 * @return string Formatted value or retained raw fallback.
	 */
	public function format( $value, array $field, string $context = 'text', array $form = [], int $id = 0 ): string {
		$type = $this->get( $field['type'] );

		if ( $type && $type->is_display_only() ) {
			return '';
		}

		$instance = $this->for_saved_value( $id, $field, $form );

		if ( $instance ) {
			return $instance->format_value( $value, $context );
		}

		$text = Values::text( $value );
		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Inspect the registered native value contract without preparing settings.
	 *
	 * @param array $field Current field data.
	 * @param mixed $value Candidate native value.
	 *
	 * @return bool Whether the native shape is accepted.
	 */
	public function accepts_value( array $field, $value ): bool {
		$type = $this->definitions[ $field['type'] ]['value_type'] ?? null;
		return null === $type ? Values::valid( $value ) : Values::matches( $value, $type );
	}

	/**
	 * Check provider-owned raw input before normalization to its stored value type.
	 *
	 * @param array $field Current configuration.
	 * @param mixed $value Raw candidate.
	 *
	 * @return bool Whether the provider can read this input shape.
	 */
	public function accepts_input( array $field, $value ): bool {
		$provider = $this->get( $field['type'] );
		return $provider ? $provider->accepts_input( $value ) : Values::valid( $value );
	}
}
