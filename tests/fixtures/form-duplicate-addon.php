<?php
/**
 * Plugin Name: Logical Forms Duplicate Settings QA
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Declare a custom form setting whose available choices can change.
 *
 * @param array $declarations Registered settings declarations.
 *
 * @return array Settings declarations with the QA tab.
 */
function logical_forms_qa_duplicate_form_settings( array $declarations ): array {
	$declarations['qa_duplicate'] = [
		'qa_duplicate' => [
			'title'    => 'Duplicate QA',
			'sections' => [
				'general' => [
					'title'  => 'General',
					'fields' => [
						'qa_duplicate_choice' => [
							'type'             => 'select',
							'value_type'       => 'string',
							'label'            => 'QA choice',
							'default'          => '',
							'choices_callback' => 'logical_forms_qa_duplicate_choices',
						],
					],
				],
			],
		],
	];
	return $declarations;
}

/**
 * Supply choices for the QA form setting.
 *
 * @return array Selectable values and labels.
 */
function logical_forms_qa_duplicate_choices(): array {
	return get_option( 'lf_qa_duplicate_remove_choice' ) ? [] : [ 'saved' => 'Saved choice' ];
}

/**
 * Add an option to a built-in field.
 *
 * @param array  $fields Field option declarations.
 * @param string $type Field type.
 *
 * @return array Field option declarations.
 */
function logical_forms_qa_duplicate_field_settings( array $fields, string $type ): array {
	if ( 'text' === $type ) {
		$fields['qa_duplicate_field'] = [
			'type'       => 'text',
			'value_type' => 'string',
			'label'      => 'QA field option',
			'default'    => '',
		];
	}

	return $fields;
}

/**
 * Add an option to both built-in action providers.
 *
 * @param array  $fields Action setting declarations.
 * @param string $type Action type.
 *
 * @return array Action setting declarations.
 */
function logical_forms_qa_duplicate_action_settings( array $fields, string $type ): array {
	if ( 'confirmation' === $type || 'email' === $type ) {
		$fields['qa_duplicate_action'] = [
			'type'       => 'text',
			'value_type' => 'string',
			'label'      => 'QA action setting',
			'default'    => '',
		];
	}

	return $fields;
}

add_filter( 'logical_forms_form_settings_declarations', 'logical_forms_qa_duplicate_form_settings' );
add_filter( 'logical_forms_field_settings_declarations', 'logical_forms_qa_duplicate_field_settings', 10, 2 );
add_filter( 'logical_forms_action_settings_fields', 'logical_forms_qa_duplicate_action_settings', 10, 2 );
