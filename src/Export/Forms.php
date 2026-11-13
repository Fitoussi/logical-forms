<?php
/**
 * Export saved form configuration and descriptive resource references.
 *
 * @package LogicalForms\Export
 */

namespace LogicalForms\Export;

use LogicalForms\Forms as FormService;
use LogicalForms\Forms\Definition;
use LogicalForms\Export;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preserve form-local identities without exporting entries or global settings.
 */
final class Forms extends Export {

	/**
	 * Existing form service.
	 *
	 * @var FormService
	 */
	private FormService $forms;

	/**
	 * Receive the current protected form reader.
	 *
	 * @param FormService $forms Existing form service.
	 */
	public function __construct( FormService $forms ) {
		$this->forms = $forms;
	}

	/**
	 * Name the JSON download.
	 *
	 * @return string Download filename.
	 */
	public function filename(): string {
		return 'logical-forms-forms-' . gmdate( 'Y-m-d' ) . '.json';
	}

	/**
	 * Assemble selected saved forms without executing their providers.
	 *
	 * @param array $ids Numeric saved form IDs.
	 *
	 * @return array|\WP_Error Native export envelope or protected read error.
	 */
	public function data( array $ids ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot export forms.', 'logical-forms' ) );
		}

		if ( ! $ids || ! array_is_list( $ids ) ) {
			return new \WP_Error( 'logical_forms_export_selection', __( 'Select at least one form to export.', 'logical-forms' ) );
		}

		$items = [];

		foreach ( array_unique( $ids ) as $id ) {
			if ( ! is_int( $id ) || $id < 1 ) {
				return new \WP_Error( 'logical_forms_export_selection', __( 'Choose valid saved forms.', 'logical-forms' ) );
			}

			$form = $this->forms->get( $id );

			if ( is_wp_error( $form ) ) {
				return $form;
			}

			if ( 'trash' === $form['status'] ) {
				return new \WP_Error( 'logical_forms_export_trash', __( 'Restore trashed forms before exporting them.', 'logical-forms' ) );
			}

			$resources = [
				'images' => [],
				'pages'  => [],
			];

			foreach ( $form['definition']['fields'] as $field ) {
				if ( 'image_choices' !== $field['type'] ) {
					continue;
				}

				foreach ( $field['settings']['choices'] as $choice ) {
					$image = $choice['image_id'] ?? 0;

					if ( $image ) {
						$url                           = wp_get_attachment_url( $image );
						$resources['images'][ $image ] = [ 'url' => $url ? $url : '' ];
					}
				}
			}

			foreach ( $form['definition']['actions']['items'] as $action ) {
				if ( 'confirmation' === $action['type'] && 'page' === ( $action['settings']['mode'] ?? '' ) ) {
					$page                        = $action['settings']['page_id'];
					$url                         = get_permalink( $page );
					$resources['pages'][ $page ] = [
						'url'   => $url ? $url : '',
						'title' => get_the_title( $page ),
					];
				}
			}

			$item = apply_filters(
				'logical_forms_form_export',
				[
					'source_form_id' => $form['id'],
					'title'          => $form['title'],
					'status'         => $form['status'],
					'definition'     => $form['definition'],
					'resources'      => $resources,
				],
				$form
			);

			if (
				! is_array( $item )
				|| ! is_string( $item['title'] ?? null )
				|| ! is_string( $item['status'] ?? null )
				|| ! is_array( $item['resources']['images'] ?? null )
				|| ! is_array( $item['resources']['pages'] ?? null )
				|| ! Definition::readable( $item['definition'] ?? null )
			) {
				return new \WP_Error( 'logical_forms_export_filter', __( 'An extension returned invalid form export data.', 'logical-forms' ) );
			}

			$items[] = $item;
		}

		return [
			'format'         => 'logical-forms',
			'format_version' => self::FORMAT_VERSION,
			'kind'           => 'forms',
			'plugin_version' => LFORMS_VERSION,
			'schema_version' => Definition::VERSION,
			'forms'          => $items,
		];
	}

	/**
	 * Retain empty and numeric-keyed document maps in JSON.
	 *
	 * @param array $data Native export envelope.
	 *
	 * @return string|\WP_Error Encoded bundle or failure.
	 */
	public function encode( array $data ) {
		foreach ( $data['forms'] as &$item ) {
			$item['definition']          = json_decode( Definition::json( $item['definition'] ) );
			$item['resources']['images'] = (object) $item['resources']['images'];
			$item['resources']['pages']  = (object) $item['resources']['pages'];
		}

		unset( $item );
		return parent::encode( $data );
	}
}
