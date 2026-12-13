<?php
/**
 * Lint all project PHP files without executing plugin or test code.
 *
 * @package LogicalForms\Tools
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$root  = dirname( __DIR__ );
$files = [
	$root . '/logical-forms.php',
	$root . '/uninstall.php',
	__DIR__ . '/build-addon-bootstrap.php',
	__FILE__,
];
$directories = [
	'src',
	'templates',
	'tests',
	'examples',
	'tools/AddonBootstrap',
	'tools/Standards',
];

foreach ( $directories as $directory ) {
	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root . '/' . $directory, FilesystemIterator::SKIP_DOTS ) );

	foreach ( $iterator as $file ) {
		if ( $file->isFile() && 'php' === $file->getExtension() ) {
			$files[] = $file->getPathname();
		}
	}
}

sort( $files );

foreach ( $files as $file ) {
	$process = proc_open(
		[
			PHP_BINARY,
			'-l',
			$file,
		],
		[
			0 => STDIN,
			1 => STDOUT,
			2 => STDERR,
		],
		$pipes
	);

	if ( ! is_resource( $process ) || 0 !== proc_close( $process ) ) {
		exit( 1 );
	}
}
