<?php
/**
 * Persist source deletion without removing dependent logic or historical values.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Fixture ownership mismatch.' );
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
global $wpdb;
$entry_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d AND origin=%s ORDER BY id LIMIT 1', Installer::entries_table(), $form['id'], 'api' ) );
$before = API::get_entry( $entry_id );
$denied = API::delete_field( $form['id'], 1, $form['version'] );
$assert( is_wp_error( $denied ) && 'logical_forms_field_deletion_confirmation' === $denied->get_error_code(), 'Source deletion retains actual entry-data confirmation guard' );
$result = API::delete_field( $form['id'], 1, $form['version'], [ 'confirm_delete_fields' => [ 1 ] ] );

if ( is_wp_error( $result ) ) {
	throw new RuntimeException( $result->get_error_message() );
}

$assert( ! isset( $result['form']['definition']['fields'][1] ) && 1 === $result['form']['definition']['fields'][3]['conditional_logic']['rules'][0]['field'], 'Confirmed deletion removes only the source and retains its dependent rule' );
$after = API::get_entry( $entry_id );
$assert( ! isset( $after['field_values'][1] ) && $before['field_values'][3] === $after['field_values'][3], 'Field cleanup erases deleted-source values but preserves other historical content' );
$visibility = API::get_form_object( $form['id'] )->get_field_visibility( [] );
$assert( ! is_wp_error( $visibility ) && ! $visibility[3], 'Saved orphaned rules remain evaluable and nonmatching' );
wp_set_current_user( 0 );
$denied = API::update_field( $form['id'], 3, [ 'conditional_logic' => $form['definition']['fields'][3]['conditional_logic'] ], $result['form']['version'] );
$assert( is_wp_error( $denied ), 'Anonymous callers cannot persist conditional field settings' );
wp_set_current_user( $fixture['user'] );
file_put_contents( LFORMS_PATH . 'artifacts/conditions/deletion.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " conditional deletion/permission checks passed.\n";
