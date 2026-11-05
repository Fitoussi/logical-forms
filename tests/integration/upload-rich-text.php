<?php
/**
 * Disposable upload/editor fixtures and lifecycle acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Uploads;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/upload-rich-text/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_UPLOAD_QA' );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
	echo 'PASS ' . $message . "\n";
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Fixture already exists.' );
	}

	$form = $ok( API::create_form( [ 'title' => 'Upload Rich Text QA ' . wp_generate_uuid4() ] ) );
	$fixture = [
		'form_id' => $form['id'],
		'title'   => $form['title']
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$fields = [
		[
			'type'     => 'text',
			'settings' => [
				'label'    => 'Project',
				'required' => true
			]
		],
		[
			'type'     => 'file_upload',
			'settings' => [
				'label'    => 'Single file',
				'required' => true,
				'max_size' => '1'
			]
		],
		[
			'type'     => 'file_upload',
			'settings' => [
				'label'     => 'More files',
				'multiple'  => true,
				'max_files' => 2,
				'max_size'  => '1'
			]
		],
	];

	foreach ( $fields as $field ) {
		$form = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) )['form'];
	}

	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$fixture['version'] = $form['version'];
	$fixture['page'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $form['title'],
		'post_content' => '[logical_forms id="' . $form['id'] . '"][logical_forms id="' . $form['id'] . '"]'
	], true ) );
	$fixture['url'] = get_permalink( $fixture['page'] );
	$fixture['user_id'] = get_current_user_id();
	$expiration = time() + 6 * HOUR_IN_SECONDS;
	$fixture['session'] = WP_Session_Tokens::get_instance( $fixture['user_id'] )->create( $expiration );
	$logged_cookie = wp_generate_auth_cookie( $fixture['user_id'], $expiration, 'logged_in', $fixture['session'] );
	$fixture['cookies'] = [
		[
			'name'   => LOGGED_IN_COOKIE,
			'value'  => $logged_cookie,
			'domain' => 'gmwdev.local',
			'path'   => '/',
			'secure' => true
		],
		[
			'name'   => SECURE_AUTH_COOKIE,
			'value'  => wp_generate_auth_cookie( $fixture['user_id'], $expiration, 'secure_auth', $fixture['session'] ),
			'domain' => 'gmwdev.local',
			'path'   => '/wp-admin',
			'secure' => true
		],
	];
	$_COOKIE[ LOGGED_IN_COOKIE ] = $logged_cookie;
	$fixture['nonce'] = wp_create_nonce( 'wp_rest' );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	file_put_contents( $directory . 'sample.pdf', "%PDF-1.4\nUpload acceptance document\n%%EOF" );
	file_put_contents( $directory . 'second.pdf', "%PDF-1.4\nSecond acceptance document\n%%EOF" );
	file_put_contents( $directory . 'third.pdf', "%PDF-1.4\nThird acceptance document\n%%EOF" );
	file_put_contents( $directory . 'script.php', '<?php echo "not executable";' );
	file_put_contents( $directory . 'fake.png', '<script>alert(1)</script>' );
	file_put_contents( $directory . 'oversize.pdf', "%PDF-1.4\n" . str_repeat( 'x', 1100000 ) );
	echo 'Created owned fixture ' . $form['id'];
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $form['title'] === $fixture['title'] && str_starts_with( $form['title'], 'Upload Rich Text QA ' ), 'Fixture ownership verified' );

if ( 'rich-setup' === $mode ) {
	$form = $ok( API::update_field( $form['id'], 2, [ 'settings' => [ 'required' => false ] ], $form['version'] ) )['form'];

	foreach ( $form['definition']['fields'] as $id => $field ) {
		if ( 'rich_text' === $field['type'] ) {
			$fixture['rich_id'] = $id;
		}
	}

	if ( ! isset( $fixture['rich_id'] ) ) {
		$added = $ok( API::add_field( $form['id'], [
			'type'     => 'rich_text',
			'settings' => [
				'label'      => 'Your message',
				'required'   => true,
				'show_code'  => true,
				'default'    => '<p>Initial <strong>text</strong></p>',
				'min_length' => '2',
				'max_length' => '80'
			]
		], [], $form['version'] ) );
		$form = $added['form'];
		$fixture['rich_id'] = $added['field_id'];
	}

	$added = $ok( API::add_field( $form['id'], [
		'type'     => 'text',
		'settings' => [ 'label' => 'Conditional follow-up' ]
	], [], $form['version'] ) );
	$form = $added['form'];
	$fixture['follow_id'] = $added['field_id'];
	$row = end( $form['definition']['layout']['rows'] )['id'];
	$form = $ok( API::add_field( $form['id'], [
		'type'     => 'page_break',
		'settings' => [ 'label' => 'Details' ]
	], [
		'kind'   => 'row',
		'before' => $row
	], $form['version'] ) )['form'];
	$form = $ok( API::update_field( $form['id'], $fixture['follow_id'], [
		'conditional_logic' => [
			'enabled'  => true,
			'action'   => 'show',
			'relation' => 'all',
			'rules'    => [
				[
					'field'    => $fixture['rich_id'],
					'input'    => '',
					'operator' => 'contains',
					'value'    => 'hello'
				]
			]
		]
	], $form['version'] ) )['form'];
	$fixture['version'] = $form['version'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Rich Text fixture ready.';
	return;
}

if ( 'rich-layout' === $mode ) {
	$form = $ok( API::update_field( $form['id'], $fixture['follow_id'], [
		'conditional_logic' => [
			'enabled'  => true,
			'action'   => 'hide',
			'relation' => 'all',
			'rules'    => [
				[
					'field'    => $fixture['rich_id'],
					'input'    => '',
					'operator' => 'contains',
					'value'    => 'hide'
				]
			]
		]
	], $form['version'] ) )['form'];
	$fixture['version'] = $form['version'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	return;
}

if ( 'upload-edges-setup' === $mode ) {
	$form = $ok( API::update_field( $form['id'], 2, [ 'settings' => [ 'required' => true ] ], $form['version'] ) )['form'];

	if ( ! isset( $fixture['multi_id'] ) ) {
		$added = $ok( API::add_field( $form['id'], [
			'type'     => 'file_upload',
			'settings' => [
				'label'     => 'Multiple final files',
				'multiple'  => true,
				'max_files' => 2,
				'max_size'  => '1'
			]
		], [], $form['version'] ) );
		$form = $added['form'];
		$fixture['multi_id'] = $added['field_id'];
	}

	$fixture['version'] = $form['version'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	return;
}

if ( 'upload-edges' === $mode ) {
	global $wpdb;
	$entries = $wpdb->get_results( $wpdb->prepare( 'SELECT field_values FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ), ARRAY_A );
	$found = false;
	$js_rich = false;
	$native_rich = false;

	foreach ( $entries as $row ) {
		$values = json_decode( $row['field_values'], true );

		if ( 'Native multiple upload' === $values[1] ) {
			$found = count( $values[ $fixture['multi_id'] ] ) === 2;

			foreach ( $values[ $fixture['multi_id'] ] as $id ) {
				$meta = json_decode( get_post_meta( (int) $id, '_logical_forms_upload', true ), true );
				$found = $found && $meta['entry_id'] > 0 && is_file( get_attached_file( (int) $id ) );
			}
		}

		if ( 'Rich JS' === $values[1] ) {
			$js_rich = $js_rich || str_contains( $values[ $fixture['rich_id'] ], '<h2>Hello Code</h2>' );
		}

		if ( 'Rich native' === $values[1] ) {
			$native_rich = $native_rich || ( str_contains( $values[ $fixture['rich_id'] ], '<em>native</em>' ) && ! str_contains( $values[ $fixture['rich_id'] ], 'script' ) );
		}
	}

	$assert( $found, 'Native multiple uploads store two claimed string IDs and physical resources' );
	$assert( $js_rich && $native_rich, 'Actual JS and no-JS POSTs preserve rich formatting and strip active content in saved entries' );
	$queries = [
		[
			'field'   => $fixture['multi_id'],
			'compare' => '=',
			'value'   => 'second.pdf'
		],
		[
			'field'     => $fixture['multi_id'],
			'component' => 'count',
			'type'      => 'number',
			'compare'   => '=',
			'value'     => '2'
		],
		[
			'field'   => $fixture['rich_id'],
			'compare' => 'contains',
			'value'   => 'Hello Code'
		],
	];

	foreach ( $queries as $clause ) {
		$result = $ok( API::query_entries( [
			'form_id'     => $form['id'],
			'field_query' => [ 'clauses' => [ $clause ] ]
		] ) );
		$assert( $result['total'] > 0, 'Actual indexed entry search matches ' . $clause['value'] );
	}

	$form = $ok( API::update_field( $form['id'], 2, [ 'settings' => [ 'required' => false ] ], $form['version'] ) )['form'];
	$fixture['version'] = $form['version'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$renderer = new \LogicalForms\Frontend\Renderer( \LogicalForms\Loader::forms() );
	$controller = new \LogicalForms\Frontend\Controller( $renderer, \LogicalForms\Loader::submissions() );
		$_COOKIE[ \LogicalForms\Submissions\Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$_POST = [];
	$_GET = [ 'logical_forms_submit' => (string) $form['id'] ];
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['CONTENT_TYPE'] = 'multipart/form-data; boundary=qa';
	$_SERVER['CONTENT_LENGTH'] = '999999999';
	$controller->public_request();
	$html = $renderer->render( $form['id'] );
	$assert( str_contains( $html, 'server’s request limit' ), 'An oversized PHP multipart POST with empty superglobals produces an explicit request-size error' );
	file_put_contents( $directory . 'upload-edge-php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	return;
}

if ( 'rich' === $mode ) {
	$model = $ok( API::get_form_object( $form['id'] ) );
	$field = $ok( $model->get_field( $fixture['rich_id'] ) );
	$assert( '' === $field->normalize_value( '<p>&nbsp;<br></p>' ) && is_wp_error( $field->process( '<p><br></p>' ) ), 'Formatting-only content is empty and PHP Required validates readable text' );
	$safe = $ok( $field->normalize_value( '<p onclick="bad()">Hello <strong>world</strong> [unknown]</p><script>bad()</script><iframe src="x">bad frame</iframe><img src=x onerror=bad()><form><input name=x>bad form</form><a href="javascript:bad()">link</a>' ) );
	$assert( str_contains( $safe, '<strong>world</strong>' ) && ! str_contains( $safe, 'bad form' ) && ! str_contains( $safe, 'bad frame' ) && ! str_contains( $safe, 'javascript:' ) && ! str_contains( $safe, '<img' ) && ! str_contains( $safe, 'onclick' ) && str_contains( $safe, '[unknown]' ), 'PHP retains passive formatting and literal tokens while removing active content' );
	$assert( 'A & B 😀 C' === $field::plain_text( '<p>A &amp; B 😀</p><p>C</p>' ), 'Text projection decodes entities and applies defined block/Unicode whitespace handling' );
	$assert( ! is_wp_error( $field->process( '<p>😀a</p>' ) ) && is_wp_error( $field->process( '<p>😀</p>' ) ) && is_wp_error( $field->process( '<p>' . str_repeat( 'x', 81 ) . '</p>' ) ), 'PHP counts readable Unicode characters rather than HTML markup' );
	$assert( is_wp_error( $field->normalize_value( str_repeat( 'x', $field::MAX_BYTES + 1 ) ) ) && is_wp_error( $field->normalize_value( [] ) ), 'HTML has an independent resource/shape limit' );
	$entry = $ok( API::create_entry( $form['id'], [
		1                   => 'Rich API',
		$fixture['rich_id'] => '<p>Hello <em>world</em> &amp; 😀</p>'
	], $form['version'] ) );
	$value = $entry['field_values'][ $fixture['rich_id'] ];
	$assert( str_contains( $value, '<em>world</em>' ) && 'Hello world & 😀' === $field->format_value( $value ), 'Entry API stores a scalar HTML string and formats plain contexts as readable text' );
	$updated = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $fixture['rich_id'] => '<h2>Hello heading</h2><p>More text</p>' ] ], $entry['version'], $form['version'] ) );
	$assert( str_contains( $updated['field_values'][ $fixture['rich_id'] ], '<h2>' ) && is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $fixture['rich_id'] => 'old' ] ], $entry['version'], $form['version'] ) ), 'Rich answer updates use current field validation and version checks' );
	$projection = $field->get_query_values( $updated['field_values'][ $fixture['rich_id'] ] );
	$assert( 'Hello heading More text' === $projection[0]['value'] && ! str_contains( $projection[0]['value'], '<' ), 'Search indexes readable text without markup' );
	$display = new \LogicalForms\Admin\Entries\Display( \LogicalForms\Loader::fields() );
	$html = $display->value( $updated['field_values'][ $fixture['rich_id'] ], $form['definition']['fields'][ $fixture['rich_id'] ], $updated, $form, [ 'surface' => 'detail' ] );
	$assert( str_contains( $html, '<h2>Hello heading</h2>' ), 'Entry details preserve the supported passive rich formatting' );
	$assert( 'Hello heading More text' === \LogicalForms\MergeTags\Resolver::value( 'field:' . $fixture['rich_id'], $updated, $form ), 'Ordinary field merge tags keep their plain-text escaping contract' );
	$action = $form['definition']['actions']['items'][2];
	$action['settings']['message'] = '{all_fields}';
	$email = new \LogicalForms\Actions\Providers\Email( $action );
	$prepared = $ok( $email->prepare( $updated, $form ) );
	$assert( str_contains( $prepared['message'], '<h2>Hello heading</h2>' ), 'HTML all_fields intentionally preserves rich content in the frozen email payload' );
	$fixture['rich_entry'] = $updated['id'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	file_put_contents( $directory . 'rich-php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
	return;
}

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $ids as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( $entry['id'], $entry['version'] ) );
	}

	$attachments = $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE meta_key=%s AND meta_value=%s', $wpdb->postmeta, '_logical_forms_upload_form', (string) $form['id'] ) );

	foreach ( $attachments as $id ) {
		$ok( Uploads::remove( (int) $id, null, 'test_cleanup' ) );
	}

	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	wp_delete_post( $fixture['page'], true );
	WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	unlink( $path );
	echo 'Owned fixtures removed.';
	return;
}

if ( 'upload' === $mode ) {
	$model = $ok( API::get_form_object( $form['id'] ) );
	$field = $ok( $model->get_field( 2 ) );
	$assert( [] === $field->empty_value() && [] === $ok( $field->normalize_value( [] ) ), 'File values use a stable empty string-list contract' );
	$assert( is_wp_error( $field->normalize_value( [ 12 ] ) ) && is_wp_error( $field->normalize_value( 'https://example.com/file.pdf' ) ), 'Entry values cannot supply raw numeric shapes or arbitrary file URLs' );
	$assert( is_wp_error( $field->process( [] ) ), 'Required upload validation is authoritative in PHP' );
	$bad = $form['definition']['fields'][2]['settings'];
	$bad['allowed_types'] = [ 'php' ];
	$assert( is_wp_error( $field->validate_settings( $bad ) ), 'Executable types cannot be enabled through field settings' );
	$assert( is_wp_error( API::upload_file( $form['id'], 2, [
		'name'     => 'sample.pdf',
		'tmp_name' => $directory . 'sample.pdf',
		'error'    => 0
	], $form['version'] ) ), 'The upload API rejects arbitrary local filesystem paths' );
	$results = json_decode( file_get_contents( $directory . 'upload-browser-data.json' ), true );
	$staged = (string) $results['api'][0];
	$other = (string) $results['api'][1];
	global $wpdb;
	$fail_claim = static function ( $sql ) use ( $wpdb ) {
		return str_starts_with( $sql, 'UPDATE `' . $wpdb->postmeta . '`' ) && str_contains( $sql, '_logical_forms_upload' ) ? 'UPDATE logical_forms_qa_missing_table SET id=1' : $sql;
	};
	$wpdb->suppress_errors( true );
	add_filter( 'query', $fail_claim );
	try {
		$failed = API::create_entry( $form['id'], [
			1 => 'Rollback upload',
			2 => [ $staged ]
		], $form['version'] );
	} finally {
		remove_filter( 'query', $fail_claim );
		$wpdb->suppress_errors( false );
	}
	$meta = json_decode( get_post_meta( (int) $staged, '_logical_forms_upload', true ), true );
	$assert( is_wp_error( $failed ) && 0 === $meta['entry_id'], 'A failed ownership write rolls back the entry and leaves its file available for retry' );
	$entry = $ok( API::create_entry( $form['id'], [
		1 => 'API upload',
		2 => [ $staged ]
	], $form['version'], [ 'request_key' => 'upload-qa-create' ] ) );
	$assert( [ $staged ] === $entry['field_values'][2] && $ok( API::get_entry_files( $entry['id'], 2 ) )[0]['id'] === (int) $staged, 'Entry API claims staged IDs and returns safe file descriptors' );
	$replay = $ok( API::create_entry( $form['id'], [
		1 => 'API upload',
		2 => [ $staged ]
	], $form['version'], [ 'request_key' => 'upload-qa-create' ] ) );
	$assert( $entry['id'] === $replay['id'], 'Identical API retries reuse the existing entry and file claim' );
	$assert( is_wp_error( API::create_entry( $form['id'], [
		1 => 'Other entry',
		2 => [ $staged ]
	], $form['version'] ) ), 'Another entry cannot take an accepted attachment' );
	$assert( is_wp_error( API::create_entry( $form['id'], [
		1 => 'Wrong field',
		2 => [ $other ]
	], $form['version'] ) ), 'Attachment ownership cannot be switched between fields' );
	$assert( str_contains( $field->format_value( [ $staged ], 'html' ), '<a href=' ) && 'sample.pdf' === $field->get_query_values( [ $staged ] )[1]['value'], 'Details and search use file links and original filenames' );
	$expiry = (int) $results['expiry'];
	update_post_meta( $expiry, '_logical_forms_upload_expiry', time() - 1 );
	Uploads::cleanup();
	$assert( ! get_post( $expiry ), 'Opportunistic cleanup expires an abandoned attachment without waiting for cron' );
	$updated = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 3 => [ $other ] ] ], $entry['version'], $form['version'] ) );
	$assert( [ $other ] === $updated['field_values'][3] && is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 3 => [] ] ], $entry['version'], $form['version'] ) ), 'Answer editing claims new uploads and rejects stale entry versions' );
	$entry = $updated;
	$deletion = API::delete_field( $form['id'], 3, $form['version'] );
	$assert( is_wp_error( $deletion ) && is_file( get_attached_file( (int) $other ) ), 'Unconfirmed saved-field deletion preserves uploaded resources' );
	$deleted = $ok( API::delete_field( $form['id'], 3, $form['version'], [ 'confirm_delete_fields' => [ 3 ] ] ) );
	$form = $deleted['form'];
	$assert( ! get_post( (int) $other ), 'Confirmed field deletion cleans files only after its entry values are removed' );
	$entry = $ok( API::get_entry( $entry['id'] ) );
	$trashed = $ok( API::trash_entry( $entry['id'], $entry['version'] ) );
	$assert( is_file( get_attached_file( (int) $staged ) ), 'Trashing an entry preserves its uploaded file' );
	$restored = $ok( API::restore_entry( $entry['id'], 'accepted', $trashed['version'] ) );
	$ok( API::delete_entry( $entry['id'], $restored['version'] ) );
	$assert( ! get_post( (int) $staged ), 'Permanent entry deletion removes its owned attachment' );
	file_put_contents( $directory . 'upload-php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
}
