<?php
/**
 * Run standalone PHP suites in separate processes.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$files = array_filter( glob( __DIR__ . '/unit/*.php' ) ?: [], 'is_file' );

if ( ! $files ) {
	fwrite( STDERR, "No standalone PHP test suites found in tests/unit.\n" );
	exit( 1 );
}

$descriptors = [
	0 => STDIN,
	1 => STDOUT,
	2 => STDERR,
];

foreach ( $files as $file ) {
	$name = basename( $file );
	echo 'Running ' . $name . "\n";
	$process = proc_open( [ PHP_BINARY, $file ], $descriptors, $pipes );

	if ( ! is_resource( $process ) || 0 !== proc_close( $process ) ) {
		fwrite( STDERR, 'Standalone PHP suite failed: ' . $name . "\n" );
		exit( 1 );
	}
}

echo count( $files ) . " standalone PHP suites passed.\n";
