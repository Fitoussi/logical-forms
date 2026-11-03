<?php
/**
 * Extend the owned choices fixture with a different form and verify native posts.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$object_fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$object_fixture = json_decode( file_get_contents( $object_fixture_path ), true );
$object_mode = getenv( 'LFORMS_FORM_OBJECT_QA_MODE' );

if ( 'setup' === $object_mode ) {
	if ( isset( $object_fixture['second_form_id'] ) ) {
		throw new RuntimeException( 'Second form fixture already exists.' );
	}

	$object_original = API::get_form( $object_fixture['form_id'] );
	$object_second = API::create_form( [
		'title'      => $object_fixture['title'] . ' second',
		'status'     => 'active',
		'definition' => $object_original['definition'],
	] );

	if ( is_wp_error( $object_second ) ) {
		throw new RuntimeException( $object_second->get_error_message() );
	}

	$object_fixture['second_form_id'] = $object_second['id'];
	file_put_contents( $object_fixture_path, wp_json_encode( $object_fixture ) );
	wp_update_post( [
		'ID'           => $object_fixture['page_id'],
		'post_content' => '[logical_forms id="' . $object_fixture['form_id'] . '"][logical_forms id="' . $object_fixture['form_id'] . '"][logical_forms id="' . $object_second['id'] . '"]',
	] );
	echo "Second owned fixture ready; both notification configurations disabled.\n";
	return;
}

if ( 'verify' === $object_mode ) {
	$object_expected = [
		$object_fixture['form_id']        => 'Submitted repeated copy',
		$object_fixture['second_form_id'] => 'Submitted different form',
	];

	foreach ( $object_expected as $object_form_id => $object_name ) {
		$object_entries = $wpdb->get_results( $wpdb->prepare( 'SELECT field_values FROM %i WHERE form_id=%d', Installer::entries_table(), $object_form_id ), ARRAY_A );

		if ( 1 !== count( $object_entries ) || $object_name !== json_decode( $object_entries[0]['field_values'], true )[3] ) {
			throw new RuntimeException( 'Submitted controls did not produce exactly one correct entry for form ' . $object_form_id );
		}
	}

	echo "Exactly two entries contain only their respective submitted form values.\n";
	return;
}

if ( 'cleanup' === $object_mode ) {
	$object_second = API::get_form( $object_fixture['second_form_id'] );

	if ( is_wp_error( $object_second ) || $object_second['title'] !== $object_fixture['title'] . ' second' ) {
		throw new RuntimeException( 'Second fixture ownership mismatch; nothing removed.' );
	}

	foreach ( array_reverse( Installer::tables() ) as $object_table ) {
		$wpdb->delete( $object_table, [ Installer::table() === $object_table ? 'id' : 'form_id' => $object_second['id'] ] );
	}

	unset( $object_fixture['second_form_id'] );
	file_put_contents( $object_fixture_path, wp_json_encode( $object_fixture ) );
	echo "Second owned fixture removed. Run choices cleanup next.\n";
}
