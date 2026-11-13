<?php
/**
 * WordPress REST transport for protected internal action work.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

use LogicalForms\Actions\BackgroundRequest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decode worker requests while the action service owns credential consumption.
 *
 * @internal
 */
final class ActionWorkerController {

	/**
	 * One route path shared by registration and internal dispatch.
	 *
	 * @var string
	 */
	public const PATH = '/actions/worker';

	/**
	 * Shared ticket and dispatch service.
	 *
	 * @var BackgroundRequest
	 */
	private BackgroundRequest $background;

	/**
	 * Receive the same coordinator used by the composed runner's dispatches.
	 *
	 * @param BackgroundRequest $background Shared ticket and dispatch service.
	 */
	public function __construct( BackgroundRequest $background ) {
		$this->background = $background;
	}

	/**
	 * Declare only ticket-authorized POST execution, independent of user sessions.
	 *
	 * @return void
	 */
	public function register(): void {
		register_rest_route(
			Routes::API_NAMESPACE,
			self::PATH,
			[
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => [
					$this,
					'permission',
				],
				'callback'            => [
					$this,
					'handle',
				],
			]
		);
	}

	/**
	 * Authorize repeatable REST permission checks without consuming credentials.
	 *
	 * @param \WP_REST_Request $request Current JSON request.
	 *
	 * @return bool|\WP_Error Whether the ticket currently authorizes work.
	 */
	public function permission( \WP_REST_Request $request ) {
		return $this->background->verify( self::input( $request ) );
	}

	/**
	 * Execute only after service-level revalidation and atomic ticket consumption.
	 *
	 * @param \WP_REST_Request $request Current JSON request.
	 *
	 * @return \WP_REST_Response|\WP_Error Safe processed count or authorization error.
	 */
	public function handle( \WP_REST_Request $request ) {
		$result = $this->background->process( self::input( $request ) );
		return is_wp_error( $result ) ? $result : new \WP_REST_Response(
			$result,
			200,
			[
				'Cache-Control' => 'no-store',
			]
		);
	}

	/**
	 * Accept only JSON bodies; invalid transport shapes become missing credentials.
	 *
	 * @param \WP_REST_Request $request Current worker request.
	 *
	 * @return array Body values, or an empty array rejected by ticket verification.
	 */
	private static function input( \WP_REST_Request $request ): array {
		$input = $request->is_json_content_type() ? $request->get_json_params() : null;
		$query = $request->get_query_params();
		unset( $query['rest_route'] );
		return is_array( $input ) && ! $query ? $input : [];
	}
}
