<?php
/**
 * WordPress REST transport for the shared form service.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

use LogicalForms\Forms;
use LogicalForms\Admin\Forms\Builder\Fields;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep HTTP authorization and native JSON transport outside form persistence.
 */
final class FormsController {

	/**
	 * Same service used by the public PHP facade.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Builder-only server rendering without per-operation form saves.
	 *
	 * @var Fields
	 */
	private Fields $fields;

	/**
	 * Receive the initialized service.
	 *
	 * @param Forms  $forms Form operations.
	 * @param Fields $fields Builder field rendering.
	 */
	public function __construct( Forms $forms, Fields $fields ) {
		$this->forms  = $forms;
		$this->fields = $fields;
	}

	/**
	 * Register authenticated configuration endpoints; no submission endpoint.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			Routes::API_NAMESPACE,
			'/forms',
			[
				[
					'methods'             => 'GET',
					'callback'            => [
						$this,
						'query',
					],
					'permission_callback' => [
						$this,
						'permission',
					],
					'args'                => [
						'page'     => [
							'type'    => 'integer',
							'default' => 1,
							'minimum' => 1,
						],
						'per_page' => [
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						],
						'search'   => [
							'type'    => 'string',
							'default' => '',
						],
					],
				],
				[
					'methods'             => 'POST',
					'callback'            => [
						$this,
						'create',
					],
					'permission_callback' => [
						$this,
						'permission',
					],
				],
			]
		);
		register_rest_route(
			Routes::API_NAMESPACE,
			'/forms/(?P<id>\d+)',
			[
				[
					'methods'             => 'GET',
					'callback'            => [
						$this,
						'get',
					],
					'permission_callback' => [
						$this,
						'permission',
					],
				],
				[
					'methods'             => 'PUT',
					'callback'            => [
						$this,
						'update',
					],
					'permission_callback' => [
						$this,
						'permission',
					],
				],
			]
		);

		$callbacks = [
			'fields'      => 'new_field',
			'render'      => 'render_field',
			'calculation' => 'validate_calculation',
		];

		foreach ( $callbacks as $path => $callback ) {
			register_rest_route(
				Routes::API_NAMESPACE,
				'/forms/(?P<id>\\d+)/builder/' . $path,
				[
					'methods'             => 'POST',
					'callback'            => [
						$this,
						$callback,
					],
					'permission_callback' => [
						$this,
						'permission',
					],
				]
			);
		}
	}

	/**
	 * Require form-management capability independently of transport authentication.
	 *
	 * @return true|\WP_Error Permission result.
	 */
	public function permission() {
		return current_user_can( 'manage_options' ) ? true : new \WP_Error(
			'logical_forms_forbidden',
			__( 'You cannot manage forms.', 'logical-forms' ),
			[
				'status' => rest_authorization_required_code(),
			]
		);
	}

