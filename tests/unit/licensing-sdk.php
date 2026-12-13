<?php
/**
 * Verify passive SDK registration and optimized Composer ownership boundaries.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root = dirname( __DIR__, 2 );
$mode = $argv[1] ?? '';

/**
 * Assert independently of PHP's assertion configuration.
 *
 * @param bool   $passed Expected outcome.
 * @param string $label Failure description.
 * @return void
 */
function licensing_sdk_check( bool $passed, string $label ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}
}

if ( '' === $mode ) {
	$modes = [
		'present',
		'missing',
		'late',
	];
	$descriptors = [
		0 => STDIN,
		1 => STDOUT,
		2 => STDERR,
	];

	foreach ( $modes as $scenario ) {
		$process = proc_open( [ PHP_BINARY, __FILE__, $scenario ], $descriptors, $pipes );
		licensing_sdk_check( is_resource( $process ) && 0 === proc_close( $process ), 'SDK scenario failed: ' . $scenario );
	}

	echo "Licensing SDK: three isolated scenarios passed.\n";
	return;
}

define( 'ABSPATH', $root . '/' );
define( 'LFORMS_PATH', 'missing' === $mode ? $root . '/missing-dependency/' : $root . '/' );
define( 'LFORMS_URL', 'https://example.test/plugins/logical-forms/' );

/**
 * Minimal hook timing fixture; the runtime election is tested in WordPress.
 *
 * @param string $hook Hook name.
 * @return int Number of executions.
 */
function did_action( $hook ) {
	return 'late' === $GLOBALS['mode'] && 'plugins_loaded' === $hook ? 1 : 0;
}

/**
 * Record the passive registration callback without starting SDK services.
 *
 * @param string   $hook Hook name.
 * @param callable $callback Callback.
 * @param int      $priority Execution priority.
 * @return void
 */
function add_action( $hook, $callback, $priority = 10 ) {
	$GLOBALS['sdk_hooks'][ $hook ] = [
		'callback' => $callback,
		'priority' => $priority,
	];
}

require $root . '/vendor/autoload.php';
$registered = LogicalForms\Loader::register_licensing_runtime();
licensing_sdk_check( ( 'present' === $mode ) === $registered, 'Registration availability/timing' );
licensing_sdk_check( ! defined( 'OLLICENSE_LOADED' ), 'Registration must remain passive' );
licensing_sdk_check( ! class_exists( 'OddlyLogical\\Licensing\\Core\\AddOn', false ), 'No early SDK class load' );

if ( 'present' === $mode ) {
	$sdk = realpath( $root . '/vendor/oddlylogical/licensing-sdk' );
	$candidate = $GLOBALS['ollicense_runtime_candidates'][ $sdk ];
	licensing_sdk_check( 'embedded' === $candidate['mode'], 'Embedded mode' );
	licensing_sdk_check( LFORMS_URL . 'vendor/oddlylogical/licensing-sdk/' === $candidate['url'], 'SDK assets belong to Core candidate' );
	licensing_sdk_check( 'ollicense_load_runtime' === $GLOBALS['sdk_hooks']['plugins_loaded']['callback'] && 0 === $GLOBALS['sdk_hooks']['plugins_loaded']['priority'], 'Election precedes host lifecycle' );
	$psr4 = require $root . '/vendor/composer/autoload_psr4.php';
	$classmap = require $root . '/vendor/composer/autoload_classmap.php';
	$files = require $root . '/vendor/composer/autoload_files.php';
	licensing_sdk_check( ! isset( $psr4['OddlyLogical\\Licensing\\'] ), 'Host must not advertise deferred SDK namespace' );

	foreach ( array_keys( $classmap ) as $class ) {
		licensing_sdk_check( 0 !== strpos( $class, 'OddlyLogical\\Licensing\\' ), 'Host classmap must not steal elected SDK classes' );
	}

	licensing_sdk_check( in_array( $sdk . '/bootstrap.php', $files, true ), 'Passive bootstrap ships in Composer files' );
	licensing_sdk_check( ! isset( $psr4['OddlyLogical\\Connect\\'] ) && ! isset( $psr4['WPGeoFW\\'] ), 'Core has no Connect/Framework dependency' );
	licensing_sdk_check( class_exists( 'EasyDigitalDownloads\\Updater\\Registry' ), 'EDD updater dependency autoloads' );
}

echo 'SDK registration: ' . $mode . " passed.\n";
