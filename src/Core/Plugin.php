<?php
/**
 * Logical Forms runtime composition.
 *
 * @package LogicalForms
 * @since 0.1.0
 */

namespace LogicalForms\Core;

use LogicalForms\Fields\Registry;
use LogicalForms\Forms;
use LogicalForms\Forms\Definition;
use LogicalForms\Database\Installer;
use LogicalForms\Http\FormsController;
use LogicalForms\Http\ActionWorkerController;
use LogicalForms\Http\Routes;
use LogicalForms\Admin\FormsScreen;
use LogicalForms\Admin\Builder\FormBuilder;
use LogicalForms\Fields\Processor;
use LogicalForms\Fields\TextField;
use LogicalForms\Fields\EmailField;
use LogicalForms\Fields\ParagraphField;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Frontend\Controller as FrontendController;
use LogicalForms\Admin\Builder\FieldDemo;
use LogicalForms\Admin\Builder\DragPrototype;
use LogicalForms\Admin\Builder\FieldDemoStore;
use LogicalForms\Admin\Builder\FieldOptionsRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register approved product services as development progresses.
 *
 * @since 0.1.0
 */
final class Plugin {

	/**
	 * Keep explicit registration idempotent as well as Loader composition.
	 *
	 * @var bool
	 */
	private bool $registered = false;

	/**
	 * Keep the registration failure available until WordPress renders notices.
	 *
	 * @var \WP_Error|null
	 */
	private ?\WP_Error $settings_error = null;

	/**
	 * Field registration happens once per composed runtime.
	 *
	 * @var bool
	 */
	private bool $fields_registered = false;

	/**
	 * Explicit provider registry.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Shared form operations used by PHP, REST and administration.
	 *
	 * @var Forms|null
	 */
	private ?Forms $forms = null;

	/**
	 * Shared configurable action providers.
	 *
	 * @var \LogicalForms\Actions\Registry
	 */
	private \LogicalForms\Actions\Registry $action_registry;

	/**
	 * Protected action-instance operations.
	 *
	 * @var \LogicalForms\Actions\FormActions|null
	 */
	private ?\LogicalForms\Actions\FormActions $actions = null;

	/**
	 * Shared worker catalog used by cron, immediate requests and synchronous email.
	 *
	 * @var \LogicalForms\Actions\Runner|null
	 */
	private ?\LogicalForms\Actions\Runner $runner = null;

	/**
	 * Access the composed worker after provider registration.
	 *
	 * @return \LogicalForms\Actions\Runner|null Ready worker.
	 */
	public function runner(): ?\LogicalForms\Actions\Runner {
		return $this->fields_registered ? $this->runner : null;
	}

	/**
	 * Protected task run commands.
	 *
	 * @var \LogicalForms\Actions\Runs|null
	 */
	private ?\LogicalForms\Actions\Runs $runs = null;

	/**
	 * Access run management after provider registration.
	 *
	 * @return \LogicalForms\Actions\Runs|null Ready service.
	 */
	public function runs(): ?\LogicalForms\Actions\Runs {
		return $this->fields_registered ? $this->runs : null;
	}


	/**
	 * Access the ready action configuration service.
	 *
	 * @return \LogicalForms\Actions\FormActions|null Shared service.
	 */
	public function actions(): ?\LogicalForms\Actions\FormActions {
		return $this->fields_registered ? $this->actions : null;
	}


	/**
	 * Entry persistence shares the form service and field processor.
	 *
	 * @var \LogicalForms\Entries|null
	 */
	private ?\LogicalForms\Entries $entries = null;

	/**
	 * Expose entry operations after providers have registered.
	 *
	 * @return \LogicalForms\Entries|null Ready entry service.
	 */
	public function entries(): ?\LogicalForms\Entries {
		return $this->fields_registered ? $this->entries : null;
	}

	/**
	 * Browser-verified submission workflow.
	 *
	 * @var \LogicalForms\Submissions|null
	 */
	private ?\LogicalForms\Submissions $submissions = null;

	/**
	 * Expose the verified workflow after providers register.
	 *
	 * @return \LogicalForms\Submissions|null Ready submission service.
	 */
	public function submissions(): ?\LogicalForms\Submissions {
		return $this->fields_registered ? $this->submissions : null;
	}

