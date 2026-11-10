<?php
/**
 * Permanent Forms deletion with disposable local data.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Uploads;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Admin\Forms\Screen;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Disposable local test only.' );
}

global $wpdb;
$checks = 0;
$entry_states = [ 'accepted', 'spam', 'trash', 'test' ];
$archived_states = [ 'spam', 'trash' ];
$attachment_types = [ 'claimed', 'staged', 'unrelated' ];
$owned_tables = [ Installer::entries_table(), Installer::index_table(), RunStorage::table() ];
$assert = static function ( $yes, $message ) use ( &$checks ) {
	if ( ! $yes ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ' ' . $value->get_error_message() );
	}

	return $value;
};
$screen = new Screen( Loader::forms() );
$form = $ok( API::create_form( [
	'title'  => 'Single permanent deletion QA ' . wp_generate_uuid4(),
	'status' => 'inactive'
] ) );
$id = $form['id'];
$files = [];
$token = bin2hex( random_bytes( 16 ) );
$key = 'lforms_forms_delete_' . get_current_user_id() . '_' . $token;
$scheduled = wp_next_scheduled( 'logical_forms_upload_cleanup' );

try {
	$form = $ok( API::add_field( $id, [ 'type' => 'text' ], [], $form['version'] ) )['form'];
	$entries = [];

	foreach ( $entry_states as $status ) {
		$entry = $ok( API::create_entry( $id, [ 1 => 'Fixture ' . $status ], $form['version'], [ 'is_test' => 'test' === $status ] ) );

		if ( in_array( $status, $archived_states, true ) ) {
			$entry = $ok( API::update_entry( $entry['id'], [ 'status' => $status ], $entry['version'] ) );
		}

		$entries[] = $entry;
	}

	$run = $ok( RunStorage::insert(
		[
			'id'   => 1,
			'type' => 'email'
		],
		$entries[0],
		$form,
		null,
		'succeeded',
		'',
		[
			'key'    => hash( 'sha256', $token ),
			'reason' => 'initial'
		],
		1
	) );

	foreach ( $attachment_types as $type ) {
		$file = tempnam( sys_get_temp_dir(), 'lf-delete-' );
		file_put_contents( $file, 'disposable file' );
		$attachment = $ok( wp_insert_attachment( [ 'post_mime_type' => 'text/plain' ], $file, 0, true ) );
		$files[ $type ] = [ $attachment, $file ];

		if ( 'unrelated' === $type ) {
			continue;
		}

		$meta = [
			'form_id'   => $id,
			'field_id'  => 2,
			'owner'     => hash( 'sha256', $token ),
			'entry_id'  => 'claimed' === $type ? $entries[0]['id'] : 0,
			'expires'   => time() + 600,
			'name'      => 'fixture.txt',
			'mime'      => 'text/plain',
			'extension' => 'txt',
			'size'      => 15,
		];
		add_post_meta( $attachment, '_logical_forms_upload', wp_slash( wp_json_encode( $meta ) ), true );
		add_post_meta( $attachment, '_logical_forms_upload_form', $id, true );

		if ( 'staged' === $type ) {
			add_post_meta( $attachment, '_logical_forms_upload_expiry', time() + 600, true );
		}
	}

	$input = [
		'command'  => 'delete',
		'form_id'  => $id,
		'version'  => $form['version'],
		'_wpnonce' => wp_create_nonce( 'lforms_form_delete_' . $id . '_' . $form['version'] ),
		'lf_view'  => 'trash',
	];
	$assert( is_wp_error( $screen->process( $input ) ), 'Cannot prepare delete outside Trash' );
	$form = $ok( API::update_form( $id, [ 'status' => 'trash' ], $form['version'] ) );
	$input['version'] = $form['version'];
	$input['_wpnonce'] = wp_create_nonce( 'lforms_form_delete_' . $id . '_' . $form['version'] );
	$prepare = $ok( $screen->process( $input ) );
	$assert( 4 === $prepare['targets'][0]['entries'], 'Confirmation counts accepted, test, spam and trash' );
	$assert( $form === API::get_form( $id ), 'Preparing confirmation is read-only' );
	$assert( is_wp_error( Loader::forms()->delete_trashed( $id, $form['version'] - 1, 4 ) ), 'Stale version refused' );
	$assert( is_wp_error( Loader::forms()->delete_trashed( $id, $form['version'], 3 ) ), 'Stale count refused' );
	$assert( $form === API::get_form( $id ), 'Version and count failures preserve the form' );
	set_transient( $key, $prepare, MINUTE_IN_SECONDS );
	$confirm = [
		'token'    => $token,
		'_wpnonce' => wp_create_nonce( 'lforms_forms_delete_' . $token )
	];
	$assert( is_wp_error( $screen->process_deletion( array_replace( $confirm, [ '_wpnonce' => 'bad' ] ) ) ), 'Wrong nonce refused' );
	$assert( is_wp_error( $screen->process_deletion( $confirm + [ 'form_id' => $id ] ) ), 'Client cannot override confirmed targets' );
	$staged = $files['staged'][1];
	$block_file = static function ( $file ) use ( $staged ) {
		return $file === $staged ? '' : $file;
	};
	add_filter( 'wp_delete_file', $block_file );
	try {
		$result = $ok( $screen->process_deletion( $confirm ) );
	} finally {
		remove_filter( 'wp_delete_file', $block_file );
	}
	$assert( [ $id ] === $result['succeeded'] && ! $result['failures'], 'Confirmed form is permanently deleted' );
	$assert( is_wp_error( API::get_form( $id ) ), 'Form row is gone' );

	foreach ( $owned_tables as $table ) {
		$assert( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', $table, $id ) ), 'Owned rows removed from ' . $table );
	}

	$assert( ! get_post( $files['claimed'][0] ) && ! is_file( $files['claimed'][1] ), 'Claimed attachment and file removed' );
	$assert( get_post( $files['staged'][0] ) && is_file( $staged ) && str_contains( $result['message'], 'queued for cleanup' ), 'Failed file removal is reported and durable' );
	$assert( (int) get_post_meta( $files['staged'][0], '_logical_forms_upload_expiry', true ) <= time(), 'Existing cleanup can discover the queued attachment' );
	$assert( false !== wp_next_scheduled( 'logical_forms_upload_cleanup' ), 'Queued files have a scheduled cleanup retry' );
	$ok( Uploads::remove( $files['staged'][0], null, 'expired' ) );
	$assert( ! get_post( $files['staged'][0] ) && ! is_file( $staged ), 'Existing cleanup removal retries queued file' );
	$assert( get_post( $files['unrelated'][0] ) && is_file( $files['unrelated'][1] ), 'Unrelated Media record and file are intact' );
	$assert( is_wp_error( $screen->process_deletion( $confirm ) ), 'Confirmation cannot be replayed' );
} finally {
	if ( false === $scheduled ) {
		wp_clear_scheduled_hook( 'logical_forms_upload_cleanup' );
	}

	delete_transient( $key );

	foreach ( $files as $fixture_file ) {
		$attachment = $fixture_file[0];
		$file = $fixture_file[1];
		wp_delete_attachment( $attachment, true );

		if ( is_file( $file ) ) {
			unlink( $file );
		}
	}

	foreach ( $owned_tables as $table ) {
		$wpdb->delete( $table, [ 'form_id' => $id ] );
	}

	$wpdb->delete( Installer::table(), [ 'id' => $id ] );
}
$fixtures = [];
$token    = bin2hex( random_bytes( 16 ) );
$key      = 'lforms_forms_delete_' . get_current_user_id() . '_' . $token;

try {
	$names = [ 'First', 'Second', 'Third' ];

	foreach ( $names as $name ) {
		$form = $ok( API::create_form( [
			'title'  => 'Bulk permanent deletion QA ' . $name . ' ' . wp_generate_uuid4(),
			'status' => 'trash',
		] ) );
		$fixtures[ $form['id'] ] = $ok( API::get_form( $form['id'] ) );
	}

	$input = [
		'command'  => 'delete',
		'lf_view'  => 'trash',
		'_wpnonce' => wp_create_nonce( 'lforms_forms_bulk' ),
		'selected' => [],
		'proof'    => [],
	];
	$targets = array_slice( $fixtures, 0, 2, true );
	$ids     = array_keys( $targets );

	foreach ( $targets as $form ) {
		$input['selected'][]                = $form['id'] . ':' . $form['version'];
		$input['proof'][ $form['id'] ]['delete'] = wp_create_nonce( 'lforms_form_delete_' . $form['id'] . '_' . $form['version'] );
	}

	$forged = $input;
	$forged['proof'][ $ids[1] ]['delete'] = 'invalid';
	$assert( is_wp_error( $screen->process_bulk( $forged ) ), 'One forged proof blocks the bulk request' );
	$prepare = $ok( $screen->process_bulk( $input ) );
	$assert( $ids === array_column( $prepare['targets'], 'id' ), 'Bulk confirmation binds the exact two selected forms' );
	$assert( $targets[ $ids[0] ] === API::get_form( $ids[0] ), 'Bulk preflight leaves the selected forms intact' );
	set_transient( $key, $prepare, MINUTE_IN_SECONDS );
	$confirm = [
		'token'    => $token,
		'_wpnonce' => wp_create_nonce( 'lforms_forms_delete_' . $token )
	];
	$restored = $ok( API::update_form( $ids[1], [ 'status' => 'inactive' ], $targets[ $ids[1] ]['version'] ) );
	$result = $ok( $screen->process_deletion( $confirm ) );
	$assert( [ $ids[0] ] === $result['succeeded'] && $ids[1] === $result['failures'][0]['id'], 'Bulk confirmation reports the stale form and deletes the valid one' );
	$assert( is_wp_error( API::get_form( $ids[0] ) ), 'Fresh selected form is gone' );
	$assert( $restored === API::get_form( $ids[1] ), 'Restored form is preserved' );
	$remaining = array_diff_key( $fixtures, $targets );
	$unselected = reset( $remaining );
	$assert( $unselected === API::get_form( $unselected['id'] ), 'Unselected trashed form is preserved' );
	$assert( is_wp_error( $screen->process_deletion( $confirm ) ), 'Bulk confirmation cannot be replayed' );
} finally {
	delete_transient( $key );

	foreach ( array_keys( $fixtures ) as $id ) {
		$wpdb->delete( Installer::table(), [ 'id' => $id ] );
	}
}

WP_CLI::success( "$checks permanent deletion integration checks passed." );
