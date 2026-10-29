<?php
/**
 * Protected action-instance facade over the existing versioned form writer.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Forms;
use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share one configuration API across the three eventual administration areas.
 */
final class FormActions {

	/**
	 * Receive current form services and their registered action providers.
	 *
	 * @param Forms    $forms Protected form operations.
	 * @param Registry $registry Action catalog.
	 */
	public function __construct( private Forms $forms, private Registry $registry ) {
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
			|| ( array_key_exists( 'type', $args ) && ! \LogicalForms\Fields\FieldOptions::valid_key( $args['type'] ) )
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
			return $item ? $this->registry->fields( $item['type'], $form ) : Storage::error( 'logical_forms_action_not_found', __( 'Action not found.', 'logical-forms' ), 404 );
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
			'settings',
		];

		if (
			! $provider instanceof TaskAction
			|| array_diff( array_keys( $configuration ), $allowed_configuration_keys )
			|| ( isset( $configuration['settings'] ) && ! is_array( $configuration['settings'] ) )
		) {
			return Storage::error( 'logical_forms_action_arguments', __( 'Choose a registered task action and valid settings.', 'logical-forms' ), 400 );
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
			'event'    => 'submission.accepted',
			'settings' => array_replace( $provider->defaults(), $configuration['settings'] ?? [] ),
		];
		$document['actions']['order'][ $metadata['area'] ][] = $id;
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
		];

		if ( ! $item || array_diff( array_keys( $patch ), $allowed_patch_keys ) || ( array_key_exists( 'settings', $patch ) && ! is_array( $patch['settings'] ) ) ) {
			return Storage::error( 'logical_forms_action_arguments', __( 'Invalid action identity or settings patch.', 'logical-forms' ), 400 );
		}

		$settings = $patch['settings'] ?? [];

		if ( 'confirmation' === $item['type'] && isset( $settings['mode'] ) && $settings['mode'] !== $item['settings']['mode'] ) {
			$item['settings'] = [];
		}

		$next             = array_replace( $item, $patch );
		$next['settings'] = array_replace( $item['settings'], $settings );
		try {
			$valid = ! $this->registry->get( $next['type'] ) && ! $next['enabled'] && $next['settings'] === $item['settings'] ? $next['settings'] : $this->registry->prepare_settings( $next['type'], $next['settings'], $form );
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
}
