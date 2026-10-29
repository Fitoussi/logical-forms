<?php
/**
 * One server-side form-definition contract for the editor and public PHP API.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Fields\FieldOptions;
use LogicalForms\Fields\Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate field settings and explicit rows without owning UI or persistence.
 */
final class Definition {

	/**
	 * Current document format, independent of database and edit versions.
	 *
	 * @var int
	 */
	const VERSION = 3;

	/**
	 * Shared field lifecycle.
	 *
	 * @var Processor
	 */
	private Processor $fields;

	/**
	 * Shared action providers; reads never invoke them.
	 *
	 * @var \LogicalForms\Actions\Registry
	 */
	private \LogicalForms\Actions\Registry $actions;

	/**
	 * Receive the registered field lifecycle.
	 *
	 * @param Processor                           $fields Field settings validator.
	 * @param \LogicalForms\Actions\Registry|null $actions Shared action providers.
	 */
	public function __construct( Processor $fields, ?\LogicalForms\Actions\Registry $actions = null ) {
		$this->fields  = $fields;
		$this->actions = $actions ?? \LogicalForms\Actions\Registry::core();
	}

	/**
	 * Prepare one field through the same lifecycle before allocating its identity.
	 *
	 * @param array $field Candidate instance.
	 *
	 * @return array|\WP_Error Canonical field or validation failure.
	 */
	public function field( array $field ) {
		return $this->fields->prepare( $field );
	}

	/**
	 * Inspect references without invoking response execution.
	 *
	 * @param string $type Registered type.
	 * @param array  $settings Saved configuration.
	 *
	 * @return array Referenced field IDs.
	 */
	public function action_references( string $type, array $settings ): array {
		return $this->actions->get( $type )?->references( $settings ) ?? [];
	}

	/**
	 * Resolve defaults and enforce field/row references before any write.
	 *
	 * @param array      $input Candidate document with fields, layout, settings and actions.
	 * @param array|null $previous Prior definition for retained provider configuration.
	 * @param array      $form Candidate root metadata.
	 *
	 * @return array|\WP_Error Canonical definition or associated errors.
	 */
	public function prepare( array $input, ?array $previous = null, array $form = [] ) {
		$allowed_input_keys = [
			'fields',
			'layout',
			'settings',
			'actions',
		];

		if (
			array_diff( array_keys( $input ), $allowed_input_keys )
			|| ! isset( $input['fields'], $input['layout'] )
			|| ! is_array( $input['fields'] )
			|| ! is_array( $input['layout'] )
			|| array_keys( $input['layout'] ) !== [ 'rows' ]
			|| ! is_array( $input['layout']['rows'] )
			|| ! array_is_list( $input['layout']['rows'] )
		) {
			return $this->error( __( 'Invalid form definition.', 'logical-forms' ) );
		}

		$fields = [];
		$errors = [];

		foreach ( $input['fields'] as $key => $field ) {
			if ( ! FieldIds::valid( $key ) || ! is_array( $field ) ) {
				return $this->error( __( 'Invalid field identity or configuration.', 'logical-forms' ) );
			}

			$prepared = $this->fields->prepare( $field );

			if ( is_wp_error( $prepared ) ) {
				$data           = $prepared->get_error_data();
				$errors[ $key ] = [
					'message'  => $prepared->get_error_message(),
					'settings' => is_array( $data ) && is_array( $data['fields'] ?? null ) ? $data['fields'] : [],
				];
			} else {
				$fields[ $key ] = $prepared;
			}
		}

		if ( $errors ) {
			return new \WP_Error(
				'logical_forms_fields_invalid',
				__( 'Check the highlighted field options.', 'logical-forms' ),
				[
					'status' => 400,
					'fields' => $errors,
				]
			);
		}

		$rows             = [];
		$seen             = [];
		$ids              = [];
		$allowed_row_keys = [
			'id',
			'fields',
			'spans',
		];

		foreach ( $input['layout']['rows'] as $row ) {
			if (
				! is_array( $row )
				|| array_diff( array_keys( $row ), $allowed_row_keys )
				|| ! isset( $row['id'], $row['fields'] )
				|| ! FieldOptions::valid_key( $row['id'] )
				|| isset( $ids[ $row['id'] ] )
				|| ! is_array( $row['fields'] )
				|| ! array_is_list( $row['fields'] )
				|| count( $row['fields'] ) < 1
				|| count( $row['fields'] ) > 4
			) {
				return $this->error( __( 'Each row needs a unique identity and between one and four fields.', 'logical-forms' ) );
			}

			if ( ! Grid::valid( $row ) ) {
				return $this->error( __( 'Field widths must use 3 to 12 whole columns and total at most 12 per row.', 'logical-forms' ) );
			}

			$ids[ $row['id'] ] = true;

			foreach ( $row['fields'] as $key ) {
				if ( ! is_int( $key ) || ! isset( $fields[ $key ] ) || isset( $seen[ $key ] ) ) {
					return $this->error( __( 'Layout references must identify each field exactly once.', 'logical-forms' ) );
				}

				$seen[ $key ] = true;
			}

			$prepared_row = [
				'id'     => $row['id'],
				'fields' => $row['fields'],
			];

			$prepared_row['spans'] = Grid::spans( $row );

			$rows[] = $prepared_row;
		}

		if ( count( $seen ) !== count( $fields ) ) {
			return $this->error( __( 'Every field needs a layout position.', 'logical-forms' ) );
		}

		$settings = array_key_exists( 'settings', $input ) ? $input['settings'] : [];

		if ( ! is_array( $settings ) ) {
			return $this->error( __( 'Invalid form settings.', 'logical-forms' ) );
		}

		$settings = Settings::prepare( $settings );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$document = [
			'fields'   => $fields,
			'layout'   => [
				'rows' => $rows,
			],
			'settings' => $settings,
		];

		if ( $previous && ! array_key_exists( 'actions', $input ) ) {
			return $this->error( __( 'The retained action collection is required when replacing a form definition.', 'logical-forms' ) );
		}

		$collection = array_key_exists( 'actions', $input ) ? $input['actions'] : \LogicalForms\Actions\Configuration::defaults();

		if ( ! is_array( $collection ) ) {
			return $this->error( __( 'Invalid action collection.', 'logical-forms' ) );
		}

		$document['actions'] = \LogicalForms\Actions\Configuration::prepare(
			$this->actions,
			$collection,
			array_replace(
				$form,
				[ 'definition' => $document ]
			),
			$previous['actions'] ?? null
		);
		return is_wp_error( $document['actions'] ) ? $document['actions'] : $document;
	}

