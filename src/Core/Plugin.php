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
use LogicalForms\Http\Routes;
use LogicalForms\Admin\Entries\ActionRuns;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Fields\Text;
use LogicalForms\Fields\Email;
use LogicalForms\Fields\Paragraph;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Frontend\Controller as FrontendController;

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
	 * Shared picker and template tag definitions.
	 *
	 * @var \LogicalForms\MergeTags\Registry|null
	 */
	private ?\LogicalForms\MergeTags\Registry $merge_tags = null;

	/**
	 * Access registered merge tags.
	 *
	 * @return \LogicalForms\MergeTags\Registry|null Ready tag catalog.
	 */
	public function merge_tags(): ?\LogicalForms\MergeTags\Registry {
		return $this->merge_tags;
	}

	/**
	 * Access registered providers for shared value formatting after initialization.
	 *
	 * @return Registry|null Ready provider catalog.
	 */
	public function fields(): ?Registry {
		return $this->fields_registered ? $this->fields : null;
	}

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
	 * Access registered action types for configuration transfer validation.
	 *
	 * @return \LogicalForms\Actions\Registry|null Initialized providers.
	 */
	public function action_types(): ?\LogicalForms\Actions\Registry {
		return $this->fields_registered ? $this->action_registry : null;
	}


	/**
	 * Entry persistence shares the form service and field registry.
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
		$this->action_registry = new \LogicalForms\Actions\Registry();
		$this->forms           = new Forms( new Definition( $this->fields, $this->action_registry ), $this->fields, $this->action_registry );
		$this->actions         = new \LogicalForms\Actions\FormActions( $this->forms, $this->action_registry );
		$this->runs            = new \LogicalForms\Actions\Runs( $this->forms, $this->action_registry );
		$this->runner          = new \LogicalForms\Actions\Runner( $this->action_registry );
		$this->runner->register();
		\LogicalForms\Uploads::register();
		( new \LogicalForms\Frontend\Downloads() )->register();
		$this->entries     = new \LogicalForms\Entries( $this->forms, $this->fields );
		$this->renderer    = new Renderer( $this->forms );
		$this->submissions = new \LogicalForms\Submissions( $this->forms, $this->fields, new \LogicalForms\Actions\Dispatcher( $this->action_registry ), new \LogicalForms\Actions\Planner( $this->action_registry ) );
		( new FrontendController( $this->renderer, $this->submissions ) )->register();
		( new Routes( $this->forms, $this->fields, $this->runner->background(), $this->submissions, $this->renderer ) )->register();
		add_action(
			'admin_init',
			[
				Installer::class,
				'maybe_install',
			]
		);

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
			if ( did_action( 'init' ) ) {
				$this->register_admin();
			} else {
				add_action( 'init', [ $this, 'register_admin' ], 20 );
			}
		}
	}

	/**
	 * Register the admin dashboard after types register and before admin_init.
	 *
	 * @return void
	 */
	public function register_admin(): void {
		$forms_screen = new FormsScreen( $this->forms );
		$forms_screen->register();
		( new ActionRuns() )->register();
		( new \LogicalForms\Admin\Tools() )->register();
		( new \LogicalForms\Admin\Forms\Embed( $this->forms ) )->register();
		$entries_screen = new \LogicalForms\Admin\Entries\Screen( new \LogicalForms\Admin\Entries\Display( $this->fields ) );
		$entries_screen->register();
		$dashboard = new \LogicalForms\Admin\Dashboard( $forms_screen, new FormBuilder( $this->fields, $this->forms ), $entries_screen, new \LogicalForms\Admin\Forms\NewForm( $this->forms ) );
		$result    = $dashboard->register();

		if ( is_wp_error( $result ) ) {
			$this->settings_error = $result;
			add_action( 'admin_notices', [ $this, 'settings_notice' ] );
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
		\LogicalForms\Fields\Name::register_control();
		\LogicalForms\Fields\Address::register_control();
		\LogicalForms\Fields\FileUpload::register_control();
		\LogicalForms\Admin\SettingControls::register( 'next_button_logic', [ \LogicalForms\Admin\ConditionsEditor::class, 'render_next_setting' ], [ \LogicalForms\Admin\ConditionsEditor::class, 'submitted_next' ] );
		do_action( 'logical_forms_register_setting_controls' );
		$this->action_registry->register_core();

		$this->fields->register( new Text() );
		$this->fields->register( new \LogicalForms\Fields\Captcha() );
		$this->fields->register( new \LogicalForms\Fields\Content() );
		$this->fields->register( new \LogicalForms\Fields\Section() );
		$this->fields->register( new \LogicalForms\Fields\Repeater() );
		$this->fields->register( new \LogicalForms\Fields\PageBreak() );
		$this->fields->register( new \LogicalForms\Fields\Hidden() );
		$this->fields->register( new \LogicalForms\Fields\Consent() );
		$this->fields->register( new Email() );
		$this->fields->register( new \LogicalForms\Fields\Phone() );
		$this->fields->register( new \LogicalForms\Fields\Url() );
		$this->fields->register( new \LogicalForms\Fields\Number() );
		$this->fields->register( new \LogicalForms\Fields\Slider() );
		$this->fields->register( new \LogicalForms\Fields\Rating() );
		$this->fields->register( new \LogicalForms\Fields\Date() );
		$this->fields->register( new \LogicalForms\Fields\Time() );
		$this->fields->register( new Paragraph() );
		$this->fields->register( new \LogicalForms\Fields\RichText() );
		$this->fields->register( new \LogicalForms\Fields\FileUpload() );
		$this->fields->register( new \LogicalForms\Fields\Name() );
		$this->fields->register( new \LogicalForms\Fields\Address() );
		$this->fields->register( new \LogicalForms\Fields\Select() );
		$this->fields->register( new \LogicalForms\Fields\Radio() );
		$this->fields->register( new \LogicalForms\Fields\Checkboxes() );
		$this->fields->register( new \LogicalForms\Fields\ImageChoices() );
		$this->fields->register( new \LogicalForms\Fields\MultiSelect() );
		$this->merge_tags = new \LogicalForms\MergeTags\Registry();
		\LogicalForms\MergeTags\Resolver::register_core( $this->merge_tags );
		do_action( 'logical_forms_register_fields', $this->fields );
		do_action( 'logical_forms_register_merge_tags', $this->merge_tags );
		do_action( 'logical_forms_register_actions', $this->action_registry );

		/**
		 * Register add-on settings after field providers and settings controls are available.
		 */
		do_action( 'logical_forms_register_addons' );
		do_action( 'logical_forms_register_form_settings' );
		\LogicalForms\Forms\SettingsRegistry::register_contributions();
		do_action( 'logical_forms_register_site_settings_tabs' );
	}
}
