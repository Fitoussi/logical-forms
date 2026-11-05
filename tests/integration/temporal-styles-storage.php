<?php
/**
 * Audit actual browser entries, scalar projections and presentation-only changes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\MergeTags\Resolver;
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
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$entries = $ok( API::query_entries( [
	'form_id'  => $form['id'],
	'include'  => 'full',
	'per_page' => 100
] ) );
$modes = [];
global $wpdb;

foreach ( $entries['items'] as $entry ) {
	$label = $entry['field_values'][3];

	if ( 'Styles JS' !== $label && 'Styles noJS' !== $label ) {
		continue;
	}

	$modes[ $label ] = true;
	$values = $entry['field_values'];
	$assert( '2026-10-30' === $values[4] && '2028-02-29' === $values[5] && '13:45' === $values[6] && '13:30' === $values[7] && '00:00' === $values[8], $label . ': all styles store canonical scalar dates/times' );
	$assert( '2026-10-30' === $values[9] && '08:00' === $values[10], $label . ': Hidden components and server-owned Internal defaults survive' );
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_id,component,value_text,value_kind FROM %i WHERE entry_id=%d AND field_id IN (5,6)', Installer::index_table(), $entry['id'] ), ARRAY_A );
	$assert( 2 === count( $rows ) && '' === $rows[0]['component'] && '' === $rows[1]['component'] && 'text' === $rows[0]['value_kind'], $label . ': parts produce one existing whole-value index row each' );
}

$assert( 2 === count( $modes ), 'Both actual JS and no-JS submissions were stored' );
$entry = $ok( API::get_entry( $fixture['temporal_styles_entry'] ) );
$before = $entry['field_values'];
$assert( '02/29/2028' === Resolver::value( 'field:5', $entry, $form ), 'Date merge tags remain independent of input style' );
$form = $ok( API::update_field( $form['id'], 5, [
	'settings' => [
		'input_style' => 'picker',
		'format'      => 'd/m/Y'
	],
], $form['version'] ) )['form'];
$entry_after = $ok( API::get_entry( $entry['id'] ) );
$assert( $before === $entry_after['field_values'] && $entry['version'] === $entry_after['version'], 'Style/format changes never rewrite entries or their versions' );
$assert( '29/02/2028' === Resolver::value( 'field:5', $entry_after, $form ), 'Current display format still governs formatted output' );
$query = [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => 5,
				'type'    => 'date',
				'compare' => '=',
				'value'   => '2028-02-29'
			],
		],
	],
];
$assert( $entries['total'] === $ok( API::query_entries( $query ) )['total'], 'Canonical typed search finds entries from both styles and direct APIs' );
$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', \LogicalForms\Actions\RunStorage::table(), $form['id'] ) ), 'Fixture submissions sent no notifications or queued action runs' );
file_put_contents( LFORMS_PATH . 'artifacts/temporal-styles/storage.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " temporal style storage checks passed.\n";
