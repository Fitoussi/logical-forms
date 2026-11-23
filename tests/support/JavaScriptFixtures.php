<?php
/**
 * Paths for PHP-generated JavaScript fixture files.
 *
 * @package LogicalForms\Tests
 */

namespace LogicalForms\Tests;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve a fixture path and create its output directory for a combined run.
 *
 * @param string $relative Repository-relative fixture file.
 * @return string Absolute path.
 */
function javascript_fixture_path( string $relative ): string {
	if ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
		return LFORMS_PATH . $relative;
	}

	$path = LFORMS_JS_FIXTURE_ROOT . '/' . $relative;

	if ( ! wp_mkdir_p( dirname( $path ) ) ) {
		throw new \RuntimeException( 'Cannot create fixture directory for ' . $relative );
	}

	return $path;
}
