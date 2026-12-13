<?php
/**
 * Verify native-session ownership without a Logical cookie on the owned copy.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Uploads;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$directory = getenv( 'LFORMS_SESSION_QA' );

if ( ! $directory || ! is_dir( $directory ) || file_exists( $directory . '/fixture.json' ) ) {
	WP_CLI::error( 'Use a fresh owned private directory.' );
}

$checks = [];
$fixture = [ 'users' => [] ];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( bool $valid, string $message ) use ( &$checks, $directory ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
	file_put_contents( $directory . '/checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	WP_CLI::log( 'PASS ' . $message );
};
$save = static function () use ( &$fixture, $directory ): void {
	file_put_contents( $directory . '/fixture.json', wp_json_encode( $fixture ) );
	chmod( $directory . '/fixture.json', 0600 );
};
$kinds = [ 'owner', 'other' ];

foreach ( $kinds as $kind ) {
	$identity = 'session_' . $kind . '_' . strtolower( wp_generate_password( 10, false, false ) );
	$fixture['users'][ $kind ] = $ok( wp_insert_user( [
		'user_login' => $identity,
		'user_email' => $identity . '@example.test',
		'user_pass'  => wp_generate_password(),
		'role'       => 'subscriber',
	] ) );
	$save();
}

$owner = $fixture['users']['owner'];
$other = $fixture['users']['other'];
$cookies = [
	'owner'  => wp_generate_auth_cookie( $owner, time() + HOUR_IN_SECONDS, 'logged_in' ),
	'second' => wp_generate_auth_cookie( $owner, time() + HOUR_IN_SECONDS, 'logged_in' ),
	'other'  => wp_generate_auth_cookie( $other, time() + HOUR_IN_SECONDS, 'logged_in' ),
];
$authenticate = static function ( string $cookie ) use ( $assert ): void {
	wp_set_current_user( 0 );
	$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie;
	$id = wp_validate_auth_cookie( $cookie, 'logged_in' );
	$assert( false !== $id && $id > 0, 'WordPress authenticates the owned native session' );
	wp_set_current_user( $id );
};
$form = $ok( API::create_form( [ 'title' => 'Native session ownership QA ' . wp_generate_uuid4() ] ) );
$types = [ 'text', 'file_upload' ];

foreach ( $types as $type ) {
	$form = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) )['form'];
}

$definition = $form['definition'];
$definition['actions']['items'][2]['enabled'] = false;
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$fixture['form'] = $form['id'];
$save();
wp_set_current_user( 0 );
unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
$guest = $ok( Browser::issue( $form ) );
$guest['complete'] = $guest['token'];
$guest['website'] = '';
$guest_key = Browser::key( $guest['attempt'] );
$assert( ! is_wp_error( Browser::verify( $guest ) ), 'A signed guest attempt verifies independently of the retired cookie' );
unset( $_COOKIE[ Browser::COOKIE ] );
$assert( ! is_wp_error( Browser::verify( $guest ) ), 'A guest attempt remains valid without the retired cookie' );
$authenticate( $cookies['owner'] );
$assert( Browser::start() && ! isset( $_COOKIE[ Browser::COOKIE ] ), 'Signed-in context starts without creating a Logical cookie' );
$request = $ok( Browser::issue( $form ) );
$request['complete'] = $request['token'];
$request['website'] = '';
$assert( ! is_wp_error( Browser::verify( $request ) ) && ! isset( $_COOKIE[ Browser::COOKIE ] ), 'Issue and verification use the native session without a Logical cookie' );
$key = Browser::key( $request['attempt'] );
$assert( ! method_exists( Browser::class, 'receipt_key' ), 'Direct native confirmations have no private receipt lookup' );
$cookie_cases = [ str_repeat( 'b', 64 ), 'malformed', '' ];

foreach ( $cookie_cases as $value ) {
	$_COOKIE[ Browser::COOKIE ] = $value;
	$assert( ! is_wp_error( Browser::verify( $request ) ) && $key === Browser::key( $request['attempt'] ), 'Changing the irrelevant Logical cookie preserves signed-in token and upload ownership' );
}

unset( $_COOKIE[ Browser::COOKIE ] );
$assert( is_wp_error( Browser::verify( $guest ) ), 'An authenticated request cannot reuse a guest token' );
$invalid = [ 'token', 'complete', 'expiry' ];

foreach ( $invalid as $kind ) {
	$bad = $request;

	if ( 'token' === $kind ) {
		$bad['token'] = str_repeat( 'c', 64 );
		$bad['complete'] = $bad['token'];
	} elseif ( 'complete' === $kind ) {
		unset( $bad['complete'] );
	} else {
		$bad['expires'] = (string) ( time() - 1 );
	}

	$result = Loader::submissions()->submit( $bad, [ 1 => 'Must not save' ] );
	$assert( is_wp_error( $result ) && 403 === $result->get_error_data()['status'], 'Native session still rejects invalid ' . $kind . ' with 403' );
	$http = new WP_REST_Request( 'POST', '/logical-forms/v1/forms/' . $form['id'] . '/submissions' );
	$http->set_body_params( [ 'logical_forms' => $bad ] );
	$assert( 403 === rest_do_request( $http )->get_status(), 'REST still rejects invalid ' . $kind . ' before acceptance' );
}

$attachment = $ok( wp_insert_attachment( [ 'post_mime_type' => 'image/png' ] ) );
$fixture['attachment'] = $attachment;
$save();
$metadata = [
	'form_id'   => $form['id'],
	'field_id'  => 2,
	'owner'     => $key,
	'entry_id'  => 0,
	'expires'   => time() + HOUR_IN_SECONDS,
	'name'      => 'native-session-owned.png',
	'mime'      => 'image/png',
	'extension' => 'png',
	'size'      => 100,
	'storage'   => 'private',
];
add_post_meta( $attachment, '_logical_forms_upload', wp_slash( wp_json_encode( $metadata ) ), true );
$target = $ok( Uploads::target( $form['id'], 2, $form['version'], true ) );
$assert( 1 === count( Uploads::browser_files( $target['field'], [ (string) $attachment ], $form['id'], $key ) ), 'The native session can read its staged upload descriptor without a Logical cookie' );
$foreign_sessions = [ 'second', 'other' ];

foreach ( $foreign_sessions as $kind ) {
	$authenticate( $cookies[ $kind ] );
	$assert( is_wp_error( Browser::verify( $request ) ), $kind . ': another native session cannot reuse the original token' );
	$assert( [] === Uploads::browser_files( $target['field'], [ (string) $attachment ], $form['id'], Browser::key( $request['attempt'] ) ), $kind . ': another native session cannot read the original staged upload' );
	$assert( is_wp_error( Uploads::delete_temporary( $attachment, $form['id'], 2, Browser::key( $request['attempt'] ) ) ) && null !== get_post( $attachment ), $kind . ': another native session cannot remove the original staged upload' );
}

$authenticate( $cookies['owner'] );
$assert( true === $ok( Uploads::delete_temporary( $attachment, $form['id'], 2, Browser::key( $request['attempt'] ) ) ), 'The original native session can remove its staged upload without a Logical cookie' );
wp_set_current_user( 1 );
$assert( [] === $ok( API::query_entries( [ 'form_id' => $form['id'] ] ) )['items'], 'All rejected requests have created zero entries' );
$authenticate( $cookies['owner'] );
$first = $ok( Loader::submissions()->submit( $request, [ 1 => 'Native-session answer' ] ) );
$_COOKIE[ Browser::COOKIE ] = 'changed-between-retries';
$again = $ok( Loader::submissions()->submit( $request, [ 1 => 'Native-session answer' ] ) );
$assert( ! empty( $first['accepted'] ) && ! empty( $again['accepted'] ), 'A valid native-session submit and retry both succeed despite Logical cookie changes' );
wp_set_current_user( 1 );
$entries = $ok( API::query_entries( [ 'form_id' => $form['id'] ] ) )['items'];
$assert( 1 === count( $entries ), 'The native-session retry creates exactly one entry' );
$fixture['entry'] = $entries[0]['id'];
$save();
wp_set_current_user( 0 );
unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
$assert( is_wp_error( Browser::verify( $request ) ), 'Signing out invalidates the signed-in form even when a guest cookie exists' );
$assert( $guest_key === Browser::key( $guest['attempt'] ) && ! is_wp_error( Browser::verify( $guest ) ), 'Guest attempt ownership remains independent of cookie replacement' );
wp_set_current_user( $owner );
unset( $_COOKIE[ Browser::COOKIE ] );
$assert( ! Browser::start() && is_wp_error( Browser::issue( $form ) ) && ! isset( $_COOKIE[ Browser::COOKIE ] ), 'A user ID without a native session token cannot fall back to guest issuance' );
$authenticate( $cookies['owner'] );
$token = wp_get_session_token();
WP_Session_Tokens::get_instance( $owner )->destroy( $token );
$assert( false === wp_validate_auth_cookie( $cookies['owner'], 'logged_in' ), 'WordPress rejects the revoked native session' );
wp_set_current_user( 0 );
$assert( is_wp_error( Browser::verify( $request ) ), 'A revoked session rejected by WordPress cannot verify the old form as a guest' );
wp_set_current_user( 1 );
WP_CLI::success( count( $checks ) . ' authenticated/guest ownership checks passed; owned forms, entries and accounts retained.' );
