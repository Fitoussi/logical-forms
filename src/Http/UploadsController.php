<?php
/**
 * Browser-bound REST transport for field upload operations.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

use LogicalForms\Uploads;
use LogicalForms\Submissions\Browser;
use LogicalForms\API;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Verify signed browser controls independently of general Media REST permissions.
 */
final class UploadsController {

	/**
	 * Register only form/field-scoped upload and temporary removal routes.
	 *
	 * @return void
	 */
	public function register(): void {
		$path = '/forms/(?P<form_id>[1-9][0-9]*)/fields/(?P<field_id>[1-9][0-9]*)/uploads';
		register_rest_route(
			Routes::API_NAMESPACE,
			$path,
			[
				'methods'             => 'POST',
				'permission_callback' => [ $this, 'permission' ],
				'callback'            => [ $this, 'upload' ],
			]
		);
		register_rest_route(
			Routes::API_NAMESPACE,
			$path . '/(?P<attachment_id>[1-9][0-9]*)',
			[
				'methods'             => 'DELETE',
				'permission_callback' => [ $this, 'permission' ],
				'callback'            => [ $this, 'remove' ],
			]
		);
	}

	/**
	 * Verify the body credentials and their exact route target.
	 *
	 * @param \WP_REST_Request $request Current REST request.
	 *
	 * @return true|\WP_Error Permission result.
	 */
	public function permission( \WP_REST_Request $request ) {
		$body = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();

		if ( 'api' === ( $body['origin'] ?? '' ) ) {
			$target = Uploads::target( (int) $request['form_id'], (int) $request['field_id'], (int) ( $body['version'] ?? 0 ) );
			return is_wp_error( $target ) ? $target : true;
		}

		$context = Browser::verify( $this->controls( $request ) );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		if ( $context['form_id'] !== (int) $request['form_id'] ) {
			return new \WP_Error( 'logical_forms_upload_forbidden', __( 'Invalid upload target.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		$target = Uploads::target( $context['form_id'], (int) $request['field_id'], $context['form_version'], true );
		return is_wp_error( $target ) ? $target : true;
	}

	/**
	 * Revalidate at execution before staging a multipart file.
	 *
	 * @param \WP_REST_Request $request Multipart request.
	 *
	 * @return \WP_REST_Response|\WP_Error Upload descriptor.
	 */
	public function upload( \WP_REST_Request $request ) {
		$permission = $this->permission( $request );

		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$controls = $this->controls( $request );
		$files    = $request->get_file_params();
		$body     = $request->get_body_params();

		if ( 'api' === ( $body['origin'] ?? '' ) ) {
			$result = API::upload_file( (int) $request['form_id'], (int) $request['field_id'], $files['file'] ?? [], (int) ( $body['version'] ?? 0 ) );
		} else {
			$target = Uploads::target( (int) $request['form_id'], (int) $request['field_id'], (int) $controls['version'], true );
			$result = is_wp_error( $target ) ? $target : Uploads::stage( $target, $files['file'] ?? [], Browser::key( $controls['attempt'] ), true );
		}

		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, 201, [ 'Cache-Control' => 'no-store' ] );
	}

	/**
	 * Remove only a staged resource owned by this browser attempt and field.
	 *
	 * @param \WP_REST_Request $request Removal request.
	 *
	 * @return \WP_REST_Response|\WP_Error Removal outcome.
	 */
	public function remove( \WP_REST_Request $request ) {
		$permission = $this->permission( $request );

		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$id   = (int) $request['attachment_id'];
		$body = $request->get_json_params();

		if ( 'api' === ( $body['origin'] ?? '' ) ) {
			$result = API::delete_temporary_upload( $id, (int) $request['form_id'], (int) $request['field_id'], (int) ( $body['version'] ?? 0 ) );
			return is_wp_error( $result ) ? $result : new \WP_REST_Response( [ 'deleted' => true ], 200, [ 'Cache-Control' => 'no-store' ] );
		}

		$controls = $this->controls( $request );

		if ( ! Uploads::verify_reference( $id, (int) $request['form_id'], (int) $request['field_id'], Browser::key( $controls['attempt'] ), $body['reference'] ?? null ) ) {
			return new \WP_Error( 'logical_forms_upload_forbidden', __( 'The selected upload could not be verified.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		$result = Uploads::delete_temporary( $id, (int) $request['form_id'], (int) $request['field_id'], Browser::key( $controls['attempt'] ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( [ 'deleted' => true ], 200, [ 'Cache-Control' => 'no-store' ] );
	}

	/**
	 * Read credentials only from the body, never route/query overrides.
	 *
	 * @param \WP_REST_Request $request Current request.
	 *
	 * @return array Unslashed native browser controls.
	 */
	private function controls( \WP_REST_Request $request ): array {
		$body = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
		return is_array( $body['logical_forms'] ?? null ) ? Browser::controls( $body['logical_forms'] ) : [];
	}
}
