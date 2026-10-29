<?php
/**
 * Public field registration and immutable declaration catalog.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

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
			$definition              = $field->definition();
			$type                    = $definition['type'] ?? '';
			$allowed_definition_keys = [
				'type',
				'label',
				'value_type',
				'value_kind',
				'settings',
			];
			$standard_setting_keys   = [
				'label',
				'help',
				'required',
			];

			if (
				! FieldOptions::valid_key( $type )
				|| isset( $this->types[ $type ] )
				|| array_diff( array_keys( $definition ), $allowed_definition_keys )
				|| ! isset( $definition['label'] )
				|| ! is_string( $definition['label'] )
				|| '' === trim( $definition['label'] )
				|| 'string' !== ( $definition['value_type'] ?? null )
				|| 'text' !== ( $definition['value_kind'] ?? null )
				|| ! isset( $definition['settings'] )
				|| ! is_array( $definition['settings'] )
				|| array_diff( $standard_setting_keys, array_keys( $definition['settings'] ) )
				|| false === wp_json_encode( $definition )
			) {
				return $this->failed( new \WP_Error( 'logical_forms_field_registration', __( 'Invalid or duplicate field declaration. This first pass supports string/text value contracts.', 'logical-forms' ) ) );
			}

			$schema = FieldOptions::schema( $definition['settings'] );

			if ( is_wp_error( $schema ) ) {
				return $this->failed( $schema );
			}

			$kinds = [
				'label'    => 'string',
				'help'     => 'string',
				'required' => 'boolean',
			];

			foreach ( $kinds as $key => $kind ) {
				if ( $kind !== $definition['settings'][ $key ]['value_type'] ) {
					return $this->failed( new \WP_Error( 'logical_forms_field_registration', __( 'The common field options have incompatible value types.', 'logical-forms' ) ) );
				}
			}

			$defaults = FieldOptions::values( [], $definition['settings'] );

			if ( '' === trim( $defaults['label'] ) ) {
				return $this->failed( new \WP_Error( 'logical_forms_field_registration', __( 'The default field label is required.', 'logical-forms' ) ) );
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
}
