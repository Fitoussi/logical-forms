<?php
/**
 * Verify real browser storage, downstream output and confirmed Hidden cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $form['title'] === $fixture['title'], 'Storage fixture ownership verified' );
$ids = $fixture['content_hidden'];
$query = $ok( API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full'
] ) );
$values = [];

foreach ( $query['items'] as $entry ) {
	$assert( ! array_key_exists( $ids['content'], $entry['field_values'] ), 'Accepted browser entry has no Content value' );
	$values[] = $entry['field_values'][ $ids['hidden'] ];
}

$assert( in_array( 'js-campaign', $values, true ) && in_array( 'nojs-campaign', $values, true ), 'Both real browser transports stored the posted Hidden value' );
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only fixture index assertion.
$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], $ids['content'] ) );
$assert( '0' === $count, 'Content creates no index rows' );
$entry = $query['items'][0];
$email = new LogicalForms\Actions\Providers\Email( $form['definition']['actions']['items'][2] );
$payload = $ok( $email->prepare( $entry, $form ) );
$assert( ! str_contains( $payload['message'], 'Instructions' ) && str_contains( $payload['message'], 'Campaign' ), 'Notification aggregate excludes Content and includes Hidden' );
$display = new LogicalForms\Admin\Entries\Display( LogicalForms\Loader::fields() );
$detail = new LogicalForms\Admin\Entries\Detail( $display );
ob_start();
try {
	$detail->render_field_values( $entry, $form, [ 'surface' => 'detail' ] );
	$html = ob_get_contents();
} finally {
	ob_end_clean();
}
$assert( ! str_contains( $html, '<dt>Instructions</dt>' ) && str_contains( $html, '<dt>Campaign</dt>' ), 'Entry detail skips display-only content while showing Hidden' );
ob_start();
try {
	LogicalForms\Admin\MergeTags::render( $form, 'qa-content-picker' );
	$picker = ob_get_contents();
} finally {
	ob_end_clean();
}
$assert( ! str_contains( $picker, '{field:' . $ids['content'] . '}' ) && str_contains( $picker, '{field:' . $ids['hidden'] . '}' ), 'Value merge picker excludes Content and retains Hidden' );
$error = API::delete_field( $form['id'], $ids['hidden'], $form['version'] );
$assert( is_wp_error( $error ) && 'logical_forms_field_deletion_confirmation' === $error->get_error_code(), 'Hidden deletion still requires explicit value-cleanup confirmation' );
$result = $ok( API::delete_field( $form['id'], $ids['hidden'], $form['version'], [ 'confirm_delete_fields' => [ $ids['hidden'] ] ] ) );
$query = $ok( API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full'
] ) );

foreach ( $query['items'] as $entry ) {
	$assert( ! array_key_exists( $ids['hidden'], $entry['field_values'] ), 'Confirmed deletion removes the saved Hidden field value' );
}

// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only fixture cleanup assertion.
$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], $ids['hidden'] ) );
$assert( '0' === $count, 'Confirmed deletion removes the Hidden search projection' );
file_put_contents( LFORMS_PATH . 'artifacts/content-hidden/storage.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Content/Hidden storage checks passed.\n";
