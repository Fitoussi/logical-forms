<?php
/**
 * Structured Name values, configuration, persistence and rendering acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;
use LogicalForms\Fields\Name;
use LogicalForms\Fields\Values;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\Providers\Email;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $fixture_path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$added = isset( $fixture['name_id'] ) ? null : $ok( API::add_field( $form['id'], [ 'type' => 'name' ], [], $form['version'] ) );
$id = $fixture['name_id'] ?? $added['field_id'];
$form = $added['form'] ?? $form;
$fixture['name_id'] = $id;
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
$field = $ok( Loader::fields()->create( $id, $form['definition']['fields'][ $id ] ) );
$inputs = $field->get_setting( 'inputs' );
$assert( $field instanceof Name && 'object' === $field->definition()['value_type'], 'Name is one configured Field with a native object value' );
$assert( [ 'first', 'middle', 'last' ] === array_column( $inputs, 'key' ) && ! $inputs[1]['enabled'], 'First and Last are enabled; stable Middle identity is retained' );
$assert( ! $field->get_setting( 'required' ) && $field->empty_value() === $field->default_value(), 'New Name inputs are optional with separate empty and display-default semantics' );
ob_start();
$field->render_builder_settings( new \LogicalForms\Admin\Dashboard\UI\Controls( [ 'prefix' => 'name-qa' ] ) );
$editor = ob_get_clean();
$assert( ! str_contains( $editor, 'data-setting-key="required"' ) && str_contains( $editor, 'data-name-inputs-editor' ), 'Builder has the shared custom editor and no duplicate parent Required setting' );
$value = [
	'first' => 'Ada',
	'last'  => 'Lovelace'
];
$result = $ok( $field->process( $value, $form ) );
$assert( [
	'first'  => 'Ada',
	'middle' => '',
	'last'   => 'Lovelace'
] === $result['value'] && 3 === count( $result['query_values'] ), 'Name normalizes missing parts and produces full plus named projections' );
$invalid = [ 'Ada', [ 'other' => 'Ada' ], [ 'first' => null ], [ 'first' => [] ], [ 'first' => false ], [ 'middle' => 'Hidden' ], [ 'Ada', 'Lovelace' ] ];

foreach ( $invalid as $candidate ) {
	$assert( is_wp_error( $field->process( $candidate, $form ) ), 'Wrong shapes, unknown keys and disabled input content fail provider validation' );
}

$inputs[0]['required'] = true;
$inputs[0]['placeholder'] = 'Given name';
$inputs[0]['default'] = 'Initial';
$inputs[0]['description'] = 'Your given name.';
$updated = $ok( API::update_field( $form['id'], $id, [ 'settings' => [ 'inputs' => $inputs ] ], $form['version'] ) );
$form = $updated['form'];
$field = $ok( Loader::fields()->create( $id, $form['definition']['fields'][ $id ] ) );
$error = $field->process( $field->empty_value(), $form );
$assert( true === $field->get_setting( 'required' ) && isset( $error->get_error_data()['inputs']['first'] ), 'Required input settings derive the group marker and produce specific input errors' );
$assert( 'Initial' === $field->default_value()['first'] && is_wp_error( $field->process( [], $form ) ), 'Display defaults never replace a missing required submitted input' );
$assert( is_wp_error( $field->process( [ 'first' => str_repeat( 'é', 256 ) ], $form ) ), 'Name limits each input by Unicode character count' );
$assert( 'Ada' === $ok( $field->process( [ 'first' => '<b>Ada</b>' ], $form ) )['value']['first'], 'Name uses normal text sanitization without spelling restrictions' );
$html = $field->render( $value, [ 'id_prefix' => 'logical-forms-' . $form['id'] ] );
$assert( str_contains( $html, 'name="logical_forms[fields][' . $id . '][first]"' ) && ! str_contains( $html, '[middle]' ), 'Frontend names carry one field ID and only enabled named parts' );
$assert( str_contains( $html, '<fieldset' ) && str_contains( $html, '<legend' ) && str_contains( $html, 'autocomplete="given-name"' ) && str_contains( $html, '-first-description' ), 'Name has semantic group markup, labels, autocomplete and described input text' );
$bad_inputs = $inputs;
$bad_inputs[1]['key'] = 'first';
$assert( is_wp_error( API::update_field( $form['id'], $id, [ 'settings' => [ 'inputs' => $bad_inputs ] ], $form['version'] ) ), 'Duplicate configured input identities are rejected without a write' );
$bad_inputs = $inputs;

foreach ( $bad_inputs as &$input ) {
	$input['enabled'] = false;
}

unset( $input );
$assert( is_wp_error( API::update_field( $form['id'], $id, [ 'settings' => [ 'inputs' => $bad_inputs ] ], $form['version'] ) ), 'At least one Name input must stay enabled' );
$options = [ 'request_key' => wp_generate_uuid4() ];
$values = [
	1   => 'design',
	2   => '0',
	3   => 'Name QA',
	$id => $value
];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
$assert( $result['value'] === API::get_entry( $entry['id'] )['field_values'][ $id ], 'Entry storage round-trips a native Name map through JSON' );
$values[ $id ] = [
	'last'  => 'Lovelace',
	'first' => 'Ada'
];
$assert( $entry['id'] === $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) )['id'], 'Map-key permutations identify the same accepted API retry' );
$values[ $id ]['first'] = 'Grace';
$assert( is_wp_error( API::create_entry( $form['id'], $values, $form['version'], $options ) ), 'A changed part conflicts under an accepted request key' );
$assert( 'Ada Lovelace' === Resolver::value( 'field:' . $id, $entry, $form ) && 'Ada' === Resolver::value( 'field:' . $id . '.first', $entry, $form ), 'Whole and named-input merge tags share configured formatting' );
$assert( '{field:' . $id . '.unknown}' === Resolver::value( 'field:' . $id . '.unknown', $entry, $form ) && '' === Resolver::value( 'field:999999.first', $entry, $form ), 'Unknown input tags stay literal and deleted field references render empty' );
$confirmation = $ok( ( new Confirmation( [
	'settings' => [
		'mode'    => 'message',
		'format'  => 'html',
		'message' => '<p>{field:' . $id . '.first}</p>',
	],
] ) )->prepare( $entry, $form ) );
$assert( '<p>Ada</p>' === $confirmation['message'], 'Confirmation HTML expands input tags after field formatting' );
$redirect = $ok( ( new Confirmation( [
	'settings' => [
		'mode'             => 'redirect',
		'url'              => 'https://example.com/thanks/#done',
		'query_parameters' => 'name={field:' . $id . '.last}',
	],
] ) )->prepare( $entry, $form ) );
$assert( 'https://example.com/thanks/?name=Lovelace#done' === $redirect['url'], 'Redirect query parameters expand structured parts without losing fragments' );
$email_settings = ( new Email() )->defaults();
$email_settings['message'] = '{field:' . $id . '.first}{all_fields}';
$payload = $ok( ( new Email( [ 'settings' => $email_settings ] ) )->prepare( $entry, $form ) );
$assert( str_contains( $payload['message'], 'Ada Lovelace' ) && str_contains( $payload['message'], 'Ada' ), 'Frozen email and all_fields formatting support structured values without sending mail' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'     => $id,
				'component' => 'last',
				'compare'   => '=',
				'value'     => 'Lovelace',
			],
		],
	],
] ) );
$assert( 1 === $query['total'], 'Existing query API searches a named input projection' );
$updated_entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $id => [ 'first' => 'Grace' ] ] ], $entry['version'], $form['version'] ) );
$assert( '' === $updated_entry['field_values'][ $id ]['last'] && 'Name QA' === $updated_entry['field_values'][3], 'Field-level updates replace the supplied Name map and retain untouched fields' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $id => $value ] ], $entry['version'], $form['version'] ) ), 'Structured updates retain entry-version protection' );
$assert( is_wp_error( API::update_entry( $updated_entry['id'], [ 'field_values' => [ $id => $value ] ], $updated_entry['version'], $form['version'] - 1 ) ), 'Structured updates retain form-version protection' );
$tree = [
	'coordinates' => [
		'lat' => 1.5,
		'lng' => -2
	],
	'valid'       => true,
	'nothing'     => null,
	'items'       => [ 'b', 'a', 'a' ]
];
$assert( Values::matches( $tree, 'object' ) && ! Values::valid( [ 'node' => new stdClass() ] ), 'Generic structured values retain native JSON leaves and reject PHP objects' );
$assert( [ 'b', 'a', 'a' ] === Values::fingerprint( $tree )['items'] && [ 'a', 'b' ] === Values::fingerprint( [ 'b', 'a', 'a' ] ), 'Map fingerprints preserve nested list order while existing selection-set semantics stay unchanged' );
$assert( ! Values::matches( $tree, 'string_list' ) && ! Values::matches( [ 'a' ], 'object' ), 'Declared scalar, selection and object shapes remain distinct' );
$assert( str_contains( Values::text( $tree ), 'coordinates' ) && ! str_contains( Values::text( $tree ), 'Array' ), 'Missing providers have a readable JSON fallback' );
$inputs = [ $inputs[2], $inputs[0], $inputs[1] ];
$form = $ok( API::update_field( $form['id'], $id, [ 'settings' => [ 'inputs' => $inputs ] ], $form['version'] ) )['form'];
$field = $ok( Loader::fields()->create( $id, $form['definition']['fields'][ $id ] ) );
$assert( 'Lovelace Ada' === $field->format_value( $entry['field_values'][ $id ] ) && 'Ada Lovelace' === $field->get_query_values( $entry['field_values'][ $id ] )[0]['value'], 'Configured order controls display while full-search projection stays canonical' );
$assert( [ 'last', 'first', 'middle' ] === array_keys( $field->get_inputs() ), 'Saved input order survives a fresh configured instance' );
$fixture['name_id'] = $id;
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
file_put_contents( LFORMS_PATH . 'artifacts/name-field/integration.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Name/structured-value checks passed.\n";
