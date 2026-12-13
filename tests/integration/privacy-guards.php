<?php
/**
 * Privacy concurrency/failure boundaries and independent retained destinations.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Privacy\Entries;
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
$admin = get_current_user_id();
$checks = [];
$forms = [];
$accounts = [];
$native_posts = [];
$created_help_table = false;
$email = 'privacyguard_' . wp_rand() . '@example.test';
$assert = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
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

try {
	$form = $ok( API::create_form( [ 'title' => 'Privacy guard QA ' . wp_generate_uuid4() ] ) );
	$forms[] = $form['id'];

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
	$definition['settings']['privacy'] = [
		'subject'       => 'email',
		'email_field'   => 1,
		'export'        => true,
		'erasure'       => 'delete',
		'export_fields' => [ '3' ]
	];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$entry = $ok( API::create_entry( $form['id'], [
		1 => $email,
		2 => 'private-third-party@example.test',
		3 => 'Allowed saved answer'
	], $form['version'] ) );
	$projection = Projection::entry( $entry, $form, Settings::values( $form ) );
	$assert( false === strpos( wp_json_encode( $projection ), 'private-third-party' ) && false !== strpos( wp_json_encode( $projection ), 'Allowed saved answer' ), 'Export selection excludes other people’s fields' );
	$forged = $entry;
	$forged['field_values'][4] = 'must-never-export';
	$policy = Settings::values( $form );
	$policy['export_fields'] = [];
	$assert( false === strpos( wp_json_encode( Projection::entry( $forged, $form, $policy ) ), 'must-never-export' ), 'Sensitive fields excluded independently of selection' );
	$nested_form = $form;
	$nested_form['definition']['fields'][5] = [
		'type'     => 'repeater',
		'settings' => [ 'label' => 'Rows' ]
	];
	$nested_form['definition']['fields'][6] = [
		'type'     => 'text',
		'settings' => [ 'label' => 'Selected child' ]
	];
	$nested_form['definition']['fields'][7] = [
		'type'     => 'text',
		'settings' => [ 'label' => 'Other child' ]
	];
	$forged['field_values'] = [
		5 => [
			'rows' => [
				[
					'id'     => '1',
					'fields' => [
						6 => 'Selected repeated answer',
						7 => 'Excluded repeated answer',
						4 => 'Nested secret'
					]
				],
			],
		],
	];
	$policy['export_fields'] = [ '6' ];
	$nested = wp_json_encode( Projection::entry( $forged, $nested_form, $policy ) );
	$assert( false !== strpos( $nested, 'Selected repeated answer' ) && false === strpos( $nested, 'Excluded repeated answer' ) && false === strpos( $nested, 'Nested secret' ), 'Repeated child selection preserves row labels without exporting sibling fields or secrets' );
	$policy = Settings::values( $form );
	$assert( ! Entries::matches( array_replace( $entry, [ 'user_id' => $admin ] ), $form, $policy, 'someone-else@example.test', $admin ), 'Actor cannot override email-subject policy' );
	$upper = $ok( Entries::upper() );
	$action = [
		'id'   => 91,
		'type' => 'email'
	];
	$run = $ok( RunStorage::insert( $action, $entry, $form, [ 'private' => 'frozen envelope' ], 'running', '', [
		'reason' => 'submission',
		'key'    => wp_generate_uuid4()
	], 1 ) );
	$outcome = $ok( Entries::scan( $email, $entry['id'] - 1, $upper, true ) );
	$assert( $outcome['items_retained'] && ! is_wp_error( API::get_entry( $entry['id'] ) ), 'Running transport blocks entry erasure' );
	$wpdb->update( RunStorage::table(), [ 'status' => 'unknown' ], [ 'id' => $run['id'] ] );
	$outcome = $ok( Entries::scan( $email, $entry['id'] - 1, $upper, true ) );
	$assert( $outcome['items_retained'] && ! is_wp_error( API::get_entry( $entry['id'] ) ), 'Unknown transport outcome is retained for review' );
	$wpdb->update( RunStorage::table(), [ 'status' => 'queued' ], [ 'id' => $run['id'] ] );
	$old = $entry;
	$entry = $ok( API::update_entry( $entry['id'], [ 'is_read' => true ], $entry['version'] ) );
	$assert( is_wp_error( Loader::entries()->erase_personal_data( $entry['id'], $old['version'], static function (): bool { return true; } ) ), 'Stale entry version cannot erase newer data' );
	$post = $ok( wp_insert_post( [
		'post_title'  => 'Privacy native destination QA',
		'post_status' => 'draft'
	], true ) );
	$native_posts[] = $post;
	$wpdb->insert( $wpdb->prefix . 'lforms_create_posts', [
		'form_id'   => $form['id'],
		'entry_id'  => $entry['id'],
		'action_id' => 91,
		'post_id'   => $post,
		'origin'    => 'privacyqa-' . wp_generate_uuid4(),
		'state'     => 'created'
	] );
	$child_code = 'echo count(LogicalForms\\Privacy\\Contributors::unavailable(["id"=>' . $entry['id'] . ',"form_id"=>' . $entry['form_id'] . ']));';
	$pipes = [];
	$child = proc_open( [ PHP_BINARY, '/usr/local/bin/wp', '--path=' . ABSPATH, '--user=' . $admin, '--skip-plugins=logical-forms-create-posts', 'eval', $child_code ], [
		0 => [ 'pipe', 'r' ],
		1 => [ 'pipe', 'w' ],
		2 => [ 'pipe', 'w' ]
	], $pipes );
	fclose( $pipes[0] );
	$missing = stream_get_contents( $pipes[1] );
	$child_error = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$assert( 0 === proc_close( $child ) && (int) $missing > 0, 'Actual inactive Create Posts contributor is detected for retained local data' );
	$outcome = $ok( Entries::scan( $email, $entry['id'] - 1, $upper, true ) );
	$assert( is_wp_error( API::get_entry( $entry['id'] ) ) && $outcome['items_removed'], 'Queued envelope and entry removed after running guard clears' );
	$assert( null === $wpdb->get_var( $wpdb->prepare( 'SELECT payload FROM %i WHERE id=%d', RunStorage::table(), $run['id'] ) ), 'Frozen action envelope removed with entry' );
	$assert( (bool) get_post( $post ) && false !== strpos( implode( ' ', $outcome['messages'] ), (string) $post ), 'Native post preserved and reference reported before unlinking' );
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', $wpdb->prefix . 'lforms_create_posts', $entry['id'] ) ), 'Create Posts local cleanup verified' );
	$owner = new LogicalFormsUserRegistration\Privacy();
	$now = gmdate( 'Y-m-d H:i:s' );
	$activation_modes = [
		'immediate',
		'verify_email',
		'admin_approval',
		'verify_email_admin',
	];

	foreach ( $activation_modes as $offset => $mode ) {
		$address = 'privacyguard_' . wp_rand() . '@example.test';
		$origin = wp_generate_uuid4();
		$user = $ok( wp_insert_user( [
			'user_login' => 'privacyguard_' . wp_rand(),
			'user_email' => $address,
			'user_pass'  => wp_generate_password(),
			'role'       => 'immediate' === $mode ? 'subscriber' : Results::PENDING_ROLE
		] ) );
		$accounts[] = $user;
		update_user_meta( $user, '_lforms_registration_origin', $origin );

		if ( 'immediate' !== $mode ) {
			update_user_meta( $user, '_lforms_registration_pending', 999 );
		}

		$wpdb->insert( Results::table(), [
			'form_id'        => $form['id'],
			'entry_id'       => 99000000 + $offset,
			'action_id'      => 92,
			'user_id'        => $user,
			'approver_id'    => $admin,
			'origin'         => $origin,
			'state'          => 'immediate' === $mode ? 'active' : 'pending',
			'activation'     => $mode,
			'role'           => 'subscriber',
			'password_mode'  => 'generated',
			'auto_login'     => 1,
			'verified_email' => $address,
			'reviewed_email' => $address,
			'token_hash'     => hash( 'sha256', $mode ),
			'created_at'     => $now,
			'updated_at'     => $now
		] );
		$id = (int) $wpdb->insert_id;
		$export = $ok( $owner->registrations( $address, $id - 1, $id, false ) );
		$assert( 1 === count( $export['data'] ), 'Orphan registration exports through proven native origin: ' . $mode );
		$lock = Results::lock( 'registration:' . $id );
		$assert( '' !== $lock, 'Workflow lock available before privacy operation' );

		try {
			if ( 0 === $offset ) {
				// A separate WordPress process must respect the actual registration lock on either engine.
				$worker = sprintf(
					'echo wp_json_encode( ( new LogicalFormsUserRegistration\Privacy() )->registrations( %s, %d, %d, true ) );',
					wp_json_encode( $address ),
					$id - 1,
					$id
				);
				$result = WP_CLI::launch_self( 'eval', [ $worker ], [], false, true );
				$busy   = json_decode( $result->stdout, true );
				$assert( 0 === $result->return_code && isset( $busy['items_removed'], $busy['items_retained'] ), 'Independent registration eraser returned a result' );
				$assert( ! $busy['items_removed'] && $busy['items_retained'], 'Real second-connection workflow lock prevents concurrent privacy mutation' );
			}
		} finally {
			Results::unlock( $lock );
		}

		$erased = $ok( $owner->registrations( $address, $id - 1, $id, true ) );
		$record = Results::get( $id );
		$assert( $erased['items_retained'] && '' === $record['token_hash'] && '' === $record['reviewed_email'] && 0 === (int) $record['auto_login'], 'Proofs minimized and automatic login disarmed: ' . $mode );
		$assert( (bool) get_userdata( $user ) && ( 'immediate' === $mode ? 'active' === $record['state'] : LogicalForms\Accounts\PendingAccess::pending( $user ) ), 'Native account/access preserved: ' . $mode );
		$wpdb->update( Results::table(), [ 'state' => 'creating' ], [ 'id' => $id ] );
		$uncertain = $ok( $owner->registrations( $address, $id - 1, $id, true ) );
		$assert( ! $uncertain['items_removed'] && $uncertain['items_retained'], 'Uncertain native insert never replayed by privacy: ' . $mode );
		$wpdb->delete( Results::table(), [ 'id' => $id ] );
	}

	$user = $accounts[0];
	$address = get_userdata( $user )->user_email;
	$wpdb->insert( ProfileResults::table(), [
		'form_id'    => $form['id'],
		'entry_id'   => 99100000,
		'action_id'  => 93,
		'user_id'    => $user,
		'state'      => 'pending',
		'old_email'  => $address,
		'new_email'  => 'unverified-request@example.test',
		'token_hash' => hash( 'sha256', 'old proof' ),
		'created_at' => $now,
		'updated_at' => $now
	] );
	$id = (int) $wpdb->insert_id;
	$unknown = $ok( $owner->profiles( 'unverified-request@example.test', $id - 1, $id, false ) );
	$assert( $unknown['items_retained'] && false === strpos( wp_json_encode( $unknown['data'] ), $address ), 'Unverified proposed address cannot export current account history' );
	$owner->profiles( $address, $id - 1, $id, true );
	$record = ProfileResults::get( $id );
	$assert( 'canceled' === $record['state'] && '' === $record['old_email'] && '' === $record['new_email'] && get_userdata( $user )->user_email === $address, 'Orphan profile proof canceled without changing native email' );
	$wpdb->delete( ProfileResults::table(), [ 'id' => $id ] );
	$helper = dirname( LFORMS_PATH ) . '/logical-forms-help-scout/src/';

	if ( file_exists( $helper . 'Privacy.php' ) ) {
		require_once $helper . 'Results.php';
		require_once $helper . 'Privacy.php';
		$help_table = LogicalFormsHelpScout\Results::table();

		// Use the add-on's current table definition without changing its installation marker.
		if ( $help_table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $help_table ) ) ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed first-party schema on the disposable test site.
			$created_help_table = false !== $wpdb->query( LogicalFormsHelpScout\Results::schema() );
			$assert( $created_help_table, 'Temporary Help Scout reference table created' );
		}

		LogicalFormsHelpScout\Privacy::register();
		$help_entry = $ok( API::create_entry( $form['id'], [
			1 => $email,
			3 => 'Help Scout local reference QA'
		], $form['version'] ) );
		$wpdb->insert( $help_table, [
			'form_id'          => $form['id'],
			'entry_id'         => $help_entry['id'],
			'action_id'        => 97,
			'conversation_id'  => '990000001',
			'conversation_url' => 'https://example.test/qa',
			'created_at'       => $now
		] );
		$help_result = $ok( Entries::scan( $email, $help_entry['id'] - 1, $help_entry['id'], true ) );
		$assert( $help_result['items_removed'] && $help_result['items_retained'] && false !== strpos( implode( ' ', $help_result['messages'] ), '990000001' ), 'Help Scout local references erased transactionally and remote destination reported without API calls' );
		$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', $help_table, $help_entry['id'] ) ), 'Help Scout checked cleanup leaves no local reference' );
	}

	WP_CLI::line( wp_json_encode( [
		'checks' => count( $checks ),
		'passed' => $checks
	], JSON_PRETTY_PRINT ) );
} finally {
	wp_set_current_user( $admin );

	foreach ( $forms as $id ) {
		$wpdb->delete( Results::table(), [ 'form_id' => $id ] );
		$wpdb->delete( ProfileResults::table(), [ 'form_id' => $id ] );
		$form = API::get_form( $id );

		if ( ! is_wp_error( $form ) ) {
			$form = API::update_form( $id, [ 'status' => 'trash' ], $form['version'] );

			if ( ! is_wp_error( $form ) ) {
				Loader::forms()->delete_trashed( $id, $form['version'], (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) ) );
			}
		}
	}

	foreach ( $native_posts as $id ) {
		wp_delete_post( $id, true );
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';

	foreach ( $accounts as $id ) {
		wp_delete_user( $id );
	}

	if ( $created_help_table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE %i', $wpdb->prefix . 'lforms_helpscout_results' ) );
	}
}
