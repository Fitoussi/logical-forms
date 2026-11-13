<?php
/**
 * Verify upload reference authorization, query bounds, and receipt replay.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Entries\Display;
use LogicalForms\Database\Installer;
use LogicalForms\Frontend\Renderer;
use LogicalForms\Http\SubmissionsController;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$assert = static function ( bool $passed, string $check ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $check );
	}
};
$ok = static function ( $result ) use ( $assert ) {
	$assert( ! is_wp_error( $result ), is_wp_error( $result ) ? $result->get_error_message() : '' );
	return $result;
};
$snapshot = static function () use ( $wpdb, $assert ): array {
	$hashes = [];

	foreach ( Installer::tables() as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
		$assert( ! $wpdb->last_error, 'Preservation query failed.' );
		$hashes[ $table ] = hash( 'sha256', wp_json_encode( $rows ) );
	}

	return $hashes;
};
$baseline    = $snapshot();
$admin       = get_current_user_id();
$form_id     = 0;
$attachments = [];
$path        = tempnam( sys_get_temp_dir(), 'lforms-upload-navigation-' );
$assert( is_string( $path ), 'Create owned temporary file.' );

try {
	file_put_contents( $path, 'Upload navigation fixture' );
	$form    = $ok( API::create_form( [ 'title' => 'Upload navigation QA ' . wp_generate_uuid4() ] ) );
	$form_id = $form['id'];
	$types   = [ 'file_upload', 'file_upload', 'text' ];

	foreach ( $types as $type ) {
		$form = $ok( API::add_field( $form_id, [ 'type' => $type ], [], $form['version'] ) )['form'];
	}

	$placement = [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][2]['id'],
	];
	$form       = $ok( API::add_field( $form_id, [ 'type' => 'page_break' ], $placement, $form['version'] ) )['form'];
	$definition = $form['definition'];
	$definition['fields'][1]['settings']['multiple']  = true;
	$definition['fields'][1]['settings']['max_files'] = 2;

	foreach ( $definition['actions']['items'] as &$action ) {
		if ( 'notifications' === $action['area'] ) {
			$action['enabled'] = false;
		}
	}

	unset( $action );
	$form = $ok( API::update_form( $form_id, [ 'definition' => $definition ], $form['version'] ) );
	wp_set_current_user( 0 );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
	$request                    = $ok( Browser::issue( $form ) );
	$other                      = $ok( Browser::issue( $form ) );
	$request['complete']        = $request['token'];
	$request['website']         = '';
	$request['page']            = '2';
	$request['intent']          = 'previous';
	$metadata                   = [
		'form_id'   => $form_id,
		'field_id'  => 1,
		'owner'     => Browser::key( $request['attempt'] ),
		'entry_id'  => 0,
		'expires'   => time() + 300,
		'name'      => '',
		'mime'      => 'image/png',
		'extension' => 'png',
		'size'      => 7123,
		'storage'   => 'private',
	];
	$attach = static function ( string $name, array $changes = [], string $file = '' ) use ( $metadata, $ok, &$attachments ): string {
		$id            = $ok( wp_insert_attachment( [ 'post_mime_type' => 'image/png' ], $file, 0, true ) );
		$attachments[] = $id;
		$record        = array_replace( $metadata, [ 'name' => $name ], $changes );
		add_post_meta( $id, '_logical_forms_upload', wp_slash( wp_json_encode( $record ) ), true );
		return (string) $id;
	};
	$first    = $attach( 'owned-first.png', [ 'token' => bin2hex( random_bytes( 32 ) ) ], $path );
	$second   = $attach( 'owned-second.png' );
	$removed  = $attach( 'remove-me.png' );
	$foreign  = [
		'other-owner' => $attach( 'other-owner.png', [ 'owner' => Browser::key( $other['attempt'] ) ] ),
		'other-form'  => $attach( 'other-form.png', [ 'form_id' => $form_id + 1 ] ),
		'other-field' => $attach( 'other-field.png', [ 'field_id' => 2 ] ),
		'public-file' => $attach( 'public-file.png', [ 'storage' => null ] ),
		'expired'     => $attach( 'expired.png', [ 'expires' => time() - 60 ] ),
		'deleting'    => $attach( 'deleting.png', [ 'deleting' => true ] ),
		'claimed'     => $attach( 'claimed.png', [ 'entry_id' => PHP_INT_MAX ] ),
		'nonexistent' => '9999999999999999',
	];
	$workflow = Loader::submissions();
	$renderer = new Renderer( Loader::forms() );
	$rest     = new SubmissionsController( Loader::forms(), $workflow, $renderer );
	$reads    = 0;
	$observe  = static function ( string $sql ) use ( &$reads ): string {
		if ( str_starts_with( $sql, 'SELECT' ) && str_contains( $sql, "'_logical_forms_upload'" ) ) {
			++$reads;
		}

		return $sql;
	};
	$native = static function ( array $changes, array $files = [] ) use ( $request, $workflow, $renderer, $form_id, $ok ): array {
		$result = $workflow->request( array_replace( $request, $changes ), $files );
		$renderer->response( $form_id, $result );
		return [ $result, $ok( $renderer->render( $form_id ) ) ];
	};
	$ajax = static function ( array $changes ) use ( $request, $form_id, $rest, $ok ): WP_REST_Response {
		$operation = new WP_REST_Request( 'POST' );
		$operation->set_url_params( [ 'form_id' => $form_id ] );
		$operation->set_body_params( [ 'logical_forms' => array_replace( $request, $changes ) ] );
		return $ok( $rest->process( $operation ) );
	};
	$status = static function ( array $result ): int {
		$error = $result['error'] ?? null;
		return $error ? ( $error->get_error_data()['status'] ?? 422 ) : 200;
	};

	add_filter( 'query', $observe );
	list( $result, $html ) = $native( [ 'uploads' => [ 1 => [ $second, $first ] ] ] );
	$assert( 200 === $status( $result ) && 1 === $result['page'], 'Previous retains owned files.' );
	$assert( str_contains( $html, 'owned-first.png' ) && str_contains( $html, 'owned-second.png' ) && strpos( $html, 'owned-second.png' ) < strpos( $html, 'owned-first.png' ), 'Native response renders owned filenames in selection order.' );
	$assert( str_contains( $html, size_format( $metadata['size'] ) ), 'Native response renders the authorized file size.' );
	$assert( 2 === $reads, 'Two references use one metadata query at intake and one at render. Got ' . $reads );
	list( $result, $html ) = $native( [ 'fields' => [ 1 => [ $first ] ] ] );
	$assert( 200 === $status( $result ) && str_contains( $html, 'owned-first.png' ), 'The ordinary field map accepts and renders owned references.' );
	$result = $ajax(
		[
			'page'    => '1',
			'intent'  => 'next',
			'uploads' => [ 1 => [ $first ] ],
		]
	);
	$assert( 200 === $result->get_status() && 2 === $result->get_data()['page'], 'AJAX Next accepts the owned attachment.' );

	foreach ( $foreign as $reason => $id ) {
		$input = [ 1 => [ $id ] ];
		list( $result, $html ) = $native( [ 'uploads' => $input ] );
		$assert( 403 === $status( $result ) && ! str_contains( $html, 'data-upload-id="' . $id . '"' ), 'Native navigation rejects ' . $reason );
		list( $result, $html ) = $native(
			[
				'fields' => $input,
				'intent' => 'invalid',
			]
		);
		$assert( 400 === $status( $result ) && ! str_contains( $html, 'data-upload-id="' . $id . '"' ) && ! str_contains( $html, $reason . '.png' ), 'Early error discloses no reference or filename for ' . $reason );
		$assert( 403 === $ajax( [ 'fields' => $input ] )->get_status(), 'AJAX rejects forged ordinary field values for ' . $reason );
	}

	$reads = 0;
	list( $result, $html ) = $native(
		[
			'fields'   => [ 1 => [ $first ] ],
			'complete' => 'forged',
		]
	);
	$assert( 200 !== $status( $result ) && ! str_contains( $html, 'owned-first.png' ) && 0 === $reads, 'A forged signature cannot look up or render an otherwise owned upload.' );
	list( $result ) = $native( [ 'remove_uploads' => [ 1 => [ $removed, $foreign['other-field'] ] ] ] );
	$assert( 403 === $status( $result ) && get_post( (int) $removed ), 'A forged removal does not delete a valid earlier selection.' );
	list( $result ) = $native( [ 'remove_uploads' => [ 1 => [ $removed ] ] ] );
	$assert( 200 === $status( $result ) && ! get_post( (int) $removed ), 'A valid removal deletes the pending attachment.' );

	$large = array_fill( 0, 10000, $first );
	$reads = 0;
	$maps  = [ 'uploads', 'remove_uploads', 'fields' ];

	foreach ( $maps as $key ) {
		list( $result, $html ) = $native( [ $key => [ 1 => $large ] ] );
		$assert( 422 === $status( $result ) && ! str_contains( $html, 'data-upload-id=' ), 'Reject oversized duplicate references before normalization in ' . $key );
	}

	list( $result ) = $native( [], [ 'name' => [ 'fields' => [ 1 => array_fill( 0, 3, 'too-many.png' ) ] ] ] );
	$assert( 422 === $status( $result ), 'Native multipart input obeys the configured maximum.' );
	$assert( 422 === $ajax( [ 'uploads' => [ 2 => [ $first, $second ] ] ] )->get_status(), 'AJAX enforces the single-file limit before ownership lookup.' );
	$mixed = [
		1 => [ $first ],
		2 => [ $first, $second ],
	];
	$assert( 422 === $ajax( [ 'uploads' => $mixed ] )->get_status(), 'An oversized field rejects the request before looking up earlier fields.' );
	list( $result, $html ) = $native(
		[
			'fields' => [ 1 => range( 1, 10000 ) ],
			'intent' => 'invalid',
		]
	);
	$assert( 400 === $status( $result ) && ! str_contains( $html, 'data-upload-id=' ), 'Early renderer rejects oversized distinct references.' );
	$assert( 0 === $reads, 'Oversized requests and rerenders perform zero upload metadata lookups. Got ' . $reads );

	$final = [
		'intent'  => 'submit',
		'uploads' => [ 1 => [ $first ] ],
	];
	list( $accepted ) = $native( $final );
	$assert( ! empty( $accepted['accepted'] ), 'Valid final submission claims the file. ' . ( $accepted['error'] ?? new WP_Error() )->get_error_message() );
	list( $replay ) = $native( $final );
	$assert( ! empty( $replay['accepted'] ), 'An identical final retry accepts its already claimed reference.' );
	$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form_id ) );
	$assert( 1 === count( $entries ), 'Navigation, rejected requests and a final retry leave exactly one entry.' );
	wp_set_current_user( $admin );
	$entry   = $ok( API::get_entry( (int) $entries[0] ) );
	$display = new Display( Loader::fields() );
	$field   = $form['definition']['fields'][1];
	$detail  = $display->value( $entry['field_values'][1], $field, $entry, $form, [ 'surface' => 'detail' ] );
	$printed = $display->value( $entry['field_values'][1], $field, $entry, $form, [ 'surface' => 'print' ] );
	$assert( str_contains( $detail, 'logical_forms_file=' ) && 'owned-first.png (' . size_format( $metadata['size'] ) . ')' === $printed, 'Print shows the claimed upload name and size without its bearer download link.' );
	wp_set_current_user( 0 );
	list( $result, $html ) = $native( [ 'uploads' => [ 1 => [ $first ] ] ] );
	$assert( 403 === $status( $result ) && ! str_contains( $html, 'owned-first.png' ), 'Claimed files cannot appear in a later navigation response.' );
} finally {
	if ( isset( $observe ) ) {
		remove_filter( 'query', $observe );
	}

	wp_set_current_user( $admin );

	if ( $form_id ) {
		$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form_id ) );

		foreach ( $entries as $entry_id ) {
			$entry = $ok( API::get_entry( (int) $entry_id ) );
			$ok( API::delete_entry( (int) $entry_id, $entry['version'] ) );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $form_id ] );
	}

	foreach ( $attachments as $id ) {
		if ( get_post( $id ) ) {
			wp_delete_attachment( $id, true );
		}
	}

	if ( is_file( $path ) ) {
		unlink( $path );
	}

	$assert( $baseline === $snapshot(), 'Original forms, entries, index and action-run rows are unchanged.' );
}

echo "Upload navigation security, receipt replay and database preservation checks passed.\n";
