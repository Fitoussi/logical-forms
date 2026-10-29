<?php
/**
 * Logical Forms plugin bootstrap.
 *
 * Plugin Name:       Logical Forms
 * Description:       Logical Forms development preview with isolated Settings demo pages.
 * Version:           0.1.0-dev
 * Author:            Eyal Fitoussi
 * Requires at least: 6.5
 * Requires PHP:      8.3
 * Text Domain:       logical-forms
 * Domain Path:       /languages
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        false
 *
 * @package LogicalForms
 * @since 0.1.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LFORMS_VERSION', '0.1.0-dev' );
define( 'LFORMS_PLUGIN_FILE', __FILE__ );
define( 'LFORMS_BASENAME', plugin_basename( __FILE__ ) );
define( 'LFORMS_PLUGIN_NAME', 'Logical Forms' );
define( 'LFORMS_PREFIX', 'lforms' );
define( 'LFORMS_SLUG', 'logical-forms' );
define( 'LFORMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'LFORMS_URL', plugin_dir_url( __FILE__ ) );

$lforms_autoload = LFORMS_PATH . 'vendor/autoload.php';

if ( ! is_readable( $lforms_autoload ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}

			echo '<div class="notice notice-error"><p>';
			esc_html_e(
				'Logical Forms could not load its dependencies. Run composer install in the plugin directory or reinstall a complete package.',
				'logical-forms'
			);
			echo '</p></div>';
		}
	);

	return;
}

require_once $lforms_autoload;
unset( $lforms_autoload );

register_activation_hook(
	__FILE__,
	[
		\LogicalForms\Database\Installer::class,
		'install',
	]
);

register_deactivation_hook(
	__FILE__,
	[
		\LogicalForms\Actions\Runner::class,
		'unschedule',
	]
);

if ( did_action( 'plugins_loaded' ) ) {
	\LogicalForms\Loader::load();
} else {
	add_action(
		'plugins_loaded',
		[
			\LogicalForms\Loader::class,
			'load',
		]
	);
}
