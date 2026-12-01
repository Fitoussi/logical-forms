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
$site_urls      = [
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

// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_is_writable -- CLI-only temporary test directory, not a WordPress filesystem update.
if ( ! $directory || ! is_dir( $directory ) || ! is_writable( $directory ) ) {
	WP_CLI::error( 'Run fixture stages through npm run test:js.' );
}

define( 'LFORMS_JS_FIXTURE_ROOT', $directory );

$fixture = $args[0] ?? '';

/**
 * Give CLI rendering the same native actor/cookie relationship as HTTP requests.
 */
final class LogicalFormsJavaScriptNativeActor {

	/**
	 * Temporary tokens owned only by this isolated process.
	 *
	 * @var array
	 */
	private static array $tokens = [];

	/**
	 * Follow fixture actor switches without bypassing runtime verification.
	 *
	 * @return void
	 */
	public static function sync(): void {
		$id = get_current_user_id();

		if ( ! $id ) {
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
			return;
		}

		if ( ! isset( self::$tokens[ $id ] ) ) {
			self::$tokens[ $id ] = WP_Session_Tokens::get_instance( $id )->create( time() + HOUR_IN_SECONDS );
		}

		$_COOKIE[ LOGGED_IN_COOKIE ] = wp_generate_auth_cookie( $id, time() + HOUR_IN_SECONDS, 'logged_in', self::$tokens[ $id ] );
	}

	/**
	 * Remove every native session created by this process.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		foreach ( self::$tokens as $id => $token ) {
			WP_Session_Tokens::get_instance( $id )->destroy( $token );
		}

		unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
	}
}

$_SERVER['REQUEST_METHOD'] = 'POST';
$fixture_origin            = wp_parse_url( home_url( '/' ) );
$_SERVER['HTTP_ORIGIN']    = $fixture_origin['scheme'] . '://' . $fixture_origin['host'] . ( isset( $fixture_origin['port'] ) ? ':' . $fixture_origin['port'] : '' );
add_action( 'set_current_user', [ LogicalFormsJavaScriptNativeActor::class, 'sync' ] );
register_shutdown_function( [ LogicalFormsJavaScriptNativeActor::class, 'cleanup' ] );
LogicalFormsJavaScriptNativeActor::sync();
$fixtures = [
	'conditions',
	'date-time',
	'date-time-storage',
	'dropdown-default',
	'editor-batch',
	'image-choices',
	'input-mask',
	'phone-url',
	'password',
	'repeater',
	'settings-help',
	'shared-validation',
	'temporal-styles',
	'upload-size',
];

if ( 'check' === $fixture ) {
	$pro_fields = [
		'date',
		'time',
		'repeater',
	];

	foreach ( $pro_fields as $required_type ) {
		if ( ! Loader::fields()->get( $required_type ) ) {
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
