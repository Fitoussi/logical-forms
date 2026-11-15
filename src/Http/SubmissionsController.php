<?php
/**
 * Browser-bound REST transport for navigation and final submission.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

use LogicalForms\Forms;
use LogicalForms\Submissions;
use LogicalForms\Submissions\Browser;
use LogicalForms\Submissions\Navigation;
use LogicalForms\Frontend\Renderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt one verified body to the same workflow used by native POST.
 */
final class SubmissionsController {

	/**
	 * Public form reads.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Browser workflow.
	 *
	 * @var Submissions
	 */
	private Submissions $submissions;

	/**
	 * Shared summary and confirmation HTML.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Receive shared services without duplicating validation or persistence.
	 *
	 * @param Forms       $forms Public form reads.
	 * @param Submissions $submissions Browser workflow.
	 * @param Renderer    $renderer Shared summary and confirmation HTML.
	 */
	public function __construct( Forms $forms, Submissions $submissions, Renderer $renderer ) {
		$this->forms       = $forms;
		$this->submissions = $submissions;
		$this->renderer    = $renderer;
	}

	/**
	 * Register the public endpoint with browser-bound permission checks.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			Routes::API_NAMESPACE,
			'/forms/(?P<form_id>[1-9][0-9]*)/submissions',
			[
				'methods'             => 'POST',
				'permission_callback' => [ $this, 'permission' ],
				'callback'            => [ $this, 'process' ],
			]
		);
	}

	/**
	 * Read the body only; query/route parameters cannot replace signed metadata.
	 *
	 * @param \WP_REST_Request $request Current request.
	 *
	 * @return array Native form envelope.
	 */
	private function input( \WP_REST_Request $request ): array {
		$body = $request->is_json_content_type() ? $request->get_json_params() : $request->get_body_params();
		return is_array( $body['logical_forms'] ?? null ) ? $body['logical_forms'] : [];
	}

	/**
	 * Require the same signed session and route identity as native submission.
	 *
	 * @param \WP_REST_Request $request Current request.
	 *
	 * @return true|\WP_Error Permission result.
	 */
	public function permission( \WP_REST_Request $request ) {
		$context = Browser::verify( Browser::controls( $this->input( $request ) ) );

		if ( is_wp_error( $context ) ) {
			return $context;
		}

		$route   = $request->get_url_params();
		$form_id = (int) ( $route['form_id'] ?? 0 );
		return $context['form_id'] === $form_id ? true : new \WP_Error( 'logical_forms_submission_target', __( 'Invalid submission target.', 'logical-forms' ), [ 'status' => 403 ] );
	}

	/**
	 * Return safe feedback and public review markup for the verified attempt.
	 *
	 * @param \WP_REST_Request $request Browser navigation/submission.
	 *
	 * @return \WP_REST_Response|\WP_Error Feedback for the actual form instance.
	 */
	public function process( \WP_REST_Request $request ) {
		$permission = $this->permission( $request );

		if ( is_wp_error( $permission ) ) {
			return $permission;
		}

		$route  = $request->get_url_params();
		$id     = (int) $route['form_id'];
		$input  = $this->input( $request );
		$result = $this->submissions->request( $input, $request->get_file_params()['logical_forms'] ?? [] );
		$error  = $result['error'] ?? null;
		$status = $result['status'] ?? ( is_wp_error( $error ) ? ( $error->get_error_data()['status'] ?? 422 ) : 200 );
		$body   = [
			'accepted'       => ! empty( $result['accepted'] ),
			'navigated'      => ! empty( $result['navigated'] ),
			'page'           => $result['page'] ?? 1,
			'eligible_pages' => $result['eligible_pages'] ?? [],
			'errors'         => [],
			'error_html'     => '',
			'message'        => is_wp_error( $error ) ? $error->get_error_message() : '',
		];

		if ( isset( $input['review_return'], $body['eligible_pages'][0] ) ) {
			$body['review_return'] = $result['review_return'] ?? 0;
		}

		$model = $this->forms->get_public_object( $id );

		if ( $body['eligible_pages'] && ! is_wp_error( $model ) ) {
			$pages = $model->get_pages();
			$page  = ! is_wp_error( $pages ) ? ( array_values( $pages )[ $body['page'] - 1 ] ?? [] ) : [];

			if ( isset( $page['review_id'] ) ) {
				$state = Navigation::state( $model, $result['values'] );

				if ( ! is_wp_error( $state ) ) {
					$body['review_html'] = $this->renderer->review_html( $model, $page, $state['resolved'], Browser::key( $result['request']['attempt'] ) );
				}
			}
		}

		if ( is_wp_error( $error ) && ! is_wp_error( $model ) ) {
			$body['error_html'] = $this->renderer->error_summary( $model, $error );

			foreach ( $error->get_error_data()['fields'] ?? [] as $id => $details ) {
				$field = $model->get_field( $id );

				if ( ! is_wp_error( $field ) && 'visible' === $field->get_visibility() && 'hidden' !== $field->get_type() ) {
					$body['errors'][ $id ] = $details;
				}
			}
		}

		if ( ! empty( $result['accepted'] ) ) {
			$body['confirmation'] = $result['confirmation'];
			$this->renderer->response( $id, $result );
			$body['confirmation_html'] = $this->renderer->render( $id );
		}

		return new \WP_REST_Response( $body, (int) $status, [ 'Cache-Control' => 'no-store' ] );
	}
}
