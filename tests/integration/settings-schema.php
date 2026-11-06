<?php
/**
 * Setting declaration names, safe attributes and control-container acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Tests\SettingDeclarations;
use LogicalForms\Tests\BuilderControls;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Actions\Registry;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

$schema_checks = [];
$schema_assert = static function ( $valid, $message ) use ( &$schema_checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$schema_checks[] = $message;
};
$schema_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$schema_option = SettingDeclarations::make( 'text', [ [ 'label' => 'Label' ] ] );
$schema_assert( 'text' === $schema_option['type'] && '' === $schema_option['description'] && [] === $schema_option['attributes'] && ! isset( $schema_option['control'], $schema_option['help'] ), 'Field declarations use type/description with optional empty attributes' );
$schema_legacy = $schema_option;
$schema_legacy['control'] = 'text';
$schema_assert( true === SettingDeclarations::schema( [ 'label' => $schema_legacy ] ), 'Additional declaration metadata is retained without acting as a control alias' );
$schema_legacy = $schema_option;
$schema_legacy['help'] = 'Old metadata';
$schema_assert( true === SettingDeclarations::schema( [ 'label' => $schema_legacy ] ), 'Additional help metadata is inert and independent of saved visitor help values' );
$schema_bad_attributes = [ null, 'class', [ [ 'nested' ] ], [ 'title' => new stdClass() ], [ 'BAD NAME' => 'value' ], [ 'min' => INF ] ];

foreach ( $schema_bad_attributes as $schema_bad ) {
	$schema_candidate = $schema_option;
	$schema_candidate['attributes'] = $schema_bad;
	$schema_assert( is_wp_error( SettingDeclarations::schema( [ 'label' => $schema_candidate ] ) ), 'Malformed attribute declaration fails schema validation' );
}

$schema_attributes = [
	'id'               => 'forged',
	'name'             => 'forged',
	'value'            => 'forged',
	'onclick'          => 'alert(1)',
	'style'            => 'display:none',
	'formaction'       => 'https://example.test',
	'data-setting-key' => 'forged',
	'class'            => 'qa-class',
	'placeholder'      => 'A "quote"',
	'maxlength'        => 80,
	'aria-hidden'      => false,
];
$schema_native = \LogicalForms\Admin\SettingControls::attributes( $schema_attributes, [ 'data-setting-key' => 'label' ] );
$schema_assert( ! isset( $schema_native['id'], $schema_native['name'], $schema_native['onclick'], $schema_native['style'], $schema_native['formaction'] ) && 'label' === $schema_native['data-setting-key'], 'Presentation attributes cannot replace identities, bindings or execute markup' );
$schema_assert( false === $schema_native['aria-hidden'] && 80 === $schema_native['maxlength'], 'Attribute booleans and numbers remain native until output escaping' );
$schema_constraint = SettingDeclarations::make( 'text', [
	[
		'label'      => 'Label',
		'attributes' => [ 'maxlength' => 2 ]
	],
] );
$schema_assert( ! is_wp_error( SettingDeclarations::values( [ 'label' => 'Longer value' ], [ 'label' => $schema_constraint ] ) ), 'Browser maxlength metadata does not become a server validation rule' );
$schema_constraint['rules'] = [ 'max_length' => 2 ];
$schema_constraint['attributes'] = [ 'maxlength' => 80 ];
$schema_assert( is_wp_error( SettingDeclarations::values( [ 'label' => 'Longer value' ], [ 'label' => $schema_constraint ] ) ), 'Server validation remains authoritative over permissive HTML attributes' );
$schema_option['attributes'] = $schema_attributes;
$schema_option['description'] = 'Explanation <literal>';
$schema_ui = new Controls( [
	'prefix'   => 'schema',
	'instance' => 'qa'
] );
ob_start();
( new BuilderControls() )->render( $schema_ui, '9', [ 'label' => $schema_option ], [ 'label' => 'Saved label' ] );
$schema_html = ob_get_clean();
$schema_assert( str_contains( $schema_html, 'maxlength="80"' ) && str_contains( $schema_html, 'A &quot;quote&quot;' ) && str_contains( $schema_html, 'Explanation &lt;literal&gt;' ), 'Native setting attributes and descriptions render with escaping' );
$schema_assert( str_contains( $schema_html, 'name="settings[9][label]"' ) && str_contains( $schema_html, 'data-setting-key="label"' ) && ! str_contains( $schema_html, 'onclick=' ), 'Adapter names and live binding markers remain authoritative' );
$schema_registry = Registry::core();
$schema_fields = $schema_ok( $schema_registry->get( 'email' )->get_settings_fields( [
	'id'         => 0,
	'definition' => [ 'fields' => [] ]
] ) );
$schema_assert( 'editor' === $schema_fields['message']['type'] && isset( $schema_fields['subject']['description'], $schema_fields['subject']['attributes'] ) && ! isset( $schema_fields['subject']['control'] ), 'Action catalogs expose the same setting metadata names' );
$schema_invalid_filter = static function ( $fields ) {
	$first = array_key_first( $fields );
	$fields[ $first ]['attributes'] = [ 'title' => [] ];
	return $fields;
};
add_filter( 'logical_forms_action_settings_fields', $schema_invalid_filter );
$schema_assert( is_wp_error( $schema_registry->get( 'email' )->get_settings_fields( [
	'id'         => 0,
	'definition' => [ 'fields' => [] ],
] ) ), 'Action setting attribute shapes are validated after filters' );
remove_filter( 'logical_forms_action_settings_fields', $schema_invalid_filter );
$schema_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$schema_fixture = json_decode( file_get_contents( $schema_path ), true );
$schema_form = $schema_ok( API::get_form( $schema_fixture['form_id'] ) );
$schema_assert( isset( Loader::fields()->definitions()['qa_schema'] ), 'Temporary test provider registers through the real hook' );

if ( ! isset( $schema_fixture['schema_field_id'] ) ) {
	$schema_added = $schema_ok( API::add_field( $schema_form['id'], [
		'type'     => 'qa_schema',
		'settings' => [
			'label' => 'Schema saved label',
			'help'  => 'Saved visitor help'
		]
	], [], $schema_form['version'] ) );
	$schema_fixture['schema_field_id'] = $schema_added['field_id'];
	file_put_contents( $schema_path, wp_json_encode( $schema_fixture ) );
	$schema_form = $schema_added['form'];
}

$schema_assert( 'Saved visitor help' === $schema_form['definition']['fields'][ $schema_fixture['schema_field_id'] ]['settings']['help'], 'Saved help option and data remain unchanged by declaration renaming' );
$schema_before = $schema_form;
$schema_action_fields = $schema_ok( Loader::actions()->type_fields( $schema_form['id'], 'email' ) );
$schema_assert( 'QA action placeholder' === $schema_action_fields['subject']['attributes']['placeholder'], 'New action editors use the composed registry and declaration filters' );
$schema_assert( $schema_action_fields === $schema_ok( Loader::actions()->fields( $schema_form['id'], 2 ) ), 'Existing action instances share the same validated declarations' );
$schema_assert( $schema_before === API::get_form( $schema_form['id'] ), 'Reading declarations never saves a form or changes its version' );
$schema_saved_user = get_current_user_id();
wp_set_current_user( 0 );
$schema_assert( is_wp_error( Loader::actions()->type_fields( $schema_form['id'], 'email' ) ), 'New type declaration reads retain protected form permissions' );
wp_set_current_user( $schema_saved_user );
file_put_contents( LFORMS_PATH . 'artifacts/settings-schema/integration.json', wp_json_encode( [
	'passed' => count( $schema_checks ),
	'checks' => $schema_checks
], JSON_PRETTY_PRINT ) );
echo count( $schema_checks ) . " settings schema checks passed.\n";
