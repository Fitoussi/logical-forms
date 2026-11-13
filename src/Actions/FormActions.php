<?php
/**
 * Protected action-instance facade over the existing versioned form writer.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Forms;
use LogicalForms\Entries\Storage;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share one configuration API across the three eventual administration areas.
 */
final class FormActions {

	/**
	 * Protected form operations.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Action catalog.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Receive current form services and their registered action providers.
	 *
	 * @param Forms    $forms Protected form operations.
	 * @param Registry $registry Action catalog.
	 */
	public function __construct( Forms $forms, Registry $registry ) {
		$this->forms    = $forms;
		$this->registry = $registry;
	}

	/**
	 * Read the collection with optional validated area/type filters.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $args Optional area/type.
	 *
	 * @return array|\WP_Error Versioned projection.
	 */
	public function get_all( int $form_id, array $args = [] ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$allowed_args_keys = [
			'area',
			'type',
		];
		$allowed_areas     = [
			'confirmations',
			'notifications',
			'integrations',
		];

		if (
			array_diff( array_keys( $args ), $allowed_args_keys )
			|| ( array_key_exists( 'area', $args ) && ! in_array( $args['area'], $allowed_areas, true ) )
			|| ( array_key_exists( 'type', $args ) && ! Schema::valid_key( $args['type'] ) )
		) {
			return Storage::error( 'logical_forms_action_arguments', __( 'Invalid action collection filters.', 'logical-forms' ), 400 );
		}

		$collection = $form['definition']['actions'];
		$items      = [];
		$order      = [];

		foreach ( $collection['items'] as $id => $item ) {
			if ( isset( $args['area'] ) && $args['area'] !== $item['area'] ) {
				continue;
			}

			if ( isset( $args['type'] ) && $args['type'] !== $item['type'] ) {
				continue;
			}

			$items[ $id ] = $item;
		}

		foreach ( $collection['order'] as $area => $ids ) {
			if ( ! isset( $args['area'] ) || $area === $args['area'] ) {
				$order[ $area ] = array_values( array_intersect( $ids, array_keys( $items ) ) );
			}
		}

		return [
			'form_id'                 => $form_id,
			'version'                 => $form['version'],
			'items'                   => $items,
			'order'                   => $order,
			'default_confirmation_id' => $collection['default_confirmation_id'],
		];
	}

	/**
	 * Read one action without requiring its provider to be available.
	 *
	 * @param int $form_id Form identity.
	 * @param int $action_id Action identity.
	 *
	 * @return array|\WP_Error Native configuration.
	 */
	public function get( int $form_id, int $action_id ) {
		$result = $this->get_all( $form_id );
		return is_wp_error( $result ) ? $result : ( $result['items'][ $action_id ] ?? Storage::error( 'logical_forms_action_not_found', __( 'Action not found.', 'logical-forms' ), 404 ) );
	}

	/**
	 * Read provider controls through the same protected form/catalog context.
	 *
	 * @param int $form_id Form identity.
	 * @param int $action_id Action identity.
	 *
	 * @return array|\WP_Error Validated settings declarations.
	 */
	public function fields( int $form_id, int $action_id ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$item = $form['definition']['actions']['items'][ $action_id ] ?? null;
		try {
			if ( ! $item ) {
				return Storage::error( 'logical_forms_action_not_found', __( 'Action not found.', 'logical-forms' ), 404 );
			}

			$instance = $this->registry->create( $item );
			return is_wp_error( $instance ) ? $instance : $instance->get_settings_fields( $form );
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_action_schema', __( 'The provider could not prepare its controls. Its configuration was retained.', 'logical-forms' ), 400 );
		}
	}

	/**
	 * Prepare a provider editor before its action instance has been created.
	 *
	 * @param int    $form_id Protected current form identity.
	 * @param string $type Registered provider type.
	 *
	 * @return array|\WP_Error Validated declarations from the composed registry.
	 */
	public function type_fields( int $form_id, string $type ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		try {
			$provider = $this->registry->get( $type );
			return $provider ? $provider->get_settings_fields( $form ) : Storage::error( 'logical_forms_action_missing', __( 'This action provider is unavailable. Its configuration was retained.', 'logical-forms' ), 400 );
		} catch ( \Throwable $failure ) {
			return Storage::error( 'logical_forms_action_schema', __( 'The provider could not prepare its controls. Its configuration was retained.', 'logical-forms' ), 400 );
		}
	}

