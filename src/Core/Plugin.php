<?php
/**
 * Logical Forms runtime composition.
 *
 * @package LogicalForms
 * @since 0.1.0
 */

namespace LogicalForms\Core;

use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\FormActions;
use LogicalForms\Actions\Planner;
use LogicalForms\Actions\Registry as ActionRegistry;
use LogicalForms\Actions\Runner;
use LogicalForms\Actions\Runs;
use LogicalForms\AddOns\Installer as AddOnInstaller;
use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Entries\ActionRuns;
use LogicalForms\Admin\Entries\Display as EntryDisplay;
use LogicalForms\Admin\Entries\Screen as EntriesScreen;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Admin\Forms\Embed;
use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Settings\AvailabilitySettings;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Tools;
use LogicalForms\Database\Installer;
use LogicalForms\Retention\Runner as RetentionRunner;
use LogicalForms\Privacy\Settings as PrivacySettings;
use LogicalForms\Privacy\Requests as PrivacyRequests;
use LogicalForms\Entries;
use LogicalForms\Fields;
use LogicalForms\Forms;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Frontend\Controller as FrontendController;
use LogicalForms\Frontend\Downloads;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Http\Routes;
use LogicalForms\Licensing\LicenseManager;
use LogicalForms\MergeTags\Registry as MergeTagRegistry;
use LogicalForms\MergeTags\Resolver as MergeTagResolver;
use LogicalForms\Submissions;
use LogicalForms\Uploads;
use OddlyLogical\Licensing\Compatibility\WPGeo\LicenseManagerBase;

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
	 * @var Fields\Registry
	 */
	private Fields\Registry $fields;

	/**
	 * Shared picker and template tag definitions.
	 *
	 * @var MergeTagRegistry|null
	 */
	private ?MergeTagRegistry $merge_tags = null;

	/**
	 * Access registered merge tags.
	 *
	 * @return MergeTagRegistry|null Ready tag catalog.
	 */
	public function merge_tags(): ?MergeTagRegistry {
		return $this->merge_tags;
	}

	/**
	 * Access registered providers for shared value formatting after initialization.
	 *
	 * @return Fields\Registry|null Ready provider catalog.
	 */
	public function fields(): ?Fields\Registry {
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
	 * @var ActionRegistry
	 */
	private ActionRegistry $action_registry;

	/**
	 * Protected action-instance operations.
	 *
	 * @var FormActions|null
	 */
	private ?FormActions $actions = null;

	/**
	 * Shared worker catalog used by cron, immediate requests and synchronous email.
	 *
	 * @var Runner|null
	 */
	private ?Runner $runner = null;

	/**
	 * Access the composed worker after provider registration.
	 *
	 * @return Runner|null Ready worker.
	 */
	public function runner(): ?Runner {
		return $this->fields_registered ? $this->runner : null;
	}

	/**
	 * Protected task run commands.
	 *
	 * @var Runs|null
	 */
	private ?Runs $runs = null;

	/**
	 * Access run management after provider registration.
	 *
	 * @return Runs|null Ready service.
	 */
	public function runs(): ?Runs {
		return $this->fields_registered ? $this->runs : null;
	}


	/**
	 * Access the ready action configuration service.
	 *
	 * @return FormActions|null Shared service.
	 */
	public function actions(): ?FormActions {
		return $this->fields_registered ? $this->actions : null;
	}

	/**
	 * Access registered action types for configuration transfer validation.
	 *
	 * @return ActionRegistry|null Initialized providers.
	 */
	public function action_types(): ?ActionRegistry {
		return $this->fields_registered ? $this->action_registry : null;
	}


	/**
	 * Entry persistence shares the form service and field registry.
	 *
	 * @var Entries|null
	 */
	private ?Entries $entries = null;

	/**
	 * Expose entry operations after providers have registered.
	 *
	 * @return Entries|null Ready entry service.
	 */
	public function entries(): ?Entries {
		return $this->fields_registered ? $this->entries : null;
	}

	/**
	 * Browser-verified submission workflow.
	 *
	 * @var Submissions|null
	 */
	private ?Submissions $submissions = null;

	/**
	 * Expose the verified workflow after providers register.
	 *
	 * @return Submissions|null Ready submission service.
	 */
	public function submissions(): ?Submissions {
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

		$this->registered = true;
		add_action( 'rest_api_init', [ AddOnInstaller::class, 'register_receiver' ] );

		// Network update jobs can run without loading a subsite's paid add-ons.
		if ( is_multisite() && ( is_network_admin() || is_main_site() ) ) {
			self::schedule_addon_updaters();
		}

		$this->fields          = new Fields\Registry();
		$this->action_registry = new ActionRegistry();
		$this->forms           = new Forms( new Definition( $this->fields, $this->action_registry ), $this->fields, $this->action_registry );
		$this->actions         = new FormActions( $this->forms, $this->action_registry );
		$this->runs            = new Runs( $this->forms, $this->action_registry );
		$this->runner          = new Runner( $this->action_registry );
		$this->runner->register();
		Uploads::register();
		( new Downloads() )->register();
		$this->entries     = new Entries( $this->forms, $this->fields );
		$this->renderer    = new Renderer( $this->forms );
		$this->submissions = new Submissions( $this->forms, $this->fields, new Dispatcher( $this->action_registry ), new Planner( $this->action_registry ) );
		( new FrontendController( $this->renderer, $this->submissions ) )->register();
		( new Routes( $this->forms, $this->fields, $this->runner->background(), $this->submissions, $this->renderer ) )->register();

		add_action( 'admin_init', [ Installer::class, 'maybe_install' ] );

		if ( did_action( 'init' ) ) {
			$this->register_features();
		} else {
			add_action( 'init', [ $this, 'register_features' ], 10 );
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
	 * Schedule suite updater registration after product declarations and before features.
	 *
	 * WordPress keeps one copy of the same callback at the same priority.
	 *
	 * @return void
	 */
	public static function schedule_addon_updaters(): void {
		add_action( 'init', [ self::class, 'register_addon_updaters' ], 5 );
	}

	/**
	 * Register paid updates after the embedded SDK has elected its runtime.
	 *
	 * @return void
	 */
	public static function register_addon_updaters(): void {
		if ( ! wp_doing_cron() && ( ! defined( 'WP_CLI' ) || ! WP_CLI ) && ( ! is_admin() || ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'update_plugins' ) ) ) ) {
			return;
		}

		if ( class_exists( LicenseManagerBase::class ) ) {
			( new LicenseManager() )->register_addon_updaters();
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
		( new Tools() )->register();
		( new Embed( $this->forms ) )->register();
		$entries_screen = new EntriesScreen( new EntryDisplay( $this->fields ) );
		$entries_screen->register();
		$dashboard = new Dashboard( $forms_screen, new FormBuilder( $this->fields, $this->forms ), $entries_screen, new NewForm( $this->forms ) );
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
	 * Register core features and run the provider and settings extension hooks.
	 *
	 * @return void
	 */
	public function register_features(): void {
		if ( $this->fields_registered ) {
			return;
		}

		$this->fields_registered = true;
		Fields\Name::register_control();
		Fields\Address::register_control();
		Fields\FileUpload::register_control();
		PrivacySettings::register();
		Fields\TaxonomyChoices::register_controls();
		do_action( 'logical_forms_register_setting_controls' );

		/**
		 * Initialize registered add-ons before building provider schemas.
		 */
		do_action( 'logical_forms_initialize_addons' );
		$this->action_registry->register_core();
		$this->register_field_types();
		$this->merge_tags = new MergeTagRegistry();
		MergeTagResolver::register_core( $this->merge_tags );
		do_action( 'logical_forms_register_fields', $this->fields );
		do_action( 'logical_forms_register_merge_tags', $this->merge_tags );
		do_action( 'logical_forms_register_actions', $this->action_registry );
		do_action( 'logical_forms_register_notification_events' );

		/**
		 * Register settings that depend on initialized providers.
		 */
		do_action( 'logical_forms_register_addons' );
		do_action( 'logical_forms_register_form_settings' );
		AvailabilitySettings::register_placeholder();
		SettingsRegistry::register_contributions();
		PrivacyRequests::register();
		RetentionRunner::register();
		do_action( 'logical_forms_register_site_settings_tabs' );
	}

	/**
	 * Register built-in providers independently of their builder display priorities.
	 *
	 * @return void
	 */
	private function register_field_types(): void {
		$this->fields->register( new Fields\Text() );
		$this->fields->register( new Fields\Captcha() );
		$this->fields->register( new Fields\Content() );
		$this->fields->register( new Fields\Section() );
		$this->fields->register( new Fields\Hidden() );
		$this->fields->register( new Fields\Consent() );
		$this->fields->register( new Fields\Email() );
		$this->fields->register( new Fields\Password() );
		$this->fields->register( new Fields\Phone() );
		$this->fields->register( new Fields\Url() );
		$this->fields->register( new Fields\Number() );
		$this->fields->register( new Fields\Slider() );
		$this->fields->register( new Fields\Rating() );
		$this->fields->register( new Fields\Paragraph() );
		$this->fields->register( new Fields\FileUpload() );
		$this->fields->register( new Fields\Name() );
		$this->fields->register( new Fields\Address() );
		$this->fields->register( new Fields\Select() );
		$this->fields->register( new Fields\Radio() );
		$this->fields->register( new Fields\Checkboxes() );
		$this->fields->register( new Fields\ImageChoices() );
		$this->fields->register( new Fields\MultiSelect() );
	}
}
