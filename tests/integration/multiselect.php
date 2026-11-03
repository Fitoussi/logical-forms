<?php
/**
 * Multi-select provider and optional searchable Dropdown acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Database\Installer;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

global $wpdb;
$ms_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$ms_fixture = json_decode( file_get_contents( $ms_path ), true );
$ms_checks = [];
$ms_ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$ms_assert = static function ( $valid, $label ) use ( &$ms_checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$ms_checks[] = $label;
};
$ms_failure = null;
try {
	$ms_form = $ms_ok( API::get_form( $ms_fixture['form_id'] ) );
	$ms_added = $ms_ok( API::add_field( $ms_form['id'], [
		'type'     => 'multiselect',
		'settings' => [
			'label'    => 'Services',
			'help'     => 'Choose services.',
			'required' => true,
			'choices'  => $ms_form['definition']['fields'][1]['settings']['choices'],
			'defaults' => [ 'support', '0' ],
		],
	], [], $ms_form['version'] ) );
	$ms_id = $ms_added['field_id'];
	$ms_form = $ms_added['form'];
	$ms_added = $ms_ok( API::add_field( $ms_form['id'], [
		'type'     => 'multiselect',
		'settings' => [
			'label'    => 'Optional services',
			'defaults' => [ 'first', 'third' ],
			'enhanced' => false
		]
	], [], $ms_form['version'] ) );
	$ms_optional = $ms_added['field_id'];
	$ms_form = $ms_added['form'];
	$ms_added = $ms_ok( API::add_field( $ms_form['id'], [
		'type'     => 'select',
		'settings' => [
			'label'    => 'Searchable dropdown',
			'enhanced' => true,
			'defaults' => [ 'second' ]
		]
	], [], $ms_form['version'] ) );
	$ms_single = $ms_added['field_id'];
	$ms_form = $ms_added['form'];
	$ms_fixture['multiselect_id'] = $ms_id;
	$ms_fixture['native_multiselect_id'] = $ms_optional;
	$ms_fixture['enhanced_dropdown_id'] = $ms_single;
	file_put_contents( $ms_path, wp_json_encode( $ms_fixture ) );
	$ms_processor = new FieldOperations( Loader::fields() );
	$ms_field = $ms_form['definition']['fields'][ $ms_id ];
	$ms_provider = Loader::fields()->create( $ms_id, $ms_field );
	$ms_original = $ms_field;
	$ms_assert( 'string_list' === $ms_provider->definition()['value_type'] && true === $ms_field['settings']['enhanced'] && false === $ms_processor->prepare( [ 'type' => 'select' ] )['settings']['enhanced'], 'Multi-select defaults to enhanced lists; Dropdown defaults to native scalar values' );
	$ms_assert( [] === $ms_processor->prepare( [ 'type' => 'multiselect' ] )['settings']['defaults'], 'A new Multi-select has no implicit default selection' );
	$ms_assert( is_wp_error( $ms_processor->prepare( [
		'type'     => 'multiselect',
		'settings' => [ 'enhanced' => '1' ]
	] ) ), 'Enhanced control uses native boolean settings validation' );
	$ms_assert( [ 'support', '0' ] === $ms_provider->default_value() && [] === $ms_provider->empty_value(), 'Multiple initial defaults remain separate from an empty value' );
	$ms_result = $ms_ok( $ms_processor->process( $ms_field, [ 'support', '0', 'support', 'Été & +#?=%' ] ) );
	$ms_assert( [ '0', 'support', 'Été & +#?=%' ] === $ms_result['value'] && 3 === count( $ms_result['query_values'] ), 'Multi-select reuses exact set normalization and one descriptor per selection' );
	$ms_invalid = [ '', 'support', false, 0, null, [ 0 ], [ false ], [ null ], [ [ 'support' ] ], [ 'x' => 'support' ], [ 'forged' ], [ ' support' ], [ 'Support' ], [ '' ], [ "\xFF" ] ];

	foreach ( $ms_invalid as $ms_value ) {
		$ms_assert( is_wp_error( $ms_processor->process( $ms_field, $ms_value ) ), 'Wrong shapes or unknown selections fail shared validation' );
	}

	$ms_assert( is_wp_error( $ms_processor->process( $ms_field, [] ) ), 'Required Multi-select cannot substitute display defaults for an empty value' );
	$ms_html = $ms_ok( $ms_processor->render( $ms_id, $ms_field, '', [
		'initial'   => true,
		'id_prefix' => 'ms-qa'
	] ) );
	$ms_assert( str_contains( $ms_html, 'name="logical_forms[fields][' . $ms_id . '][]"' ) && str_contains( $ms_html, 'multiple="multiple"' ) && str_contains( $ms_html, 'size="4"' ) && 2 === substr_count( $ms_html, 'selected="selected"' ), 'Native select markup retains array transport and all selected defaults' );
	$ms_assert( str_contains( $ms_html, 'for="ms-qa-' . $ms_id . '"' ) && str_contains( $ms_html, 'data-choice-enhanced="true"' ) && ! str_contains( $ms_html, 'value=""' ), 'One associated native label and no artificial empty option for multiple selection' );
	$ms_html = $ms_ok( $ms_processor->render( $ms_id, $ms_field, [ 'design' ], [ 'error' => 'Test error' ] ) );
	$ms_assert( 1 === substr_count( $ms_html, 'selected="selected"' ) && str_contains( $ms_html, 'aria-invalid="true"' ), 'Multi-select error redisplay retains submitted selections' );
	$ms_html = $ms_ok( $ms_processor->render( $ms_optional, $ms_form['definition']['fields'][ $ms_optional ], [] ) );
	$ms_assert( ! str_contains( $ms_html, 'data-choice-enhanced="true"' ) && ! str_contains( $ms_html, 'selected="selected"' ), 'Enhanced off preserves empty native multiple-selection markup' );
	$ms_field_values = [
		1          => 'design',
		3          => 'Multi-select API QA',
		$ms_id     => [ 'support', '0', 'support' ],
		$ms_single => 'third'
	];
	$ms_options = [ 'request_key' => wp_generate_uuid4() ];
	$ms_entry = $ms_ok( API::create_entry( $ms_form['id'], $ms_field_values, $ms_form['version'], $ms_options ) );
	$ms_assert( [ '0', 'support' ] === API::get_entry( $ms_entry['id'] )['field_values'][ $ms_id ] && [] === $ms_entry['field_values'][ $ms_optional ] && 'third' === $ms_entry['field_values'][ $ms_single ], 'Entry API stores multi values as arrays, empty optional lists and Dropdown as a scalar' );
	$ms_field_values[ $ms_id ] = [ '0', 'support' ];
	$ms_assert( $ms_entry['id'] === $ms_ok( API::create_entry( $ms_form['id'], $ms_field_values, $ms_form['version'], $ms_options ) )['id'], 'Reordered deduplicated Multi-select API retries resolve to the same entry' );
	$ms_field_values[ $ms_id ] = [ 'design' ];
	$ms_assert( is_wp_error( API::create_entry( $ms_form['id'], $ms_field_values, $ms_form['version'], $ms_options ) ), 'Different selected sets conflict under an accepted request key' );
	$ms_assert( is_wp_error( API::create_entry( $ms_form['id'], [
		1 => 'design',
		3 => 'Missing multi'
	], $ms_form['version'] ) ), 'Omitted required Multi-select values fail validation' );
	$ms_updated = $ms_ok( API::update_entry( $ms_entry['id'], [ 'field_values' => [ $ms_optional => [ 'third', 'first' ] ] ], $ms_entry['version'], $ms_form['version'] ) );
	$ms_assert( [ 'first', 'third' ] === $ms_updated['field_values'][ $ms_optional ] && [ '0', 'support' ] === $ms_updated['field_values'][ $ms_id ], 'Partial value edits preserve untouched multiple selections' );
	$ms_cleared = $ms_ok( API::update_entry( $ms_updated['id'], [ 'field_values' => [ $ms_optional => [] ] ], $ms_updated['version'], $ms_form['version'] ) );
	$ms_assert( [] === $ms_cleared['field_values'][ $ms_optional ] && '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND field_id=%d', Installer::index_table(), $ms_entry['id'], $ms_optional ) ), 'Explicit empty optional lists clear their value and index rows' );
	$ms_assert( is_wp_error( API::update_entry( $ms_entry['id'], [ 'field_values' => [ $ms_optional => [] ] ], $ms_entry['version'], $ms_form['version'] ) ), 'Multiple-answer updates retain stale entry-version protection' );
	$ms_query = $ms_ok( API::query_entries( [
		'form_id'     => $ms_form['id'],
		'field_query' => [
			'relation' => 'OR',
			'clauses'  => [
				[
					'field'   => $ms_id,
					'compare' => '=',
					'value'   => 'support'
				],
				[
					'field'   => $ms_id,
					'compare' => '=',
					'value'   => '0'
				],
			],
		]
	] ) );
	$ms_assert( 1 === $ms_query['total'], 'Matching several selected-value index rows returns one entry' );
	$ms_assert( 'Customer support, Zero' === \LogicalForms\Loader::fields()->format( $ms_entry['field_values'][ $ms_id ], $ms_field ), 'Multiple selections format current choice labels in configured order' );
	$ms_confirmation = $ms_ok( ( new Confirmation( [
		'settings' => [
			'mode'    => 'message',
			'format'  => 'html',
			'message' => '<p>{field:' . $ms_id . '}</p>'
		],
	] ) )->prepare( $ms_entry, $ms_form ) );
	$ms_assert( '<p>Customer support, Zero</p>' === $ms_confirmation['message'], 'Confirmation merge tags support Multi-select arrays' );
	$ms_email = new Email();
	$ms_settings = $ms_email->defaults();
	$ms_settings['message'] = '{field:' . $ms_id . '}{all_fields}';
	$ms_payload = $ms_ok( ( new Email( [ 'settings' => $ms_settings ] ) )->prepare( $ms_entry, $ms_form ) );
	$ms_assert( str_contains( $ms_payload['message'], 'Customer support, Zero' ) && str_contains( $ms_payload['message'], '<th>Services</th>' ), 'Email payloads format Multi-select values without sending mail' );
	$ms_choices = $ms_field['settings']['choices'];
	array_splice( $ms_choices, 1, 1 );
	$ms_form = $ms_ok( API::update_field( $ms_form['id'], $ms_id, [
		'settings' => [
			'choices'  => $ms_choices,
			'defaults' => []
		],
	], $ms_form['version'] ) )['form'];
	$ms_assert( str_contains( \LogicalForms\Loader::fields()->format( $ms_entry['field_values'][ $ms_id ], $ms_form['definition']['fields'][ $ms_id ] ), 'support (unavailable choice)' ), 'Removed options stay visible in historical Multi-select values' );
	$ms_assert( is_wp_error( API::update_entry( $ms_cleared['id'], [ 'field_values' => [ $ms_id => [ 'support' ] ] ], $ms_cleared['version'], $ms_form['version'] ) ), 'Explicit edits cannot reintroduce removed selections' );
	$ms_untouched = $ms_ok( API::update_entry( $ms_cleared['id'], [ 'field_values' => [ 3 => 'Other edit' ] ], $ms_cleared['version'], $ms_form['version'] ) );
	$ms_assert( [ '0', 'support' ] === $ms_untouched['field_values'][ $ms_id ], 'Unrelated value edits preserve unavailable historical selections' );
	$ms_assert( is_wp_error( API::update_field( $ms_form['id'], $ms_id, [ 'settings' => [ 'enhanced' => false ] ], $ms_entry['form_version'] ) ), 'Presentation changes retain the form version guard' );
	$ms_form = $ms_ok( API::update_field( $ms_form['id'], $ms_id, [ 'settings' => $ms_original['settings'] ], $ms_form['version'] ) )['form'];
	$ms_form = $ms_ok( API::update_field( $ms_form['id'], $ms_id, [ 'settings' => [ 'enhanced' => false ] ], $ms_form['version'] ) )['form'];
	$ms_assert( [ '0', 'support' ] === API::get_entry( $ms_entry['id'] )['field_values'][ $ms_id ] && $ms_payload['message'] === $ms_ok( ( new Email( [ 'settings' => $ms_settings ] ) )->prepare( $ms_entry, $ms_form ) )['message'], 'Presentation-only changes preserve saved values and prepared output' );
	$ms_form = $ms_ok( API::update_field( $ms_form['id'], $ms_id, [ 'settings' => [ 'enhanced' => true ] ], $ms_form['version'] ) )['form'];
} catch ( Throwable $ms_error ) {
	$ms_failure = $ms_error;
} finally {
	file_put_contents( LFORMS_PATH . 'artifacts/multiselect/integration.json', wp_json_encode( [
		'checks'  => $ms_checks,
		'failure' => $ms_failure ? $ms_failure->getMessage() : null
	], JSON_PRETTY_PRINT ) );
}

if ( $ms_failure ) {
	throw $ms_failure;
}

echo count( $ms_checks ) . " Multi-select integration checks passed.\n";
