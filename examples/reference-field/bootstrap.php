<?php
/**
 * Optional bundled development example, outside the core Fields directory.
 *
 * @package Acme\Reference
 */

namespace Acme\Reference;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/ReferenceField.php';

add_action( 'logical_forms_register_fields', [ ReferenceField::class, 'register' ] );
