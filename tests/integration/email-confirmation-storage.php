<?php
/**
 * Inspect the successful browser entries and existing notification preparation.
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
	throw new RuntimeException( 'Disposable form ownership mismatch.' );
}

$checks = [];
$entries = API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full'
] );
$browser = [];
global $wpdb;

foreach ( $entries['items'] as $entry ) {
	$label = $entry['field_values'][3] ?? '';

	if ( 'Email browser' !== $label && 'Email noJS' !== $label ) {
		continue;
	}

	$browser[ $label ] = true;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT component,value_text FROM %i WHERE entry_id=%d AND field_id=4', Installer::index_table(), $entry['id'] ), ARRAY_A );

	if ( 'a@example.com' !== $entry['field_values'][4] || 1 !== count( $rows ) || 'a@example.com' !== $rows[0]['value_text'] || isset( $entry['field_values'][6] ) ) {
		throw new RuntimeException( 'Email browser storage or index included unexpected data.' );
	}

	$checks[] = $label . ': one primary string, one index projection, hidden Email absent';
	$mail = ( new LogicalForms\Actions\Providers\Email() )->defaults();
	$mail['message'] = '{all_fields}';
	$payload = ( new LogicalForms\Actions\Providers\Email( [ 'settings' => $mail ] ) )->prepare( $entry, $form );

	if ( is_wp_error( $payload ) || 1 !== substr_count( $payload['message'], 'a@example.com' ) || str_contains( $payload['message'], 'Repeat your email' ) ) {
		throw new RuntimeException( 'Notification preparation duplicated the repeated input.' );
	}

	$checks[] = $label . ': notification preparation includes primary only, without sending mail';
}

if ( 2 !== count( $browser ) ) {
	throw new RuntimeException( 'Missing successful JS or no-JS entry.' );
}

$checks[] = 'Both real visitor submissions are present';
file_put_contents( LFORMS_PATH . 'artifacts/email-confirmation/storage.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Email browser storage checks passed.\n";
