<?php
/**
 * Ledgered Test Site 2 acceptance for protected upload storage.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Uploads;
use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'test-site-2.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/logical-forms.php';
umask( 0077 );
global $directory, $phase, $checks;
$directory = getenv( 'LF_UPLOAD_ACCESS_DIR' );
$phase     = getenv( 'LF_UPLOAD_ACCESS_PHASE' );
$path      = $directory . '/fixture.json';
$checks    = [];
global $wpdb;

/**
 * Stop on a domain failure without concealing a failed fixture operation.
 *
 * @param mixed $result Operation result.
 *
 * @return mixed Successful result.
 */
function upload_access_ok( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
}

/**
 * Record non-secret assertions independently of the private fixture ledger.
 *
 * @param bool   $passed Assertion outcome.
 * @param string $label Assertion description.
 *
 * @return void
 */
function upload_access_check( bool $passed, string $label ): void {
	global $checks, $directory, $phase;
	$checks[] = [
		'passed' => $passed,
		'label'  => $label,
	];
	file_put_contents( $directory . '/' . $phase . '-results.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );

	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	echo 'PASS ' . $label . "\n";
}

if ( 'setup' === $phase ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Fixture already exists; do not overwrite its ledger.' );
	}

	$fixture = [
		'token'   => bin2hex( random_bytes( 32 ) ),
		'forms'   => [],
		'pages'   => [],
		'media'   => [],
		'tables'  => [],
		'options' => [],
		'posts'   => $wpdb->get_results( "SELECT * FROM {$wpdb->posts} ORDER BY ID", ARRAY_A ),
	];

	foreach ( Installer::tables() as $table ) {
		$fixture['tables'][ $table ] = $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id", ARRAY_A );
	}

	$option_names = [
		'active_plugins',
		'lforms_db_version',
		'lforms_email_delivery',
		'lforms_captcha',
		'lforms_validation_messages',
	];

	foreach ( $option_names as $name ) {
		$fixture['options'][ $name ] = get_option( $name, null );
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	$methods = [
		'ajax',
		'reload',
		'js',
	];

	foreach ( $methods as $method ) {
		$form = upload_access_ok( API::create_form( [ 'title' => 'LF Upload Access QA ' . $method ] ) );
		$fixture['forms'][ $method ] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );
		$definition = $form['definition'];
		$definition['settings']['submission_method'] = $method;
		$definition['actions']['items'][2]['settings']['to'] = 'upload-qa@example.invalid';
		$definition['actions']['items'][2]['settings']['message'] = '{all_fields}';
		$form = upload_access_ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
		$fields = [
			[
				'type'     => 'text',
				'settings' => [
					'label'    => 'Project',
					'required' => true
				]
			],
			[ 'type' => 'content' ],
			[
				'type'     => 'file_upload',
				'settings' => [
					'required'  => true,
					'multiple'  => true,
					'max_files' => 2
				]
			],
			[
				'type'     => 'text',
				'settings' => [
					'label'    => 'Approval',
					'required' => true
				]
			],
		];

		foreach ( $fields as $field ) {
			$form = upload_access_ok( API::add_field( $form['id'], $field, [], $form['version'] ) )['form'];
		}

		$form = upload_access_ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
			'kind'   => 'row',
			'before' => $form['definition']['layout']['rows'][2]['id']
		], $form['version'] ) )['form'];
        $page = upload_access_ok( wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => 'LF Upload Access QA ' . $method,
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		], true ) );
		$fixture['pages'][ $method ] = [
			'id'  => $page,
			'url' => set_url_scheme( get_permalink( $page ), 'https' ),
		];
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	// Two ordinary public attachments let discovery tests distinguish owned from unrelated media.
	$kinds = [
		'legacy',
		'ordinary',
	];

	foreach ( $kinds as $kind ) {
		$file = wp_upload_bits( 'lf-upload-qa-' . $kind . '.png', null, file_get_contents( $directory . '/sample.png' ) );
		$id   = upload_access_ok( wp_insert_attachment( [
			'post_title'     => 'lf-upload-qa-' . $kind,
			'post_status'    => 'inherit',
			'post_mime_type' => 'image/png',
		], $file['file'], 0, true ) );
		$fixture['media'][ $kind ] = [
			'id'  => $id,
			'url' => wp_get_attachment_url( $id ),
		];

		if ( 'legacy' === $kind ) {
			add_post_meta( $id, '_logical_forms_upload', wp_slash( wp_json_encode( [
				'form_id'   => $fixture['forms']['ajax'],
				'field_id'  => 3,
				'owner'     => 'legacy-fixture',
				'entry_id'  => 0,
				'expires'   => time() + DAY_IN_SECONDS,
				'name'      => 'legacy.png',
				'mime'      => 'image/png',
				'extension' => 'png',
				'size'      => filesize( $file['file'] ),
			] ) ), true );
		}

		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	echo 'Ledgered upload forms, pages and synthetic media created.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

if ( 'inspect' === $phase ) {
	$fixture['downloads'] = [];
	$records = $wpdb->get_results( $wpdb->prepare( "SELECT post_id,meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s", '_logical_forms_upload' ), ARRAY_A );

	foreach ( $records as $record ) {
		$meta = json_decode( $record['meta_value'], true );

		if ( ! in_array( $meta['form_id'], $fixture['forms'], true ) || empty( $meta['storage'] ) ) {
			continue;
		}

		$id = (int) $record['post_id'];
		$url = add_query_arg( [
			'logical_forms_file' => $id,
			'key'                => $meta['token']
		], set_url_scheme( home_url( '/' ), 'https' ) );
		$fixture['downloads'][] = [
			'id'       => $id,
			'url'      => $url,
			'entry_id' => $meta['entry_id'],
		];
		$file = $meta['root'] . '/' . $meta['file'];
		upload_access_check( is_file( $file ) && preg_match( '/^[a-f0-9]{32}\.png$/D', $meta['file'] ), 'New file uses a randomized storage name: ' . $id );

		if ( 'private' === $meta['storage'] ) {
			upload_access_check( ! str_starts_with( $meta['root'], untrailingslashit( ABSPATH ) . '/' ), 'Private file stored outside WordPress root: ' . $id );
			upload_access_check( 0600 === ( fileperms( $file ) & 0777 ), 'Private file permissions are owner-only: ' . $id );
		} else {
			$uploads = wp_get_upload_dir();
			upload_access_check( 'uploads' === $meta['storage'] && realpath( $uploads['basedir'] . '/logical-forms' ) === $meta['root'], 'Default file stored in WordPress uploads: ' . $id );
		}

		upload_access_check( (bool) $meta['entry_id'] === ( '' !== Uploads::descriptor( $id )['url'] ), 'URL is exposed only after claim: ' . $id );
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	return;
}

if ( 'api' === $phase ) {
	foreach ( $fixture['downloads'] as $reference ) {
		$original = get_post_meta( $reference['id'], '_logical_forms_upload', true );
		$meta     = $original ? json_decode( $original, true ) : null;

		if ( ! $meta || $meta['entry_id'] ) {
			continue;
		}

		$form = upload_access_ok( API::get_form( $meta['form_id'] ) );
		$values = [
			1 => 'API upload',
			3 => [ (string) $reference['id'] ],
			4 => 'Approved',
		];
		$wrong = API::create_entry( $form['id'], $values, $form['version'] );
		upload_access_check( is_wp_error( $wrong ) && 403 === $wrong->get_error_data()['status'], 'Entry API rejects a temporary file owned by a browser attempt' );
		$meta['owner'] = Uploads::api_owner();
		update_post_meta( $reference['id'], '_logical_forms_upload', wp_slash( wp_json_encode( $meta ) ) );
		$options = [ 'request_key' => wp_generate_uuid4() ];
		$entry = upload_access_ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
		$replay = upload_access_ok( API::create_entry( $form['id'], $values, $form['version'], $options ) );
		upload_access_check( $entry['id'] === $replay['id'], 'Accepted API replay retains one entry and attachment claim' );
		upload_access_check( null !== Uploads::download( $reference['id'], $meta['token'] ), 'API claim enables the same download handler' );
		$wrong = API::create_entry( $form['id'], $values, $form['version'] );
		upload_access_check( is_wp_error( $wrong ), 'Another entry cannot adopt a claimed file' );
		$patch = [ 'field_values' => [ 3 => $values[3] ] ];
		$saved = upload_access_ok( API::update_entry( $entry['id'], $patch, $entry['version'], $form['version'] ) );
		upload_access_check( $saved['field_values'][3] === $values[3], 'Same-entry API editing retains the file and stable URL' );
		break;
	}

	return;
}

if ( 'expiry' === $phase ) {
	foreach ( $fixture['downloads'] as $reference ) {
		if ( $reference['entry_id'] ) {
			continue;
		}

		$id = $reference['id'];
		$meta = json_decode( get_post_meta( $id, '_logical_forms_upload', true ), true );
		$physical = $meta['root'] . '/' . $meta['file'];
		add_filter( 'wp_delete_file', '__return_empty_string' );
		try {
			$result = Uploads::remove( $id, null, 'qa_retry' );
		} finally {
			remove_filter( 'wp_delete_file', '__return_empty_string' );
		}

		upload_access_check( is_wp_error( $result ) && is_file( $physical ), 'Failed physical deletion retains bytes for cleanup retry' );
		upload_access_check( null === Uploads::download( $id, $meta['token'] ), 'Deleting temporary file stays inaccessible' );
		Uploads::cleanup();
		upload_access_check( ! file_exists( $physical ) && ! get_post( $id ), 'Bounded cleanup retries deletion and removes the attachment' );
		break;
	}

	return;
}

if ( 'lifecycle' === $phase || 'formatting' === $phase ) {
	if ( 'formatting' === $phase ) {
		$reference = $fixture['downloads'][1];
		$meta      = json_decode( get_post_meta( $reference['id'], '_logical_forms_upload', true ), true );
		$form      = upload_access_ok( API::get_form( $meta['form_id'] ) );
		$field     = LogicalForms\Loader::fields()->create( 3, $form['definition']['fields'][3] );
		$ids       = [ (string) $reference['id'] ];
		$files     = upload_access_ok( API::get_entry_files( $meta['entry_id'], 3 ) );
		upload_access_check( str_contains( $files[0]['url'], 'logical_forms_file=' ), 'Authorized entry-file API returns the controlled URL' );
		upload_access_check( str_contains( $field->format_value( $ids, 'html' ), '<a href=' ) && str_contains( $field->format_value( $ids, 'html' ), 'logical_forms_file=' ), 'Entry HTML uses escaped controlled links' );
		upload_access_check( str_contains( $field->get_export_value( $ids ), 'logical_forms_file=' ), 'CSV provider output uses the same controlled URL' );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/media/' . $reference['id'] ) );
		upload_access_check( 200 === $response->get_status(), 'Administrator Media REST access is retained' );
		wp_set_current_user( 0 );
		upload_access_check( is_wp_error( API::get_entry_files( $meta['entry_id'], 3 ) ), 'Anonymous entry-file API remains protected' );
		return;
	}

	$reference = $fixture['downloads'][0];
	$id        = $reference['id'];
	$original  = get_post_meta( $id, '_logical_forms_upload', true );
	$meta      = json_decode( $original, true );
	$token     = $meta['token'];
	upload_access_check( null !== Uploads::download( $id, $token ), 'Fresh committed download resolves' );
	upload_access_check( null === Uploads::download( $id, str_repeat( '0', 64 ) ), 'Wrong download token rejected' );
	$root_check = new ReflectionMethod( Uploads::class, 'safe_root' );
	upload_access_check( ! $root_check->invoke( null, ABSPATH ) && ! $root_check->invoke( null, dirname( ABSPATH ) ), 'Public roots and ancestors of public roots are rejected' );
	$physical = $meta['root'] . '/' . $meta['file'];
	$link = $meta['root'] . '/qa-escape';
	symlink( ABSPATH . 'wp-config.php', $link );
	update_post_meta( $id, '_logical_forms_upload', wp_slash( wp_json_encode( array_replace( $meta, [ 'file' => 'qa-escape' ] ) ) ) );
	upload_access_check( null === Uploads::download( $id, $token ), 'File symlink outside the protected root is rejected' );
	unlink( $link );
	update_post_meta( $id, '_logical_forms_upload', wp_slash( $original ) );
	Transaction::begin();
	$wpdb->update( Installer::entries_table(), [ 'field_values' => '{}' ], [ 'id' => $meta['entry_id'] ] );
	upload_access_check( null === Uploads::download( $id, $token ), 'Missing retained reference is rejected despite primed caches' );
	Transaction::rollback();
	$mutations = [
		[ 'entry_id' => 0 ],
		[ 'deleting' => true ],
		[ 'root' => ABSPATH ],
		[ 'file' => '../wp-config.php' ],
	];

	foreach ( $mutations as $mutation ) {
		update_post_meta( $id, '_logical_forms_upload', wp_slash( wp_json_encode( array_replace( $meta, $mutation ) ) ) );
		upload_access_check( null === Uploads::download( $id, $token ), 'Unsafe state/path denied: ' . array_key_first( $mutation ) );
	}

	update_post_meta( $id, '_logical_forms_upload', wp_slash( $original ) );
	$entry = upload_access_ok( API::get_entry( $meta['entry_id'] ) );
	$trash = upload_access_ok( API::trash_entry( $entry['id'], $entry['version'] ) );
	upload_access_check( null !== Uploads::download( $id, $token ), 'Trash retains the existing public-by-link access policy' );
	$restored = upload_access_ok( API::restore_entry( $trash['id'], 'accepted', $trash['version'] ) );
	upload_access_check( null !== Uploads::download( $id, $token ), 'Restore retains the same stable link' );
	$meta['owner'] = Uploads::api_owner();
	$meta['entry_id'] = 0;
	$meta['expires'] = time() + HOUR_IN_SECONDS;
	update_post_meta( $id, '_logical_forms_upload', wp_slash( wp_json_encode( $meta ) ) );
	$form = upload_access_ok( API::get_form( $meta['form_id'] ) );
	Transaction::begin();
	$claimed = Uploads::claim( $entry, $form, Uploads::api_owner() );
	upload_access_check( ! is_wp_error( $claimed ) && '' !== Uploads::descriptor( $id )['url'], 'Planner sees stable URL inside the claim transaction despite primed metadata cache' );
	$observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$outside = $observer->get_var( $observer->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s", $id, '_logical_forms_upload' ) );
	upload_access_check( 0 === json_decode( $outside, true )['entry_id'], 'Separate database connection cannot see an uncommitted claim' );
	$observer->close();
	Transaction::rollback();
	upload_access_check( '' === Uploads::descriptor( $id )['url'] && null === Uploads::download( $id, $token ), 'Rolled-back claim remains inaccessible' );
	update_post_meta( $id, '_logical_forms_upload', wp_slash( $original ) );
	$trash = upload_access_ok( API::trash_entry( $restored['id'], $restored['version'] ) );
	upload_access_ok( API::delete_entry( $trash['id'], $trash['version'] ) );
	upload_access_check( null === Uploads::download( $id, $token ) && ! file_exists( $meta['root'] . '/' . $meta['file'] ), 'Permanent entry deletion removes bytes and revokes download' );
	$legacy_id = $fixture['media']['legacy']['id'];
	$ordinary  = $fixture['media']['ordinary'];
	upload_access_check( '' === Uploads::descriptor( $legacy_id )['url'] && false === wp_get_attachment_url( $legacy_id ), 'Owned files outside protected storage expose no URL' );
	upload_access_check( $ordinary['url'] === wp_get_attachment_url( $ordinary['id'] ), 'Ordinary Media Library URL is unchanged' );
	return;
}

if ( 'cleanup' === $phase ) {
	foreach ( $fixture['forms'] as $id ) {
		$form = upload_access_ok( API::get_form( $id ) );

		if ( ! str_starts_with( $form['title'], 'LF Upload Access QA ' ) ) {
			throw new RuntimeException( 'Fixture ownership changed; cleanup stopped.' );
		}
	}

	$records = $wpdb->get_results( $wpdb->prepare( "SELECT post_id,meta_value FROM {$wpdb->postmeta} WHERE meta_key=%s", '_logical_forms_upload' ), ARRAY_A );

	foreach ( $records as $record ) {
		$meta = json_decode( $record['meta_value'], true );

		if ( in_array( $meta['form_id'], $fixture['forms'], true ) ) {
			wp_delete_attachment( (int) $record['post_id'], true );
		}
	}

	foreach ( $fixture['media'] as $media ) {
		wp_delete_attachment( $media['id'], true );
	}

	foreach ( $fixture['pages'] as $page ) {
		wp_delete_post( $page['id'], true );
	}

	foreach ( $fixture['forms'] as $id ) {
		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $id ] );
		}
	}

	foreach ( $fixture['tables'] as $table => $rows ) {
		upload_access_check( $rows === $wpdb->get_results( "SELECT * FROM `{$table}` ORDER BY id", ARRAY_A ), 'Existing table rows preserved: ' . $table );
	}

	foreach ( $fixture['options'] as $name => $value ) {
		upload_access_check( $value === get_option( $name, null ), 'Existing setting preserved: ' . $name );
	}

	upload_access_check( $fixture['posts'] === $wpdb->get_results( "SELECT * FROM {$wpdb->posts} ORDER BY ID", ARRAY_A ), 'Existing posts and attachments preserved exactly' );
	wp_clear_scheduled_hook( 'logical_forms_upload_cleanup' );
}
