<?php
/**
 * Checkbox extension boundaries, resource limits and confirmed field cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

global $wpdb;
$ce_fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$ce_checks = [];
$ce_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$ce_assert = static function ( $valid, $label ) use ( &$ce_checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$ce_checks[] = $label;
};
$ce_processor = new FieldOperations( Loader::fields() );
$ce_form = $ce_ok( API::get_form( $ce_fixture['form_id'] ) );
$ce_id = $ce_fixture['checkbox_id'];
$ce_field = $ce_form['definition']['fields'][ $ce_id ];
$ce_seen = null;
$ce_hook = static function ( $result, $value, $field, $form, $context ) use ( &$ce_seen, $ce_id ) {
	if ( $context['field_id'] !== $ce_id ) {
		return $result;
	}

	$ce_seen = [ $value, $field['type'], $form['id'], $context['field_id'] ];
	return new WP_Error( 'cb_business_rule', 'Fixture business rule' );
};
add_filter( 'logical_forms_field_validation', $ce_hook, 10, 5 );
try {
	$ce_result = FieldValues::prepare( Loader::fields(), [
		1      => 'design',
		3      => 'Checkbox hooks',
		$ce_id => [ 'support', '0', 'support' ]
	], $ce_form );
	$ce_assert( is_wp_error( $ce_result ) && 'cb_business_rule' === $ce_result->get_error_data()['fields'][ $ce_id ]['code'] && [ [ '0', 'support' ], 'checkboxes', $ce_form['id'], $ce_id ] === $ce_seen, 'Shared validation hooks receive canonical arrays and can reject them' );
} finally {
	remove_filter( 'logical_forms_field_validation', $ce_hook, 10 );
}

$ce_attributes = static function ( $attributes ) {
	$attributes['value'] = 'forged';
	$attributes['required'] = true;
	$attributes['onchange'] = 'alert(1)';
	$attributes['data-extension'] = 'safe';
	return $attributes;
};
add_filter( 'logical_forms_choice_attributes', $ce_attributes );
try {
	$ce_html = $ce_ok( $ce_processor->render( $ce_id, $ce_field, [ '0' ] ) );
	$ce_assert( ! str_contains( $ce_html, 'forged' ) && ! str_contains( $ce_html, 'required="required"' ) && ! str_contains( $ce_html, 'onchange' ) && str_contains( $ce_html, 'data-extension="safe"' ), 'Choice hooks cannot overwrite checkbox identity or unsafe attributes' );
} finally {
	remove_filter( 'logical_forms_choice_attributes', $ce_attributes );
}

$ce_large = $ce_field;
$ce_large['settings']['choices'] = [];
$ce_large['settings']['defaults'] = [];
$ce_values = [];

for ( $ce_number = 0; $ce_number < 1000; ++$ce_number ) {
	$ce_value = 'value-' . str_pad( (string) $ce_number, 4, '0', STR_PAD_LEFT );
	$ce_large['settings']['choices'][] = [
		'label' => 'Choice ' . $ce_number,
		'value' => $ce_value
	];
	$ce_values[] = $ce_value;
}

$ce_large_form = $ce_form;
$ce_large_form['definition']['fields'] = [
	9001 => $ce_large,
	9002 => $ce_large,
];
$ce_assert( ! is_wp_error( FieldValues::prepare( Loader::fields(), [
	9001 => $ce_values,
	9002 => $ce_values,
], $ce_large_form ) ), 'Two valid selection lists at the existing 2000-descriptor bound are accepted' );
$ce_large_form['definition']['fields'][9003] = $ce_field;
$ce_assert( is_wp_error( FieldValues::prepare( Loader::fields(), [
	9001 => $ce_values,
	9002 => $ce_values,
	9003 => [ '0' ],
], $ce_large_form ) ), 'A combined selection list exceeding the descriptor bound fails without truncation' );
$ce_large_form['definition']['fields'] = [ $ce_id => $ce_large ];
$ce_large_form['definition']['fields'][ $ce_id ]['settings']['choices'][] = [
	'label' => 'Over limit',
	'value' => 'value-over-limit'
];
$ce_values[] = 'value-over-limit';
$ce_assert( is_wp_error( FieldValues::prepare( Loader::fields(), [ $ce_id => $ce_values ], $ce_large_form ) ), 'A choice setting exceeding the existing 1000-item JSON bound fails without truncation' );
$ce_display = new \LogicalForms\Admin\Entries\Display( Loader::fields() );
$ce_html = $ce_display->value( [ 'support', '0' ], $ce_field, [], $ce_form, [] );
$ce_assert( 'Customer support<br>Zero' === $ce_html, 'Entry display formats native lists using escaped provider labels' );
$ce_field['type'] = 'fixture_unavailable';
$ce_html = $ce_display->value( [ 'support', '<unsafe>' ], $ce_field, [], $ce_form, [] );
$ce_assert( str_contains( $ce_html, 'support, &lt;unsafe&gt;' ) && ! str_contains( $ce_html, '<unsafe>' ), 'Unavailable providers retain escaped raw list values in entry display' );
$ce_added = $ce_ok( API::add_field( $ce_form['id'], [ 'type' => 'checkboxes' ], [], $ce_form['version'] ) );
$ce_temporary = $ce_added['field_id'];
$ce_form = $ce_added['form'];
$ce_entry = $ce_ok( API::create_entry( $ce_form['id'], [
	1             => 'design',
	3             => 'Checkbox cleanup QA',
	$ce_id        => [ '0' ],
	$ce_temporary => [ 'first', 'third' ]
], $ce_form['version'], [ 'is_test' => true ] ) );
$ce_denied = API::delete_field( $ce_form['id'], $ce_temporary, $ce_form['version'] );
$ce_assert( is_wp_error( $ce_denied ) && 'logical_forms_field_deletion_confirmation' === $ce_denied->get_error_code() && $ce_entry['field_values'] === API::get_entry( $ce_entry['id'] )['field_values'], 'Whole-field deletion still requires approval and preserves list values on rejection' );
$ce_ok( API::delete_field( $ce_form['id'], $ce_temporary, $ce_form['version'], [ 'confirm_delete_fields' => [ $ce_temporary ] ] ) );
$ce_after = $ce_ok( API::get_entry( $ce_entry['id'] ) );
$ce_assert( ! array_key_exists( $ce_temporary, $ce_after['field_values'] ) && [ '0' ] === $ce_after['field_values'][ $ce_id ], 'Confirmed whole-field deletion removes only that checkbox value' );
$ce_assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND field_id=%d', Installer::index_table(), $ce_entry['id'], $ce_temporary ) ), 'Confirmed whole-field deletion removes every selection index row' );
file_put_contents( LFORMS_PATH . 'artifacts/checkboxes/edges.json', wp_json_encode( [ 'checks' => $ce_checks ], JSON_PRETTY_PRINT ) );
echo count( $ce_checks ) . " checkbox edge checks passed.\n";
