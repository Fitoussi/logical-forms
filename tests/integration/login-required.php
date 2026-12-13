<?php
/**
 * Verify public login gates independently from protected entry permissions.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Forms;
use LogicalForms\Forms\Settings;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;
use LogicalForms\Uploads;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/login-required/fixture.json' ), true );
$checks = 0;
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$blocked = static function ( $value ): bool {
	return is_wp_error( $value ) && 'logical_forms_login_required' === $value->get_error_code() && 403 === $value->get_error_data()['status'];
};
$id = $fixture['forms']['ajax'];
$form = API::get_form( $id );
$assert( false === Settings::defaults()['require_login'], 'Public forms remain the default' );
$assert( is_wp_error( Settings::prepare( [ 'require_login' => 'yes' ] ) ), 'Native bool required' );
$assert( is_wp_error( Settings::prepare( [ 'login_message' => str_repeat( 'a', 1001 ) ] ) ), 'Message length validated' );
$assert( 'Safe' === Settings::prepare( [ 'login_message' => '<b>Safe</b>' ] )['login_message'], 'Message is plain text' );
$assert( is_wp_error( API::update_form_settings( $id, [ 'settings' => [ 'require_login' => false ] ], $form['version'] - 1 ) ), 'Version conflict retained' );
$assert( $form === API::get_form( $id ), 'Failed settings did not write' );
$assert( true === Forms::check_public_access( $form ), 'Administrator can use the form' );
$target = Uploads::target( $id, 2, $form['version'], true );
$assert( ! is_wp_error( $target ), 'Authenticated browser upload target works' );
$entry = API::create_entry( $id, [
	1 => 'trusted API',
	3 => 'value',
], $form['version'] );
$assert( ! is_wp_error( $entry ), 'Protected entry creation remains available' );
$assert( ! is_wp_error( API::delete_entry( $entry['id'], $entry['version'] ) ), 'Owned API entry removed' );
wp_set_current_user( $fixture['subscriber'] );
$assert( true === Forms::check_public_access( $form ), 'Any logged-in role can use form' );
$assert( ! is_wp_error( Loader::forms()->get_public( $id ) ), 'Subscriber receives public form' );
$assert( is_wp_error( API::get_form( $id ) ), 'Subscriber cannot read protected configuration' );
$assert( is_wp_error( API::create_entry( $id, [], $form['version'] ) ), 'Subscriber does not gain entry API privileges' );
$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
$authenticated = Browser::issue( $form );
$authenticated['complete'] = $authenticated['token'];
wp_set_current_user( 0 );
$assert( is_wp_error( Browser::verify( $authenticated ) ), 'Signed attempt cannot survive logout as another actor' );
$assert( $blocked( Loader::forms()->get_public( $id ) ), 'Guest cannot obtain public field configuration' );
$assert( $blocked( Uploads::target( $id, 2, $form['version'], true ) ), 'Guest browser upload rejected' );
$assert( $blocked( Uploads::stage( $target, [], 'unused', true ) ), 'Held upload target rechecks access before I/O' );
$assert( is_wp_error( Uploads::target( $id, 2, $form['version'] ) ), 'Guest API upload still independently forbidden' );
$assert( ! is_wp_error( Loader::forms()->get_public( $fixture['forms']['public'] ) ), 'Ordinary public form remains available' );
$fallback = $form;
$fallback['definition']['settings']['login_message'] = '';
$assert( $blocked( Forms::check_public_access( $fallback ) ) && '' !== Forms::check_public_access( $fallback )->get_error_message(), 'Blank custom message uses default' );
$_SERVER['REQUEST_URI'] = '/login-qa/?context=member&lforms_receipt=old';
$html = API::render_form( $id );
$assert( is_string( $html ) && str_contains( $html, 'logical-forms-login-required' ) && ! str_contains( $html, '<input' ), 'Guest rendering is notice only' );
$assert( str_contains( $html, 'Members only.<br' ) && ! str_contains( $html, 'lforms_receipt' ), 'Multiline message and clean return URL' );
$document = new DOMDocument();
@$document->loadHTML( $html );
$url = $document->getElementsByTagName( 'a' )->item( 0 )->getAttribute( 'href' );
parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $query );
$assert( '/login-qa/?context=member' === $query['redirect_to'], 'Login returns to the containing page' );
$intents = [ 'next', 'previous', 'submit' ];

foreach ( $intents as $intent ) {
	$request = Browser::issue( $form );
	$request['complete'] = $request['token'];
	$request['intent'] = $intent;
	$request['page'] = '1';
	$request['fields'] = [
		1 => 'forged',
		3 => 'guest',
	];
	$result = Loader::submissions()->request( $request );
	$assert( $blocked( $result['error'] ?? null ), 'Valid guest signature cannot bypass ' . $intent . ' access' );
}

$request = Browser::issue( $form );
$request['complete'] = $request['token'];
$assert( $blocked( Loader::submissions()->submit( $request, [ 1 => 'forged' ] ) ), 'Direct final workflow also blocks guests' );
$model = new LogicalForms\Form( $form, Loader::fields(), LogicalForms\Actions\Registry::core() );
$pages = $model->get_pages();
$assert( $blocked( Loader::submissions()->validate_page( $form, [], [], reset( $pages ), [] ) ), 'Direct page validator respects access' );
wp_set_current_user( $fixture['sessions']['admin']['user'] );
global $wpdb;
$assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', LogicalForms\Database\Installer::entries_table(), $id ) ), 'Rejected guest requests created no entries' );
echo $checks . ' login-access PHP checks passed.';
