<?php
/**
 * Exercise the builder-only pagination boundary on recorded disposable fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Forms\Pages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/navigation/fixture.json' ), true );
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$form = $ok( API::get_form( $fixture['forms']['ajax'] ) );

if ( ! str_starts_with( $form['title'], 'Navigation QA ' ) || ! empty( $fixture['cleaned'] ) ) {
	throw new RuntimeException( 'The owned fixture is unavailable.' );
}

$controller = new FormSettings();
$request = [
	'form_id'  => (string) $form['id'],
	'version'  => (string) $form['version'],
	'section'  => 'pagination',
	'complete' => '1',
	'nonce'    => wp_create_nonce( 'lforms_pagination:' . $form['id'] ),
	'settings' => [ 'pagination' => Pages::settings() ],
];
$assert( is_wp_error( $controller->process( $request, $form['id'] ) ), 'Removed Pagination nonce no longer authorizes a settings write' );
$request['nonce'] = wp_create_nonce( 'lforms_general:' . $form['id'] );
$assert( is_wp_error( $controller->process( $request, $form['id'] ) ), 'General Settings rejects an obsolete pagination payload' );
$assert( $ok( API::get_form( $form['id'] ) ) === $form, 'Rejected duplicate-editor requests do not change the form or version' );
$assert( ! str_contains( FormSettings::url( $form['id'] ), 'section=' ), 'General Settings URL has no pagination-specific destination' );
$pagination = $form['definition']['settings']['pagination'];
$patch = $pagination;
$patch['first_page_title'] = 'API pagination check';
$saved = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => $patch ] ], $form['version'] ) );
$assert( 'API pagination check' === $saved['definition']['settings']['pagination']['first_page_title'], 'The existing pagination settings API remains available' );
$assert( is_wp_error( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => $pagination ] ], $form['version'] ) ), 'Pagination API retains stale-version rejection' );
$restored = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => $pagination ] ], $saved['version'] ) );
$assert( $restored['definition'] === $form['definition'], 'Pagination API changes preserve the remaining form definition' );
$assert( is_wp_error( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => [ 'show_page_titles' => '1' ] ] ], $restored['version'] ) ), 'Pagination API still requires native typed values' );
file_put_contents( LFORMS_PATH . '.cache/pagination-editor/php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " pagination editor PHP checks passed.\n";
