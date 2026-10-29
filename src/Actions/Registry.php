<?php
/**
 * Shared action registration and provider settings validation.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;
use LogicalForms\Fields\FieldOptions;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register explicit response and background-task providers.
 */
final class Registry {

	/**
	 * Registered provider objects.
	 *
	 * @var array
	 */
	private array $providers = [];

	/**
	 * Immutable validated type declarations.
	 *
	 * @var array
	 */
	private array $definitions = [];

	/**
	 * Compose a small core registry for hosts and isolated service tests.
	 *
	 * @return self Registry containing core Confirmation and Email providers.
	 */
	public static function core(): self {
		$registry = new self();
		$registry->register( new Providers\Confirmation() );
		$registry->register( new Providers\Email() );
		return $registry;
	}

	/**
	 * Register one response or task provider with a bounded declaration.
	 *
	 * @param Action $provider Behavior without instance state.
	 *
	 * @return true|\WP_Error Registration result.
	 */
	public function register( Action $provider ) {
		try {
			$definition              = $provider->definition();
			$type                    = $definition['type'] ?? null;
			$response                = $provider instanceof ResponseAction && 'confirmations' === ( $definition['area'] ?? null ) && 'response' === ( $definition['execution'] ?? null ) && count( $definition ) === 5;
			$allowed_areas           = [
				'notifications',
				'integrations',
			];
			$task                    = $provider instanceof TaskAction && in_array( $definition['area'] ?? null, $allowed_areas, true ) && 'background' === ( $definition['execution'] ?? null ) && is_int( $definition['payload_version'] ?? null ) && $definition['payload_version'] > 0 && count( $definition ) === 6;
			$allowed_definition_keys = [
				'type',
				'label',
				'area',
				'events',
				'execution',
				'payload_version',
			];

			if (
				( ! $response && ! $task )
				|| ! FieldOptions::valid_key( $type )
				|| isset( $this->providers[ $type ] )
				|| array_diff( array_keys( $definition ), $allowed_definition_keys )
				|| ! is_string( $definition['label'] ?? null )
				|| '' === trim( $definition['label'] )
				|| strlen( $definition['label'] ) > 255
				|| [ 'submission.accepted' ] !== ( $definition['events'] ?? null )
				|| false === wp_json_encode( $definition )
			) {
				return Storage::error( 'logical_forms_action_registration', __( 'Invalid, duplicate or unsupported action type.', 'logical-forms' ), 400 );
			}

			$this->providers[ $type ]   = $provider;
			$this->definitions[ $type ] = $definition;
			$schema                     = $this->fields(
				$type,
				[
					'id'         => 0,
					'definition' => [
						'fields' => [],
					],
				]
			);

			if ( is_wp_error( $schema ) ) {
				unset( $this->providers[ $type ], $this->definitions[ $type ] );
				return $schema;
			}

			return true;
		} catch ( \Throwable $failure ) {
			if ( isset( $type ) && is_string( $type ) ) {
				unset( $this->providers[ $type ], $this->definitions[ $type ] );
			}

			return Storage::error( 'logical_forms_action_registration', __( 'The action provider could not be registered.', 'logical-forms' ), 400 );
		}
	}

	/**
	 * Find a registered provider without executing it.
	 *
	 * @param string $type Type slug.
	 *
	 * @return Action|null Available provider.
	 */
	public function get( string $type ): ?Action {
		return $this->providers[ $type ] ?? null;
	}

	/**
	 * Read the validated declaration catalog.
	 *
	 * @return array Type metadata.
	 */
	public function all(): array {
		return $this->definitions;
	}

	/**
	 * Prepare declared controls and reject invalid schemas from providers/filters.
	 *
	 * @param string $type Type slug.
	 * @param array  $form Current form context.
	 *
	 * @return array|\WP_Error Valid declarations.
	 */
	public function fields( string $type, array $form ) {
		$provider = $this->get( $type );

		if ( ! $provider ) {
			return Storage::error( 'logical_forms_action_missing', __( 'This action provider is unavailable. Its configuration was retained.', 'logical-forms' ), 400 );
		}

		$fields = apply_filters(
			'logical_forms_action_settings_fields',
			$provider->settings_fields( $form ),
			$type,
			$form,
			[
				'area' => $this->definitions[ $type ]['area'],
			]
		);

		if ( ! is_array( $fields ) || count( $fields ) > 50 ) {
			return Storage::error( 'logical_forms_action_schema', __( 'Invalid action settings declarations.', 'logical-forms' ), 400 );
		}

		$allowed_value_types = [
			'string',
			'integer',
			'boolean',
		];
		$allowed_controls    = [
			'text',
			'textarea',
			'editor',
			'select',
			'checkbox',
		];

		foreach ( $fields as $key => $field ) {
			if (
				! FieldOptions::valid_key( $key )
				|| ! is_array( $field )
				|| ! is_string( $field['label'] ?? null )
				|| ! in_array( $field['value_type'] ?? null, $allowed_value_types, true )
				|| ! in_array( $field['control'] ?? null, $allowed_controls, true )
				|| ( isset( $field['options'] ) && ! is_array( $field['options'] ) )
				|| ( isset( $field['max_bytes'] ) && ( ! is_int( $field['max_bytes'] ) || $field['max_bytes'] < 1 || $field['max_bytes'] > Responses::MAX_MESSAGE_BYTES ) )
			) {
				return Storage::error( 'logical_forms_action_schema', __( 'Invalid action settings declarations.', 'logical-forms' ), 400 );
			}
		}

		return $fields;
	}

	/**
	 * Canonicalize provider content and validate the complete native result.
	 *
	 * @param string $type Registered provider.
	 * @param array  $settings Candidate settings.
	 * @param array  $form Current form context.
	 *
	 * @return array|\WP_Error Canonical settings or retained-data error.
	 */
	public function prepare_settings( string $type, array $settings, array $form ) {
		$provider = $this->get( $type );

		if ( ! $provider ) {
			return Storage::error( 'logical_forms_action_missing', __( 'This action provider is unavailable. Its configuration was retained.', 'logical-forms' ), 400 );
		}

		try {
			$settings = $provider->normalize_settings( $settings, $form );
			$valid    = $this->validate( $type, $settings, $form );
			return true === $valid ? $settings : $valid;
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_action_settings', __( 'The provider could not prepare its settings. Nothing was saved.', 'logical-forms' ), 400 );
		}
	}

	/**
	 * Enforce native types and provider-specific configuration rules.
	 *
	 * @param string $type Registered type.
	 * @param array  $settings Complete native settings.
	 * @param array  $form Current form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate( string $type, array $settings, array $form ) {
		$fields = $this->fields( $type, $form );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		foreach ( $settings as $key => $value ) {
			$field = $fields[ $key ] ?? null;

			if (
				! $field
				|| gettype( $value ) !== $field['value_type']
				|| ( is_string( $value ) && ( strlen( $value ) > ( $field['max_bytes'] ?? 4000 ) || 1 !== preg_match( '//u', $value ) ) )
				|| ( isset( $field['options'] ) && ! array_key_exists( $value, $field['options'] ) )
			) {
				return Storage::error( 'logical_forms_action_settings', __( 'Check the action settings and value types.', 'logical-forms' ), 400 );
			}
		}

		return $this->get( $type )->validate_settings( $settings, $form );
	}
}
