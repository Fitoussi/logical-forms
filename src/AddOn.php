<?php
/**
 * Register an add-on's settings and assets.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Admin\SettingControls;
use LogicalForms\AddOns\Registry as AddOnRegistry;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Use the existing settings registries and asset hooks from one add-on.
 */
abstract class AddOn {

	/**
	 * Class registration API supported by the standalone bootstrap.
	 *
	 * @var int
	 */
	public const API_VERSION = 4;

	/**
	 * Results of class-based registration, keyed by add-on class.
	 *
	 * @var array
	 */
	private static array $registered = [];

	/**
	 * Failure to show to a plugin administrator.
	 *
	 * @var \WP_Error|null
	 */
	private ?\WP_Error $registration_error = null;

	/**
	 * Custom settings controls registered by this instance in the current request.
	 *
	 * @var string[]
	 */
	private array $registered_controls = [];

	/**
	 * Product identity awaiting its translated display name during init.
	 *
	 * @var array
	 */
	private array $licensing_product = [];

	/**
	 * Identify this add-on in the settings registries.
	 *
	 * @return string Stable, prefixed settings slug.
	 */
	abstract protected function slug(): string;

	/**
	 * Display name used in add-on notices.
	 *
	 * @return string Add-on name.
	 */
	protected function title(): string {
		return $this->slug();
	}

	/**
	 * Declare this extension's update identity without credentials or side effects.
	 *
	 * @return array Product parameters, or empty for an unlicensed extension.
	 */
	protected function licensing(): array {
		return [];
	}

	/**
	 * Minimum supported version of Logical Forms, if the add-on declares one.
	 *
	 * @return string Version or an empty string.
	 */
	protected function minimum_core_version(): string {
		return '';
	}

	/**
	 * Declare core classes required by this add-on's providers.
	 *
	 * @return string[] Required class names.
	 */
	protected function required_core_classes(): array {
		return [];
	}

	/**
	 * Declare interfaces implemented by the add-on's providers.
	 *
	 * @return string[] Required interface names.
	 */
	protected function required_core_interfaces(): array {
		return [];
	}

	/**
	 * Declare core APIs that the add-on needs to start.
	 *
	 * @return array Core class and public method pairs (static or instance).
	 */
	protected function required_core_methods(): array {
		return [];
	}

	/**
	 * Declare custom settings controls keyed by their registered type.
	 *
	 * @return array Control declarations with a render or describe callback and a submitted callback.
	 */
	protected function setting_controls(): array {
		return [];
	}

	/**
	 * Start features during init after the add-on's settings register.
	 *
	 * @return void
	 */
	protected function register_hooks(): void {}

	/**
	 * Declare the site settings tab.
	 *
	 * @return array Site tab declaration or an empty array.
	 */
	protected function site_settings(): array {
		return [];
	}

	/**
	 * Declare settings for individual forms.
	 *
	 * @return array Form settings declarations keyed by tab slug.
	 */
	protected function form_settings(): array {
		return [];
	}

	/**
	 * Validate the add-on's complete native form settings.
	 *
	 * @param array $values Form settings after schema validation.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate_form_settings( array $values ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Optional add-on override.
		return true;
	}

	/**
	 * Declare scripts keyed by WordPress asset handle.
	 *
	 * @return array Script declarations with an enqueue callback for each handle.
	 */
	protected function scripts(): array {
		return [];
	}

	/**
	 * Declare styles keyed by WordPress asset handle.
	 *
	 * @return array Style declarations with an enqueue callback for each handle.
	 */
	protected function styles(): array {
		return [];
	}

	/**
	 * Register an add-on class before init or register an existing instance's declarations.
	 *
	 * @param class-string<AddOn>|AddOn $addon Add-on class or existing instance.
	 *
	 * @return true|\WP_Error Startup or declaration registration result.
	 */
	final public static function register( $addon ) {
		if ( is_string( $addon ) && is_subclass_of( $addon, self::class ) ) {
			return self::register_class( $addon );
		}

		if ( $addon instanceof self ) {
			return $addon->register_declarations();
		}

		return new \WP_Error( 'logical_forms_invalid_addon', __( 'Register a valid Logical Forms add-on class or instance.', 'logical-forms' ) );
	}