	/**
	 * Check saved structure without running or requiring field providers.
	 *
	 * @param mixed $document Decoded saved definition.
	 *
	 * @return bool Whether the editor can safely project its structure.
	 */
	public static function readable( $document ): bool {
		if (
			! is_array( $document )
			|| ! isset( $document['fields'], $document['layout']['rows'], $document['settings'] )
			|| ! is_array( $document['fields'] )
			|| ! is_array( $document['layout']['rows'] )
			|| ! array_is_list( $document['layout']['rows'] )
			|| ! is_array( $document['settings'] )
		) {
			return false;
		}

		if ( ! \LogicalForms\Actions\Configuration::readable( $document['actions'] ?? null ) || array_diff_key( Settings::defaults(), $document['settings'] ) ) {
			return false;
		}

		$seen = [];
		$ids  = [];

		foreach ( $document['fields'] as $key => $field ) {
			if (
				! FieldIds::valid( $key )
				|| ! is_array( $field )
				|| ! isset( $field['type'], $field['settings'] )
				|| ! is_string( $field['type'] )
				|| ! is_array( $field['settings'] )
				|| ! is_string( $field['settings']['label'] ?? null )
			) {
				return false;
			}
		}

		foreach ( $document['layout']['rows'] as $row ) {
			if (
				! is_array( $row )
				|| ! isset( $row['id'], $row['fields'] )
				|| ! FieldOptions::valid_key( $row['id'] )
				|| isset( $ids[ $row['id'] ] )
				|| ! is_array( $row['fields'] )
				|| ! array_is_list( $row['fields'] )
				|| count( $row['fields'] ) < 1
				|| count( $row['fields'] ) > 4
			) {
				return false;
			}

			if ( ! isset( $row['spans'] ) || ! Grid::valid( $row ) ) {
				return false;
			}

			$ids[ $row['id'] ] = true;

			foreach ( $row['fields'] as $key ) {
				if ( ! is_int( $key ) || ! isset( $document['fields'][ $key ] ) || isset( $seen[ $key ] ) ) {
					return false;
				}

				$seen[ $key ] = true;
			}
		}

		return count( $seen ) === count( $document['fields'] );
	}

	/**
	 * Encode maps as objects, including the empty field catalog.
	 *
	 * @param array $definition Prepared definition.
	 *
	 * @return string|false JSON document or encoding failure.
	 */
	public static function json( array $definition ) {
		$definition['fields'] = (object) $definition['fields'];

		if ( isset( $definition['actions']['items'] ) ) {
			$definition['actions']['items'] = (object) $definition['actions']['items'];
		}

		return wp_json_encode( $definition, JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Return a predictable definition error.
	 *
	 * @param string $message Safe diagnostic.
	 *
	 * @return \WP_Error Failure with HTTP context for transport adapters.
	 */
	private function error( string $message ): \WP_Error {
		return new \WP_Error(
			'logical_forms_definition_invalid',
			$message,
			[
				'status' => 400,
			]
		);
	}
}
