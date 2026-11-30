<?php
/**
 * Keep paid updater composition behind authorized request contexts.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );

class UpdaterContextBase {}

class UpdaterContextManager {

	public function register_addon_updaters(): void {
		++$GLOBALS['updater_context_calls'];
	}
}

class_alias( UpdaterContextBase::class, 'OddlyLogical\Licensing\Compatibility\WPGeo\LicenseManagerBase' );
class_alias( UpdaterContextManager::class, 'LogicalForms\Licensing\LicenseManager' );

function is_admin() {
	return $GLOBALS['updater_context_admin'];
}

function wp_doing_cron() {
	return $GLOBALS['updater_context_cron'];
}

function current_user_can( $capability ) {
	return in_array( $capability, $GLOBALS['updater_context_caps'], true );
}

require dirname( __DIR__, 2 ) . '/src/Core/Plugin.php';
$plugin = new \LogicalForms\Core\Plugin();
$checks = 0;
$GLOBALS['updater_context_calls'] = 0;
$cases = [
	[ false, false, [], false ],
	[ true, false, [], false ],
	[ true, false, [ 'read' ], false ],
	[ false, false, [ 'manage_options' ], false ],
	[ true, false, [ 'manage_options' ], true ],
	[ true, false, [ 'update_plugins' ], true ],
	[ false, true, [], true ],
];

foreach ( $cases as $case ) {
	$GLOBALS['updater_context_admin'] = $case[0];
	$GLOBALS['updater_context_cron'] = $case[1];
	$GLOBALS['updater_context_caps'] = $case[2];
	$allowed = $case[3];
	$before = $GLOBALS['updater_context_calls'];
	$plugin->register_addon_updaters();

	if ( $before + (int) $allowed !== $GLOBALS['updater_context_calls'] ) {
		throw new RuntimeException( 'Updater context case failed: ' . $checks );
	}

	++$checks;
}

define( 'WP_CLI', true );
$GLOBALS['updater_context_admin'] = false;
$GLOBALS['updater_context_cron'] = false;
$GLOBALS['updater_context_caps'] = [];
$before = $GLOBALS['updater_context_calls'];
$plugin->register_addon_updaters();

if ( $before + 1 !== $GLOBALS['updater_context_calls'] ) {
	throw new RuntimeException( 'User-zero WP-CLI updater composition failed.' );
}

echo ( $checks + 1 ) . " updater context assertions passed.\n";
