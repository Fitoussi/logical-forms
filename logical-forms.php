<?php
/**
 * Logical Forms plugin bootstrap.
 *
 * Plugin Name:       Logical Forms
 * Description:       Build forms, collect entries and manage confirmations and notifications.
 * Version:           0.1.0-beta.33
 * Author:            Oddly Logical
 * Author URI:        https://oddlylogical.com/
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Text Domain:       logical-forms
 * Domain Path:       /languages
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Update URI:        false
 *
 * @package LogicalForms
 * @since 0.1.0
 */

use LogicalForms\Accounts\PendingAccess;
use LogicalForms\Actions\Runner;
use LogicalForms\Core\DependencyNotice;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;
use LogicalForms\Retention\Runner as RetentionRunner;
use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LFORMS_VERSION', '0.1.0-beta.33' );

if ( ! defined( 'LFORMS_BETA_UPDATES' ) ) {
	define( 'LFORMS_BETA_UPDATES', true );
}

define( 'LFORMS_PLUGIN_FILE', __FILE__ );
define( 'LFORMS_BASENAME', plugin_basename( __FILE__ ) );
define( 'LFORMS_PLUGIN_NAME', 'Logical Forms' );
define( 'LFORMS_PREFIX', 'lforms' );
define( 'LFORMS_SLUG', 'logical-forms' );
define( 'LFORMS_PATH', plugin_dir_path( __FILE__ ) );
define( 'LFORMS_URL', plugin_dir_url( __FILE__ ) );

$lforms_autoload = LFORMS_PATH . 'vendor/autoload.php';

if ( ! is_readable( $lforms_autoload ) ) {
	require_once __DIR__ . '/src/Core/DependencyNotice.php';
	add_action(
		'admin_notices',
		[ DependencyNotice::class, 'dependency_notice' ]
	);

	return;
}

require_once $lforms_autoload;
unset( $lforms_autoload );

Loader::register_licensing_runtime();

// Authentication resolves before init; enforce durable restrictions even without an add-on.
PendingAccess::register();

register_activation_hook( __FILE__, [ Installer::class, 'activate' ] );

register_deactivation_hook(
	__FILE__,
	[
		Runner::class,
		'unschedule',
	]
);
register_deactivation_hook( __FILE__, [ Uploads::class, 'unschedule' ] );
register_deactivation_hook( __FILE__, [ RetentionRunner::class, 'unschedule' ] );

if ( did_action( 'plugins_loaded' ) ) {
	Loader::load();
} else {
	add_action(
		'plugins_loaded',
		[
			Loader::class,
			'load',
		]
	);
}
