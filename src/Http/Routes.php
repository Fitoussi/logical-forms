<?php
/**
 * Central WordPress REST bootstrap for feature-owned controllers.
 *
 * @package LogicalForms\Http
 */

namespace LogicalForms\Http;

use LogicalForms\Forms;
use LogicalForms\Fields\Registry;
use LogicalForms\Actions\BackgroundRequest;
use LogicalForms\Admin\Forms\Builder\Fields;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Submissions;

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
	 * Form operations.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Registered field types.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Existing worker dispatch service.
	 *
	 * @var BackgroundRequest
	 */
	private BackgroundRequest $background;

	/**
	 * Browser workflow.
	 *
	 * @var Submissions
	 */
	private Submissions $submissions;

	/**
	 * Shared safe error/confirmation presentation.
	 *
	 * @var Renderer
	 */
	private Renderer $renderer;

	/**
	 * Keep shared services ready without constructing REST-only adapters yet.
	 *
	 * @param Forms             $forms       Form operations.
	 * @param Registry          $fields      Registered field types.
	 * @param BackgroundRequest $background  Existing worker dispatch service.
	 * @param Submissions       $submissions Browser workflow.
	 * @param Renderer          $renderer    Shared safe error/confirmation presentation.
	 */
	public function __construct( Forms $forms, Registry $fields, BackgroundRequest $background, Submissions $submissions, Renderer $renderer ) {
		$this->forms       = $forms;
		$this->fields      = $fields;
		$this->background  = $background;
		$this->submissions = $submissions;
		$this->renderer    = $renderer;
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
		( new FormsController( $this->forms, new Fields( $this->forms, $this->fields ) ) )->register();
		( new ActionWorkerController( $this->background ) )->register();
		( new UploadsController() )->register();
		( new CaptchaController() )->register();
		( new SubmissionsController( $this->forms, $this->submissions, $this->renderer ) )->register();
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
