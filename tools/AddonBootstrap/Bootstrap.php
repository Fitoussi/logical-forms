<?php
/**
 * Shared bootstrap source for Logical Forms add-ons.
 *
 * @package LogicalForms
 */

namespace LogicalForms\AddOnBootstrap;

use LogicalForms\AddOn;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Load an add-on's runtime and register its hooks once per request.
 */
final class Bootstrap {

	/**
	 * Loaded bootstraps or failed Composer loads keyed by the main plugin file.
	 *
	 * @var array<string, self|false>
	 */
	private static array $loaded = [];

	/**
	 * Main plugin file used to read its name for dependency notices.
	 *
	 * @var string
	 */
	private string $file;

	/**
	 * Add-on class to register after Logical Forms loads.
	 *
	 * @var string
	 */
	private string $addon_class;

	/**
	 * Minimum Add-On API version required by this add-on.
	 *
	 * @var int
	 */
	private int $minimum_api_version;

	/**
	 * Store the class name without loading the add-on's feature classes.
	 *
	 * @param string $file Main plugin file.
	 * @param string $addon_class Add-on class.
	 * @param int    $minimum_api_version Required Add-On API version.
	 */
	private function __construct( string $file, string $addon_class, int $minimum_api_version ) {
		$this->file                = $file;
		$this->addon_class         = $addon_class;
		$this->minimum_api_version = $minimum_api_version;
	}

	/**
	 * Load the add-on's Composer runtime and arrange feature registration.
	 *
	 * @param string $file The main plugin file.
	 * @param string $addon_class Add-on class.
	 * @param int    $minimum_api_version Required Add-On API version.
	 *
	 * @return bool Whether Composer loaded and the main file can attach install hooks.
	 */
	public static function start( string $file, string $addon_class, int $minimum_api_version ): bool {
		if ( isset( self::$loaded[ $file ] ) ) {
			return false !== self::$loaded[ $file ];
		}

		$bootstrap = new self( $file, $addon_class, $minimum_api_version );
		$autoload  = dirname( $file ) . '/vendor/autoload.php';

		if ( ! is_readable( $autoload ) ) {
			self::$loaded[ $file ] = false;
			add_action( 'admin_notices', [ $bootstrap, 'missing_autoload' ] );
			return false;
		}

		require_once $autoload;
		self::$loaded[ $file ] = $bootstrap;

		if ( did_action( 'plugins_loaded' ) ) {
			$bootstrap->register_runtime();
		} else {
			add_action( 'plugins_loaded', [ $bootstrap, 'register_runtime' ], 20 );
		}

		return true;
	}

	/**
	 * Check the same dependencies during late WordPress activation without registering features.
	 *
	 * @param string $file Main plugin file.
	 *
	 * @return bool Whether setup may run with the active Core.
	 */
	public static function can_activate( string $file ): bool {
		$bootstrap = self::$loaded[ $file ] ?? false;

		if ( ! $bootstrap || ! $bootstrap->has_core_api() || ! method_exists( AddOn::class, 'check_requirements' ) ) {
			return false;
		}

		$class = $bootstrap->addon_class;
		return true === ( new $class() )->check_requirements();
	}

	/**
	 * Require the declared API before loading any class that extends AddOn.
	 *
	 * @return bool Whether the host can load this add-on.
	 */
	private function has_core_api(): bool {
		return defined( 'LFORMS_VERSION' ) && defined( AddOn::class . '::API_VERSION' ) && AddOn::API_VERSION >= $this->minimum_api_version;
	}

	/**
	 * Attach runtime hooks after the core loader and before provider setup.
	 *
	 * @return void
	 */
	public function register_runtime(): void {
		if ( ! $this->has_core_api() ) {
			add_action( 'admin_notices', [ $this, 'incompatible_core' ] );
			return;
		}

		// WordPress may include the main file after init to run activation hooks.
		if ( ! did_action( 'init' ) ) {
			AddOn::register( $this->addon_class );
		}
	}

	/**
	 * Explain when the add-on's Composer runtime is missing.
	 *
	 * @return void
	 */
	public function missing_autoload(): void {
		/* translators: %s: Add-on name. */
		$this->notice( __( '%s could not load its dependencies. Run composer install or reinstall the complete add-on.', 'logical-forms' ) );
	}

	/**
	 * Explain when Logical Forms cannot provide the add-on's required API.
	 *
	 * @return void
	 */
	public function incompatible_core(): void {
		/* translators: %s: Add-on name. */
		$this->notice( __( '%s requires an active, compatible version of Logical Forms.', 'logical-forms' ) );
	}

	/**
	 * Display a dependency notice to plugin administrators.
	 *
	 * @param string $message Translated notice with a placeholder for the add-on name.
	 *
	 * @return void
	 */
	private function notice( string $message ): void {
		if ( current_user_can( 'activate_plugins' ) ) {
			$header = get_file_data( $this->file, [ 'name' => 'Plugin Name' ] );
			echo '<div class="notice notice-error"><p>' . esc_html( sprintf( $message, $header['name'] ) ) . '</p></div>';
		}
	}
}
