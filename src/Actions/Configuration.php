<?php
/**
 * One native action collection inside the versioned form document.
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
 * Separate structural reads from provider-aware mutation validation.
 */
final class Configuration {

	/**
	 * Resolve a first default without performing a database write.
	 *
	 * @return array Complete collection.
	 */
	public static function defaults(): array {
		return [
			'next_id'                 => 3,
			'items'                   => [
				1 => [
					'id'       => 1,
					'type'     => 'confirmation',
					'area'     => 'confirmations',
					'name'     => __( 'Default confirmation', 'logical-forms' ),
					'enabled'  => true,
					'event'    => 'submission.accepted',
					'settings' => ( new Providers\Confirmation() )->defaults(),
				],
				2 => [
					'id'       => 2,
					'type'     => 'email',
					'area'     => 'notifications',
					'name'     => __( 'Admin notification', 'logical-forms' ),
					'enabled'  => true,
					'event'    => 'submission.accepted',
					'settings' => ( new Providers\Email() )->defaults(),
				],
			],
			'default_confirmation_id' => 1,
			'order'                   => [
				'confirmations' => [
					1,
				],
				'notifications' => [
					2,
				],
				'integrations'  => [],
			],
		];
	}

	/**
	 * Validate stored identities and routing without executing providers.
	 *
	 * @param mixed $collection Stored native collection.
	 *
	 * @return bool Whether configuration can be retained safely.
	 */
	public static function readable( $collection ): bool {
		if (
			! is_array( $collection )
			|| count( $collection ) !== 4
			|| ! FieldIds::valid( $collection['next_id'] ?? null )
			|| ! FieldIds::valid( $collection['default_confirmation_id'] ?? null )
			|| ! is_array( $collection['items'] ?? null )
			|| ! $collection['items']
			|| count( $collection['items'] ) > 100
			|| ! is_array( $collection['order'] ?? null )
			|| count( $collection['order'] ) !== 3
		) {
			return false;
		}

		$seen  = [];
		$areas = [
			'confirmations',
			'notifications',
			'integrations',
		];

		foreach ( $areas as $area ) {
			$order = $collection['order'][ $area ] ?? null;

			if ( ! is_array( $order ) || ! array_is_list( $order ) ) {
				return false;
			}

			foreach ( $order as $id ) {
				if ( ! FieldIds::valid( $id ) ) {
					return false;
				}

				$item = $collection['items'][ $id ] ?? null;

				if (
					! FieldIds::valid( $id )
					|| isset( $seen[ $id ] )
					|| ! is_array( $item )
					|| count( $item ) !== ( array_key_exists( 'conditional_logic', $item ) ? 8 : 7 )
					|| ( array_key_exists( 'conditional_logic', $item ) && is_wp_error( Action::prepare_conditions( $item['conditional_logic'] ) ) )
					|| ( $item['id'] ?? null ) !== $id
					|| $id >= $collection['next_id']
					|| ! Schema::valid_key( $item['type'] ?? null )
					|| ( $item['area'] ?? null ) !== $area
					|| ! is_string( $item['name'] ?? null )
					|| '' === trim( $item['name'] )
					|| strlen( $item['name'] ) > 255
					|| sanitize_text_field( $item['name'] ) !== $item['name']
					|| ! is_bool( $item['enabled'] ?? null )
					|| 'submission.accepted' !== ( $item['event'] ?? null )
					|| ! is_array( $item['settings'] ?? null )
					|| false === wp_json_encode( $item['settings'] )
				) {
					return false;
				}

				$seen[ $id ] = true;
			}
		}

		$default = $collection['items'][ $collection['default_confirmation_id'] ] ?? null;
		$logic   = $default['conditional_logic'] ?? Action::condition_defaults();
		return count( $seen ) === count( $collection['items'] ) && $default && 'confirmations' === $default['area'] && $default['enabled'] && ! $logic['enabled'] && ! $logic['rules'] && end( $collection['order']['confirmations'] ) === $default['id'];
	}

