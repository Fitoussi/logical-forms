<?php
/**
 * Field-instance operations within a versioned saved form.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

use LogicalForms\Fields\Registry;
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
	 * Shared registered field capabilities, without another service lookup.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Receive the same service used by the builder and public form methods.
	 *
	 * @param Forms    $forms Form operations.
	 * @param Registry $fields Existing field registry.
	 */
	public function __construct( Forms $forms, Registry $fields ) {
		$this->forms  = $forms;
		$this->fields = $fields;
	}

	/**
	 * Read an instance without invoking or requiring its provider.
	 *
	 * @param int        $form_id Form identity.
	 * @param int|string $key     Numeric field ID within that form.
	 *
	 * @return array|\WP_Error Stored type/settings/conditional_logic or failure.
	 */
	public function get( int $form_id, $key ) {
		$key  = Identifier::coerce( $key );
		$form = $this->forms->get_configuration( $form_id );
		return is_wp_error( $form ) ? $form : $this->field( $form, $key );
	}

	/**
	 * Add a generated field identity at an explicit valid placement.
	 *
	 * An empty placement appends a new bottom row. Otherwise use the builder's
	 * row/before or beside/field/side target, without implicit overflow fallback.
	 *
	 * @param int   $form_id          Form identity.
	 * @param array $field            Type and optional settings/conditional_logic.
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

		$field = $this->forms->prepare_field( $field );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$provider = $this->fields->get( $field['type'] );
		$document = $form['definition'];
		$limits   = $this->fields->validate_instance_limits( array_merge( $document['fields'], [ $field ] ) );

		if ( is_wp_error( $limits ) ) {
			return $limits;
		}

		$trial = Layout::place( $document['layout'], $form['next_field_id'], $placement, $provider->is_full_row() );

		if ( is_wp_error( $trial ) ) {
			return $trial;
		}

		$allocated = $this->forms->allocate_field_id( $form_id, $expected_version );

		if ( is_wp_error( $allocated ) ) {
			return $allocated;
		}

		$key                        = $allocated['field_id'];
		$document['fields'][ $key ] = $field;
		$layout                     = Layout::place( $document['layout'], $key, $placement, $provider->is_full_row() );

		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		if ( $provider->supports_children() ) {
			$layout['groups'][ $key ] = [ 'rows' => [] ];
		}

		$document['layout'] = $layout;
		return $this->save( $form_id, $key, $document, $expected_version, [ $key => $allocated['token'] ] );
	}

	/**
	 * Move a field or complete Section through the current versioned save path.
	 *
	 * @param int   $form_id Owning form.
	 * @param int   $key Field identity.
	 * @param array $placement Main or Section row/beside target.
	 * @param int   $expected_version Held form edit version.
	 *
	 * @return array|\WP_Error Saved field/form result or failure.
	 */
	public function move( int $form_id, int $key, array $placement, int $expected_version ) {
		$form = $this->editable( $form_id, $expected_version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$field = $this->field( $form, $key );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$provider = $this->fields->get( $field['type'] );

		if ( ! $provider ) {
			return $this->error( __( 'Register this field provider before moving it.', 'logical-forms' ) );
		}

		$document = $form['definition'];
		$layout   = Layout::place( $document['layout'], $key, $placement, $provider->is_full_row() );

		if ( is_wp_error( $layout ) ) {
			return $layout;
		}

		$document['layout'] = $layout;
		return $this->save( $form_id, $key, $document, $expected_version );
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
	public function update( int $form_id, $key, array $changes, int $expected_version ) {
		$key  = Identifier::coerce( $key );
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
	 * @param array      $options          Explicit confirm_delete_fields IDs for field value erasure.
	 *
	 * @return array|\WP_Error Affected field_id and complete saved form, or failure.
	 */
	public function delete( int $form_id, $key, int $expected_version, array $options = [] ) {
		$key  = Identifier::coerce( $key );
		$form = $this->editable( $form_id, $expected_version );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$field = $this->field( $form, $key );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$document = $form['definition'];
		$removed  = array_merge( [ (int) $key ], Layout::ids( $document['layout'], (int) $key ) );

		foreach ( $removed as $id ) {
			unset( $document['fields'][ $id ] );
		}

		$document['layout'] = Layout::remove( $document['layout'], (int) $key );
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
	private function field( array $form, $key ) {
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
	 * Delegate every write and return its exact result, including canonical values.
	 *
	 * @param int        $form_id          Form identity.
	 * @param int|string $key              Affected field identity.
	 * @param array      $document         Candidate complete definition.
	 * @param int        $expected_version Held edit version.
	 * @param array      $tokens           Server allocation proofs for new IDs.
	 * @param array      $options          Explicit deletion confirmation.
	 *
	 * @return array|\WP_Error Operation identity and saved form, or shared failure.
	 */
	private function save( int $form_id, $key, array $document, int $expected_version, array $tokens = [], array $options = [] ) {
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
