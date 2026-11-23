<?php
/**
 * Temporal field contracts, paired parser vectors and owned end-to-end fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Temporal;
use LogicalForms\Submissions\Browser;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) && 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$registry = Loader::fields();
$assert( [] === $registry->errors() && $registry->get( 'date' ) && $registry->get( 'time' ), 'Date and Time register from Pro with the existing settings contract' );
$vectors = [
	[ 'date', 'Y-m-d', '2028-02-29', '2028-02-29' ],
	[ 'date', 'Y-m-d', '1900-02-29', null ],
	[ 'date', 'Y-m-d', '2000-02-29', '2000-02-29' ],
	[ 'date', 'Y-m-d', '2100-02-29', null ],
	[ 'date', 'Y-m-d', '0001-01-01', '0001-01-01' ],
	[ 'date', 'Y-m-d', '9999-12-31', '9999-12-31' ],
	[ 'date', 'Y-m-d', '0000-01-01', null ],
	[ 'date', 'Y-m-d', '10000-01-01', null ],
	[ 'date', 'Y-m-d', '2026-02-30', null ],
	[ 'date', 'Y-m-d', '2026-13-01', null ],
	[ 'date', 'Y-m-d', '2026-01-00', null ],
	[ 'date', 'Y-m-d', '2026-1-2', '2026-01-02' ],
	[ 'date', 'm/d/Y', '2/29/2028', '2028-02-29' ],
	[ 'date', 'd/m/Y', '29/2/2028', '2028-02-29' ],
	[ 'date', 'm/d/Y', '03/04/2026', '2026-03-04' ],
	[ 'date', 'd/m/Y', '03/04/2026', '2026-04-03' ],
	[ 'date', 'Y-m-d', '03/04/2026', null ],
	[ 'date', 'm/d/Y', '31/12/2026', null ],
	[ 'date', 'Y-m-d', " \t2026-10-30\r", '2026-10-30' ],
	[ 'date', 'Y-m-d', "\x0c2026-10-30", null ],
	[ 'date', 'Y-m-d', '2026-10-30T00:00Z', null ],
	[ 'date', 'Y-m-d', '2026-10-30junk', null ],
	[ 'date', 'Y-m-d', '', '' ],
	[ 'date', 'Y-m-d', [], null ],
	[ 'time', 'H:i', '00:00', '00:00' ],
	[ 'time', 'H:i', '23:59', '23:59' ],
	[ 'time', 'H:i', '24:00', null ],
	[ 'time', 'H:i', '12:60', null ],
	[ 'time', 'H:i', '1:05', '01:05' ],
	[ 'time', 'g:i A', '12:00 AM', '00:00' ],
	[ 'time', 'g:i A', '12:00 PM', '12:00' ],
	[ 'time', 'g:i A', '1:30 pm', '13:30' ],
	[ 'time', 'g:i A', '13:30', '13:30' ],
	[ 'time', 'g:i A', '00:30 AM', null ],
	[ 'time', 'g:i A', '13:30 PM', null ],
	[ 'time', 'H:i', '1:30 PM', null ],
	[ 'time', 'H:i', '12:00:00', null ],
	[ 'time', 'H:i', '12:00+02:00', null ],
	[ 'time', 'H:i', '', '' ],
	[ 'time', 'H:i', true, null ],
];

foreach ( $vectors as $vector ) {
	list( $type, $format, $raw, $expected ) = $vector;
	$result = 'date' === $type ? Temporal::date( $raw, $format ) : Temporal::time( $raw, $format );
	$assert( $result === $expected, 'Strict parser: ' . wp_json_encode( $vector ) );
}

file_put_contents( javascript_fixture_path( 'artifacts/date-time/parser-vectors.json' ), wp_json_encode( $vectors, JSON_PRETTY_PRINT ) );

if ( defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	return;
}

$date = $ok( $registry->create( 4, [
	'type'     => 'date',
	'settings' => [
		'format'  => 'm/d/Y',
		'min'     => '2024-01-01',
		'max'     => '2030-12-31',
		'default' => '2028-02-29'
	],
] ) );
$time = $ok( $registry->create( 5, [
	'type'     => 'time',
	'settings' => [
		'format'      => 'g:i A',
		'input_style' => 'picker',
		'min'         => '09:15',
		'max'         => '17:00',
		'interval'    => '30',
		'default'     => '13:45'
	],
] ) );
$assert( '2028-02-29' === $date->default_value() && '13:45' === $time->default_value(), 'Defaults stay canonical rather than acquiring timestamps' );
$assert( '02/29/2028' === $date->format_value( '2028-02-29' ) && '1:45 PM' === $time->format_value( '13:45' ), 'Historical formatting is independent of current range validation' );
$assert( is_wp_error( $date->process( '01/01/2031' ) ) && is_wp_error( $time->process( '9:30 AM' ) ), 'Bounds and the Minimum-anchored interval reject rather than round' );
$assert( '09:45' === $ok( $time->process( '9:45 am' ) )['value'], 'Configured display input becomes canonical once' );
$invalid_settings = [
	[
		'date',
		[
			'min' => '2030-01-01',
			'max' => '2029-01-01',
		],
	],
	[ 'date', [ 'default' => '2026-02-30' ] ],
	[ 'date', [ 'format' => 'unknown' ] ],
	[
		'date',
		[
			'min'     => '2027-01-01',
			'default' => '2026-01-01',
		],
	],
	[
		'time',
		[
			'min' => '22:00',
			'max' => '02:00',
		],
	],
	[ 'time', [ 'interval' => '0' ] ],
	[ 'time', [ 'interval' => '1441' ] ],
	[ 'time', [ 'interval' => '1.5' ] ],
	[ 'time', [ 'default' => '12:01' ] ],
	[ 'time', [ 'min' => '24:00' ] ],
];

foreach ( $invalid_settings as $candidate ) {
	$assert( is_wp_error( $registry->create( 4, [
		'type'     => $candidate[0],
		'settings' => $candidate[1]
	] ) ), 'Invalid settings fail through the shared API: ' . wp_json_encode( $candidate ) );
}

$long_step = $ok( $registry->create( 5, [
	'type'     => 'time',
	'settings' => [ 'interval' => '1440' ]
] ) );
$assert( ! is_wp_error( $long_step->process( '00:00' ) ) && is_wp_error( $long_step->process( '00:01' ) ), 'Full-day interval accepts only midnight with a midnight base' );
$required = $ok( $registry->create( 4, [
	'type'     => 'date',
	'settings' => [ 'required' => true ]
] ) );
$assert( is_wp_error( $required->process( '' ) ), 'Blank Required dates are rejected without supplying an initial default' );
$internal = $ok( $registry->create( 4, [
	'type'     => 'date',
	'settings' => [
		'visibility' => 'internal',
		'required'   => true
	]
] ) );
$assert( '' === $internal->render() && ! is_wp_error( $internal->process( '', [], [ 'submission' => true ] ) ), 'Internal dates have no public markup and skip visitor Required only' );
$hidden = $ok( $registry->create( 5, [
	'type'     => 'time',
	'settings' => [
		'visibility' => 'hidden',
		'required'   => true
	]
] ) );
$assert( str_contains( $hidden->render(), ' hidden="hidden"' ) && is_wp_error( $hidden->process( '', [], [ 'submission' => true ] ) ), 'Hidden Time retains native controls and Required validation' );
$filter_count = 0;
$filter = static function ( $result ) use ( &$filter_count ) {
	++$filter_count;
	return $result;
};
add_filter( 'logical_forms_date_validation', $filter );
$date->process( '2026-10-30' );
remove_filter( 'logical_forms_date_validation', $filter );
$assert( 1 === $filter_count, 'The Date provider validation hook executes on the configured object' );
$html = $date->render( 'bad date', [ 'id_prefix' => 'temporal-test' ] );
$assert( str_contains( $html, 'value="bad date"' ) && str_contains( $html, 'data-temporal-options=' ) && ! str_contains( $html, 'type="hidden"' ), 'Rejected text is escaped and retained in one named public input' );

$fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $fixture_path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( $form['title'] !== $fixture['title'] || count( $form['definition']['fields'] ) !== 3 ) {
	throw new RuntimeException( 'Fresh disposable choice fixture required.' );
}

$visit_date = [
	'label'    => 'Visit date',
	'required' => true,
];
$visit_time = [
	'label'    => 'Visit time',
	'required' => true,
];
$definitions = [
	[
		'type'     => 'date',
		'settings' => array_replace( $date->get_settings(), $visit_date ),
	],
	[
		'type'     => 'time',
		'settings' => array_replace( $time->get_settings(), $visit_time ),
	],
	[
		'type'     => 'date',
		'settings' => [
			'label'      => 'Hidden date',
			'visibility' => 'hidden',
			'required'   => true,
			'default'    => '2026-11-01'
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'      => 'Private clock',
			'visibility' => 'internal',
			'required'   => true,
			'default'    => '08:00'
		]
	],
	[
		'type'     => 'text',
		'settings' => [ 'label' => 'Future visit details' ]
	],
	[
		'type'     => 'date',
		'settings' => [
			'label'       => 'Plain date',
			'input_style' => 'picker',
			'visibility'  => 'hidden'
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'       => 'Plain time',
			'input_style' => 'picker',
			'visibility'  => 'hidden',
			'interval'    => '1'
		]
	],
	[
		'type'     => 'date',
		'settings' => [
			'label'      => 'Private empty date',
			'visibility' => 'internal',
			'required'   => true
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'      => 'Hidden time',
			'visibility' => 'hidden',
			'interval'   => '1',
			'default'    => '23:59'
		]
	],
];

foreach ( $definitions as $definition ) {
	$result = $ok( API::add_field( $form['id'], $definition, [], $form['version'] ) );
	$form = $result['form'];
}

$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 4,
			'input'    => '',
			'operator' => 'greater',
			'value'    => '2027-01-01',
		],
	],
];
$result = $ok( API::update_field( $form['id'], 8, [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$bad_logic = $logic;
$bad_logic['rules'][0]['value'] = '01/01/2027';
$assert( is_wp_error( API::update_field( $form['id'], 8, [ 'conditional_logic' => $bad_logic ], $form['version'] ) ), 'Conditions require canonical operands regardless of display format' );
$values = [
	1  => 'support',
	2  => '0',
	3  => 'DateTime PHP',
	4  => '10/30/2026',
	5  => '1:45 PM',
	6  => '2026-11-01',
	7  => 'forged',
	9  => '',
	10 => '',
	11 => 'forged',
	12 => '23:59'
];
$cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'c', 64 );

try {
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$ok( Loader::submissions()->submit( $request, $values ) );
	$ok( Loader::submissions()->submit( $request, $values ) );
	$changed = $values;
	$changed[4] = '2026-10-30';
	$assert( is_wp_error( Loader::submissions()->submit( $request, $changed ) ), 'Accepted retries retain raw display-byte conflict semantics' );
} finally {
	if ( null === $cookie ) unset( $_COOKIE[ Browser::COOKIE ] );
	else $_COOKIE[ Browser::COOKIE ] = $cookie;
}

$entries = $ok( API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full'
] ) );
$entry = $entries['items'][0];
$assert( 1 === $entries['total'] && '2026-10-30' === $entry['field_values'][4] && '13:45' === $entry['field_values'][5], 'Identical replay stores one entry with canonical Date/Time strings' );
$assert( '08:00' === $entry['field_values'][7] && '' === $entry['field_values'][11] && '2026-11-01' === $entry['field_values'][6], 'Internal forgery is ignored and Hidden defaults keep their values' );
$edited = $ok( API::update_entry( $entry['id'], [
	'field_values' => [
		4 => '2028-02-29',
		9 => '2028-02-29',
	],
], $entry['version'], $form['version'] ) );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 4 => '2029-01-01' ] ], $entry['version'], $form['version'] ) ), 'Temporal answer editing retains optimistic entry version checks' );
$updated = $ok( API::get_entry( $entry['id'] ) );
$assert( '13:45' === $updated['field_values'][5], 'Partial Date editing preserves the untouched Time' );
$query = [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => 9,
				'type'    => 'date',
				'compare' => '>=',
				'value'   => '2028-01-01',
			],
		],
	],
];
$assert( 1 === $ok( API::query_entries( $query ) )['total'], 'Date ordered queries use the existing canonical text projection' );
$query['field_query']['clauses'][0] = [
	'field'   => 5,
	'type'    => 'time',
	'compare' => '<',
	'value'   => '14:00'
];
$assert( 1 === $ok( API::query_entries( $query ) )['total'], 'Time ordered queries compare wall-clock strings' );
$query['field_query']['clauses'][0]['value'] = '2:00 PM';
$assert( is_wp_error( API::query_entries( $query ) ), 'Typed query operands reject display strings' );
$fixture['temporal_entry_id'] = $entry['id'];
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
file_put_contents( javascript_fixture_path( 'artifacts/date-time/integration.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Date/Time integration checks passed.\n";
