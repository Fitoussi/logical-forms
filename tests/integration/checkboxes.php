<?php
/**
 * List values across fields, entries, search, submission retries and output.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Tests\FieldOperations;
use LogicalForms\Fields\Values;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

global $wpdb;
$cb_fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$cb_fixture = json_decode( file_get_contents( $cb_fixture_path ), true );
$cb_form = API::get_form( $cb_fixture['form_id'] );
$cb_checks = [];
$cb_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$cb_assert = static function ( $result, $label ) use ( &$cb_checks ) {
	if ( ! $result ) {
		throw new RuntimeException( $label );
	}

	$cb_checks[] = $label;
};
$cb_failure = null;
try {
	$cb_form = $cb_ok( $cb_form );

	if ( isset( $cb_fixture['checkbox_id'] ) ) {
		throw new RuntimeException( 'Use a fresh fixture for checkbox acceptance.' );
	}

	$cb_added = $cb_ok( API::add_field( $cb_form['id'], [
		'type'     => 'checkboxes',
		'settings' => [
			'label'    => 'Services',
			'required' => true,
			'choices'  => $cb_form['definition']['fields'][1]['settings']['choices'],
			'defaults' => [ 'support', '0' ],
		],
	], [], $cb_form['version'] ) );
	$cb_id = $cb_added['field_id'];
	$cb_form = $cb_added['form'];
	$cb_added = $cb_ok( API::add_field( $cb_form['id'], [
		'type'     => 'checkboxes',
		'settings' => [
			'label'    => 'Optional services',
			'defaults' => [ 'first', 'third' ]
		],
	], [], $cb_form['version'] ) );
	$cb_optional = $cb_added['field_id'];
	$cb_form = $cb_added['form'];
	$cb_field = $cb_form['definition']['fields'][ $cb_id ];
	$cb_original = $cb_field;
	$cb_fixture['checkbox_id'] = $cb_id;
	$cb_fixture['optional_checkbox_id'] = $cb_optional;
	file_put_contents( $cb_fixture_path, wp_json_encode( $cb_fixture ) );
	$cb_processor = new FieldOperations( Loader::fields() );
	$cb_provider = Loader::fields()->create( $cb_id, $cb_field );
	$cb_assert( 'string_list' === $cb_provider->definition()['value_type'] && [ 'support', '0' ] === $cb_provider->default_value(), 'Checkboxes register a native list and several defaults through the Field API' );
	$cb_result = $cb_ok( $cb_processor->process( $cb_field, [ 'support', '0', 'design', '0' ], $cb_form ) );
	$cb_assert( [ '0', 'design', 'support' ] === $cb_result['value'] && 3 === count( $cb_result['query_values'] ), 'Selections deduplicate and sort exactly with one index descriptor each' );
	$cb_assert( 'Été & +#?=%' === $cb_ok( $cb_processor->process( $cb_field, [ 'Été & +#?=%' ], $cb_form ) )['value'][0], 'Unicode and punctuation round-trip without identity coercion' );
	$cb_invalid = [ '', 'support', 0, false, null, [ 0 ], [ false ], [ null ], [ [ 'support' ] ], [ 'a' => 'support' ], [ 'Support' ], [ ' support' ], [ '' ], [ 'forged' ] ];

	foreach ( $cb_invalid as $cb_value ) {
		$cb_assert( is_wp_error( $cb_processor->process( $cb_field, $cb_value, $cb_form ) ), 'Wrong shapes, coerced identities and unknown selections fail' );
	}

	$cb_assert( is_wp_error( $cb_processor->process( $cb_field, [], $cb_form ) ), 'Required checkbox groups reject empty arrays despite configured defaults' );
	$cb_bad = $cb_field;
	$cb_bad['settings']['defaults'] = [ 'support', 'forged' ];
	$cb_assert( is_wp_error( $cb_processor->prepare( $cb_bad ) ), 'Every default must exist among current choices' );
	$cb_bad['settings']['defaults'] = [ 'support', 'support' ];
	$cb_assert( [ 'support', 'support' ] === $cb_ok( $cb_processor->prepare( $cb_bad ) )['settings']['defaults'], 'Duplicate defaults retain the current settings contract during the refactor' );
	$cb_html = $cb_ok( $cb_processor->render( $cb_id, $cb_field, '', [
		'initial'   => true,
		'id_prefix' => 'cb-qa'
	] ) );
	$cb_assert( 2 === substr_count( $cb_html, 'checked="checked"' ) && str_contains( $cb_html, '<fieldset' ) && str_contains( $cb_html, '<legend' ) && str_contains( $cb_html, 'name="logical_forms[fields][' . $cb_id . '][]"' ), 'Initial accessible checkbox markup selects multiple defaults under one field ID' );
	$cb_assert( ! str_contains( $cb_html, 'required="required"' ), 'Group requiredness never requires every checkbox' );
	$cb_html = $cb_ok( $cb_processor->render( $cb_id, $cb_field, [ 'design' ], [
		'id_prefix' => 'cb-qa',
		'error'     => 'Test error'
	] ) );
	$cb_assert( 1 === substr_count( $cb_html, 'checked="checked"' ) && str_contains( $cb_html, 'aria-invalid="true"' ), 'Error redisplay retains submitted selections rather than defaults' );
	$cb_base = [
		1      => 'design',
		3      => 'Checkbox API QA',
		$cb_id => [ 'support', '0', 'support' ]
	];
	$cb_options = [ 'request_key' => wp_generate_uuid4() ];
	$cb_entry = $cb_ok( API::create_entry( $cb_form['id'], $cb_base, $cb_form['version'], $cb_options ) );
	$cb_assert( [ '0', 'support' ] === $cb_entry['field_values'][ $cb_id ] && [] === $cb_entry['field_values'][ $cb_optional ], 'Entry API stores arrays and missing optional checkbox values stay empty' );
	$cb_assert( $cb_entry['field_values'] === $cb_ok( API::get_entry( $cb_entry['id'] ) )['field_values'], 'Stored arrays decode without consulting current choices' );
	$cb_base[ $cb_id ] = [ '0', 'support' ];
	$cb_assert( $cb_entry['id'] === $cb_ok( API::create_entry( $cb_form['id'], $cb_base, $cb_form['version'], $cb_options ) )['id'], 'API retry identity ignores selection order and duplicate selections' );
	$cb_base[ $cb_id ] = [ 'design' ];
	$cb_assert( is_wp_error( API::create_entry( $cb_form['id'], $cb_base, $cb_form['version'], $cb_options ) ), 'A changed selection set conflicts under an accepted request key' );
	$cb_assert( is_wp_error( API::create_entry( $cb_form['id'], [
		1 => 'design',
		3 => 'Missing checkbox'
	], $cb_form['version'] ) ), 'Missing required checkboxes cannot borrow initial defaults' );
	$cb_base[ $cb_id ] = [ '0', 'support' ];
	$cb_query = $cb_ok( API::query_entries( [
		'form_id'     => $cb_form['id'],
		'field_query' => [
			'relation' => 'OR',
			'clauses'  => [
				[
					'field'   => $cb_id,
					'compare' => '=',
					'value'   => '0'
				],
				[
					'field'   => $cb_id,
					'compare' => '=',
					'value'   => 'support'
				],
			],
		],
	] ) );
	$cb_assert( 1 === $cb_query['total'], 'Several matching selection rows still return one entry' );
	$cb_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT ordinal,value_text FROM %i WHERE entry_id=%d AND field_id=%d ORDER BY ordinal', Installer::index_table(), $cb_entry['id'], $cb_id ), ARRAY_A );
	$cb_assert( [ '0', 'support' ] === array_column( $cb_rows, 'value_text' ) && [ '0', '1' ] === array_column( $cb_rows, 'ordinal' ), 'Index rows retain exact values and deterministic ordinals' );
	$cb_assert( is_wp_error( API::update_entry( $cb_entry['id'], [ 'field_values' => [ $cb_id => [ 'forged' ] ] ], $cb_entry['version'], $cb_form['version'] ) ), 'Answer patches validate every selection' );
	$cb_updated = $cb_ok( API::update_entry( $cb_entry['id'], [ 'field_values' => [ $cb_optional => [ 'third', 'first', 'first' ] ] ], $cb_entry['version'], $cb_form['version'] ) );
	$cb_assert( [ 'first', 'third' ] === $cb_updated['field_values'][ $cb_optional ] && $cb_entry['field_values'][ $cb_id ] === $cb_updated['field_values'][ $cb_id ], 'Partial updates preserve untouched lists and canonicalize edited selections' );
	$cb_assert( is_wp_error( API::update_entry( $cb_updated['id'], [ 'field_values' => [ $cb_optional => [] ] ], $cb_entry['version'], $cb_form['version'] ) ), 'List value edits retain entry version guards' );
	$cb_cleared = $cb_ok( API::update_entry( $cb_updated['id'], [ 'field_values' => [ $cb_optional => [] ] ], $cb_updated['version'], $cb_form['version'] ) );
	$cb_assert( [] === $cb_cleared['field_values'][ $cb_optional ] && '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND field_id=%d', Installer::index_table(), $cb_entry['id'], $cb_optional ) ), 'Explicit empty lists clear optional field_values and their search rows' );
	$cb_text = \LogicalForms\Loader::fields()->format( [ '0', 'support' ], $cb_field );
	$cb_assert( 'Customer support, Zero' === $cb_text && 'Customer support<br>Zero' === $cb_provider->format_value( [ '0', 'support' ], 'html' ), 'List formatting uses current choice order and labels for text and HTML' );
	$cb_confirmation = $cb_ok( ( new Confirmation( [
		'settings' => [
			'mode'    => 'message',
			'format'  => 'html',
			'message' => '<p>{field:' . $cb_id . '}</p>'
		],
	] ) )->prepare( $cb_entry, $cb_form ) );
	$cb_assert( '<p>Customer support, Zero</p>' === $cb_confirmation['message'], 'Confirmation merge tags format list values' );
	$cb_redirect = $cb_ok( ( new Confirmation( [
		'settings' => [
			'mode'             => 'redirect',
			'url'              => home_url( '/' ),
			'query_parameters' => 'services={field:' . $cb_id . '}'
		],
	] ) )->prepare( $cb_entry, $cb_form ) );
	parse_str( wp_parse_url( $cb_redirect['url'], PHP_URL_QUERY ), $cb_params );
	$cb_assert( $cb_text === $cb_params['services'], 'Redirect query tags encode formatted lists once' );
	$cb_email = new Email();
	$cb_email_settings = $cb_email->defaults();
	$cb_email_settings['message'] = '{field:' . $cb_id . '}{all_fields}';
	$cb_payload = $cb_ok( ( new Email( [ 'settings' => $cb_email_settings ] ) )->prepare( $cb_entry, $cb_form ) );
	$cb_assert( str_contains( $cb_payload['message'], $cb_text ) && str_contains( $cb_payload['message'], '<th>Services</th>' ), 'Individual and all-fields email tags prepare readable lists without sending mail' );
	$cb_raw_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::entries_table(), $cb_entry['id'] ), ARRAY_A );
	$cb_raw_row['field_values'] = '{"' . $cb_id . '":{"0":"support"}}';
	$cb_assert( is_wp_error( \LogicalForms\Entries\Storage::decode( $cb_raw_row ) ), 'Stored JSON objects cannot masquerade as native list values' );
	$cb_choices = $cb_field['settings']['choices'];
	$cb_choices[1]['label'] = 'Renamed support';
	$cb_form = $cb_ok( API::update_field( $cb_form['id'], $cb_id, [ 'settings' => [ 'choices' => $cb_choices ] ], $cb_form['version'] ) )['form'];
	$cb_assert( is_wp_error( API::update_entry( $cb_cleared['id'], [ 'field_values' => [ $cb_optional => [] ] ], $cb_cleared['version'], $cb_entry['form_version'] ) ), 'Answer edits retain current form version guards' );
	$cb_assert( $cb_entry['field_values'][ $cb_id ] === API::get_entry( $cb_entry['id'] )['field_values'][ $cb_id ] && 'Renamed support, Zero' === \LogicalForms\Loader::fields()->format( $cb_entry['field_values'][ $cb_id ], $cb_form['definition']['fields'][ $cb_id ] ), 'Label edits change display without rewriting historical lists' );
	array_splice( $cb_choices, 1, 1 );
	$cb_form = $cb_ok( API::update_field( $cb_form['id'], $cb_id, [
		'settings' => [
			'choices'  => $cb_choices,
			'defaults' => []
		],
	], $cb_form['version'] ) )['form'];
	$cb_assert( str_contains( \LogicalForms\Loader::fields()->format( $cb_entry['field_values'][ $cb_id ], $cb_form['definition']['fields'][ $cb_id ] ), 'support (unavailable choice)' ), 'Removed selections remain visible in historical values' );
	$cb_untouched = $cb_ok( API::update_entry( $cb_cleared['id'], [ 'field_values' => [ 3 => 'Unrelated change' ] ], $cb_cleared['version'], $cb_form['version'] ) );
	$cb_assert( $cb_entry['field_values'][ $cb_id ] === $cb_untouched['field_values'][ $cb_id ], 'Unrelated value edits preserve unavailable historical selections' );
	$cb_assert( is_wp_error( API::update_entry( $cb_untouched['id'], [ 'field_values' => [ $cb_id => [ 'support' ] ] ], $cb_untouched['version'], $cb_form['version'] ) ), 'Explicit historical value edits still require current choices' );
	$cb_form = $cb_ok( API::update_field( $cb_form['id'], $cb_id, [ 'settings' => $cb_original['settings'] ], $cb_form['version'] ) )['form'];
	$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$cb_request = $cb_ok( Browser::issue( $cb_form ) );
	$cb_request['complete'] = $cb_request['token'];
	$cb_request['website'] = '';
	$cb_submission = $cb_ok( Loader::submissions()->submit( $cb_request, $cb_base ) );
	$cb_base[ $cb_id ] = [ 'support', '0', 'support' ];
	$cb_assert( ! is_wp_error( Loader::submissions()->submit( $cb_request, $cb_base ) ), 'Accepted visitor retries recognize reordered repeated selections' );
	$cb_base[ $cb_id ] = [ 'design' ];
	$cb_assert( is_wp_error( Loader::submissions()->submit( $cb_request, $cb_base ) ), 'Visitor retry with a different selection set conflicts' );
	$cb_assert( '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND origin=%s AND field_values LIKE %s', Installer::entries_table(), $cb_form['id'], 'submission', '%Checkbox API QA%' ) ), 'Accepted visitor retries create only one entry' );
	$cb_large = array_fill( 0, 120000, 'support' );
	$cb_base[ $cb_id ] = $cb_large;
	$cb_assert( is_wp_error( API::create_entry( $cb_form['id'], $cb_base, $cb_form['version'] ) ) && is_wp_error( Loader::submissions()->submit( $cb_request, $cb_base ) ), 'Original oversized lists are rejected before duplicate reduction or replay' );
	$cb_assert( 0 === Values::bytes( [] ) && 3 === Values::bytes( [ '0', 'é' ] ), 'Resource accounting includes every list item byte' );
	$cb_current_user = get_current_user_id();
	wp_set_current_user( 0 );
	$cb_assert( is_wp_error( API::create_entry( $cb_form['id'], [], $cb_form['version'] ) ) && is_wp_error( API::get_entry( $cb_entry['id'] ) ), 'List support does not bypass protected entry API capabilities' );
	wp_set_current_user( $cb_current_user );
} catch ( Throwable $cb_error ) {
	$cb_failure = $cb_error;
} finally {
	wp_set_current_user( $cb_fixture['user'] );
	wp_mkdir_p( LFORMS_PATH . 'artifacts/checkboxes' );
	file_put_contents( LFORMS_PATH . 'artifacts/checkboxes/integration.json', wp_json_encode( [
		'checks'  => $cb_checks,
		'failure' => $cb_failure ? $cb_failure->getMessage() : null
	], JSON_PRETTY_PRINT ) );
}

if ( $cb_failure ) {
	throw $cb_failure;
}

echo count( $cb_checks ) . " checkbox integration checks passed.\n";
