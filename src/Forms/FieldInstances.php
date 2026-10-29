<?php
/**
 * Field-instance operations within a versioned saved form.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Fields\FieldOptions;
use LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Edit definitions and layout through the existing authorized form write path.
 */
final class FieldInstances {

	/**
	 * Shared form read, validation and persistence service.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Receive the same service used by the builder and public form methods.
	 *
	 * @param Forms $forms Form operations.
	 */
	public function __construct( Forms $forms ) {
		$this->forms = $forms;
	}

	/**
	 * Read an instance without invoking or requiring its provider.
	 *
	 * @param int        $form_id Form identity.
	 * @param int|string $key     Numeric field ID within that form.
	 *
	 * @return array|\WP_Error Stored type/settings/visible_when or failure.
	 */
	public function get( int $form_id, int|string $key ) {
		$form = $this->forms->get( $form_id );
		return is_wp_error( $form ) ? $form : $this->field( $form, $key );
	}

	/**
	 * Add a generated field identity at an explicit valid placement.
	 *
	 * An empty placement appends a new bottom row. Otherwise use the builder's
	 * row/before or beside/field/side target, without implicit overflow fallback.
	 *
	 * @param int   $form_id          Form identity.
	 * @param array $field            Type and optional settings/visible_when.
	 * @param array $placement        Empty, row/before, or beside/field/side.
	 * @param int   $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public function add( int $form_id, array $field, array $placement, int $expected_version ) {
		$form = $this->editable( $form_id, $expected_version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$document      = $form['definition'];
		$rows          = $document['layout']['rows'];
		$placement     = [] === $placement ? [
			'kind'   => 'row',
			'before' => null,
		] : $placement;
		$kind          = $placement['kind'] ?? null;
		$row_index     = count( $rows );
		$field_index   = 0;
		$allowed_sides = [
			'left',
			'right',
		];

		if ( 'row' === $kind && count( $placement ) === 2 && array_key_exists( 'before', $placement ) ) {
			if ( null !== $placement['before'] ) {
				$row_index = array_search( $placement['before'], array_column( $rows, 'id' ), true );

				if ( ! FieldOptions::valid_key( $placement['before'] ) || false === $row_index ) {
					return $this->error( __( 'The target row does not exist in this form.', 'logical-forms' ), 'logical_forms_field_placement' );
				}
			}
		} elseif (
			'beside' === $kind
			&& count( $placement ) === 3
			&& isset( $placement['field'], $placement['side'] )
			&& FieldIds::valid( $placement['field'] )
			&& in_array( $placement['side'], $allowed_sides, true )
		) {
			$target = $this->field( $form, $placement['field'] );

			if ( is_wp_error( $target ) ) {
				return $this->error( __( 'The target field does not exist in this form.', 'logical-forms' ), 'logical_forms_field_placement' );
			}

			foreach ( $rows as $index => $row ) {
				$position = array_search( $placement['field'], $row['fields'], true );

				if ( false !== $position ) {
					$row_index   = $index;
					$field_index = $position + ( 'right' === $placement['side'] ? 1 : 0 );
					break;
				}
			}

			if ( count( $rows[ $row_index ]['fields'] ) >= 4 ) {
				return $this->error( __( 'That row already has four fields. Choose a new row placement.', 'logical-forms' ), 'logical_forms_row_full' );
			}
		} else {
			return $this->error( __( 'Use a row/before or beside/field/side placement.', 'logical-forms' ), 'logical_forms_field_placement' );
		}

		$field = $this->forms->prepare_field( $field );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$allocated = $this->forms->allocate_field_id( $form_id, $expected_version );

		if ( is_wp_error( $allocated ) ) {
			return $allocated;
		}

		$key                        = $allocated['field_id'];
		$document['fields'][ $key ] = $field;

		if ( 'row' === $kind ) {
			$inserted_rows = [
				[
					'id'     => $this->identity( 'r', $document ),
					'fields' => [
						$key,
					],
				],
			];

			array_splice( $rows, $row_index, 0, $inserted_rows );
		} else {
			$rows[ $row_index ] = Grid::insert( $rows[ $row_index ], $key, $field_index );
		}

		$document['layout']['rows'] = $rows;
		return $this->save(
			$form_id,
			$key,
			$document,
			$expected_version,
			[
				$key => $allocated['token'],
			]
		);
	}

	/**
	 * Patch one configuration, merging only the supplied top-level settings.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $key              Numeric field ID.
	 * @param array      $changes          Field configuration patch.
	 * @param int        $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public function update( int $form_id, int|string $key, array $changes, int $expected_version ) {
		$form = $this->editable( $form_id, $expected_version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$field = $this->field( $form, $key );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		if ( array_key_exists( 'settings', $changes ) ) {
			if ( ! is_array( $changes['settings'] ) ) {
				return $this->error( __( 'Field settings must be an array of declared options.', 'logical-forms' ) );
			}

			$changes['settings'] = array_replace( $field['settings'], $changes['settings'] );
		}

		$document                   = $form['definition'];
		$document['fields'][ $key ] = array_replace( $field, $changes );
		return $this->save( $form_id, $key, $document, $expected_version );
	}

	/**
	 * Remove one configuration and its layout reference, cleaning empty rows.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $key              Numeric field ID.
	 * @param int        $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 * @param array      $options Explicit confirm_delete_fields IDs for answer erasure.
	 */
	public function delete( int $form_id, int|string $key, int $expected_version, array $options = [] ) {
		$form = $this->editable( $form_id, $expected_version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$field = $this->field( $form, $key );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$document = $form['definition'];
		unset( $document['fields'][ $key ] );
		$rows = [];

		foreach ( $document['layout']['rows'] as $row ) {
			$row = Grid::remove( $row, $key );

			if ( $row['fields'] ) {
				$rows[] = $row;
			}
		}

		$document['layout']['rows'] = $rows;
		return $this->save( $form_id, $key, $document, $expected_version, [], $options );
	}

	/**
	 * Read and reject stale versions before editing; update checks again at commit.
	 *
	 * @param int $form_id          Form identity.
	 * @param int $expected_version Held edit version.
	 *
	 * @return array|\WP_Error Authorized current form or conflict/read failure.
	 */
	private function editable( int $form_id, int $expected_version ) {
		$form = $this->forms->get( $form_id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		return $expected_version === $form['version'] ? $form : new \WP_Error(
			'logical_forms_conflict',
			__( 'This form changed in another session. Reload its saved version before trying again.', 'logical-forms' ),
			[
				'status' => 409,
			]
		);
	}

	/**
	 * Require an exact stable key; never sanitize it into another identity.
	 *
	 * @param array      $form Authorized form record.
	 * @param int|string $key  Requested field key.
	 *
	 * @return array|\WP_Error Stored field configuration or failure.
	 */
	private function field( array $form, int|string $key ) {
		if ( ! ( FieldIds::valid( $key ) || ( is_string( $key ) && preg_match( '/^[1-9][0-9]*$/D', $key ) && (string) (int) $key === $key && FieldIds::valid( (int) $key ) ) ) ) {
			return $this->error( __( 'Use a positive numeric field ID.', 'logical-forms' ) );
		}

		return $form['definition']['fields'][ $key ] ?? new \WP_Error(
			'logical_forms_field_not_found',
			__( 'Field not found in this form.', 'logical-forms' ),
			[
				'status' => 404,
			]
		);
	}

	/**
	 * Generate an identity without replacing any field or row in this document.
	 *
	 * @param string $prefix Field or row prefix.
	 * @param array  $document Current definition.
	 *
	 * @return string Unused stable machine key.
	 */
	private function identity( string $prefix, array $document ): string {
		do {
			$key = $prefix . '_' . str_replace( '-', '', wp_generate_uuid4() );
		} while ( isset( $document['fields'][ $key ] ) || in_array( $key, array_column( $document['layout']['rows'], 'id' ), true ) );

		return $key;
	}

	/**
	 * Delegate every write and return its exact result, including canonical values.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $key              Affected field identity.
	 * @param array      $document         Candidate complete definition.
	 * @param int        $expected_version Held edit version.
	 *
	 * @param array      $tokens Server allocation proofs for new IDs.
	 *
	 * @return array|\WP_Error Operation identity and saved form, or shared failure.
	 * @param array      $options Explicit deletion confirmation.
	 */
	private function save( int $form_id, int|string $key, array $document, int $expected_version, array $tokens = [], array $options = [] ) {
		$form = $this->forms->update(
			$form_id,
			[
				'definition'   => $document,
				'field_tokens' => $tokens,
			],
			$expected_version,
			$options
		);
		return is_wp_error( $form ) ? $form : [
			'field_id' => (int) $key,
			'form'     => $form,
		];
	}

	/**
	 * Return an actionable field/placement error without changing storage.
	 *
	 * @param string $message Safe diagnostic.
	 * @param string $code    Stable error identity.
	 *
	 * @return \WP_Error Failure with transport-compatible status.
	 */
	private function error( string $message, string $code = 'logical_forms_field_invalid' ): \WP_Error {
		return new \WP_Error(
			$code,
			$message,
			[
				'status' => 400,
			]
		);
	}
}
