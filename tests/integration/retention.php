<?php
/**
 * Disposable retention batching, live guards and completed-journal acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;
use LogicalForms\Privacy\Settings;
use LogicalForms\Retention\Entries;
use LogicalForms\Retention\Policy;
use LogicalForms\Retention\Runner;
use LogicalForms\Settings\SiteTabs;
use LogicalFormsUserRegistration\Results;
use LogicalFormsUserRegistration\ProfileResults;
use LogicalFormsUserRegistration\Privacy as AccountPrivacy;
use LogicalFormsUserRegistration\Retention as AccountRetention;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

global $wpdb;
$checks = [];
$forms = [];
$users = [];
$journal_ids = [];
$profile_ids = [];
$posts = [];
$admin = get_current_user_id();
$old = gmdate( 'Y-m-d H:i:s', time() - 100 * DAY_IN_SECONDS );
$options = [];
$option_names = [ 'lforms_retention_progress', 'lforms_retention_files', 'lforms_retention_error', 'lforms_registration_retention', 'lforms_registration_retention_error', 'logical_forms_site_settings_user_registration' ];

foreach ( $option_names as $name ) {
	$options[ $name ] = get_option( $name, null );
}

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
$make_form = static function ( string $mode = 'keep' ) use ( &$forms, $ok ): array {
	$form = $ok( API::create_form( [ 'title' => 'Retention QA ' . wp_generate_uuid4() ] ) );
	$forms[] = $form['id'];
	$form = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) )['form'];
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$definition['settings']['privacy'] = [
		'retention'      => $mode,
		'retention_days' => 30
	];
	return $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
};
$make_entry = static function ( array $form, bool $aged = true ) use ( $ok, $old, $wpdb ): array {
	$entry = $ok( API::create_entry( $form['id'], [ 1 => 'Retention saved answer' ], $form['version'] ) );

	if ( $aged ) {
		$wpdb->update( Installer::entries_table(), [ 'created_at' => $old ], [ 'id' => $entry['id'] ] );
	}

	return $ok( API::get_entry( $entry['id'] ) );
};
$make_registration = static function ( array $form, int $entry, string $mode, string $state ) use ( &$users, &$journal_ids, $ok, $wpdb, $admin, $old ): array {
	$origin = wp_generate_uuid4();
	$identity = 'retentionqa_' . wp_rand();
	$user = $ok( wp_insert_user( [
		'user_login' => $identity,
		'user_email' => $identity . '@example.test',
		'user_pass'  => wp_generate_password(),
		'role'       => 'active' === $state ? 'subscriber' : Results::PENDING_ROLE
	] ) );
	$users[] = $user;
	update_user_meta( $user, '_lforms_registration_origin', $origin );
	$ok( false === $wpdb->insert( Results::table(), [
		'form_id'        => $form['id'],
		'entry_id'       => $entry,
		'action_id'      => 92,
		'user_id'        => $user,
		'approver_id'    => $admin,
		'origin'         => $origin,
		'state'          => $state,
		'activation'     => $mode,
		'role'           => 'subscriber',
		'password_mode'  => 'set_link',
		'auto_login'     => 1,
		'verified_email' => $identity . '@example.test',
		'verified_at'    => $old,
		'reviewed_email' => $identity . '@example.test',
		'reviewed_by'    => $admin,
		'reviewed_at'    => $old,
		'token_hash'     => hash( 'sha256', $origin ),
		'token_expires'  => $old,
		'mail_sent_at'   => $old,
		'created_at'     => $old,
		'updated_at'     => $old
	] ) ? new WP_Error( 'fixture_insert' ) : true );
	$id = (int) $wpdb->insert_id;
	$journal_ids[] = $id;

	if ( 'pending' === $state ) {
		update_user_meta( $user, '_lforms_registration_pending', $id );
	}

	return Results::get( $id );
};

try {
	$assert( 'keep' === Policy::fields()['retention']['default'], 'Entry retention defaults to indefinite storage' );
	$assert( 'keep' === $ok( SiteTabs::values( 'user_registration' ) )['completed_details'], 'Completed workflow cleanup defaults to indefinite storage' );
	$assert( is_wp_error( Policy::days_value( 0 ) ) && is_wp_error( Policy::days_value( -1 ) ) && is_wp_error( Policy::days_value( 36501 ) ) && true === Policy::days_value( 1 ), 'Native retention days enforce the full allowed range' );
	$keep = $make_form();
	$trash = $make_form( 'trash' );
	$delete = $make_form( 'delete' );
	$kept_entry = $make_entry( $keep );
	$young = $make_entry( $delete, false );
	$trash_entries = [];
	$delete_entries = [];

	for ( $i = 0; $i < 45; ++$i ) {
		$trash_entries[] = $make_entry( $trash );
	}

	for ( $i = 0; $i < 61; ++$i ) {
		$delete_entries[] = $make_entry( $delete );
	}

	$blocked = $make_entry( $delete );
	$run = $ok( RunStorage::insert( [
		'id'   => 91,
		'type' => 'email'
	], $blocked, $delete, [ 'message' => 'Owned pending fixture' ], 'queued', '', [
		'reason' => 'submission',
		'key'    => wp_generate_uuid4()
	], 1 ) );
	$policy = Settings::values( $delete );
	$statuses = [ 'queued', 'running', 'unknown', 'blocked', 'failed', 'held' ];

	foreach ( $statuses as $status ) {
		$wpdb->update( RunStorage::table(), [ 'status' => $status ], [ 'id' => $run['id'] ] );
		$outcome = Entries::apply( $blocked, $delete, $policy, time() );
		$assert( 1 === $outcome['deferred'] && ! is_wp_error( API::get_entry( $blocked['id'] ) ), 'Unfinished/uncertain action preserves its entry: ' . $status );
	}

	$wpdb->update( RunStorage::table(), [ 'status' => 'queued' ], [ 'id' => $run['id'] ] );
	$spam = $delete_entries[0];
	$ok( API::update_entry( $spam['id'], [ 'status' => 'spam' ], $spam['version'] ) );
	$already_trash = $delete_entries[1];
	$ok( API::update_entry( $already_trash['id'], [ 'status' => 'trash' ], $already_trash['version'] ) );
	$wpdb->update( Installer::entries_table(), [ 'is_test' => 1 ], [ 'id' => $delete_entries[2]['id'] ] );
	$preview_form = $delete;
	$preview = $ok( Policy::preview( $preview_form ) );
	$assert( 62 === $preview['count'] && $ok( API::get_form( $delete['id'] ) )['version'] === $delete['version'], 'Read-only preview counts existing age-rule candidates and preserves the saved form' );
	wp_set_current_user( 0 );
	$assert( is_wp_error( Runner::tick() ) && is_wp_error( Policy::preview( $delete ) ), 'Unprivileged CLI/web-style callers cannot invoke maintenance or preview' );
	wp_set_current_user( $admin );
	$failed_delete = $make_entry( $delete );
	$failed_trash = $make_entry( $trash );
	$blocked_id = $failed_delete['id'];
	$fail_write = static function ( string $query ) use ( &$blocked_id ): string {
		$table = Installer::entries_table();
		$write = 0 === strpos( $query, 'DELETE FROM `' . $table . '`' ) || 0 === strpos( $query, 'UPDATE `' . $table . '` SET `is_read`' );
		return $write && false !== strpos( $query, "`id` = '" . $blocked_id . "' " ) ? 'SELECT no_such_retention_column FROM `' . $table . '`' : $query;
	};
	$was_suppressed = $wpdb->suppress_errors( true );
	add_filter( 'query', $fail_write );

	try {
		$failed_outcome = Entries::apply( $failed_delete, $delete, $policy, time() );
		$assert( 1 === $failed_outcome['failed'] && 0 === $failed_outcome['removed'] && ! is_wp_error( API::get_entry( $failed_delete['id'] ) ) && (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::index_table(), $failed_delete['id'] ) ) > 0, 'A database write failure is reported and rolls back entry/index removal' );
		$blocked_id = $failed_trash['id'];
		$failed_outcome = Entries::apply( $failed_trash, $trash, Settings::values( $trash ), time() );
		$assert( 1 === $failed_outcome['failed'] && 'accepted' === API::get_entry( $failed_trash['id'] )['status'] && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT retention_trashed FROM %i WHERE id=%d', Installer::entries_table(), $failed_trash['id'] ) ), 'A failed Trash status write rolls back the private restore-protection receipt' );
	} finally {
		remove_filter( 'query', $fail_write );
		$wpdb->suppress_errors( $was_suppressed );
	}

	$registrations = [];
	$modes = [ 'immediate', 'verify_email', 'admin_approval', 'verify_email_admin' ];

	foreach ( $modes as $mode ) {
		$entry = $make_entry( $delete );
		$record = $make_registration( $delete, $entry['id'], $mode, 'immediate' === $mode ? 'active' : 'pending' );
		$registrations[ $mode ] = $record;
		$outcome = Entries::apply( $entry, $delete, $policy, time() );
		$assert( ( 'immediate' === $mode ? 1 === $outcome['removed'] : 1 === $outcome['deferred'] ), 'Retention handles the activation mode without advancing it: ' . $mode );

		if ( 'immediate' !== $mode ) {
			$fresh = Results::get( (int) $record['id'] );
			$assert( $fresh['token_hash'] === $record['token_hash'] && get_user_meta( (int) $record['user_id'], '_lforms_registration_pending', true ), 'Expired pending proof and native access restriction remain: ' . $mode );
		}
	}

	$profile_entry = $make_entry( $delete );
	$wpdb->insert( ProfileResults::table(), [
		'form_id'       => $delete['id'],
		'entry_id'      => $profile_entry['id'],
		'action_id'     => 93,
		'user_id'       => $registrations['immediate']['user_id'],
		'state'         => 'pending',
		'old_email'     => 'old@example.test',
		'new_email'     => 'new@example.test',
		'token_hash'    => hash( 'sha256', 'pending-profile' ),
		'token_expires' => time() - DAY_IN_SECONDS,
		'created_at'    => $old,
		'updated_at'    => $old
	] );
	$profile_id = (int) $wpdb->insert_id;
	$profile_ids[] = $profile_id;
	$outcome = Entries::apply( $profile_entry, $delete, $policy, time() );
	$assert( 1 === $outcome['deferred'] && 'pending' === ProfileResults::get( $profile_id )['state'], 'Expired pending profile email change protects its source entry' );
	$wpdb->update( ProfileResults::table(), [ 'state' => 'confirming' ], [ 'id' => $profile_id ] );
	$assert( 1 === Entries::apply( $profile_entry, $delete, $policy, time() )['deferred'], 'Interrupted profile confirmation is deferred' );
	$wpdb->update( ProfileResults::table(), [ 'state' => 'pending' ], [ 'id' => $profile_id ] );
	$post_entry = $make_entry( $delete );
	$post = $ok( wp_insert_post( [
		'post_title'  => 'Retention QA retained post',
		'post_status' => 'draft'
	], true ) );
	$posts[] = $post;
	$wpdb->insert( $wpdb->prefix . 'lforms_create_posts', [
		'form_id'   => $delete['id'],
		'entry_id'  => $post_entry['id'],
		'action_id' => 94,
		'post_id'   => $post,
		'origin'    => wp_generate_uuid4(),
		'state'     => 'building'
	] );
	$assert( 1 === Entries::apply( $post_entry, $delete, $policy, time() )['deferred'], 'Post creation in progress protects its source entry' );
	$wpdb->update( $wpdb->prefix . 'lforms_create_posts', [ 'state' => 'created' ], [ 'entry_id' => $post_entry['id'] ] );
	$post_candidate = $post_entry;
	$code = 'echo LogicalForms\\Retention\\Entries::apply(LogicalForms\\API::get_entry(' . $post_entry['id'] . '),LogicalForms\\API::get_form(' . $delete['id'] . '),LogicalForms\\Privacy\\Settings::values(LogicalForms\\API::get_form(' . $delete['id'] . ')),time())["deferred"];';
	$pipes = [];
	$child = proc_open( [ PHP_BINARY, '/usr/local/bin/wp', '--path=' . ABSPATH, '--user=1', '--skip-plugins=logical-forms-create-posts', 'eval', $code ], [
		0 => [ 'pipe', 'r' ],
		1 => [ 'pipe', 'w' ],
		2 => [ 'pipe', 'w' ]
	], $pipes );
	$child_result = stream_get_contents( $pipes[1] );
	$child_error = stream_get_contents( $pipes[2] );
	fclose( $pipes[0] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$assert( 0 === proc_close( $child ) && '1' === trim( $child_result ), 'Actual inactive integration blocks associated automatic entry deletion' );
	$stale = $make_entry( $delete );
	$fresh = $ok( API::update_entry( $stale['id'], [ 'is_read' => true ], $stale['version'] ) );
	$assert( 1 === Entries::apply( $stale, $delete, $policy, time() )['deferred'], 'A stale candidate cannot delete a newer entry version' );
	$changed = $delete;
	$changed['definition']['settings']['privacy']['retention'] = 'keep';
	$changed = $ok( API::update_form( $changed['id'], [ 'definition' => $changed['definition'] ], $changed['version'] ) );
	$assert( 1 === Entries::apply( $fresh, $delete, $policy, time() )['deferred'], 'A changed live form policy defeats the old cleanup candidate' );
	$changed['definition']['settings']['privacy']['retention'] = 'delete';
	$delete = $ok( API::update_form( $changed['id'], [ 'definition' => $changed['definition'] ], $changed['version'] ) );
	delete_option( 'lforms_retention_progress' );
	$injected = null;
	$ticks = 0;

	do {
		$state = $ok( Runner::tick() );
		++$ticks;

		if ( ! $injected && $state['active'] === $delete['id'] && $state['cursor'] ) {
			$injected = $make_entry( $delete );
		}

		$assert( $ticks < 100, 'Bounded retention cursor continues without starving later entries: batch ' . $ticks );
	} while ( ! $state['done'] );

	$assert( $ticks > 3, 'Actual scheduler processes multiple bounded pages' );
	$assert( ! is_wp_error( API::get_entry( $kept_entry['id'] ) ) && ! is_wp_error( API::get_entry( $young['id'] ) ), 'Indefinite policy and young entries are preserved' );
	$assert( is_wp_error( API::get_entry( $spam['id'] ) ) && is_wp_error( API::get_entry( $already_trash['id'] ) ) && is_wp_error( API::get_entry( $delete_entries[2]['id'] ) ), 'Spam, trash, test and API candidates follow the explicit deletion policy' );
	$assert( ! is_wp_error( API::get_entry( $blocked['id'] ) ) && is_wp_error( API::get_entry( $delete_entries[60]['id'] ) ), 'A retained queued entry does not starve later eligible candidates' );
	$assert( $injected && ! is_wp_error( API::get_entry( $injected['id'] ) ), 'Captured entry high-water mark excludes newly introduced old-date entries until a later cycle' );
	$assert( get_post( $post ) && is_wp_error( API::get_entry( $post_entry['id'] ) ), 'Checked local post references are removed while native created posts remain' );
	$trashed = $ok( API::get_entry( $trash_entries[0]['id'] ) );
	$assert( 'trash' === $trashed['status'] && ! array_key_exists( 'retention_trashed', $trashed ), 'Automatic Trash uses a private durable receipt without changing the public entry shape' );
	$restored = $ok( API::update_entry( $trashed['id'], [ 'status' => 'accepted' ], $trashed['version'] ) );
	$assert( 1 === Entries::apply( $restored, $trash, Settings::values( $trash ), time() )['deferred'] && 'accepted' === $ok( API::get_entry( $restored['id'] ) )['status'], 'Manual restoration remains protected from immediate automatic re-trashing' );
	$assert( get_option( 'lforms_retention_form_' . $delete['id'] )['removed'] >= 61 && get_option( 'lforms_retention_form_' . $delete['id'] )['deferred'] >= 4, 'Per-form cleanup status reports actual removed and protected counts' );
	$assert( wp_next_scheduled( 'logical_forms_retention_daily' ) && wp_next_scheduled( 'logical_forms_retention_wake' ), 'Daily schedule and bounded continuation are registered' );

	$terminal = $make_registration( $keep, 99000001, 'verify_email_admin', 'active' );
	$profile_user = (int) $terminal['user_id'];
	$wpdb->insert( ProfileResults::table(), [
		'form_id'    => 99000000,
		'entry_id'   => 99000002,
		'action_id'  => 95,
		'user_id'    => $profile_user,
		'state'      => 'confirmed',
		'old_email'  => 'old-completed@example.test',
		'new_email'  => 'new-completed@example.test',
		'token_hash' => hash( 'sha256', 'completed-profile' ),
		'created_at' => $old,
		'updated_at' => $old
	] );
	$completed_profile = (int) $wpdb->insert_id;
	$profile_ids[] = $completed_profile;

	for ( $i = 0; $i < 30; ++$i ) {
		$wpdb->insert( ProfileResults::table(), [
			'form_id'    => 99000000,
			'entry_id'   => 99000100 + $i,
			'action_id'  => 95,
			'user_id'    => $profile_user,
			'state'      => 'updated',
			'old_email'  => 'completed-batch@example.test',
			'created_at' => $old,
			'updated_at' => $old,
		] );
		$profile_ids[] = (int) $wpdb->insert_id;
	}

	$journal_tables = [ Results::table(), ProfileResults::table() ];
	$owned_ids = [ $journal_ids, $profile_ids ];

	foreach ( $journal_tables as $index => $table ) {
		$aged = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE updated_at<%s LIMIT 500', $table, gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
		$assert( ! array_diff( array_map( 'intval', $aged ), $owned_ids[ $index ] ), 'Isolated maintenance has no unrelated aged journal candidates: source ' . $index );
	}

	$hash = get_userdata( $profile_user )->user_pass;
	$owner = new AccountPrivacy();
	$second = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$lock_name = 'lforms-reg:' . substr( hash( 'sha256', Results::table() . ':registration:' . $terminal['id'] ), 0, 48 );
	$second->get_var( $second->prepare( 'SELECT GET_LOCK(%s,0)', $lock_name ) );
	$assert( 'deferred' === $owner->minimize_completed( (int) $terminal['id'], false, gmdate( 'Y-m-d H:i:s' ) ), 'Real second-connection workflow lock prevents concurrent minimization' );
	$second->get_var( $second->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	$second->close();
	update_user_meta( $profile_user, '_lforms_registration_pending', (int) $terminal['id'] );
	$assert( 'deferred' === $owner->minimize_completed( (int) $terminal['id'], false, gmdate( 'Y-m-d H:i:s' ) ), 'An active receipt with a remaining native pending marker is treated as an interrupted activation' );
	delete_user_meta( $profile_user, '_lforms_registration_pending' );
	$wpdb->update( Results::table(), [ 'error_code' => 'interrupted' ], [ 'id' => $terminal['id'] ] );
	$assert( 'deferred' === $owner->minimize_completed( (int) $terminal['id'], false, gmdate( 'Y-m-d H:i:s' ) ), 'A settled-looking record with an uncertain outcome code remains available for staff recovery' );
	$wpdb->update( Results::table(), [ 'error_code' => '' ], [ 'id' => $terminal['id'] ] );
	$assert( true === AccountRetention::maintain() && Results::get( (int) $terminal['id'] )['token_hash'] === $terminal['token_hash'], 'Advanced default keep does not minimize completed details' );
	$site_state = $ok( SiteTabs::state( 'user_registration' ) );
	$assert( is_wp_error( SiteTabs::submit( 'user_registration', [
		'completed_details' => 'minimize',
		'retention_days'    => '0'
	], $site_state['version'] ) ), 'Advanced site settings reject invalid retention days' );
	$ok( SiteTabs::submit( 'user_registration', [
		'completed_details' => 'minimize',
		'retention_days'    => '30'
	], $site_state['version'] ) );
	delete_option( 'lforms_registration_retention' );
	$rounds = 0;

	do {
		$done = AccountRetention::maintain();
		++$rounds;
	} while ( ! $done && $rounds < 100 );

	$assert( $done && $rounds > 1, 'Independent registration/profile cursors finish multiple bounded pages' );
	$minimal = Results::get( (int) $terminal['id'] );
	$profile_minimal = ProfileResults::get( $completed_profile );
	$assert( '' === $minimal['verified_email'] && '' === $minimal['reviewed_email'] && '' === $minimal['token_hash'] && 0 === (int) $minimal['reviewed_by'] && 0 === (int) $minimal['auto_login'], 'Completed registration contact/proof/reviewer/login details are minimized' );
	$assert( $terminal['origin'] === $minimal['origin'] && $terminal['user_id'] === $minimal['user_id'] && 'active' === $minimal['state'] && $old === $minimal['updated_at'], 'Account/origin/state/replay receipt and workflow clock remain stable' );
	$assert( '' === $profile_minimal['old_email'] && '' === $profile_minimal['new_email'] && '' === $profile_minimal['token_hash'], 'Completed profile details are minimized even without a source form or entry' );
	$assert( get_userdata( $profile_user )->user_pass === $hash && 'subscriber' === get_userdata( $profile_user )->roles[0], 'Maintenance preserves native account credentials and access role' );
	$assert( Results::for_entry( $keep['id'], 99000001, 92 )['id'] === $terminal['id'], 'Minimum occurrence receipt remains available to prevent repeated registration work' );
	$pending = Results::get( (int) $registrations['verify_email_admin']['id'] );
	$assert( 'pending' === $pending['state'] && '' !== $pending['token_hash'] && get_user_meta( (int) $pending['user_id'], '_lforms_registration_pending', true ), 'Completed cleanup preserves expired pending combined approval and native restrictions' );
	$assert( 'pending' === ProfileResults::get( $profile_id )['state'] && '' !== ProfileResults::get( $profile_id )['token_hash'], 'Completed cleanup preserves pending profile-email workflow' );
	$assert( true === AccountRetention::maintain() && Results::get( (int) $terminal['id'] ) === $minimal, 'Repeated maintenance is idempotent and does not refresh receipt timestamps' );
	$assert( get_option( 'lforms_registration_retention' )['minimized'] >= 2 && get_option( 'lforms_registration_retention' )['deferred'] >= 4, 'Advanced cleanup reports minimized and deferred outcomes without account payloads' );
	$assert( 'queued' === RunStorage::get( (int) $run['id'] )['status'], 'Automatic retention does not cancel queued actions to make entries eligible' );
	delete_option( 'lforms_retention_progress' );
	$storage_failure = static function ( string $query ): string {
		return false !== strpos( $query, 'SELECT MAX(id) FROM `' . Installer::table() . '`' ) ? 'SELECT no_such_retention_column FROM `' . Installer::table() . '`' : $query;
	};
	$was_suppressed = $wpdb->suppress_errors( true );
	add_filter( 'query', $storage_failure );

	try {
		$assert( is_wp_error( Runner::tick() ) && get_option( 'lforms_retention_error' ), 'Interrupted storage produces a visible safe failure receipt without pretending cleanup succeeded' );
	} finally {
		remove_filter( 'query', $storage_failure );
		$wpdb->suppress_errors( $was_suppressed );
	}

	$ok( Runner::tick() );
	$assert( ! get_option( 'lforms_retention_error' ), 'A successful resumed batch clears the interruption receipt' );
	echo wp_json_encode( [
		'checks' => count( $checks ),
		'passed' => $checks
	], JSON_PRETTY_PRINT ) . "\n";
} finally {
	wp_set_current_user( $admin );

	foreach ( $forms as $id ) {
		$form = API::get_form( $id );

		if ( ! is_wp_error( $form ) ) {
			$form = $ok( API::update_form( $id, [ 'status' => 'trash' ], $form['version'] ) );
			$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) );
			$ok( Loader::forms()->delete_trashed( $id, $form['version'], $count ) );
		}
	}

	foreach ( $journal_ids as $id ) {
		$wpdb->delete( Results::table(), [ 'id' => $id ] );
	}

	foreach ( $profile_ids as $id ) {
		$wpdb->delete( ProfileResults::table(), [ 'id' => $id ] );
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';

	foreach ( $users as $id ) {
		wp_delete_user( $id );
	}

	foreach ( $posts as $id ) {
		wp_delete_post( $id, true );
	}

	foreach ( $options as $name => $value ) {
		if ( null === $value ) {
			delete_option( $name );
		} else {
			update_option( $name, $value, false );
		}
	}

	wp_clear_scheduled_hook( 'logical_forms_retention_wake' );
}
