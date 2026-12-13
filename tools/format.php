<?php
/**
 * Apply or check runtime WordPress standards and owned CLI formatting together.
 *
 * @package LogicalForms\Tools
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root = dirname( __DIR__ );
$checking = in_array( '--check', $argv, true );
$binary = $checking ? 'phpcs' : 'phpcbf';
$base_command = [ PHP_BINARY, __DIR__ . '/vendor/bin/' . $binary ];
$jobs = [
	[ '--standard=tools/phpcs.xml.dist' ],
	[
		'--standard=tools/phpcs-formatting.xml.dist',
		'tests',
		'tools/Standards',
		'tools/lint.php',
		'tools/format.php',
		'tools/verify-formatting.php',
	],
];
$success_codes = $checking ? [ 0 ] : [ 0, 1 ];
$failed = false;

foreach ( $jobs as $job ) {
	$command = array_merge( $base_command, $job );
	$descriptors = [
		0 => STDIN,
		1 => STDOUT,
		2 => STDERR
	];
	$pipes = [];
	$process = proc_open( $command, $descriptors, $pipes, $root );

	if ( ! is_resource( $process ) ) {
		$failed = true;
		continue;
	}

	$status = proc_close( $process );

	if ( ! in_array( $status, $success_codes, true ) ) {
		$failed = true;
	}
}

exit( $failed ? 1 : 0 );
