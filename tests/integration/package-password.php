<?php
/**
 * Verify the password dependencies and validation of an installed distribution.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use ZxcvbnPhp\Zxcvbn;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

if ( ! defined( 'LFORMS_PATH' ) || ! class_exists( ZipArchive::class ) || empty( $args[0] ) ) {
	WP_CLI::error( 'Activate the packaged plugin, enable PHP ZipArchive and supply the ZIP path.' );
}

$zip     = new ZipArchive();
$library = 'vendor/bjeavons/zxcvbn-php/';
$root    = 'logical-forms/';

if ( true !== $zip->open( $args[0] ) ) {
	WP_CLI::error( 'Cannot open the supplied plugin ZIP.' );
}

$count = count( $zip );

for ( $index = 0; $index < $count; ++$index ) {
	$name = $zip->getNameIndex( $index );

	if ( str_starts_with( $name, $root . $library . 'data/' ) || str_starts_with( $name, $root . $library . 'data-scripts/' ) ) {
		WP_CLI::error( 'The ZIP includes password build inputs: ' . $name );
	}
}

$files = [
	'src/Fields/Password.php',
	$library . 'src/Zxcvbn.php',
	$library . 'src/Matchers/frequency_lists.json',
	$library . 'src/Matchers/adjacency_graphs.json',
];

foreach ( $files as $file ) {
	$contents = $zip->getFromName( $root . $file );

	if ( ! $contents || ! is_file( LFORMS_PATH . $file ) || hash( 'sha256', $contents ) !== hash_file( 'sha256', LFORMS_PATH . $file ) ) {
		WP_CLI::error( 'Missing, empty or mismatched password dependency: ' . $file );
	}
}

$zip->close();

if ( ( new ReflectionClass( Zxcvbn::class ) )->getFileName() !== realpath( LFORMS_PATH . $library . 'src/Zxcvbn.php' ) ) {
	WP_CLI::error( 'The password estimator was loaded from outside the installed plugin.' );
}

$field = Loader::fields()->create(
	2,
	[
		'type'     => 'password',
		'settings' => [
			'minimum_strength' => 'strong',
			'confirmation'     => true,
		],
	]
);

if ( is_wp_error( $field ) ) {
	WP_CLI::error( $field->get_error_message() );
}

if ( ! is_wp_error( $field->validate_secret( 'Password123!', 'Password123!' ) ) ) {
	WP_CLI::error( 'Expected the password field to reject a predictable password.' );
}

$strong = 'rare satellite apricot glacier 936!';

if ( true !== $field->validate_secret( $strong, $strong ) || ! is_wp_error( $field->validate_secret( $strong, 'different' ) ) ) {
	WP_CLI::error( 'Expected a strong password to pass only with matching confirmation.' );
}

WP_CLI::success( 'Password package contents, strength enforcement and confirmation passed.' );
