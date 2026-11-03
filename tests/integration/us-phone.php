<?php
/**
 * Verify US formatting metadata, unchanged PHP policy and actual browser values.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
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
$registry = Loader::fields();
$us = $registry->create( 1, [
	'type'     => 'phone',
	'settings' => [ 'format' => 'us' ],
] );
$international = $registry->create( 2, [ 'type' => 'phone' ] );
$assert( ! is_wp_error( $us ) && ! is_wp_error( $international ), 'Both Phone modes register on the existing configured Field API' );
$html = $us->render( '+12025550123 ext. 0042', [ 'id_prefix' => 'phone-test' ] );
$assert( str_contains( $html, 'data-phone-format="us"' ) && str_contains( $html, 'type="tel"' ), 'US native input exposes its presentation mode' );
$assert( str_contains( $html, 'value="+12025550123 ext. 0042"' ) && ! str_contains( $html, 'maxlength=' ), 'PHP markup preserves literal content without a truncating length limit' );
$assert( str_contains( $international->render( '+44 20 7946 0958', [ 'id_prefix' => 'phone-test' ] ), 'data-phone-format="international"' ), 'International markup remains explicitly unformatted' );
$candidates = [ '2025550123', '+12025550123 ext. 0042', '1-202-555-0123 x0042', '+1 (202) 555-0123 ext. 0042' ];

foreach ( $candidates as $value ) {
	$processed = $us->process( $value );
	$assert( ! is_wp_error( $processed ) && $processed['value'] === $value, 'PHP/API accepts and preserves ' . $value );
}

$assert( is_wp_error( $us->process( '202bad5550123' ) ) && is_wp_error( $us->process( '20255501234' ) ), 'PHP rejects malformed or overlong data independently of JavaScript' );
$assert( ! is_wp_error( $international->process( '+44 20 7946 0958 ext. 42' ) ), 'International validation is unchanged' );
$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Disposable form ownership mismatch.' );
}

$entries = API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full',
] );
$seen = [];

foreach ( $entries['items'] as $entry ) {
	$label = $entry['field_values'][3] ?? '';

	if ( 'US mask browser' === $label || 'US mask noJS' === $label ) {
		$seen[ $label ] = $entry;
	}
}

$assert( count( $seen ) === 2, 'Only the two successful US-mask submissions are stored under their test labels' );
$assert( '+1 (202) 555-0123 ext. 0042' === $seen['US mask browser']['field_values'][ $fixture['phone_id'] ], 'Browser submission stores the formatted prefix and complete extension' );
$assert( '1-202-555-0123 x0042' === $seen['US mask noJS']['field_values'][ $fixture['phone_id'] ], 'No-JavaScript POST stores the unmodified accepted string' );
global $wpdb;

foreach ( $seen as $entry ) {
	$digits = $wpdb->get_var( $wpdb->prepare( 'SELECT value_text FROM %i WHERE entry_id=%d AND field_id=%d AND component=%s', Installer::index_table(), $entry['id'], $fixture['phone_id'], 'digits' ) );
	$assert( '12025550123' === $digits, 'Derived digits retain the prefix and exclude the extension' );
	$assert( ! isset( $entry['field_values'][ $fixture['contact_target_id'] ] ), 'PHP prunes the inactive phone-dependent target' );
}

file_put_contents( LFORMS_PATH . 'artifacts/us-phone/integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " US phone integration checks passed.\n";