	/**
	 * Create one add-on and schedule its declarations.
	 *
	 * @param string $addon_class Add-on class.
	 *
	 * @return true|\WP_Error Registration result.
	 */
	private static function register_class( string $addon_class ) {
		if ( isset( self::$registered[ $addon_class ] ) ) {
			return self::$registered[ $addon_class ];
		}

		if ( did_action( 'init' ) ) {
			return new \WP_Error( 'logical_forms_addon_late', __( 'Register Logical Forms add-on classes before init.', 'logical-forms' ) );
		}

		$addon     = new $addon_class();
		$licensing = $addon->licensing();

		if ( $licensing ) {
			$result = AddOnRegistry::register( $licensing );

			if ( is_wp_error( $result ) ) {
				do_action( 'logical_forms_addon_licensing_error', $result, $addon_class );
			} elseif ( ! array_key_exists( 'name', $licensing ) ) {
				$addon->licensing_product = $licensing;
				add_action( 'init', [ $addon, 'register_licensing_name' ], 0 );
			}
		}

		$result = $addon->check_requirements();

		if ( is_wp_error( $result ) ) {
			self::$registered[ $addon_class ] = $addon->report_registration_error( $result );
			return $result;
		}

		self::$registered[ $addon_class ] = true;
		add_action( 'logical_forms_register_setting_controls', [ $addon, 'register_setting_controls' ] );
		add_action( 'logical_forms_initialize_addons', [ $addon, 'initialize' ] );
		return true;
	}

	/**
	 * Resolve the display name after WordPress can select the current locale.
	 *
	 * Keep identity registration before init and reuse its original declaration.
	 * Updater composition runs later at priority 5; features initialize at 10.
	 *
	 * @return void
	 */
	final public function register_licensing_name(): void {
		$product         = $this->licensing_product;
		$product['name'] = $this->title();
		$result          = AddOnRegistry::register( $product );

		if ( is_wp_error( $result ) ) {
			do_action( 'logical_forms_addon_licensing_error', $result, static::class );
		}
	}

	/**
	 * Check the declared host requirements without registering hooks or writing storage.
	 *
	 * @return true|\WP_Error Whether the host provides this add-on's runtime.
	 */
	final public function check_requirements() {
		$minimum = $this->minimum_core_version();

		if ( '' !== $minimum && ( ! defined( 'LFORMS_VERSION' ) || version_compare( LFORMS_VERSION, $minimum, '<' ) ) ) {
			/* translators: 1: Add-on name. 2: Minimum supported version. */
			$message = sprintf( __( '%1$s requires Logical Forms %2$s or later.', 'logical-forms' ), $this->title(), $minimum );
			return new \WP_Error( 'logical_forms_addon_version', $message );
		}

		if ( ! $this->has_required_core_apis() ) {
			/* translators: %s: Add-on name. */
			$message = sprintf( __( '%s requires an active, compatible version of Logical Forms.', 'logical-forms' ), $this->title() );
			return new \WP_Error( 'logical_forms_addon_requirements', $message );
		}

		return true;
	}

