<?php
/**
 * Real temporal submission storage, historical display and typed search edges.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Conditions;
use LogicalForms\Database\Installer;
use LogicalForms\MergeTags\Resolver;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ( ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) && 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$condition_vectors = [];
$sources = [
	'date' => [ '2028-02-29', '2026-02-30', '' ],
	'time' => [ '13:45', '24:00', '' ]
];
$operators = [ 'is', 'is_not', 'less', 'less_or_equal', 'greater', 'greater_or_equal', 'is_empty', 'is_not_empty' ];

foreach ( $sources as $type => $values ) {
	foreach ( $values as $value ) {
		foreach ( $operators as $operator ) {
			$rule = [
				'operator' => $operator,
				'value'    => 'date' === $type ? '2027-01-01' : '12:00'
			];
			$input = [ 'type' => $type ];
			$condition_vectors[] = [
				'value'    => $value,
				'rule'     => $rule,
				'input'    => $input,
				'expected' => Conditions::compare( $value, $rule, $input )
			];
		}
	}
}

file_put_contents( javascript_fixture_path( 'artifacts/date-time/condition-vectors.json' ), wp_json_encode( $condition_vectors, JSON_PRETTY_PRINT ) );

if ( defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	return;
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) throw new RuntimeException( $message );
	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) throw new RuntimeException( $value->get_error_message() );
	return $value;
};
$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Disposable fixture ownership mismatch.' );
}

$entries = $ok( API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full'
] ) );
$modes = [];
global $wpdb;

foreach ( $entries['items'] as $entry ) {
	$label = $entry['field_values'][3];
	if ( 'DateTime browser' !== $label && 'DateTime noJS' !== $label ) continue;
	$modes[ $label ] = true;
	$values = $entry['field_values'];
	$expected_time = 'DateTime browser' === $label ? '13:45' : '09:45';
	$assert( '2026-10-30' === $values[4] && $expected_time === $values[5], $label . ': configured text stores canonical Date and Time strings' );
	$assert( '08:00' === $values[7] && '' === $values[11] && '2026-11-01' === $values[6] && '23:59' === $values[12], $label . ': Internal defaults and Hidden values follow the shared modes' );
	$assert( ! isset( $values[8] ), $label . ': conditionally inactive target values are pruned' );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_id,value_kind,value_text,value_number FROM %i WHERE entry_id=%d AND field_id IN (4,5)', Installer::index_table(), $entry['id'] ), ARRAY_A );
	$assert( 2 === count( $rows ) && 'text' === $rows[0]['value_kind'] && null === $rows[0]['value_number'], $label . ': one existing text-index row per temporal field, no timestamps' );
}

$assert( 2 === count( $modes ), 'Both actual JS and no-JS acceptance entries are present' );
$historical = $ok( API::get_entry( $fixture['temporal_entry_id'] ) );
$assert( '29/02/2028' === Resolver::value( 'field:4', $historical, $form ), 'Merge tags format canonical Date values using current field settings' );
$changed = $ok( API::update_field( $form['id'], 4, [ 'settings' => [ 'format' => 'm/d/Y' ] ], $form['version'] ) );
$form = $changed['form'];
$same_entry = $ok( API::get_entry( $historical['id'] ) );
$assert( $same_entry['field_values'] === $historical['field_values'] && $same_entry['version'] === $historical['version'], 'Changing format never rewrites historical entry values or versions' );
$assert( '02/29/2028' === Resolver::value( 'field:4', $same_entry, $form ), 'Format changes affect presentation only, including merge tags' );
$values = $same_entry['field_values'];
$values[3] = 'DateTime API blank';
$values[4] = '2026-10-30';
$values[9] = '';
$values[11] = '2026-10-30';
$api_entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$query = [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => 9,
				'type'    => 'date',
				'compare' => '<',
				'value'   => '9999-12-31',
			],
		],
	],
];
$assert( 1 === $ok( API::query_entries( $query ) )['total'], 'Typed date comparisons exclude blank projections instead of treating blank as an early date' );
$query['field_query']['clauses'][0] = [
	'field'   => 5,
	'type'    => 'time',
	'compare' => '>=',
	'value'   => '00:00',
];
$assert( $entries['total'] + 1 === $ok( API::query_entries( $query ) )['total'], 'Typed time comparisons include valid canonical wall-clock projections' );
$query['field_query']['clauses'][0]['value'] = '24:00';
$assert( is_wp_error( API::query_entries( $query ) ), 'Ordered queries reject impossible temporal operands' );
$plan = $wpdb->get_results( $wpdb->prepare( "EXPLAIN SELECT entry_id FROM %i WHERE form_id=%d AND field_id=4 AND component='' AND value_text >= %s AND value_text <= %s", Installer::index_table(), $form['id'], '2026-01-01', '2028-12-31' ), ARRAY_A );
file_put_contents( javascript_fixture_path( 'artifacts/date-time/search-plan.json' ), wp_json_encode( $plan, JSON_PRETTY_PRINT ) );
$assert( ! $wpdb->last_error && [] !== $plan, 'The existing text index supports the representative canonical-range query plan' );
$user = get_current_user_id();

try {
	wp_set_current_user( 0 );
	$assert( is_wp_error( API::get_entry( $historical['id'] ) ), 'Internal temporal values remain behind normal Entry API read permissions' );
} finally {
	wp_set_current_user( $user );
}

file_put_contents( javascript_fixture_path( 'artifacts/date-time/storage.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Date/Time storage checks passed.\n";
