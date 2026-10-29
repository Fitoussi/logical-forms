<?php
/**
 * Optional bundled development example, outside the core Fields directory.
 *
 * @package Acme\Reference
 */

namespace Acme\Reference;

use LogicalForms\Fields\Registry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action(
	'logical_forms_register_fields',
	static function ( Registry $registry ): void {
		require_once __DIR__ . '/ReferenceField.php';
		$registry->register( new ReferenceField() );
	}
);
