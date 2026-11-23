<?php
/**
 * Run a fixture stage for the combined JavaScript tests on isolated WordPress.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$loopback_hosts = [
	'127.0.0.1',
	'localhost',
	'[::1]',
];
$site_urls = [
	home_url(),
	site_url(),
];

foreach ( $site_urls as $url ) {
	if ( ! in_array( wp_parse_url( $url, PHP_URL_HOST ), $loopback_hosts, true ) ) {
		WP_CLI::error( 'The JavaScript fixtures require a disposable WordPress site with loopback home and site URLs.' );
	}
}

$source = dirname( __DIR__, 2 );

if ( ! defined( 'LFORMS_PATH' ) || realpath( LFORMS_PATH ) !== realpath( $source ) ) {
	WP_CLI::error( 'Activate this Logical Forms checkout on the isolated site.' );
}

if ( ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Select an administrator of the isolated site with --user.' );
}

$directory = getenv( 'LFORMS_JS_FIXTURE_ROOT' );

if ( ! $directory || ! is_dir( $directory ) || ! is_writable( $directory ) ) {
	WP_CLI::error( 'Run fixture stages through npm run test:js.' );
}

define( 'LFORMS_JS_FIXTURE_ROOT', $directory );

$fixture = $args[0] ?? '';
$fixtures = [
	'conditions',
	'date-time',
	'date-time-storage',
	'editor-batch',
	'image-choices',
	'input-mask',
	'phone-url',
	'password',
	'repeater',
	'settings-help',
	'shared-validation',
	'temporal-styles',
];

if ( 'check' === $fixture ) {
	$pro_fields = [
		'date',
		'time',
		'repeater',
	];

	foreach ( $pro_fields as $type ) {
		if ( ! Loader::fields()->get( $type ) ) {
			WP_CLI::error( 'Activate Logical Forms Pro for the Date, Time and Repeater fixtures.' );
		}
	}

	if ( ! function_exists( 'imagecreatetruecolor' ) ) {
		WP_CLI::error( 'Enable PHP GD for the Image Choices fixtures.' );
	}

	return;
}

if ( ! in_array( $fixture, $fixtures, true ) ) {
	WP_CLI::error( 'Unknown JavaScript fixture stage.' );
}

require __DIR__ . '/' . $fixture . '.php';
