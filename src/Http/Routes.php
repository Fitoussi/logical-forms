<?php
/**
 * Central WordPress REST bootstrap for feature-owned controllers.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own the namespace and REST lifecycle without combining feature permissions.
 *
 * @internal
 */
final class Routes {

	/**
	 * Shared namespace for all current plugin endpoints.
	 *
	 * @var string
	 */
	public const API_NAMESPACE = 'logical-forms/v1';

	/**
	 * Prevent repeated registration on this composed bootstrap.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	/**
	 * Receive controllers backed by the plugin's shared services.
	 *
	 * @param FormsController        $forms Form and builder HTTP adapter.
	 * @param ActionWorkerController $worker Internal worker HTTP adapter.
	 */
	public function __construct( private FormsController $forms, private ActionWorkerController $worker ) {
	}

	/**
	 * Connect all owned routes to one WordPress REST lifecycle callback.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( $this->registered ) {
			return;
		}

		$this->registered = true;
		add_action(
			'rest_api_init',
			[
				$this,
				'register_routes',
			]
		);
	}

	/**
	 * Let each controller declare its own routes and permission callbacks.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$this->forms->register();
		$this->worker->register();
	}

	/**
	 * Resolve a namespaced URL through WordPress's current permalink routing.
	 *
	 * @param string $path Plugin-relative route path.
	 *
	 * @return string This site's REST URL.
	 */
	public static function url( string $path ): string {
		return rest_url( self::API_NAMESPACE . '/' . ltrim( $path, '/' ) );
	}
}
