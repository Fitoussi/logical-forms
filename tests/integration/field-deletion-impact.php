<?php
/**
 * Legacy test entry point for the current data-only field-deletion contract.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

putenv( 'LFORMS_ACTION_QA_SCOPE=field-deletion' );
require __DIR__ . '/confirmation-editor.php';
