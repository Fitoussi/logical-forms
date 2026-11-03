<?php
/**
 * Update only the owned browser fixture's submission mode and collect outcomes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/conditional-actions-fixture.json' ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || ! str_starts_with( $form['title'], 'LF Conditional QA ' ) ) {
	throw new RuntimeException( 'Fixture ownership failed.' );
}

$method = getenv( 'LF_CONDITIONAL_METHOD' );
$methods = [ 'ajax', 'reload', 'js' ];

if ( in_array( $method, $methods, true ) ) {
	$result = API::update_form_settings( $form['id'], [ 'settings' => [ 'submission_method' => $method ] ], $form['version'] );

	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}
}

echo "Owned fixture mode ready.\n";
