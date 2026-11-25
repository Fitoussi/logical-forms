<?php
/**
 * Exercise real SDK installation with mocked store transport on an owned site.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\AddOns\Catalog;
use LogicalForms\Admin\AddOnsPage;
use OddlyLogical\Licensing\Packages\InstallationLock;

if ( ! defined( 'WP_CLI' ) || '/private/tmp/lforms-addon-install-20261124/' !== ABSPATH || ! current_user_can( 'manage_options' ) || ! class_exists( 'LogicalFormsStoreFixture' ) ) {
	exit;
}

require_once ABSPATH . 'wp-admin/includes/plugin.php';
$directory = getenv( 'LFORMS_ADDONS_QA' );

if ( ! $directory || ! is_dir( $directory ) ) {
	WP_CLI::error( 'Provide an owned private output directory.' );
}

$checks = [];
$page = new AddOnsPage();
$slug = 'logical-forms-help-scout';
$plugin = Catalog::plugin( $slug );
$destination = WP_PLUGIN_DIR . '/' . $slug;
$check = static function ( bool $passed, string $label ) use ( &$checks, $directory ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
	file_put_contents( $directory . '/checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
};
$state = static function ( string $status, string $mode = 'valid', int $item = 900001, string $expires = '2099-01-01' ): void {
	update_option( 'lforms_install_qa_mode', $mode, false );
	update_option( 'lforms_install_qa_requests', [], false );
	delete_transient( 'lforms_addon_catalog_' . md5( 'https://geomywp.com' ) );

	if ( 'missing' === $status ) {
		delete_option( 'lforms_license' );
	} else {
		update_option( 'lforms_license', [
			'key'     => 'qa-suite-valid',
			'item_id' => $item,
			'status'  => $status,
			'expires' => $expires,
		], false );
	}
};
$request = static function ( string $operation = 'install', string $target = 'logical-forms-help-scout' ): array {
	return [
		'lforms_addon'        => $target,
		'lforms_addon_action' => $operation,
		'lforms_addon_nonce'  => wp_create_nonce( 'lforms_addon:' . $operation . ':' . $target ),
	];
};
$render = static function () use ( $page ): array {
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$view = $page->load();
	ob_start();
	$page->render( $view );
	$html = ob_get_clean();
	$_SERVER['REQUEST_METHOD'] = 'POST';
	return [ $view['data'], $html ];
};

$check( ! file_exists( $destination ) && ! is_link( $destination ), 'The owned install target starts absent' );
$_SERVER['REQUEST_METHOD'] = 'POST';

if ( 'unconfigured' === ( $args[0] ?? '' ) ) {
	$state( 'valid' );
	list( $data, $html ) = $render();
	$check( 'unconfigured' === $data['license'] && false !== strpos( $html, 'Learn more' ), 'Missing suite identity leaves informational cards available' );
	$check( is_wp_error( $page->change_state( $request() ) ) && ! file_exists( $destination ), 'Missing suite identity rejects Install even with cached valid credentials' );
	$check( [] === get_option( 'lforms_install_qa_requests' ), 'Missing suite identity sends no license, catalog or package request' );
	$state( 'missing' );
	WP_CLI::success( count( $checks ) . ' unconfigured installation assertions passed.' );
	return;
}

$statuses = [ 'missing', 'invalid', 'expired' ];

foreach ( $statuses as $status ) {
	$state( $status );
	list( $data, $html ) = $render();
	$check( 6 === count( $data['cards'] ) && false !== strpos( $html, 'Learn more' ), $status . ': bundled cards and Learn more remain available' );
	$check( is_wp_error( $page->change_state( $request() ) ) && ! file_exists( $destination ), $status . ': a forged Install cannot create files' );
	$check( [] === get_option( 'lforms_install_qa_requests' ), $status . ': no key or catalog request is made' );
}

$state( 'valid', 'valid', 900002 );
$check( is_wp_error( $page->change_state( $request() ) ), 'A valid cached record for another suite product cannot authorize installation' );
$state( 'valid', 'valid', 900001, '2000-01-01' );
$check( is_wp_error( $page->change_state( $request() ) ), 'A locally expired record cannot authorize installation' );
$state( 'valid' );
list( $data, $html ) = $render();
$check( 'valid' === $data['license'] && false !== strpos( $html, 'value="install"' ), 'A valid suite exposes the native Install form' );
$check( '0.1.0-beta.6-test.20261123.1' === $data['cards'][ $slug ]['version'], 'Public store version enriches the matching bundled card' );
$check( false === strpos( $html, 'qa-suite-valid' ) && false === strpos( $html, 'untrusted.example' ) && false === strpos( $html, 'Untrusted replacement name' ), 'Card HTML contains no key and retains local names and marketing destinations' );
$check( 6 === count( $data['cards'] ), 'Remote unknown products cannot add install targets' );
$before = count( get_option( 'lforms_install_qa_requests' ) );
$render();
$check( $before === count( get_option( 'lforms_install_qa_requests' ) ), 'Validated public metadata is cached without a second request' );
$check( false === strpos( get_transient( 'lforms_addon_catalog_' . md5( 'https://geomywp.com' ) ), 'qa-suite-valid' ), 'Public metadata cache contains no license key' );

$bad_catalogs = [ 'offline', 'wrong_identity', 'bad_schema', 'bad_version', 'duplicate' ];

foreach ( $bad_catalogs as $mode ) {
	$state( 'valid', $mode );
	list( $data, $html ) = $render();
	$check( is_wp_error( $data['catalog_error'] ) && 6 === count( $data['cards'] ), $mode . ': failed metadata preserves all local cards' );
	$check( false !== strpos( $html, 'notice notice-warning inline' ), $mode . ': metadata feedback stays inline rather than being relocated by WordPress' );
	$check( '' === $data['cards'][ $slug ]['version'] && false !== strpos( $html, 'value="install"' ), $mode . ': metadata cannot grant or remove the independently authorized Install action' );
}

$state( 'valid' );
$bad = $request();
$bad['lforms_addon_nonce'] = 'forged';
$check( is_wp_error( $page->change_state( $bad ) ), 'A forged nonce is rejected' );
$bad = $request( 'activate' );
$bad['lforms_addon_action'] = 'install';
$check( is_wp_error( $page->change_state( $bad ) ), 'An activation nonce cannot authorize installation' );
$check( is_wp_error( $page->change_state( $request( 'install', '../outside' ) ) ), 'Unknown or traversing add-on identities are rejected' );
$_SERVER['REQUEST_METHOD'] = 'GET';
$check( is_wp_error( $page->change_state( $request() ) ), 'A GET cannot run an installation' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$check( [] === get_option( 'lforms_install_qa_requests' ), 'Rejected transport controls cause no store request' );

$user = wp_insert_user( [
	'user_login' => 'addon-subscriber-' . wp_generate_uuid4(),
	'user_pass'  => wp_generate_password(),
	'role'       => 'subscriber',
] );
$check( ! is_wp_error( $user ), 'An owned low-privilege test account is available' );
wp_set_current_user( $user );
$check( is_wp_error( $page->change_state( $request() ) ) && ! file_exists( $destination ), 'A low-privilege user cannot install with a self-generated nonce' );
add_role( 'qa_addon_manager', 'Owned QA manager', [
	'read'           => true,
	'manage_options' => true,
] );
( new WP_User( $user ) )->set_role( 'qa_addon_manager' );
wp_set_current_user( 0 );
wp_set_current_user( $user );
$check( current_user_can( 'manage_options' ) && ! current_user_can( 'install_plugins' ) && is_wp_error( $page->change_state( $request() ) ), 'Managing settings alone does not grant native plugin installation permission' );
wp_set_current_user( 1 );
$lease = InstallationLock::acquire( $slug );
$check( is_string( $lease ) && is_wp_error( $page->change_state( $request() ) ), 'Concurrent installation is blocked by the shared destination lease' );
$check( true === InstallationLock::release( $slug, $lease ), 'The test releases only its owned destination lease' );

$failures = [ 'offline', 'store_denied', 'rate_limited', 'wrong_ticket', 'expired_ticket', 'bad_digest', 'unsafe_zip' ];

foreach ( $failures as $mode ) {
	$state( 'valid', $mode );
	$result = $page->change_state( $request() );
	$check( is_wp_error( $result ) && ! file_exists( $destination ), $mode . ': no plugin is installed after authorization/package failure' );

	if ( 'unsafe_zip' === $mode ) {
		$check( ! file_exists( WP_CONTENT_DIR . '/escaped.php' ), 'Unsafe ZIP traversal cannot write outside the plugin directory' );
	}

	$check( false === strpos( $result->get_error_message(), 'secret-remote-message' ) && false === strpos( $result->get_error_message(), 'qa-suite-valid' ), $mode . ': feedback never exposes raw remote messages or keys' );

	if ( 'wrong_ticket' === $mode || 'expired_ticket' === $mode ) {
		$check( false !== strpos( $result->get_error_message(), 'invalid download authorization' ), $mode . ': ticket failures have actionable bounded feedback' );
	} elseif ( 'bad_digest' === $mode || 'unsafe_zip' === $mode ) {
		$check( false !== strpos( $result->get_error_message(), 'could not be verified' ), $mode . ': verification failures have bounded feedback' );
	}

	ob_start();
	$page->render( [
		'data' => [
			'license'       => 'valid',
			'cards'         => $page->cards(),
			'error'         => $result,
			'catalog_error' => null,
		],
	] );
	$error_html = ob_get_clean();
	$check( false !== strpos( $error_html, 'notice notice-error inline' ), $mode . ': installation feedback stays inline inside the Add-ons page' );
	$lease = InstallationLock::acquire( $slug );
	$check( is_string( $lease ), $mode . ': failure releases the SDK installation lease' );
	InstallationLock::release( $slug, $lease );
}

$state( 'valid' );
$submitted = $request() + [
	'license_key' => 'attacker-key',
	'product_id'  => 'other-product',
	'package_id'  => 'untrusted',
	'url'         => 'https://untrusted.example/payload.zip',
];
$check( true === $page->change_state( $submitted ), 'The real SDK/native upgrader installs the official ZIP using only saved/local authorization inputs' );
$check( is_readable( $destination . '/vendor/autoload.php' ) && ! is_plugin_active( $plugin ), 'The complete real add-on is installed but not automatically activated' );
$requests = get_option( 'lforms_install_qa_requests' );
$store_requests = [];

foreach ( $requests as $record ) {
	if ( 0 === strpos( $record['path'], '/wp-json/wpgeo-account/v1/downloads/' ) ) {
		$store_requests[] = $record;
	}
}

$check( 2 === count( $store_requests ) && $slug === $store_requests[0]['product_id'] && 'standard' === $store_requests[0]['package_id'], 'Installation requests an exact fresh ticket followed by its streamed package' );
$hash = hash_file( 'sha256', $destination . '/logical-forms-help-scout.php' );
$check( is_wp_error( $page->change_state( $request() ) ) && $hash === hash_file( 'sha256', $destination . '/logical-forms-help-scout.php' ), 'Repeated Install cannot overwrite the existing add-on' );
$cards = $page->cards( [ $slug => '9.0.0' ] );
$check( 'inactive' === $cards[ $slug ]['state'] && '9.0.0' === $cards[ $slug ]['update_available'], 'Installed cards expose activation state and a public update hint' );
$check( true === $page->change_state( $request( 'activate' ) ) && is_plugin_active( $plugin ), 'The next explicit native Activate action succeeds' );
$state( 'expired' );
list( $data, $html ) = $render();
$check( false !== strpos( $html, 'Deactivate' ) && is_plugin_active( $plugin ), 'License expiry leaves an installed active add-on available' );
$check( true === $page->change_state( $request( 'deactivate' ) ) && ! is_plugin_active( $plugin ), 'Native Deactivate remains available after license expiry' );
$check( true === $page->change_state( $request( 'activate' ) ) && is_plugin_active( $plugin ), 'Native Activate remains available for an installed add-on after license expiry' );
$page->change_state( $request( 'deactivate' ) );
delete_plugins( [ $plugin ] );
$check( ! file_exists( $destination ), 'Only the owned installed fixture package is removed after testing' );
$state( 'missing' );
WP_CLI::success( count( $checks ) . ' add-on installation assertions passed.' );
