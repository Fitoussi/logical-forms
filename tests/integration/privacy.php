<?php
/**
 * Isolated privacy identity, batching, lifecycle and native-request acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\Notes;
use LogicalForms\Privacy\Contributors;
use LogicalForms\Privacy\Projection;
use LogicalForms\Privacy\Requests;
use LogicalForms\Privacy\Settings;
use LogicalFormsUserRegistration\Results;
use LogicalFormsUserRegistration\ProfileResults;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

global $wpdb;
$checks = [];
$forms = [];
$users = [];
$requests = [];
$admin = get_current_user_id();
$token = 'privacyqa_' . wp_rand( 1000000, 9999999 );
$email = $token . '@example.test';
$assert = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() . ' ' . wp_json_encode( $value->get_error_data() ) );
	}

	return $value;
};
$request = static function ( bool $erase ) use ( &$requests, $email, $ok ): int {
	$id = $ok( wp_create_user_request( $email, $erase ? 'remove_personal_data' : 'export_personal_data' ) );
	$requests[] = $id;
	return $id;
};
$run = static function ( int $id, bool $erase ) use ( $ok, $assert ): array {
	$all = [];
	$page = 1;

	do {
		$response = $ok( Requests::process( $id, $page, $erase ) );
		$assert( $response === $ok( Requests::process( $id, $page, $erase ) ), 'Repeated privacy page is stable: ' . $page . '/' . (int) $erase );
		$all[] = $response;
		++$page;

		if ( $page > 100 ) {
			throw new RuntimeException( 'Privacy pagination did not terminate.' );
		}
	} while ( ! $response['done'] );

	return $all;
};

try {
	$assert( isset( LogicalForms\Forms\SettingsRegistry::all()['privacy'] ), 'Privacy tab registered' );
	$assert( isset( apply_filters( 'wp_privacy_personal_data_exporters', [] )['logical-forms'] ), 'WordPress exporter registered' );
	$assert( isset( apply_filters( 'wp_privacy_personal_data_erasers', [] )['logical-forms'] ), 'WordPress eraser registered' );
	$assert( is_wp_error( Requests::export_page( $email ) ), 'Callback rejects unbound native request' );
	$assert( is_wp_error( Requests::process( 0, 1 ) ), 'Invalid request rejected' );
	$subject = $ok( wp_insert_user( [
		'user_login' => $token,
		'user_email' => $email,
		'user_pass'  => wp_generate_password(),
		'role'       => 'subscriber'
	] ) );
	$users[] = $subject;
	$form = $ok( API::create_form( [ 'title' => $token ] ) );
	$forms[] = $form['id'];
	$assert( false === Settings::values( $form )['export'] && 'retain' === Settings::values( $form )['erasure'], 'Existing/default form is not opted into export or deletion' );

	$field_types = [
		'email',
		'email',
		'text',
		'password',
	];

	foreach ( $field_types as $type ) {
		$form = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) )['form'];
	}

	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$definition['settings']['privacy'] = [
		'subject'     => 'email',
		'email_field' => 1,
		'export'      => true
	];
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$assert( Settings::values( $form )['export'], 'Native form writer saves privacy participation' );
	$bad = $form['definition'];
	$bad['settings']['privacy']['email_field'] = 3;
	$assert( is_wp_error( API::update_form( $form['id'], [ 'definition' => $bad ], $form['version'] ) ), 'Non-email identifier rejected by server' );
	$entries = [];

	for ( $i = 0; $i < 61; ++$i ) {
		$entry = $ok( API::create_entry( $form['id'], [
			1 => 0 === $i % 2 ? strtoupper( $email ) : $email,
			2 => 'thirdparty@example.test',
			3 => 'Saved answer ' . $i
		], $form['version'], [
			'is_test' => 0 === $i % 3,
			'user_id' => $subject
		] ) );

		if ( 0 === $i % 4 ) {
			$entry = $ok( API::update_entry( $entry['id'], [ 'status' => 'trash' ], $entry['version'] ) );
		}

		$entries[] = $entry;
	}

	$foreign = $ok( API::create_entry( $form['id'], [
		1 => 'another@example.test',
		2 => $email,
		3 => 'Do not disclose'
	], $form['version'], [ 'user_id' => $subject ] ) );
	$ok( Notes::add( $entries[0]['id'], $form['id'], 'Private staff and third-party information', bin2hex( random_bytes( 16 ) ) ) );
	$export_id = $request( false );
	$pages = $run( $export_id, false );
	$data = [];

	foreach ( $pages as $page ) {
		$data = array_merge( $data, $page['data'] );
	}

	$entry_items = array_filter( $data, static function ( array $item ): bool { return 'logical-forms-entries' === $item['group_id']; } );
	$assert( 61 === count( $entry_items ), 'Export covers multiple batches, case variants, trash, test and API entries' );
	$assert( false === strpos( wp_json_encode( $data ), 'Do not disclose' ), 'Other contact email and attributed actor cannot override chosen identifier' );
	$assert( false === strpos( wp_json_encode( $data ), 'Private staff' ), 'Internal staff notes excluded from subject export' );
	$assert( is_wp_error( Requests::process( $export_id, 90 ) ), 'Skipped privacy page rejected' );
	$_POST = [
		'id'       => (string) $export_id,
		'security' => wp_create_nonce( 'wp-privacy-export-personal-data-' . $export_id )
	];
	$assert( is_wp_error( Requests::export_page( 'wrong@example.test' ) ), 'Native callback binds requested email' );
	$_POST = [];
	wp_set_current_user( $subject );
	$assert( is_wp_error( Requests::process( $export_id, 1 ) ), 'Subscriber cannot export personal data through internal adapter' );
	wp_set_current_user( $admin );
	$retain_id = $request( true );
	$retained = $run( $retain_id, true );
	$assert( ! is_wp_error( API::get_entry( $entries[0]['id'] ) ), 'Default manual retention preserves entry' );
	$assert( in_array( true, array_column( $retained, 'items_retained' ), true ), 'Retained data explicitly reported' );
	wp_delete_post( $retain_id, true );
	$definition = $form['definition'];
	$definition['settings']['privacy']['erasure'] = 'delete';
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$origin = wp_generate_uuid4();
	update_user_meta( $subject, '_lforms_registration_origin', $origin );
	update_user_meta( $subject, '_lforms_registration_pending', 1 );
	$ok( $wpdb->insert( Results::table(), [
		'form_id'        => $form['id'],
		'entry_id'       => $entries[0]['id'],
		'action_id'      => 99,
		'user_id'        => $subject,
		'approver_id'    => $admin,
		'origin'         => $origin,
		'state'          => 'pending',
		'activation'     => 'verify_email_admin',
		'role'           => 'subscriber',
		'password_mode'  => 'generated',
		'verified_email' => $email,
		'token_hash'     => hash( 'sha256', 'privacy proof' ),
		'created_at'     => gmdate( 'Y-m-d H:i:s' ),
		'updated_at'     => gmdate( 'Y-m-d H:i:s' )
	] ) );
	$registration_id = (int) $wpdb->insert_id;
	$ok( $wpdb->insert( ProfileResults::table(), [
		'form_id'    => $form['id'],
		'entry_id'   => $entries[1]['id'],
		'action_id'  => 100,
		'user_id'    => $subject,
		'state'      => 'pending',
		'old_email'  => $email,
		'new_email'  => 'proposed@example.test',
		'token_hash' => hash( 'sha256', 'profile proof' ),
		'created_at' => gmdate( 'Y-m-d H:i:s' ),
		'updated_at' => gmdate( 'Y-m-d H:i:s' )
	] ) );
	$erase_id = $request( true );
	$erased = $run( $erase_id, true );
	$assert( is_wp_error( API::get_entry( $entries[0]['id'] ) ), 'Opt-in permanent erasure removes matching entry' );
	$assert( ! is_wp_error( API::get_entry( $foreign['id'] ) ), 'Unrelated entry survives erasure' );
	$assert( (bool) get_userdata( $subject ), 'Native account preserved' );
	$record = Results::get( $registration_id );
	$assert( 'canceled' === $record['state'] && '' === $record['token_hash'] && '' === $record['verified_email'], 'Pending registration canceled and proof/email minimized' );
	$assert( (bool) get_user_meta( $subject, '_lforms_registration_pending', true ), 'Pending-access restriction survives journal erasure' );
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::index_table(), $entries[0]['id'] ) ), 'Derived indexes removed' );
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::notes_table(), $entries[0]['id'] ) ), 'Owned staff notes removed' );
	$assert( ! Contributors::unavailable( $foreign ), 'Active checked contributors recognized' );
	$assert( in_array( true, array_column( $erased, 'items_removed' ), true ), 'Native eraser reports removal' );
	$assert( false === strpos( wp_json_encode( $erased ), hash( 'sha256', 'privacy proof' ) ), 'Proof digests excluded from privacy responses' );
	$assert( false === strpos( wp_json_encode( get_post_meta( $erase_id, '_lforms_privacy_progress', true ) ), 'Saved answer' ), 'Privacy progress stores no exported answers' );
	WP_CLI::line( wp_json_encode( [
		'checks' => count( $checks ),
		'passed' => $checks
	], JSON_PRETTY_PRINT ) );
} finally {
	wp_set_current_user( $admin );
	$_POST = [];

	foreach ( $forms as $id ) {
		$form = API::get_form( $id );

		if ( ! is_wp_error( $form ) ) {
			$wpdb->delete( Results::table(), [ 'form_id' => $id ] );
			$wpdb->delete( ProfileResults::table(), [ 'form_id' => $id ] );
			$form = API::update_form( $id, [ 'status' => 'trash' ], $form['version'] );

			if ( ! is_wp_error( $form ) ) {
				LogicalForms\Loader::forms()->delete_trashed( $id, $form['version'], (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) ) );
			}
		}
	}

	foreach ( $requests as $id ) {
		wp_delete_post( $id, true );
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';

	foreach ( $users as $id ) {
		wp_delete_user( $id );
	}
}
