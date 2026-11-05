<?php
/**
 * Number settings, exact decimals, numeric SQL and existing entry lifecycles.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Fields\Decimal;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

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
$field = $ok( $registry->create( 42, [ 'type' => 'number' ] ) );
$assert( $field instanceof \LogicalForms\Fields\Text && [] === $registry->errors(), 'Number extends Text and registers without errors' );
$assert( '' === $field->default_value() && 'any' === $field->get_setting( 'step' ), 'Numbers have no default/bounds and allow decimals initially' );
$samples = [
	' 0012.500 ' => '12.5',
	'.5'         => '0.5',
	'1.'         => '1',
	'-0.00'      => '0',
	'+0002'      => '2',
	'-12.50'     => '-12.5',
	''           => '',
];

foreach ( $samples as $raw => $expected ) {
	$result = $ok( $field->process( (string) $raw ) );
	$assert( $result['value'] === $expected && 'number' === $result['query_values'][0]['kind'], 'Canonical numeric value: ' . wp_json_encode( $raw ) );
}

$invalid = [ '1e3', '1,234', '12abc', '--2', '.', 'NaN', 'INF', '1 2', '<b>1</b>', [], true, 1, 0.1, str_repeat( '9', 36 ), '0.' . str_repeat( '1', 31 ) ];

foreach ( $invalid as $raw ) {
	$assert( is_wp_error( $field->process( $raw ) ), 'Reject incompatible shape, syntax or capacity: ' . wp_json_encode( $raw ) );
}

$maximum = str_repeat( '9', 35 ) . '.' . str_repeat( '9', 30 );
$minimum_step = '0.' . str_repeat( '0', 29 ) . '1';
$assert( $ok( $field->process( $maximum ) )['value'] === $maximum, 'Maximum DECIMAL(65,30) round-trips without float coercion' );
$assert( Decimal::compare( '9007199254740993', '9007199254740992' ) > 0 && Decimal::compare( '-10', '-2' ) < 0, 'Comparison is exact beyond JavaScript integer precision and for negatives' );
$assert( Decimal::on_step( '0.3', '0.1', '0' ) && ! Decimal::on_step( '0.31', '0.1', '0' ), 'Decimal steps avoid binary-float remainder errors' );
$assert( Decimal::on_step( $maximum, $minimum_step, '-' . $maximum ), 'Step divisibility handles opposite-sign full-capacity values' );
$assert( ! Decimal::on_step( $maximum, '2', '0' ), 'Large fractional values fail incompatible integer steps' );
$required = $ok( $registry->create( 42, [
	'type'     => 'number',
	'settings' => [
		'required' => true,
		'default'  => '5'
	]
] ) );
$assert( is_wp_error( $required->process( '' ) ) && '0' === $ok( $required->process( '0' ) )['value'], 'Required distinguishes zero from empty and never supplies a display default' );
$bounded = $ok( $registry->create( 42, [
	'type'     => 'number',
	'settings' => [
		'min'     => '0.2',
		'max'     => '2.2',
		'step'    => '1',
		'default' => '1.2'
	]
] ) );
$assert( ! is_wp_error( $bounded->process( '0.2' ) ) && ! is_wp_error( $bounded->process( '2.2' ) ), 'Bounds are inclusive with a nonzero step base' );
$assert( is_wp_error( $bounded->process( '0.1' ) ) && is_wp_error( $bounded->process( '2.3' ) ) && is_wp_error( $bounded->process( '1' ) ), 'Minimum, maximum and step are server constraints' );
$default_base = $ok( $registry->create( 42, [
	'type'     => 'number',
	'settings' => [
		'default' => '0.2',
		'step'    => '1'
	]
] ) );
$assert( ! is_wp_error( $default_base->process( '1.2' ) ) && is_wp_error( $default_base->process( '1' ) ), 'Without minimum, the configured default supplies the step base' );
$bad_settings = [
	[
		'min' => '2',
		'max' => '1'
	],
	[ 'step' => '0' ],
	[ 'step' => '-1' ],
	[ 'step' => '' ],
	[ 'min' => 'abc' ],
	[
		'default' => '3',
		'max'     => '2'
	],
	[
		'default' => '0.3',
		'min'     => '0',
		'step'    => '1'
	],
];

foreach ( $bad_settings as $settings ) {
	$assert( is_wp_error( $registry->create( 42, [
		'type'     => 'number',
		'settings' => $settings
	] ) ), 'Reject conflicting numeric settings: ' . wp_json_encode( $settings ) );
}

$html = $bounded->render( '1', [ 'id_prefix' => 'logical-forms-99' ] );
$assert( str_contains( $html, 'type="number"' ) && str_contains( $html, 'step="1"' ) && str_contains( $html, 'min="0.2"' ) && str_contains( $html, 'max="2.2"' ), 'Native Number retains min/max/step attributes through the shared serializer' );
$assert( str_contains( $html, 'name="logical_forms[fields][42]"' ) && str_contains( $html, 'data-number-default="1.2"' ) && ! str_contains( $html, 'style=' ), 'Existing predictable names, classes and configured reset/step default are retained' );

$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$added = $ok( API::add_field( $form['id'], [
	'type'     => 'number',
	'settings' => [ 'label' => 'Quantity' ]
], [], $form['version'] ) );
$form = $added['form'];
$id = $added['field_id'];
$fixture['number_id'] = $id;
$fixture['number_version'] = $form['version'];
file_put_contents( $path, wp_json_encode( $fixture ) );
$assert( is_wp_error( API::update_field( $form['id'], $id, [ 'settings' => [ 'min' => '5' ] ], $form['version'] - 1 ) ), 'Field settings retain stale-version rejection' );
$values = [
	1   => 'design',
	2   => '0',
	3   => 'Number QA',
	$id => '0012.500'
];
$options = [ 'request_key' => wp_generate_uuid4() ];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
$assert( '12.5' === $entry['field_values'][ $id ], 'Entry API persists canonical decimal strings in field_values' );
$assert( $entry['id'] === $ok( API::create_entry( $form['id'], $values, $form['version'], $options ) )['id'], 'Identical accepted requests replay without duplicate entries' );
$different = $values;
$different[ $id ] = '12.5';
$assert( is_wp_error( API::create_entry( $form['id'], $different, $form['version'], $options ) ), 'Equivalent decimal spellings do not change the existing raw-request retry contract' );
$assert( is_wp_error( API::create_entry( $form['id'], $values, $form['version'] - 1 ) ), 'Entry creation retains current form version checks' );
$bad = $values;
$bad[ $id ] = '12abc';
$assert( is_wp_error( API::create_entry( $form['id'], $bad, $form['version'] ) ), 'API writes use the same strict Number validator' );
global $wpdb;
$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id=%d AND field_id=%d', Installer::index_table(), $entry['id'], $id ), ARRAY_A );
$assert( 'number' === $row['value_kind'] && '12.5' === $row['value_text'] && '12.500000000000000000000000000000' === $row['value_number'], 'The index retains canonical text and an exact numeric projection in one row' );
$mail = ( new \LogicalForms\Actions\Providers\Email() )->defaults();
$mail['message'] = '{all_fields}';
$payload = $ok( ( new \LogicalForms\Actions\Providers\Email( [ 'settings' => $mail ] ) )->prepare( $entry, $form ) );
$assert( '12.5' === \LogicalForms\MergeTags\Resolver::value( 'field:' . $id, $entry, $form ) && str_contains( $payload['message'], '12.5' ), 'Existing whole-field and all_fields merge tags include Number without sending mail' );
$saved = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 3 => 'Changed text' ] ], $entry['version'], $form['version'] ) );
$row_after = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::index_table(), $row['id'] ), ARRAY_A );
$assert( $row === $row_after && '12.5' === $saved['field_values'][ $id ], 'Updating another field leaves the numeric row and value byte-identical' );
$noop = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $id => '12.5000' ] ], $saved['version'], $form['version'] ) );
$assert( $noop['version'] === $saved['version'], 'Equivalent normalized updates retain the entry version' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $id => '13' ] ], $saved['version'] - 1, $form['version'] ) ), 'Numeric edits retain stale entry-version rejection' );
$trashed = $ok( API::trash_entry( $entry['id'], $saved['version'] ) );
$restored = $ok( API::restore_entry( $entry['id'], 'accepted', $trashed['version'] ) );
$assert( '12.5' === $restored['field_values'][ $id ] && true === API::delete_entry( $entry['id'], $restored['version'] ), 'Trash/restore retain Number and permanent deletion succeeds' );
$assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::index_table(), $entry['id'] ) ), 'Permanent deletion removes typed index rows' );

$numbers = [ '-10', '-2', '0', '2', '10', '10.5', '9007199254740992', '9007199254740993', $maximum, '', $minimum_step ];
$entry_ids = [];

foreach ( $numbers as $number ) {
	$values[ $id ] = $number;
	$created = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
	$entry_ids[] = $created['id'];
	$assert( $number === $ok( API::get_entry( $created['id'] ) )['field_values'][ $id ], 'Persist and read exact numeric value: ' . wp_json_encode( $number ) );
}

$query = static function ( $compare, $value, $extra = [] ) use ( $form, $id, $ok ) {
	$defaults = [
		'field'   => $id,
		'type'    => 'number',
		'compare' => $compare,
		'value'   => $value,
	];
	$clause = array_replace( $defaults, $extra );
	return $ok( API::query_entries( [
		'form_id'     => $form['id'],
		'field_query' => [ 'clauses' => [ $clause ] ]
	] ) );
};
$expected = [
	'='  => 1,
	'!=' => 9,
	'>'  => 4,
	'>=' => 5,
	'<'  => 5,
	'<=' => 6
];

foreach ( $expected as $operator => $count ) {
	$assert( $query( $operator, '0010.000' )['total'] === $count, 'Numeric ' . $operator . ' uses canonical decimal comparison and excludes blank' );
}

$assert( $query( '=', '9007199254740993' )['total'] === 1 && $query( '>', '9007199254740992' )['total'] === 2, 'SQL does not collapse neighboring integers beyond double precision' );
$assert( $query( '=', $maximum )['total'] === 1 && $query( '=', $minimum_step )['total'] === 1, 'SQL round-trips and searches full precision boundaries' );
$assert( $query( '=', '10', [ 'component' => 'other' ] )['total'] === 0 && $query( '=', '10', [ 'field' => 3 ] )['total'] === 0, 'Numeric queries isolate component and numeric projection kind' );
$assert( $query( 'contains', '10', [ 'type' => 'text' ] )['total'] === 3 && $query( '=', '', [ 'type' => 'text' ] )['total'] === 1, 'Text contains and blank equality remain available on Number values' );
$invalid_clauses = [
	[
		'type'  => 'number',
		'value' => ''
	],
	[
		'type'  => 'number',
		'value' => '1e2'
	],
	[
		'type'  => 'number',
		'value' => $maximum . '1'
	],
	[
		'type'    => 'number',
		'compare' => 'contains'
	],
	[
		'type'    => 'number',
		'compare' => '> 0 OR 1=1 --'
	],
	[ 'type' => 'sql' ],
	[
		'type'    => 'text',
		'compare' => '>'
	],
];
$base_clause = [
	'field'   => $id,
	'type'    => 'number',
	'compare' => '=',
	'value'   => '10',
];

foreach ( $invalid_clauses as $invalid_clause ) {
	$clause = array_replace( $base_clause, $invalid_clause );
	$assert( is_wp_error( API::query_entries( [
		'form_id'     => $form['id'],
		'field_query' => [ 'clauses' => [ $clause ] ]
	] ) ), 'Reject malformed query: ' . wp_json_encode( $invalid_clause ) );
}

$range = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'per_page'    => 1,
	'field_query' => [
		'relation' => 'AND',
		'clauses'  => [
			[
				'field'   => $id,
				'type'    => 'number',
				'compare' => '>=',
				'value'   => '2'
			],
			[
				'field'   => $id,
				'type'    => 'number',
				'compare' => '<',
				'value'   => '11'
			],
		],
	],
]
) );
$assert( $range['total'] === 3 && count( $range['items'] ) === 1, 'AND numeric ranges retain total counts and pagination' );
$sql = $wpdb->last_query;
$plan = $wpdb->get_results( 'EXPLAIN ' . $sql, ARRAY_A );
file_put_contents( LFORMS_PATH . 'artifacts/number-field/query-plan.json', wp_json_encode( [
	'sql'  => $sql,
	'plan' => $plan
], JSON_PRETTY_PRINT ) );
$assert( ! $wpdb->last_error && count( $plan ) > 0, 'Real numeric query plan is inspectable without casting the indexed column' );
$other_form = $ok( API::query_entries( [
	'form_id'     => $form['id'] + 100000,
	'field_query' => [
		'clauses' => [
			[
				'field' => $id,
				'type'  => 'number',
				'value' => '10'
			],
		],
	],
] ) );
$assert( 0 === $other_form['total'], 'Numeric queries do not leak entries across form IDs' );
$before = $ok( API::get_entry( $entry_ids[0] ) );
$changed = $ok( API::update_field( $form['id'], $id, [ 'settings' => [ 'min' => '0' ] ], $form['version'] ) );
$form = $changed['form'];
$assert( $before === $ok( API::get_entry( $entry_ids[0] ) ) && $query( '<', '0' )['total'] === 2, 'Range settings never rewrite old values or restrict historical numeric queries' );
$changed = $ok( API::update_field( $form['id'], $id, [ 'settings' => [ 'min' => '' ] ], $form['version'] ) );
$form = $changed['form'];
$assert( is_wp_error( API::delete_field( $form['id'], $id, $form['version'] ) ), 'Number deletion retains the existing data-loss approval requirement' );
$deleted = $ok( API::delete_field( $form['id'], $id, $form['version'], [ 'confirm_delete_fields' => [ $id ] ] ) );
$form = $deleted['form'];
$assert( ! isset( $ok( API::get_entry( $entry_ids[0] ) )['field_values'][ $id ] ) && '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], $id ) ), 'Confirmed Number deletion erases only its values and projections' );
$added = $ok( API::add_field( $form['id'], [
	'type'     => 'number',
	'settings' => [ 'label' => 'Quantity' ]
], [], $form['version'] ) );
$fixture['number_id'] = $added['field_id'];
$fixture['number_version'] = $added['form']['version'];
file_put_contents( $path, wp_json_encode( $fixture ) );
$assert( $fixture['number_id'] > $id, 'Deleted Number IDs are not reused by the server allocator' );
file_put_contents( LFORMS_PATH . 'artifacts/number-field/integration.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Number integration checks passed.\n";