	/**
	 * Check dependencies before any declarations or feature hooks run.
	 *
	 * @return bool Whether the required core APIs are available.
	 */
	private function has_required_core_apis(): bool {
		foreach ( $this->required_core_classes() as $class ) {
			if ( ! class_exists( $class ) ) {
				return false;
			}
		}

		foreach ( $this->required_core_interfaces() as $interface ) {
			if ( ! interface_exists( $interface ) ) {
				return false;
			}
		}

		foreach ( $this->required_core_methods() as $requirement ) {
			if ( ! is_array( $requirement ) ) {
				return false;
			}

			$class  = $requirement[0] ?? null;
			$method = $requirement[1] ?? null;

			if ( ! is_string( $class ) || ! is_string( $method ) || ! method_exists( $class, $method ) ) {
				return false;
			}

			$reflection = new \ReflectionMethod( $class, $method );

			if ( ! $reflection->isPublic() ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Register custom controls before add-ons declare settings.
	 *
	 * @return void
	 */
	final public function register_setting_controls(): void {
		foreach ( $this->setting_controls() as $type => $control ) {
			if ( isset( $control['describe'] ) ) {
				$result = SettingControls::register_group( $type, $control['describe'], $control['submitted'] );
			} else {
				$result = SettingControls::register( $type, $control['render'], $control['submitted'] );
			}

			if ( is_wp_error( $result ) ) {
				$this->fail_initialization( $result );
				return;
			}

			$this->registered_controls[] = $type;
		}
	}

	/**
	 * Apply the add-on declarations before allowing its feature hooks to run.
	 *
	 * @return void
	 */
	final public function initialize(): void {
		if ( $this->registration_error ) {
			return;
		}

		$result = $this->register_declarations();

		if ( is_wp_error( $result ) ) {
			$this->fail_initialization( $result );
			return;
		}

		$this->register_hooks();
	}

	/**
	 * Withdraw this add-on's custom controls and retain its registration error.
	 *
	 * @param \WP_Error $error Registration error.
	 *
	 * @return void
	 */
	private function fail_initialization( \WP_Error $error ): void {
		foreach ( $this->registered_controls as $type ) {
			SettingControls::unregister( $type );
		}

		self::$registered[ static::class ] = $this->report_registration_error( $error );
	}

	/**
	 * Report a startup or declaration failure in the WordPress admin.
	 *
	 * @param \WP_Error $error Registration error.
	 *
	 * @return \WP_Error The same registration error.
	 */
	private function report_registration_error( \WP_Error $error ): \WP_Error {
		$this->registration_error = $error;
		add_action( 'admin_notices', [ $this, 'registration_notice' ] );
		return $error;
	}

	/**
	 * Show the registration failure to plugin administrators.
	 *
	 * @return void
	 */
	final public function registration_notice(): void {
		if ( $this->registration_error && current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $this->registration_error->get_error_message() ) . '</p></div>';
		}
	}

	/**
	 * Register settings and asset declarations for this instance.
	 *
	 * @return true|\WP_Error Registration result.
	 */
	private function register_declarations() {
		$slug          = $this->slug();
		$site_settings = $this->site_settings();
		$form_settings = $this->form_settings();
		$site          = $site_settings ? SiteTabs::register( $slug, $site_settings ) : true;

		if ( is_wp_error( $site ) ) {
			return $site;
		}

		$form = $form_settings ? SettingsRegistry::register( $slug, $form_settings, 'manage_options', [ $this, 'validate_form_settings' ] ) : true;

		if ( is_wp_error( $form ) ) {
			if ( $site_settings ) {
				SiteTabs::unregister( $slug );
			}

			return $form;
		}

		add_action( 'logical_forms_enqueue_form_assets', [ $this, 'enqueue_form_assets' ], 10, 2 );
		add_action( 'logical_forms_admin_enqueue_assets', [ $this, 'enqueue_admin_assets' ] );

		return true;
	}

	/**
	 * Enqueue assets for a rendered public form or saved Preview.
	 *
	 * @param array $form Public form configuration.
	 * @param array $context Rendering surface and saved-preview flag.
	 *
	 * @return void
	 */
	final public function enqueue_form_assets( array $form, array $context ): void {
		$context['form']    = $form;
		$context['form_id'] = $form['id'];
		$this->enqueue_assets( $context );
	}

	/**
	 * Enqueue assets for the resolved Logical Forms admin screen.
	 *
	 * @param array $context Admin screen context.
	 *
	 * @return void
	 */
	final public function enqueue_admin_assets( array $context ): void {
		$context['surface'] = 'admin';
		$this->enqueue_assets( $context );
	}

	/**
	 * Queue matching declarations using WordPress handles and dependencies.
	 *
	 * @param array $context Form or admin screen context.
	 *
	 * @return void
	 */
	private function enqueue_assets( array $context ): void {
		foreach ( $this->scripts() as $handle => $script ) {
			if ( is_callable( $script['enqueue'] ?? null ) && $script['enqueue']( $context ) ) {
				wp_enqueue_script( $handle, $script['src'], $script['deps'] ?? [], $script['version'] ?? false, $script['in_footer'] ?? true );
			}
		}

		foreach ( $this->styles() as $handle => $style ) {
			if ( is_callable( $style['enqueue'] ?? null ) && $style['enqueue']( $context ) ) {
				wp_enqueue_style( $handle, $style['src'], $style['deps'] ?? [], $style['version'] ?? false, $style['media'] ?? 'all' );
			}
		}
	}
}
