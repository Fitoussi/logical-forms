<?php
/**
 * Plugin Name: Logical Forms Confirmation Settings QA
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add a typed setting to the built-in confirmation editor.
 *
 * @param array  $fields Setting declarations.
 * @param string $type   Action type.
 *
 * @return array Setting declarations.
 */
function logical_forms_qa_confirmation_fields( array $fields, string $type ): array {
	if ( 'confirmation' === $type ) {
		$fields['qa_confirmation_variant'] = [
			'type'       => 'select',
			'value_type' => 'string',
			'label'      => 'QA confirmation variant',
			'options'    => [ 'saved' => 'Saved variant' ],
		];
	}

	return $fields;
}

add_filter( 'logical_forms_action_settings_fields', 'logical_forms_qa_confirmation_fields', 10, 2 );