	/**
	 * Validate changed configurations, retaining unchanged unavailable providers.
	 *
	 * @param Registry   $registry Shared provider catalog.
	 * @param array      $collection Candidate collection.
	 * @param array      $form Candidate form with current fields.
	 * @param array|null $previous Prior collection when updating.
	 *
	 * @return array|\WP_Error Canonical native collection.
	 */
	public static function prepare( Registry $registry, array $collection, array $form, ?array $previous = null ) {
		if ( ! self::readable( $collection ) ) {
			return Storage::error( 'logical_forms_actions_invalid', __( 'Keep an enabled unconditional default confirmation after the alternatives.', 'logical-forms' ), 400 );
		}

		if ( $previous ) {
			$added = array_diff_key( $collection['items'], $previous['items'] );
			$next  = $previous['next_id'];

			foreach ( $added as $id => $item ) {
				if ( $id !== $next++ ) {
					return Storage::error( 'logical_forms_action_identity', __( 'New action IDs must use the current server counter.', 'logical-forms' ), 400 );
				}
			}

			if ( $next !== $collection['next_id'] || $previous['default_confirmation_id'] !== $collection['default_confirmation_id'] ) {
				return Storage::error( 'logical_forms_action_identity', __( 'Keep the protected default and monotonic action IDs.', 'logical-forms' ), 400 );
			}
		} elseif ( 1 !== $collection['default_confirmation_id'] ) {
			return Storage::error( 'logical_forms_actions_invalid', __( 'New forms require default confirmation ID 1.', 'logical-forms' ), 400 );
		}

		$fields = Action::condition_fields( $form );

		foreach ( $collection['items'] as $id => $item ) {
			foreach ( $item['conditional_logic']['rules'] ?? [] as $rule ) {
				$parent = \LogicalForms\Forms\Layout::parent( $form['definition']['layout'], $rule['field'] );

				if ( ! empty( $item['conditional_logic']['enabled'] ) && null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] ) {
					return Storage::error( 'logical_forms_repeater_source', __( 'Repeating child fields cannot be action condition sources in this milestone.', 'logical-forms' ), 400 );
				}
			}

			$old = $previous['items'][ $id ] ?? null;

			if ( $old === $item ) {
				continue;
			}

			if ( $old && ( $old['type'] !== $item['type'] || $old['area'] !== $item['area'] ) ) {
				return Storage::error( 'logical_forms_action_identity', __( 'An existing action type and area cannot be changed.', 'logical-forms' ), 400 );
			}

			$definition = $registry->all()[ $item['type'] ] ?? null;

			if ( ! $definition && $old && ! $item['enabled'] && $item['settings'] === $old['settings'] && ( $item['conditional_logic'] ?? null ) === ( $old['conditional_logic'] ?? null ) ) {
				continue;
			}

			if ( ! $definition || $definition['area'] !== $item['area'] ) {
				return Storage::error( 'logical_forms_action_missing', __( 'Unavailable action settings cannot be changed. Their saved configuration was retained.', 'logical-forms' ), 400 );
			}

			$instance   = $registry->create( $item );
			$conditions = is_wp_error( $instance ) ? $instance : $instance->validate_conditions( $fields );

			if ( is_wp_error( $conditions ) ) {
				return $conditions;
			}

			$valid = $instance->prepare_settings( $form );

			if ( ! is_array( $valid ) ) {
				return is_wp_error( $valid ) ? $valid : Storage::error( 'logical_forms_action_settings', __( 'The action could not validate its settings.', 'logical-forms' ), 400 );
			}

			$item['settings']           = $valid;
			$collection['items'][ $id ] = $item;

			$context = [
				'area'      => $item['area'],
				'action_id' => $id,
			];
			$valid   = apply_filters( 'logical_forms_action_settings_validation', true, $item, $form, $context );

			if ( ! is_wp_error( $valid ) && true === $valid ) {
				$valid = apply_filters( 'logical_forms_action_settings_validation_' . ( $form['id'] ?? 0 ), $valid, $item, $form, $context );
			}

			if ( true !== $valid ) {
				return is_wp_error( $valid ) ? $valid : Storage::error( 'logical_forms_action_settings', __( 'An extension rejected the action settings.', 'logical-forms' ), 400 );
			}
		}

		return $collection;
	}

	/**
	 * Publish configuration observers only after an actual committed mutation.
	 *
	 * @param array      $saved Saved form.
	 * @param array|null $previous Previous form.
	 *
	 * @return void
	 */
	public static function notify( array $saved, ?array $previous ): void {
		$before = $previous['definition']['actions']['items'] ?? [];
		$after  = $saved['definition']['actions']['items'];

		foreach ( $saved['definition']['actions']['order'] as $area => $order ) {
			$old_order = $previous['definition']['actions']['order'][ $area ] ?? [];

			if ( $order !== $old_order ) {
				$order_hooks = [ 'logical_forms_action_order_updated', 'logical_forms_action_order_updated_' . $saved['id'] ];

				foreach ( $order_hooks as $hook ) {
					try {
						do_action( $hook, $area, $order, $saved, $old_order );
					} catch ( \Throwable $failure ) {
						// A committed collection remains authoritative if an observer fails.
						continue;
					}
				}
			}
		}

		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $id ) {
			if ( ( $before[ $id ] ?? null ) === ( $after[ $id ] ?? null ) ) {
				continue;
			}

			$event = ! isset( $before[ $id ] ) ? 'added' : ( isset( $after[ $id ] ) ? 'updated' : 'deleted' );
			$item  = $after[ $id ] ?? $before[ $id ];
			$args  = [
				$item,
				$saved,
				[
					'area'      => $item['area'],
					'action_id' => $id,
				],
			];
			$hooks = [
				'logical_forms_action_' . $event,
				'logical_forms_action_' . $event . '_' . $saved['id'],
			];

			foreach ( $hooks as $hook ) {
				try {
					do_action( $hook, ...$args );
				} catch ( \Throwable $failure ) {
					// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Bounded postcommit diagnostic without field values or exception content.
					error_log( 'Logical Forms: an action configuration observer failed after commit.' );
				}
			}
		}
	}
}
