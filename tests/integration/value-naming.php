<?php
/**
 * Field-value names across the PHP API, native JSON and database boundary.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$naming_checks = [];
$naming_form = null;
$naming_ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$naming_assert = static function ( $valid, $label ) use ( &$naming_checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$naming_checks[] = $label;
};
try {
	$naming_columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Installer::entries_table() ) );
	$naming_assert( in_array( 'field_values', $naming_columns, true ) && ! in_array( 'answers', $naming_columns, true ), 'The table has one field_values column with no old-name duplicate' );
	$naming_ok( Installer::install() );
	$naming_assert( class_exists( FieldValues::class ) && ! class_exists( 'LogicalForms\\Entries\\Answers' ), 'FieldValues replaces the preparation class without a compatibility alias' );
	$naming_form = $naming_ok( API::create_form( [ 'title' => 'Value naming QA ' . wp_generate_uuid4() ] ) );
	$naming_added = $naming_ok( API::add_field( $naming_form['id'], [ 'type' => 'text' ], [], $naming_form['version'] ) );
	$naming_form = $naming_added['form'];
	$naming_id = $naming_added['field_id'];
	$naming_values = [ $naming_id => 'Original' ];
	$naming_key = wp_generate_uuid4();
	$naming_entry = $naming_ok( API::create_entry( form_id: $naming_form['id'], field_values: $naming_values, expected_form_version: $naming_form['version'], options: [ 'request_key' => $naming_key ] ) );
	$naming_assert( $naming_values === $naming_entry['field_values'] && ! array_key_exists( 'answers', $naming_entry ), 'Named PHP arguments and entry output use field_values' );
	$naming_raw = $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE id=%d', Installer::entries_table(), $naming_entry['id'] ) );
	$naming_assert( $naming_values === json_decode( $naming_raw, true ), 'The renamed column retains the numeric-ID native JSON map' );
	$naming_prepared = $naming_ok( FieldValues::prepare( Loader::fields(), $naming_values, $naming_form ) );
	$naming_assert( $naming_values === $naming_prepared['field_values'] && ! array_key_exists( 'answers', $naming_prepared ), 'Shared preparation returns canonical field_values separately from projections' );
	$naming_updated = $naming_ok( API::update_entry( $naming_entry['id'], [ 'field_values' => [ $naming_id => 'Edited' ] ], $naming_entry['version'], $naming_form['version'] ) );
	$naming_assert( 'Edited' === $naming_updated['field_values'][ $naming_id ] && $naming_entry['version'] + 1 === $naming_updated['version'], 'A value patch retains the normal edit-version increment' );
	$naming_replay = $naming_ok( API::create_entry( $naming_form['id'], $naming_values, $naming_form['version'], [ 'request_key' => $naming_key ] ) );
	$naming_assert( $naming_updated === $naming_replay, 'A create replay returns current values without undoing a later edit' );
	$naming_old = API::update_entry( $naming_entry['id'], [ 'answers' => [ $naming_id => 'Old key' ] ], $naming_updated['version'], $naming_form['version'] );
	$naming_assert( is_wp_error( $naming_old ) && 'logical_forms_entry_arguments' === $naming_old->get_error_code(), 'The obsolete unreleased patch key is rejected' );
	$naming_stale = API::update_entry( $naming_entry['id'], [ 'field_values' => [ $naming_id => 'Stale' ] ], $naming_entry['version'], $naming_form['version'] );
	$naming_assert( is_wp_error( $naming_stale ) && 'logical_forms_entry_conflict' === $naming_stale->get_error_code(), 'Value edits retain held-version checks' );
	$naming_summary = $naming_ok( API::query_entries( [ 'form_id' => $naming_form['id'] ] ) );
	$naming_assert( ! array_key_exists( 'field_values', $naming_summary['items'][0] ), 'Summary queries still omit the full field-value payload' );
	$naming_full = $naming_ok( API::query_entries( [
		'form_id' => $naming_form['id'],
		'include' => 'full'
	] ) );
	$naming_assert( $naming_updated['field_values'] === $naming_full['items'][0]['field_values'], 'Full queries expose the new property normally' );
	$naming_assert( $naming_updated === API::get_entry( $naming_entry['id'] ), 'Rejected old-key and stale writes preserve the saved record' );
	wp_mkdir_p( LFORMS_PATH . 'artifacts/value-naming' );
	file_put_contents( LFORMS_PATH . 'artifacts/value-naming/contract.json', wp_json_encode( [ 'checks' => $naming_checks ], JSON_PRETTY_PRINT ) );
} finally {
	if ( is_array( $naming_form ) ) {
		foreach ( array_reverse( Installer::tables() ) as $naming_table ) {
			$wpdb->delete( $naming_table, [ Installer::table() === $naming_table ? 'id' : 'form_id' => $naming_form['id'] ] );
		}
	}
}
echo count( $naming_checks ) . " value naming checks passed; fixture removed.\n";
