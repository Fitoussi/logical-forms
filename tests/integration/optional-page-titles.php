<?php
/**
 * Optional page titles retain accessible names without changing ordinary labels.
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
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $valid, $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$form = $ok( API::create_form( [ 'title' => 'Optional page titles QA ' . wp_generate_uuid4() ] ) );

try {
	$first = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) );
	$second = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $first['form']['version'] ) );
	$form = $second['form'];
	$added = $ok( API::add_field( $form['id'], [
		'type'     => 'page_break',
		'settings' => [ 'label' => '' ]
	], [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][1]['id']
	], $form['version'] ) );
	$form = $added['form'];
	$break = $added['field_id'];
	$assert( '' === $form['definition']['fields'][ $break ]['settings']['label'], 'A new Page Break accepts an empty title' );
	$renamed = $ok( API::update_field( $form['id'], $break, [ 'settings' => [ 'label' => 'Details' ] ], $form['version'] ) );
	$cleared = $ok( API::update_field( $form['id'], $break, [ 'settings' => [ 'label' => '' ] ], $renamed['form']['version'] ) );
	$form = $cleared['form'];
	$assert( '' === $ok( API::get_form_object( $form['id'] ) )->get_page( $break )['title'], 'Clearing and reloading a saved title keeps it blank' );
	$updated = $ok( API::update_field( $form['id'], 1, [ 'settings' => [ 'label' => '' ] ], $form['version'] ) );
	$form = $updated['form'];
	$assert( '' === $form['definition']['fields'][1]['settings']['label'], 'Ordinary Text labels can also be empty' );
	$form = $ok( API::update_form_settings( $form['id'], [
		'settings' => [
			'pagination' => [
				'first_page_title' => '',
				'progress'         => 'steps',
			],
		],
	], $form['version'] ) );
	$assert( '' === $form['definition']['settings']['pagination']['first_page_title'], 'The implicit first page also supports an empty title' );
	$html = $ok( Loader::renderer()->preview( $form['id'] ) );
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	libxml_clear_errors();
	$xpath = new DOMXPath( $dom );
	$headings = $xpath->query( '//h3[contains(@class,"logical-forms-page-title")]' );
	$assert( 2 === $headings->length, 'Each page retains its focus/accessibility target' );
	$assert( 'Page 1' === $headings->item( 0 )->textContent && 'Page 2' === $headings->item( 1 )->textContent, 'Unnamed pages have translated accessible fallback names' );
	$assert( str_contains( $headings->item( 0 )->getAttribute( 'class' ), 'logical-forms-title--hidden' ) && str_contains( $headings->item( 1 )->getAttribute( 'class' ), 'logical-forms-title--hidden' ), 'Blank titles produce no visible page heading' );
	$steps = $xpath->query( '//li[@data-page-step]' );
	$assert( '1' === $steps->item( 0 )->textContent && '2' === $steps->item( 1 )->textContent && 'Page 2' === $steps->item( 1 )->getAttribute( 'aria-label' ), 'Steps progress uses numbers instead of empty labels' );
	$form = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => [ 'progress' => 'none' ] ] ], $form['version'] ) );
	$html = $ok( Loader::renderer()->preview( $form['id'] ) );
	$assert( ! str_contains( $html, 'data-page-step=' ), 'None progress requires no visible page labels' );
} finally {
	global $wpdb;
	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
}

file_put_contents( LFORMS_PATH . '.cache/multi-page/optional-titles.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' optional page title checks passed.';