	/**
	 * Return metadata without exposing complete definitions in listings.
	 *
	 * @param \WP_REST_Request $request Validated query parameters.
	 *
	 * @return \WP_REST_Response|\WP_Error Query result.
	 */
	public function query( \WP_REST_Request $request ) {
		$result = $this->forms->query(
			[
				'page'     => (int) $request['page'],
				'per_page' => (int) $request['per_page'],
				'search'   => $request['search'],
			]
		);
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result );
	}

	/**
	 * Read a record without rewriting provider-dependent configuration.
	 *
	 * @param \WP_REST_Request $request Route identity.
	 *
	 * @return \WP_REST_Response|\WP_Error Form result.
	 */
	public function get( \WP_REST_Request $request ) {
		return $this->response( $this->forms->get( (int) $request['id'] ) );
	}

	/**
	 * Create from native JSON; WordPress handles cookie nonces before permission.
	 *
	 * @param \WP_REST_Request $request Candidate JSON body.
	 *
	 * @return \WP_REST_Response|\WP_Error Saved record or failure.
	 */
	public function create( \WP_REST_Request $request ) {
		$body = $request->get_json_params();
		return is_array( $body ) ? $this->response( $this->forms->create( $body ), 201 ) : $this->bad_body();
	}

	/**
	 * Require a native positive held version alongside candidate changes.
	 *
	 * @param \WP_REST_Request $request Candidate JSON body.
	 *
	 * @return \WP_REST_Response|\WP_Error Saved record or failure.
	 */
	public function update( \WP_REST_Request $request ) {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) || ! isset( $body['version'] ) || ! is_int( $body['version'] ) || $body['version'] < 1 ) {
			return $this->bad_body();
		}

		$version = $body['version'];
		$options = array_intersect_key( $body, [ 'confirm_delete_fields' => true ] );
		unset( $body['version'], $body['confirm_delete_fields'] );
		return $this->response( $this->forms->update( (int) $request['id'], $body, $version, $options ) );
	}

	/**
	 * Prepare a new unsaved field through REST and reserve its numeric identity.
	 *
	 * @param \WP_REST_Request $request Native JSON command.
	 *
	 * @return \WP_REST_Response|\WP_Error Field result.
	 */
	public function new_field( \WP_REST_Request $request ) {
		return $this->field_command( $request, true );
	}

	/**
	 * Validate a formula and its references in the builder's unsaved draft.
	 *
	 * @param \WP_REST_Request $request Native JSON command.
	 *
	 * @return \WP_REST_Response|\WP_Error Validation result.
	 */
	public function validate_calculation( \WP_REST_Request $request ) {
		$body = $request->get_json_params();

		if (
			! is_array( $body )
			|| strlen( $request->get_body() ) > 1048576
			|| ! is_int( $body['version'] ?? null )
			|| $body['version'] < 1
			|| ! is_int( $body['field_id'] ?? null )
			|| $body['field_id'] < 1
			|| ! is_array( $body['definition'] ?? null )
		) {
			return $this->bad_body();
		}

		$result = $this->forms->validate_calculation( (int) $request['id'], $body['version'], $body['field_id'], $body['definition'] );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response( [ 'valid' => true ] );
	}

	/**
	 * Refresh markup using the current unsaved field settings.
	 *
	 * @param \WP_REST_Request $request Native JSON command.
	 *
	 * @return \WP_REST_Response|\WP_Error Field result.
	 */
	public function render_field( \WP_REST_Request $request ) {
		return $this->field_command( $request, false );
	}

	/**
	 * Keep request decoding and safe provider failure handling at the boundary.
	 *
	 * @param \WP_REST_Request $request Native JSON command.
	 * @param bool             $create Reserve a new ID.
	 *
	 * @return \WP_REST_Response|\WP_Error Result without saving the draft.
	 */
	private function field_command( \WP_REST_Request $request, bool $create ) {
		$body = $request->get_json_params();

		if ( ! is_array( $body ) || strlen( $request->get_body() ) > 1048576 ) {
			return $this->bad_body();
		}

		try {
			$result = $this->fields->request( (int) $request['id'], $body, $create );
		} catch ( \Throwable $failure ) {
			return new \WP_Error(
				'logical_forms_render_failed',
				__( 'The field renderer failed. Your draft was retained.', 'logical-forms' ),
				[
					'status' => 400,
				]
			);
		}

		return is_wp_error( $result ) ? $result : new \WP_REST_Response( $result, $create ? 201 : 200 );
	}

	/**
	 * Preserve JSON object semantics for empty field maps.
	 *
	 * @param array|\WP_Error $form   Native API result.
	 * @param int             $status Success status.
	 *
	 * @return \WP_REST_Response|\WP_Error Transport result.
	 */
	private function response( $form, int $status = 200 ) {
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$tokens = [];

		foreach ( array_keys( $form['definition']['fields'] ) as $id ) {
			$tokens[ $id ] = FieldIds::token( $form['id'], $id );
		}

		$form['field_tokens']                   = (object) $tokens;
		$form['definition']['fields']           = (object) $form['definition']['fields'];
		$form['definition']['layout']['groups'] = (object) $form['definition']['layout']['groups'];
		return new \WP_REST_Response( $form, $status );
	}

	/**
	 * Reject malformed JSON command shapes.
	 *
	 * @return \WP_Error Native transport error.
	 */
	private function bad_body(): \WP_Error {
		return new \WP_Error(
			'logical_forms_request',
			__( 'Send a JSON object with valid form data and a positive edit version when updating.', 'logical-forms' ),
			[
				'status' => 400,
			]
		);
	}
}
