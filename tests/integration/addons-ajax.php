<?php
/**
 * Exercise signed-in AJAX adapters through native SDK and plugin operations.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\AddOnsPage;

if ( ! defined( 'WP_CLI' ) || '/private/tmp/lforms-addon-install-20261124/' !== ABSPATH || ! current_user_can( 'manage_options' ) || ! class_exists( 'LogicalFormsStoreFixture' ) ) {
	exit;
}

if ( ! defined( 'DOING_AJAX' ) ) {
	define( 'DOING_AJAX', true );
}

/**
 * Stop only the owned test's native JSON response.
 */
final class LogicalFormsAddonsAjaxExit extends RuntimeException {
}

$directory = getenv( 'LFORMS_ADDONS_QA' );
$page = new AddOnsPage();
$plugin = 'logical-forms-help-scout/logical-forms-help-scout.php';
$original = get_option( 'lforms_license', false );
$checks = [];
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$die = static function () {
	return static function () {
		throw new LogicalFormsAddonsAjaxExit();
	};
};
$call = static function ( string $method, array $post ) use ( $page ): array {
	$_POST = $post;
	$_REQUEST = $post;
	ob_start();

	try {
		$page->{$method}();
	} catch ( LogicalFormsAddonsAjaxExit $exit ) {
	}

	$body = ob_get_clean();
	$result = json_decode( $body, true );

	if ( ! is_array( $result ) ) {
		throw new RuntimeException( 'Expected a bounded native AJAX JSON response.' );
	}

	return $result;
};
$command = static function ( string $operation ): array {
	return [
		'action'              => 'lforms_manage_addon',
		'lforms_addon'        => 'logical-forms-help-scout',
		'lforms_addon_action' => $operation,
		'lforms_addon_nonce'  => wp_create_nonce( 'lforms_addon:' . $operation . ':logical-forms-help-scout' ),
	];
};
add_filter( 'wp_die_ajax_handler', $die );

try {
	$assert( ! file_exists( WP_PLUGIN_DIR . '/logical-forms-help-scout' ), 'The isolated target starts absent' );
	$page->register();
	$assert( false === has_action( 'wp_ajax_nopriv_lforms_manage_addon' ) && false === has_action( 'wp_ajax_nopriv_lforms_refresh_addons' ), 'Neither AJAX adapter is exposed to anonymous requests' );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$bad = $command( 'install' );
	$bad['lforms_addon_nonce'] = 'forged';
	$assert( false === $call( 'ajax_change', $bad )['success'], 'AJAX cannot bypass the native operation nonce' );
	$bad = $command( 'activate' );
	$bad['lforms_addon_action'] = 'install';
	$assert( false === $call( 'ajax_change', $bad )['success'], 'Activation proof cannot authorize installation' );
	$bad = $command( 'install' );
	$bad['lforms_addon'] = '../outside';
	$assert( false === $call( 'ajax_change', $bad )['success'], 'AJAX cannot retarget outside the local inventory' );
	$assert( false === $call( 'ajax_refresh', [ 'nonce' => 'forged' ] )['success'], 'Refresh requires its own nonce' );
	$assert( false === $call( 'ajax_refresh', [ 'nonce' => [ 'malformed' ] ] )['success'], 'Malformed refresh nonces fail without type warnings' );
	wp_set_current_user( 0 );
	$assert( false === $call( 'ajax_change', $command( 'activate' ) )['success'], 'Unauthenticated command calls fail native capability checks' );
	$assert( false === $call( 'ajax_refresh', [ 'nonce' => wp_create_nonce( 'lforms_refresh_addons' ) ] )['success'], 'Refresh cannot disclose the card state to an unauthorized actor' );
	wp_set_current_user( 1 );
	update_option( 'lforms_license', [
		'key'     => 'qa-suite-valid',
		'item_id' => 900001,
		'status'  => 'invalid',
		'expires' => '2099-01-01',
	], false );
	$refresh = $call( 'ajax_refresh', [ 'nonce' => wp_create_nonce( 'lforms_refresh_addons' ) ] );
	$assert( true === $refresh['success'] && false !== strpos( $refresh['data']['html'], 'Learn more' ) && false !== strpos( $refresh['data']['html'], 'logical-forms-addons-installation-note' ) && false !== strpos( $refresh['data']['html'], 'disabled="disabled"' ), 'Invalid saved license refresh returns disabled installation and one shared note' );
	$assert( false === strpos( $refresh['data']['html'], 'qa-suite-valid' ) && false === strpos( $refresh['data']['html'], 'wpgeofw-license-block' ), 'Card fragments never contain the key or replace the widget' );
	$assert( false === $call( 'ajax_change', $command( 'install' ) )['success'], 'Invalid license still cannot install through AJAX' );
	update_option( 'lforms_license', [
		'key'     => 'qa-suite-valid',
		'item_id' => 900001,
		'status'  => 'valid',
		'expires' => '2099-01-01',
	], false );
	update_option( 'lforms_install_qa_mode', 'valid', false );
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$assert( false === $call( 'ajax_change', $command( 'install' ) )['success'], 'GET cannot perform a plugin operation' );
	$assert( false === $call( 'ajax_refresh', [ 'nonce' => wp_create_nonce( 'lforms_refresh_addons' ) ] )['success'], 'Refresh rejects the wrong transport method' );
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$install = $call( 'ajax_change', $command( 'install' ) );
	$assert( true === $install['success'] && false !== strpos( $install['data']['html'], 'value="activate"' ), 'AJAX installs through the real SDK and returns Activate' );
	$assert( ! is_plugin_active( $plugin ) && is_readable( WP_PLUGIN_DIR . '/logical-forms-help-scout/vendor/autoload.php' ), 'Installation preserves the separate explicit activation step' );
	$activate = $call( 'ajax_change', $command( 'activate' ) );
	$assert( true === $activate['success'] && is_plugin_active( $plugin ) && false !== strpos( $activate['data']['html'], 'value="deactivate"' ), 'AJAX activation uses native lifecycle and returns Deactivate' );
	$deactivate = $call( 'ajax_change', $command( 'deactivate' ) );
	$assert( true === $deactivate['success'] && ! is_plugin_active( $plugin ), 'AJAX deactivation retains native lifecycle' );
	$assert( false === strpos( $deactivate['data']['html'], 'qa-suite-valid' ), 'Successful mutations also return credential-free fragments' );
} finally {
	wp_set_current_user( 1 );
	remove_filter( 'wp_die_ajax_handler', $die );
	deactivate_plugins( $plugin );

	if ( is_dir( WP_PLUGIN_DIR . '/logical-forms-help-scout' ) ) {
		delete_plugins( [ $plugin ] );
	}

	if ( false === $original ) {
		delete_option( 'lforms_license' );
	} else {
		update_option( 'lforms_license', $original, false );
	}
}

file_put_contents( $directory . '/ajax-' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
WP_CLI::success( count( $checks ) . ' native AJAX assertions passed.' );
