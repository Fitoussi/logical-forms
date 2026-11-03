<?php
/**
 * Verify actual browser submissions and contact-field lifecycle cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Disposable fixture ownership mismatch.' );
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
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$result = $ok( API::query_entries( [ 'form_id' => $form['id'] ] ) );
$assert( 3 === $result['total'], 'Only the API fixture and two valid browser submissions were persisted' );
$browser = null;
$native = null;

foreach ( $result['items'] as $summary ) {
	$entry = $ok( API::get_entry( $summary['id'] ) );

	if ( 'Contact browser' === $entry['field_values'][3] ) {
		$browser = $entry;
	} elseif ( 'Contact no-JS' === $entry['field_values'][3] ) {
		$native = $entry;
	}
}

$assert( null !== $browser && '+1 (808) 555-0123 ext. 42' === $browser['field_values'][ $fixture['phone_id'] ] && 'https://example.com/contact?x=1&y=2' === $browser['field_values'][ $fixture['url_id'] ], 'Enter submission persisted the latest phone extension and canonical URL' );
$assert( null !== $native && '1-808-555-0123' === $native['field_values'][ $fixture['phone_id'] ] && 'https://example.com/no-js' === $native['field_values'][ $fixture['url_id'] ], 'No-JS submission uses the same contact value policies' );
$assert( ! isset( $native['field_values'][ $fixture['contact_target_id'] ] ), 'The server discarded the forged inactive conditional value from the no-JS form' );
$entry = $ok( API::get_entry( $fixture['contact_entry_id'] ) );
$trashed = $ok( API::trash_entry( $entry['id'], $entry['version'] ) );
$restored = $ok( API::restore_entry( $entry['id'], 'accepted', $trashed['version'] ) );
$assert( $entry['field_values'] === $restored['field_values'], 'Trash and restore preserve contact strings' );
$assert( true === API::delete_entry( $entry['id'], $restored['version'] ), 'Permanent entry deletion accepts contact-field entries' );
global $wpdb;
$assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::index_table(), $entry['id'] ) ), 'Permanent deletion removes ordinary and digits index rows' );
$before = $ok( API::get_form( $form['id'] ) );
wp_set_current_user( 0 );

try {
	$assert( is_wp_error( API::create_entry( $form['id'], [], $form['version'] ) ) && is_wp_error( API::add_field( $form['id'], [ 'type' => 'phone' ], [], $form['version'] ) ), 'Contact providers do not bypass privileged API permissions' );
} finally {
	wp_set_current_user( 1 );
}

$assert( $before === $ok( API::get_form( $form['id'] ) ), 'Rejected unauthorized writes leave the fixture form unchanged' );
$text = $ok( Loader::fields()->create( 1, [
	'type'     => 'text',
	'settings' => [ 'default' => 'plain%20text' ]
] ) );
$assert( 'plaintext' === $text->get_setting( 'default' ), 'The URL default sanitation opt-out does not change ordinary Text settings' );
file_put_contents( LFORMS_PATH . 'artifacts/phone-url/edges.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " contact edge/lifecycle checks passed.\n";
