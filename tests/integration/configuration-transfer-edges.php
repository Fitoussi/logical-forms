<?php
/**
 * Transfer hooks, per-form outcomes and imported submission fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/transfer/fixture.json';
$fixture = json_decode( file_get_contents( $path ), true );
$bundle = json_decode( file_get_contents( LFORMS_PATH . '.cache/transfer/forms.json' ), true );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$remember = static function ( $result ) use ( &$fixture, $path, $ok ) {
	$result = $ok( $result );

	foreach ( $result['created'] as $form ) {
		$fixture['forms'][] = $form['id'];
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	return $result;
};
$filter = static function ( $candidate ) {
	$candidate['definition']['layout']['rows'][0]['fields'] = [ 999 ];
	return $candidate;
};
add_filter( 'logical_forms_form_import_prepare', $filter );
$assert( [] === $ok( API::import_forms( $bundle ) )['created'], 'Filtered invalid definitions pass through the current canonical validator before writes' );
remove_filter( 'logical_forms_form_import_prepare', $filter );
$calls = 0;
$failure = static function ( $candidate ) use ( &$calls ) {
	++$calls;
	return 2 === $calls ? new WP_Error( 'qa_failure', 'Transfer QA simulated writer rejection' ) : $candidate;
};
add_filter( 'logical_forms_form_before_save', $failure );
$partial = $bundle;
$partial['forms'] = [ $bundle['forms'][0], $bundle['forms'][0], $bundle['forms'][0] ];
$result = $remember( API::import_forms( $partial ) );
remove_filter( 'logical_forms_form_before_save', $failure );
$assert( 1 === count( $result['created'] ) && isset( $result['failed'][1], $result['failed'][2] ) && 2 === $calls, 'A later writer failure reports committed, failed and unattempted copies without retrying' );
$hook = static function () {
	throw new RuntimeException( 'Transfer QA after-import exception' );
};
add_action( 'logical_forms_form_imported', $hook );
$result = $remember( API::import_forms( $bundle, [ 'forms' => [ 1 ] ] ) );
remove_action( 'logical_forms_form_imported', $hook );
$assert( 1 === count( $result['created'] ) && [] === $result['failed'], 'A throwing after-import hook cannot misreport an already committed copy' );
$form = $ok( API::get_form( $fixture['source'] ) );
$definition = $form['definition'];
$confirmation = $fixture['confirmation'];
$definition['actions']['items'][ $confirmation ]['settings'] = [
	'mode'             => 'page',
	'page_id'          => $fixture['destination'],
	'query_parameters' => 'source=transfer&name={field:1}'
];
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$bundle_page = $ok( API::export_forms( [ $form['id'] ] ) );
$assert( [] === $ok( API::inspect_form_import( $bundle_page ) )['forms'][0]['errors'], 'Real Page confirmations and merge-tag query parameters export and inspect on the same site' );
$result = $remember( API::import_forms( $bundle_page ) );
$assert( $form['definition'] === $result['created'][0]['definition'], 'Page resource mapping preserves its exact native definition' );
$methods = [ 'ajax', 'reload', 'js' ];
$fixture['flows'] = [];

foreach ( $methods as $method ) {
	$flow = $bundle;
	$flow['forms'] = [ $bundle['forms'][0] ];
	$flow['forms'][0]['title'] = 'Transfer QA flow ' . $method;
	$flow['forms'][0]['definition']['settings']['submission_method'] = $method;
	$result = $remember( API::import_forms( $flow ) );
	$copy = $result['created'][0];
	$post = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Transfer QA flow ' . $method,
		'post_content' => '[logical_forms id="' . $copy['id'] . '"]'
	], true ) );
	$fixture['posts'][] = $post;
	$fixture['flows'][ $method ] = [
		'id'  => $copy['id'],
		'url' => get_permalink( $post )
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
}

file_put_contents( LFORMS_PATH . '.cache/transfer/edge-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " transfer edge checks passed; imported submission fixtures ready.\n";
