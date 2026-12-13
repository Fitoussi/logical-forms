<?php
/**
 * Action type registration and independent configured construction.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Entries\Storage;
use LogicalForms\Settings\Schema;
use LogicalForms\Forms\FieldIds;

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
		$registry->register_core();
		return $registry;
	}

	/**
	 * Register built-in types during the host's provider-registration phase.
	 *
	 * @return void
	 */
	public function register_core(): void {
		$this->register( new Providers\Confirmation() );
		$this->register( new Providers\Email() );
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
			$execution               = $provider instanceof RequestAction ? 'request' : 'background';
			$declared_execution      = $definition['execution'] ?? null;
			$task                    = $provider instanceof TaskAction && in_array( $definition['area'] ?? null, $allowed_areas, true ) && $execution === $declared_execution && is_int( $definition['payload_version'] ?? null ) && $definition['payload_version'] > 0 && count( $definition ) === 6;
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
				|| ! Schema::valid_key( $type )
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
			$schema                     = $provider->get_settings_fields(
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
	 * Create independent configuration without normalizing saved settings.
	 *
	 * @param array $configuration Native complete item or type/settings candidate.
	 *
	 * @return Action|\WP_Error Bound candidate or unavailable/invalid type.
	 */
	public function create( array $configuration ) {
		$allowed_keys = [
			'id',
			'type',
			'area',
			'name',
			'enabled',
			'event',
			'settings',
			'conditional_logic',
		];

		if (
			array_diff( array_keys( $configuration ), $allowed_keys )
			|| ! is_string( $configuration['type'] ?? null )
			|| ( array_key_exists( 'id', $configuration ) && 0 !== $configuration['id'] && ! FieldIds::valid( $configuration['id'] ) )
			|| ( array_key_exists( 'settings', $configuration ) && ! is_array( $configuration['settings'] ) )
			|| ( array_key_exists( 'name', $configuration ) && ! is_string( $configuration['name'] ) )
			|| ( array_key_exists( 'enabled', $configuration ) && ! is_bool( $configuration['enabled'] ) )
			|| ( array_key_exists( 'event', $configuration ) && ! is_string( $configuration['event'] ) )
		) {
			return Storage::error( 'logical_forms_action_arguments', __( 'Invalid action identity or settings.', 'logical-forms' ), 400 );
		}

		$type = $configuration['type'];

		if ( array_key_exists( 'conditional_logic', $configuration ) && is_wp_error( Action::prepare_conditions( $configuration['conditional_logic'] ) ) ) {
			return Storage::error( 'logical_forms_action_conditions', __( 'Complete the action conditions.', 'logical-forms' ), 400 );
		}

		$provider = $this->get( $type );

		if ( ! $provider ) {
			return Storage::error( 'logical_forms_action_missing', __( 'This action provider is unavailable. Its configuration was retained.', 'logical-forms' ), 400 );
		}

		if ( array_key_exists( 'area', $configuration ) && $configuration['area'] !== $this->definitions[ $type ]['area'] ) {
			return Storage::error( 'logical_forms_action_identity', __( 'An existing action type and area cannot be changed.', 'logical-forms' ), 400 );
		}

		try {
			$class = get_class( $provider );
			return new $class( $configuration );
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_action_settings', __( 'The provider could not prepare its settings. Nothing was saved.', 'logical-forms' ), 400 );
		}
	}
}
