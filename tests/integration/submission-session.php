<?php
/**
 * Reject invalid browser sessions without weakening native/REST submission guards.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$directory = getenv( 'LFORMS_SESSION_QA' );

if ( ! $directory || ! is_dir( $directory ) ) {
	WP_CLI::error( 'Use an owned private output directory.' );
}

$checks = [];
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$form = $ok( API::create_form( [ 'title' => 'Session recovery native QA ' . wp_generate_uuid4() ] ) );
$form = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) )['form'];
$definition = $form['definition'];
$definition['actions']['items'][2]['enabled'] = false;
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
file_put_contents( $directory . '/form.json', wp_json_encode( [ 'form' => $form['id'] ] ) );
wp_set_current_user( 0 );
unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
$_SERVER['REQUEST_METHOD'] = 'POST';
$cookie = str_repeat( 'a', 64 );
$_COOKIE[ Browser::COOKIE ] = $cookie;
$request = $ok( Browser::issue( $form ) );
$request['complete'] = $request['token'];
$request['website'] = '';
$assert( ! is_wp_error( Browser::verify( $request ) ), 'A correctly bound guest form session verifies' );
$assert( ! method_exists( Browser::class, 'receipt_key' ), 'Native confirmations no longer depend on private receipt GETs' );
unset( $_COOKIE[ Browser::COOKIE ] );
$assert( ! is_wp_error( Browser::verify( $request ) ), 'Removing the retired cookie preserves a signed guest attempt' );
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'b', 64 );
$assert( ! is_wp_error( Browser::verify( $request ) ), 'Replacing the retired cookie preserves a signed guest attempt' );
$values = [ 1 => 'Preserved synthetic answer' ];
$bad_cases = [ 'expired-token', 'tampered-token', 'changed-actor', 'incomplete-post' ];

foreach ( $bad_cases as $kind ) {
	wp_set_current_user( 0 );
	$_COOKIE[ Browser::COOKIE ] = $cookie;
	$candidate = $request;

	if ( 'expired-token' === $kind ) {
		$candidate['expires'] = (string) ( time() - 1 );
	} elseif ( 'tampered-token' === $kind ) {
		$candidate['token'] = str_repeat( 'c', 64 );
		$candidate['complete'] = $candidate['token'];
	} elseif ( 'changed-actor' === $kind ) {
		wp_set_current_user( 1 );
	} else {
		unset( $candidate['complete'] );
	}

	$result = Loader::submissions()->submit( $candidate, $values );
	$assert( is_wp_error( $result ) && 'logical_forms_submission_token' === $result->get_error_code() && 403 === $result->get_error_data()['status'], $kind . ': native processing rejects the invalid session with HTTP 403' );
	$assert( $result->get_error_message() === Browser::error_message(), $kind . ': native feedback shares the safe recovery guidance' );
	$http = new WP_REST_Request( 'POST', '/logical-forms/v1/forms/' . $form['id'] . '/submissions' );
	$body = $candidate;
	$body['fields'] = $values;
	$http->set_body_params( [ 'logical_forms' => $body ] );
	$response = rest_do_request( $http );
	$data = $response->get_data();
	$assert( 403 === $response->get_status() && 'logical_forms_submission_token' === $data['code'] && ! array_key_exists( 'accepted', $data ), $kind . ': REST returns its permission error without claiming acceptance' );
}

wp_set_current_user( 1 );
$items = $ok( API::query_entries( [ 'form_id' => $form['id'] ] ) )['items'];
$runs = $ok( API::query_action_runs( [ 'form_id' => $form['id'] ] ) )['items'];
$assert( [] === $items && [] === $runs, 'Rejected native/REST requests create no entries or action jobs' );
wp_set_current_user( 0 );
$_COOKIE[ Browser::COOKIE ] = $cookie;
$first = $ok( Loader::submissions()->submit( $request, $values ) );
$second = $ok( Loader::submissions()->submit( $request, $values ) );
$assert( ! empty( $first['accepted'] ) && ! empty( $second['accepted'] ), 'The valid guest attempt accepts the submission and recognizes its retry' );
wp_set_current_user( 1 );
$items = $ok( API::query_entries( [ 'form_id' => $form['id'] ] ) )['items'];
$assert( 1 === count( $items ), 'The valid retry creates one entry rather than a duplicate' );
$assert( false !== strpos( Browser::error_message(), 'Refresh' ) && false === strpos( Browser::error_message(), 'cookies' ), 'Expired-attempt guidance requests a refresh without cookie configuration' );
file_put_contents( $directory . '/checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );

foreach ( $checks as $message ) {
	WP_CLI::log( 'PASS ' . $message );
}

WP_CLI::success( count( $checks ) . ' session guard/retry checks passed; owned form and accepted entry retained.' );
