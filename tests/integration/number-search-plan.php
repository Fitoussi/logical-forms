<?php
/**
 * Observe indexed numeric range queries on a larger disposable entry set.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Refusing to seed nonfixture entries.' );
}

$added = API::add_field( $form['id'], [ 'type' => 'number' ], [], $form['version'] );

if ( is_wp_error( $added ) ) {
	throw new RuntimeException( $added->get_error_message() );
}

$form = $added['form'];
$id = $added['field_id'];
$values = [
	1                     => 'design',
	2                     => '0',
	3                     => 'Numeric query plan QA',
	$fixture['number_id'] => '1.2'
];

for ( $number = 0; $number < 2000; ++$number ) {
	$values[ $id ] = (string) $number;
	$entry = API::create_entry( $form['id'], $values, $form['version'] );

	if ( is_wp_error( $entry ) ) {
		throw new RuntimeException( $entry->get_error_message() );
	}
}

global $wpdb;
$wpdb->query( $wpdb->prepare( 'ANALYZE TABLE %i', Installer::index_table() ) );
$start = microtime( true );
$query = API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => $id,
				'type'    => 'number',
				'compare' => '>=',
				'value'   => '1990',
			],
		],
	],
] );
$elapsed = microtime( true ) - $start;
$sql = $wpdb->last_query;
$plan = $wpdb->get_results( 'EXPLAIN ' . $sql, ARRAY_A );

if ( is_wp_error( $query ) || 10 !== $query['total'] || $wpdb->last_error ) {
	throw new RuntimeException( 'Larger numeric range query failed.' );
}

$used_numeric_index = in_array( 'numeric_value', array_column( $plan, 'key' ), true );
file_put_contents( LFORMS_PATH . 'artifacts/number-field/search-plan.json', wp_json_encode( [
	'entries'                => 2000,
	'matches'                => $query['total'],
	'elapsed_seconds'        => $elapsed,
	'numeric_index_selected' => $used_numeric_index,
	'sql'                    => $sql,
	'plan'                   => $plan,
], JSON_PRETTY_PRINT ) );
echo '2,000 fixture entries: correct numeric range; numeric index selected: ' . ( $used_numeric_index ? 'yes' : 'no' ) . ".\n";
