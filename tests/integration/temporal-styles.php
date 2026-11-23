<?php
/**
 * Date dropdown and separate Time transport with canonical scalar persistence.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;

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
$date = $ok( $registry->create( 4, [
	'type'     => 'date',
	'settings' => [ 'input_style' => 'dropdowns' ]
] ) );
$time = $ok( $registry->create( 5, [
	'type'     => 'time',
	'settings' => [
		'format'   => 'g:i A',
		'interval' => '15'
	]
] ) );
$twenty_four = $ok( $registry->create( 6, [
	'type'     => 'time',
	'settings' => [ 'interval' => '1' ]
] ) );
$assert( ! isset( $date->get_settings_fields()['enhanced'], $time->get_settings_fields()['enhanced'] ), 'No Date/Time Enhanced control setting remains' );
$assert( 'separate' === $time->get_setting( 'input_style' ), 'New Time defaults to separate inputs' );
$assert( ! $date->accepts_value( [ 'year' => '2028' ] ) && $date->accepts_input( [ 'year' => '2028' ] ), 'Raw part maps never change the scalar value contract' );
$vectors = [
	[
		'date',
		'Y-m-d',
		[
			'year'  => '2028',
			'month' => '2',
			'day'   => '29'
		],
		'2028-02-29',
	],
	[
		'date',
		'Y-m-d',
		[
			'year'  => '1',
			'month' => '1',
			'day'   => '1'
		],
		'0001-01-01',
	],
	[
		'date',
		'Y-m-d',
		[
			'year'  => '',
			'month' => '',
			'day'   => ''
		],
		'',
	],
	[
		'date',
		'Y-m-d',
		[
			'year'  => '2026',
			'month' => '2',
			'day'   => '29'
		],
		null,
	],
	[
		'date',
		'Y-m-d',
		[
			'year'  => '2028',
			'month' => '',
			'day'   => '29'
		],
		null,
	],
	[
		'date',
		'Y-m-d',
		[ 'year' => '2028' ],
		null,
	],
	[
		'date',
		'Y-m-d',
		[
			'year'  => '00000',
			'month' => '1',
			'day'   => '1'
		],
		null,
	],
	[
		'date',
		'Y-m-d',
		[
			'year'  => '2028',
			'extra' => ''
		],
		null,
	],
	[
		'date',
		'Y-m-d',
		[ 'year' => [ '2028' ] ],
		null,
	],
	[
		'time',
		'g:i A',
		[
			'hour'   => '1',
			'minute' => '5',
			'period' => 'PM'
		],
		'13:05',
	],
	[
		'time',
		'g:i A',
		[
			'hour'   => '12',
			'minute' => '0',
			'period' => 'AM'
		],
		'00:00',
	],
	[
		'time',
		'g:i A',
		[
			'hour'   => '12',
			'minute' => '0',
			'period' => 'PM'
		],
		'12:00',
	],
	[
		'time',
		'g:i A',
		[
			'hour'   => '0',
			'minute' => '0',
			'period' => 'AM'
		],
		null,
	],
	[
		'time',
		'g:i A',
		[
			'hour'   => '1',
			'minute' => '30',
			'period' => ''
		],
		null,
	],
	[
		'time',
		'g:i A',
		[
			'hour'   => '',
			'minute' => '',
			'period' => ''
		],
		'',
	],
	[
		'time',
		'H:i',
		[
			'hour'   => '0',
			'minute' => '0'
		],
		'00:00',
	],
	[
		'time',
		'H:i',
		[
			'hour'   => '23',
			'minute' => '59'
		],
		'23:59',
	],
	[
		'time',
		'H:i',
		[
			'hour'   => '24',
			'minute' => '0'
		],
		null,
	],
	[
		'time',
		'H:i',
		[
			'hour'   => '1',
			'minute' => '60'
		],
		null,
	],
	[
		'time',
		'H:i',
		[
			'hour'   => '1',
			'minute' => ''
		],
		null,
	],
	[
		'time',
		'H:i',
		[
			'hour'   => '1',
			'minute' => '30',
			'period' => 'AM'
		],
		null,
	],
];

foreach ( $vectors as $vector ) {
	list( $type, $format, $raw, $expected ) = $vector;
	$field = $ok( $registry->create( 0, [
		'type'     => $type,
		'settings' => [ 'format' => $format ]
	] ) );
	$result = $field->normalize_value( $raw );
	$assert( null === $expected ? is_wp_error( $result ) : $result === $expected, 'Component normalization: ' . wp_json_encode( $raw ) );
}

file_put_contents( javascript_fixture_path( 'artifacts/temporal-styles/vectors.json' ), wp_json_encode( $vectors, JSON_PRETTY_PRINT ) );

if ( defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	return;
}

$html = $date->render( [
	'year'  => '2028',
	'month' => '',
	'day'   => '29'
], [ 'id_prefix' => 'styles-test' ] );
$assert( str_contains( $html, 'name="logical_forms[fields][4][year]"' ) && str_contains( $html, 'value="2028" selected' ) && str_contains( $html, 'value="29" selected' ), 'Partial Date selections survive server redisplay' );
$assert( str_contains( $html, '<fieldset' ) && str_contains( $html, '<legend' ) && ! str_contains( $html, 'type="hidden"' ), 'Parts have one fieldset/legend with no duplicated hidden canonical value' );
$assert( str_contains( $time->render(), '[period]' ) && ! str_contains( $twenty_four->render(), '[period]' ), 'AM/PM is present only with a 12-hour clock' );
$future = $ok( $registry->create( 12, [
	'type'     => 'date',
	'settings' => [
		'input_style' => 'dropdowns',
		'min'         => '2500-01-01'
	]
] ) );
$assert( str_contains( $future->render( '2500-01-01' ), 'inputmode="numeric" placeholder="Year" value="2500"' ), 'A distant minimum uses a year input that displays the minimum year' );

$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( $form['title'] !== $fixture['title'] || count( $form['definition']['fields'] ) !== 3 ) {
	throw new RuntimeException( 'Fresh owned fixture required.' );
}

$definitions = [
	[
		'type'     => 'date',
		'settings' => [
			'label'   => 'Calendar',
			'format'  => 'd/m/Y',
			'default' => '2028-02-29'
		]
	],
	[
		'type'     => 'date',
		'settings' => [
			'label'       => 'Dropdown date',
			'input_style' => 'dropdowns',
			'format'      => 'm/d/Y',
			'min'         => '2020-01-01',
			'max'         => '2030-12-31',
			'required'    => true,
			'default'     => '2028-02-29'
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'    => 'Parts time',
			'format'   => 'g:i A',
			'min'      => '09:15',
			'max'      => '17:00',
			'interval' => '30',
			'required' => true,
			'default'  => '13:45'
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'       => 'Picker time',
			'input_style' => 'picker',
			'format'      => 'g:i A',
			'interval'    => '15',
			'default'     => '13:30'
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'    => '24 hour time',
			'interval' => '1'
		]
	],
	[
		'type'     => 'date',
		'settings' => [
			'label'       => 'Hidden date',
			'input_style' => 'dropdowns',
			'visibility'  => 'hidden',
			'default'     => '2026-10-30'
		]
	],
	[
		'type'     => 'time',
		'settings' => [
			'label'      => 'Internal time',
			'visibility' => 'internal',
			'required'   => true,
			'default'    => '08:00'
		]
	],
	[
		'type'     => 'text',
		'settings' => [ 'label' => 'Future details' ]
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
			'field'    => 5,
			'input'    => '',
			'operator' => 'greater',
			'value'    => '2027-01-01'
		],
	],
];
$form = $ok( API::update_field( $form['id'], 11, [ 'conditional_logic' => $logic ], $form['version'] ) )['form'];
$values = [
	1  => 'support',
	2  => '0',
	3  => 'Styles API',
	4  => '2026-10-30',
	5  => [
		'year'  => '2028',
		'month' => '2',
		'day'   => '29'
	],
	6  => [
		'hour'   => '1',
		'minute' => '45',
		'period' => 'PM'
	],
	7  => '13:30',
	8  => [
		'hour'   => '0',
		'minute' => '0'
	],
	9  => '2026-10-30',
	10 => '08:00'
];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$assert( '2028-02-29' === $entry['field_values'][5] && '13:45' === $entry['field_values'][6] && '00:00' === $entry['field_values'][8], 'Entry API normalizes parts to existing scalar field values' );
$updated = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 6 => '09:45' ] ], $entry['version'], $form['version'] ) );
$assert( '09:45' === $updated['field_values'][6], 'Canonical scalar API edits remain supported' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 6 => '10:15' ] ], $entry['version'], $form['version'] ) ), 'Stale entry versions remain rejected' );
$fixture['temporal_styles_entry'] = $entry['id'];
file_put_contents( $path, wp_json_encode( $fixture ) );
file_put_contents( javascript_fixture_path( 'artifacts/temporal-styles/integration.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " temporal style PHP checks passed.\n";