	/**
	 * Validate authorization and held version before configuration mutation.
	 *
	 * @param int $form_id Form identity.
	 * @param int $version Held version.
	 *
	 * @return array|\WP_Error Current editable form.
	 */
	private function editable( int $form_id, int $version ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( $form['version'] !== $version ) {
			return Storage::error( 'logical_forms_conflict', __( 'This form changed. Your edits are retained. Reload before saving again.', 'logical-forms' ), 409 );
		}

		return 'trash' === $form['status'] ? Storage::error( 'logical_forms_action_arguments', __( 'Restore this form before editing actions.', 'logical-forms' ), 400 ) : $form;
	}

	/**
	 * Allocate a task instance from the held form counter.
	 *
	 * @param int   $form_id Form identity.
	 * @param array $configuration New configuration.
	 * @param int   $version Held form version.
	 *
	 * @return array|\WP_Error Action identity and saved form or validation failure.
	 */
	public function add( int $form_id, array $configuration, int $version ) {
		$form = $this->editable( $form_id, $version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$type                       = $configuration['type'] ?? '';
		$provider                   = is_string( $type ) ? $this->registry->get( $type ) : null;
		$allowed_configuration_keys = [
			'type',
			'name',
			'enabled',
			'event',
			'settings',
			'conditional_logic',
		];

		if ( ! $provider || array_diff( array_keys( $configuration ), $allowed_configuration_keys ) || ( isset( $configuration['settings'] ) && ! is_array( $configuration['settings'] ) ) ) {
			return Storage::error( 'logical_forms_action_arguments', __( 'Choose a registered action and valid settings.', 'logical-forms' ), 400 );
		}

		$metadata                            = $this->registry->all()[ $type ];
		$document                            = $form['definition'];
		$id                                  = $document['actions']['next_id']++;
		$document['actions']['items'][ $id ] = [
			'id'       => $id,
			'type'     => $type,
			'area'     => $metadata['area'],
			'name'     => $configuration['name'] ?? $metadata['label'],
			'enabled'  => $configuration['enabled'] ?? true,
			'event'    => $configuration['event'] ?? Events::SUBMISSION,
			'settings' => array_replace( $provider->defaults(), $configuration['settings'] ?? [] ),
		];

		if ( array_key_exists( 'conditional_logic', $configuration ) ) {
			$document['actions']['items'][ $id ]['conditional_logic'] = $configuration['conditional_logic'];
		}

		if ( 'confirmations' === $metadata['area'] ) {
			array_splice( $document['actions']['order']['confirmations'], -1, 0, [ $id ] );
		} else {
			$document['actions']['order'][ $metadata['area'] ][] = $id;
		}

		$saved = $this->forms->update(
			$form_id,
			[
				'definition' => $document,
			],
			$version
		);
		return is_wp_error( $saved ) ? $saved : [
			'action_id' => $id,
			'form'      => $saved,
		];
	}

	/**
	 * Patch one instance, validating merged values before the common form write.
	 *
	 * @param int   $form_id Form identity.
	 * @param int   $action_id Action identity.
	 * @param array $patch Native mutable properties.
	 * @param int   $version Held form version.
	 *
	 * @return array|\WP_Error Action identity and exact saved form.
	 */
	public function update( int $form_id, int $action_id, array $patch, int $version ) {
		$form = $this->editable( $form_id, $version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$item               = $form['definition']['actions']['items'][ $action_id ] ?? null;
		$allowed_patch_keys = [
			'name',
			'enabled',
			'event',
			'settings',
			'conditional_logic',
		];

		if ( ! $item || array_diff( array_keys( $patch ), $allowed_patch_keys ) || ( array_key_exists( 'settings', $patch ) && ! is_array( $patch['settings'] ) ) ) {
			return Storage::error( 'logical_forms_action_arguments', __( 'Invalid action identity or settings patch.', 'logical-forms' ), 400 );
		}

		$settings     = $patch['settings'] ?? [];
		$current      = $item['settings'];
		$current_mode = $current['mode'] ?? null;

		if ( 'confirmation' === $item['type'] && isset( $settings['mode'] ) && $current_mode !== $settings['mode'] ) {
			$current = array_diff_key( $current, ( new Providers\Confirmation() )->settings_fields( $form ) );
		}

		$next             = array_replace( $item, $patch );
		$next['settings'] = array_replace( $current, $settings );
		try {
			if ( ! $this->registry->get( $next['type'] ) && ! $next['enabled'] && $next['settings'] === $item['settings'] ) {
				$valid = $next['settings'];
			} else {
				$instance = $this->registry->create( $next );
				$valid    = is_wp_error( $instance ) ? $instance : $instance->prepare_updated_settings( $form, $item['settings'] );
			}
		} catch ( \Throwable $failure ) {
			$valid = false;
		}

		if ( ! is_array( $valid ) ) {
			return is_wp_error( $valid ) ? $valid : Storage::error( 'logical_forms_action_settings', __( 'The action could not validate its settings.', 'logical-forms' ), 400 );
		}

		$next['settings'] = $valid;

		$document                                   = $form['definition'];
		$document['actions']['items'][ $action_id ] = $next;
		$saved                                      = $this->forms->update(
			$form_id,
			[
				'definition' => $document,
			],
			$version
		);
		return is_wp_error( $saved ) ? $saved : [
			'action_id' => $action_id,
			'form'      => $saved,
		];
	}

	/**
	 * Remove one task while protecting the required response and numeric counter.
	 *
	 * @param int $form_id Form identity.
	 * @param int $action_id Action identity.
	 * @param int $version Held form version.
	 *
	 * @return array|\WP_Error Action identity and saved form or protected-default failure.
	 */
	public function delete( int $form_id, int $action_id, int $version ) {
		$form = $this->editable( $form_id, $version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$item = $form['definition']['actions']['items'][ $action_id ] ?? null;

		if ( ! $item || $action_id === $form['definition']['actions']['default_confirmation_id'] ) {
			return Storage::error( 'logical_forms_action_operation', __( 'The required default confirmation cannot be deleted; choose an existing task.', 'logical-forms' ), 400 );
		}

		$document = $form['definition'];
		unset( $document['actions']['items'][ $action_id ] );
		$document['actions']['order'][ $item['area'] ] = array_values(
			array_diff(
				$document['actions']['order'][ $item['area'] ],
				[ $action_id ]
			)
		);
		$saved = $this->forms->update(
			$form_id,
			[
				'definition' => $document,
			],
			$version
		);
		return is_wp_error( $saved ) ? $saved : [
			'action_id' => $action_id,
			'form'      => $saved,
		];
	}

	/**
	 * Reorder one area's exact retained identities through the versioned form writer.
	 *
	 * @param int    $form_id Owning form.
	 * @param string $area Administration area.
	 * @param array  $ids Exact ordered permutation.
	 * @param int    $version Held form version.
	 *
	 * @return array|\WP_Error Saved form or rejected reorder.
	 */
	public function reorder( int $form_id, string $area, array $ids, int $version ) {
		$form = $this->editable( $form_id, $version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$current = $form['definition']['actions']['order'][ $area ] ?? null;

		if ( ! is_array( $current ) || ! array_is_list( $ids ) || count( $ids ) !== count( $current ) ) {
			return Storage::error( 'logical_forms_action_order', __( 'Keep every action exactly once in its own area.', 'logical-forms' ), 400 );
		}

		foreach ( $ids as $id ) {
			if ( ! is_int( $id ) || ! in_array( $id, $current, true ) ) {
				return Storage::error( 'logical_forms_action_order', __( 'Choose existing action identities.', 'logical-forms' ), 400 );
			}
		}

		if ( count( array_unique( $ids ) ) !== count( $ids ) ) {
			return Storage::error( 'logical_forms_action_order', __( 'Keep every action exactly once in its own area.', 'logical-forms' ), 400 );
		}

		$document                              = $form['definition'];
		$document['actions']['order'][ $area ] = $ids;
		return $this->forms->update( $form_id, [ 'definition' => $document ], $version );
	}
}
