<?php
/**
 * Section, Consent, Slider and Rating contracts on disposable local fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Loader;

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
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$registry = Loader::fields();
$types = [ 'section', 'consent', 'slider', 'rating' ];
$fields = [];

foreach ( $types as $type ) {
	$fields[ $type ] = $ok( $registry->create( 1, [ 'type' => $type ] ) );
	$assert( $fields[ $type ]->supports_builder_settings(), $type . ' has standard PHP-rendered settings' );
}

$assert( [] === $registry->errors(), 'All providers register without errors' );
$section = $fields['section'];
$assert( $section->is_display_only() && [] === $section->get_condition_inputs(), 'Section is presentation-only and cannot be a value source' );
$assert( is_wp_error( $section->process( 'forged' ) ) && [] === $section->get_query_values( '' ), 'Section rejects direct values and creates no projections' );
$section_html = $ok( $section->render( '', [ 'id_prefix' => 'logical-forms-qa' ] ) );
$assert( str_contains( $section_html, '<h3' ) && ! str_contains( $section_html, 'name=' ) && ! str_contains( $section_html, '<label' ), 'Section renders heading/description/divider without fake controls' );
$consent = $fields['consent'];
$assert( '' === $consent->default_value() && $consent->get_setting( 'required' ), 'Consent starts unchecked and Required by default' );
$assert( is_wp_error( $consent->process( '' ) ) && true === $ok( $consent->process( '1' ) )['value']['accepted'], 'Required Consent needs explicit acceptance' );
$invalid_consent = [ 'yes', 'on', '0', 'true', 1, true, [], [ '1' ], ' 1 ' ];

foreach ( $invalid_consent as $raw ) {
	$assert( is_wp_error( $consent->process( $raw ) ), 'Consent rejects forged value/shape ' . wp_json_encode( $raw ) );
}

$optional = $ok( $registry->create( 1, [
	'type'     => 'consent',
	'settings' => [ 'required' => false ]
] ) );
$assert( false === $ok( $optional->process( '' ) )['value']['accepted'] && 'Not accepted' === $optional->format_value( '' ), 'Optional Consent stores an unchecked value explicitly' );
$consent = $ok( $registry->create( 1, [
	'type'     => 'consent',
	'settings' => [ 'agreement' => 'Read <a href="https://example.com/terms" onclick="bad()">terms</a><script>bad()</script><input name="evil"> [qa_never]' ]
] ) );
$html = $ok( $consent->render( '', [
	'id_prefix' => 'logical-forms-qa',
	'initial'   => true
] ) );
$assert( str_contains( $html, 'href="https://example.com/terms"' ) && ! str_contains( $html, 'onclick' ) && ! str_contains( $html, '<script' ) && ! str_contains( $html, 'name="evil"' ), 'Consent preserves safe links and strips executable/form HTML' );
$assert( str_contains( $html, '[qa_never]' ) && ! str_contains( $html, 'checked=' ) && str_contains( $html, '<fieldset' ), 'Agreement is literal and renders an accessible unchecked checkbox group' );
$assert( is_wp_error( $registry->create( 1, [
	'type'     => 'consent',
	'settings' => [ 'agreement' => '<strong></strong>' ]
] ) ), 'Consent rejects formatting-only agreement text' );
$assert( 'choice' === $consent->get_condition_inputs()['']['type'] && '1' === $consent->get_condition_inputs()['']['choices'][0]['value'], 'Consent exposes a stable accepted choice to conditions' );
$slider = $fields['slider'];
$assert( '0' === $slider->default_value() && '0' === $ok( $slider->process( '0' ) )['value'], 'Slider starts at zero and retains zero as a real value' );
$invalid_slider = [ '', '-1', '101', '0.5', '1e1', [], true ];

foreach ( $invalid_slider as $raw ) {
	$assert( is_wp_error( $slider->process( $raw ) ), 'Slider validates missing/bounds/step/shape ' . wp_json_encode( $raw ) );
}

$slider = $ok( $registry->create( 1, [
	'type'     => 'slider',
	'settings' => [
		'min'     => '-1.5',
		'max'     => '2.5',
		'step'    => '0.5',
		'default' => '0'
	]
] ) );
$assert( '1.5' === $ok( $slider->process( '01.500' ) )['value'] && is_wp_error( $slider->process( '0.1' ) ), 'Slider shares exact decimal normalization and step checks' );
$bad_settings = [ [ 'min' => '' ], [ 'max' => '0' ], [ 'step' => 'any' ], [ 'step' => '0' ], [ 'default' => '101' ], [ 'step' => '0.0000001' ] ];

foreach ( $bad_settings as $settings ) {
	$assert( is_wp_error( $registry->create( 1, [
		'type'     => 'slider',
		'settings' => $settings
	] ) ), 'Reject unusable native slider settings ' . wp_json_encode( $settings ) );
}

$html = $ok( $slider->render( '1.5', [ 'id_prefix' => 'logical-forms-qa' ] ) );
$assert( str_contains( $html, 'type="range"' ) && str_contains( $html, '<output' ) && ! str_contains( $html, 'style=' ), 'Slider uses native range/output and class-based styling' );
$rating = $fields['rating'];
$assert( '' === $rating->default_value() && '' === $ok( $rating->process( '' ) )['value'], 'Optional Rating starts empty without awarding a score' );
$assert( '3' === $ok( $rating->process( '03.0' ) )['value'] && 'number' === $ok( $rating->process( '5' ) )['query_values'][0]['kind'], 'Rating stores a canonical numeric string with numeric indexing' );
$invalid_rating = [ '0', '6', '2.5', '-1', [], 3, true ];

foreach ( $invalid_rating as $raw ) {
	$assert( is_wp_error( $rating->process( $raw ) ), 'Rating rejects out-of-scale/fraction/shape ' . wp_json_encode( $raw ) );
}

$required_rating = $ok( $registry->create( 1, [
	'type'     => 'rating',
	'settings' => [ 'required' => true ]
] ) );
$assert( is_wp_error( $required_rating->process( '' ) ), 'Required Rating rejects an empty selection in PHP' );
$assert( is_wp_error( $registry->create( 1, [
	'type'     => 'rating',
	'settings' => [ 'scale' => '11' ]
] ) ), 'Rating scale is bounded by available choices' );
$html = $ok( $rating->render( '3', [ 'id_prefix' => 'logical-forms-qa' ] ) );
$assert( 5 === substr_count( $html, 'type="radio"' ) && str_contains( $html, '3 out of 5' ) && str_contains( $html, '<fieldset' ), 'Rating uses native labeled radios with a shared legend' );
$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $fixture['title'] === $form['title'], 'Owned fixture identity verified before writes' );
$ids = [];
$specs = [
	'consent' => [
		'label'     => 'Terms agreement',
		'agreement' => 'I accept <a href="https://example.com/terms">the terms</a>.'
	],
	'section' => [
		'label' => 'Details section',
		'help'  => 'Tell us more.'
	],
	'slider'  => [
		'label'   => 'Budget slider',
		'min'     => '-1.5',
		'max'     => '2.5',
		'step'    => '0.5',
		'default' => '0'
	],
	'rating'  => [ 'label' => 'Experience rating' ],
];

foreach ( $specs as $type => $settings ) {
	if ( isset( $fixture['basic_fields'][ $type ] ) ) {
		$ids[ $type ] = $fixture['basic_fields'][ $type ];
		continue;
	}

	$added = $ok( API::add_field( $form['id'], [
		'type'     => $type,
		'settings' => $settings
	], [], $form['version'] ) );
	$ids[ $type ] = $added['field_id'];
	$form = $added['form'];
}

$logic = Conditions::defaults();
$logic['enabled'] = true;
$logic['rules'] = [
	[
		'field'    => $ids['consent'],
		'input'    => '',
		'operator' => 'is',
		'value'    => '1',
	],
];
$form = $ok( API::update_field( $form['id'], $ids['section'], [ 'conditional_logic' => $logic ], $form['version'] ) )['form'];
$logic['rules'] = [
	[
		'field'    => 3,
		'input'    => '',
		'operator' => 'is',
		'value'    => 'show',
	],
];
$form = $ok( API::update_field( $form['id'], $ids['slider'], [ 'conditional_logic' => $logic ], $form['version'] ) )['form'];
$fixture['basic_fields'] = $ids;
file_put_contents( $path, wp_json_encode( $fixture ) );
$values = [
	1               => 'design',
	3               => 'show',
	$ids['consent'] => '1',
	$ids['slider']  => '1.5',
	$ids['rating']  => '4'
];
$prepared = $ok( FieldValues::prepare( $registry, $values + [ $ids['section'] => 'forged' ], $form, false, true ) );
$assert( ! isset( $prepared['field_values'][ $ids['section'] ] ), 'Browser ignores forged Section input' );
$instances = [];

foreach ( $form['definition']['fields'] as $id => $data ) {
	$instances[ $id ] = $ok( $registry->create( $id, $data ) );
}

$resolved = $ok( Conditions::resolve( $instances, $values, $form ) );
$assert( $resolved['visibility'][ $ids['section'] ], 'PHP evaluates a Section target against explicit Consent acceptance' );
$inactive = $values;
$inactive[3] = 'other';
$inactive[ $ids['slider'] ] = 'malformed';
$prepared = $ok( FieldValues::prepare( $registry, $inactive, $form, false, true ) );
$assert( ! isset( $prepared['field_values'][ $ids['slider'] ] ), 'PHP skips validation/storage for a conditionally inactive slider' );
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$assert( ! isset( $entry['field_values'][ $ids['section'] ] ) && '1' === $entry['field_values'][ $ids['consent'] ] && '4' === $entry['field_values'][ $ids['rating'] ], 'Entry API stores only acceptance and numeric values' );
$assert( 'Accepted' === LogicalForms\MergeTags\Resolver::value( 'field:' . $ids['consent'], $entry, $form ) && '4' === LogicalForms\MergeTags\Resolver::value( 'field:' . $ids['rating'], $entry, $form ), 'Existing merge tags use acceptance and numeric formatters' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => $ids['slider'],
				'type'    => 'number',
				'compare' => '>',
				'value'   => '1',
			],
		],
	],
] ) );
$assert( $query['total'] >= 1 && in_array( $entry['id'], array_column( $query['items'], 'id' ), true ), 'Slider queries compare numbers through the existing numeric index' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $ids['rating'] => '9' ] ], $entry['version'], $form['version'] ) ), 'Entry editing validates the current rating scale' );
$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $ids['rating'] => '2' ] ], $entry['version'], $form['version'] ) );
$assert( '2' === $entry['field_values'][ $ids['rating'] ], 'Versioned Entry API can update a valid rating' );
$assert( is_wp_error( API::update_field( $form['id'], $ids['rating'], [ 'settings' => [ 'scale' => '10' ] ], $form['version'] - 1 ) ), 'Field API retains version-conflict protection' );
$entry = $ok( API::trash_entry( $entry['id'], $entry['version'] ) );
$ok( API::delete_entry( $entry['id'], $entry['version'] ) );
file_put_contents( LFORMS_PATH . 'artifacts/basic-field-batch/php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " basic-field PHP checks passed.\n";