	/**
	 * Shared frontend rendering service.
	 *
	 * @var Renderer|null
	 */
	private ?Renderer $renderer = null;

	/**
	 * Expose rendering only after provider registration.
	 *
	 * @return Renderer|null Ready renderer.
	 */
	public function renderer(): ?Renderer {
		return $this->fields_registered ? $this->renderer : null;
	}

	/**
	 * Return the same initialized service for public API callers.
	 *
	 * @return Forms|null Ready service or unavailable lifecycle state.
	 */
	public function forms(): ?Forms {
		return $this->fields_registered ? $this->forms : null;
	}

	/**
	 * Register runtime components.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( $this->registered ) {
			return;
		}

		$this->registered      = true;
		$this->fields          = new Registry();
		$processor             = new Processor( $this->fields );
		$this->action_registry = \LogicalForms\Actions\Registry::core();
		$this->forms           = new Forms( new Definition( $processor, $this->action_registry ) );
		$this->actions         = new \LogicalForms\Actions\FormActions( $this->forms, $this->action_registry );
		$this->runs            = new \LogicalForms\Actions\Runs( $this->forms, $this->action_registry );
		$this->runner          = new \LogicalForms\Actions\Runner( $this->action_registry );
		$this->runner->register();
		$this->entries     = new \LogicalForms\Entries( $this->forms, $processor );
		$this->renderer    = new Renderer( $this->forms, $processor );
		$this->submissions = new \LogicalForms\Submissions( $this->forms, $processor, new \LogicalForms\Actions\Dispatcher( $this->action_registry ), new \LogicalForms\Actions\Planner( $this->action_registry ) );
		( new FrontendController( $this->renderer, $this->submissions ) )->register();
		$controller = new FormsController( $this->forms, new \LogicalForms\Admin\Builder\Fields( $this->forms, $processor, $this->fields ) );
		( new Routes( $controller, new ActionWorkerController( $this->runner->background() ) ) )->register();
		add_action(
			'admin_init',
			[
				Installer::class,
				'maybe_install',
			]
		);
		$example = LFORMS_PATH . 'examples/reference-field/bootstrap.php';

		if ( is_readable( $example ) ) {
			require_once $example;
		}

		if ( did_action( 'init' ) ) {
			$this->register_fields();
		} else {
			add_action(
				'init',
				[
					$this,
					'register_fields',
				],
				10
			);
		}

		if ( is_admin() ) {
			$processor    = new Processor( $this->fields );
			$demo         = new FieldDemo( $this->fields, $processor, new FieldDemoStore( $processor ), new FieldOptionsRenderer() );
			$forms_screen = new FormsScreen( $this->forms );
			$forms_screen->register();
			( new \LogicalForms\Admin\ActionRuns() )->register();
			$entries_screen = new \LogicalForms\Admin\Entries\Screen( new \LogicalForms\Admin\Entries\Display( $this->fields ) );
			$entries_screen->register();
			$settings = new \LogicalForms\Admin\PluginSettings( new \LogicalForms\Admin\DemoStore(), $demo, new DragPrototype( $this->fields ), $forms_screen, new FormBuilder( $this->fields, $this->forms ), $entries_screen );
			$result   = $settings->register();

			if ( is_wp_error( $result ) ) {
				$this->settings_error = $result;
				add_action( 'admin_notices', [ $this, 'settings_notice' ] );
			}
		}
	}

	/**
	 * Render the captured Settings registration failure through a named callback.
	 *
	 * @return void
	 */
	public function settings_notice(): void {
		if ( null === $this->settings_error ) {
			return;
		}

		echo '<div class="notice notice-error"><p>' . esc_html( $this->settings_error->get_error_message() ) . '</p></div>';
	}

	/**
	 * Register core types and then let external extensions contribute providers.
	 *
	 * @return void
	 */
	public function register_fields(): void {
		if ( $this->fields_registered ) {
			return;
		}

		$this->fields_registered = true;
		$this->fields->register( new TextField() );
		$this->fields->register( new EmailField() );
		$this->fields->register( new ParagraphField() );
		do_action( 'logical_forms_register_fields', $this->fields );
		do_action( 'logical_forms_register_actions', $this->action_registry );
	}
}
