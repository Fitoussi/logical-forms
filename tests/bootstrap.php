<?php
/**
 * Load the runtime autoloader for isolated PHP tests.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

require_once dirname( __DIR__ ) . '/vendor/autoload.php';
