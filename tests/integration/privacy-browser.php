<?php
/**
 * Owned fixtures for native privacy settings and WordPress Tools browser checks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit( 'Disposable loopback administrator only.' );
}

$directory = getenv( 'LFORMS_PRIVACY_QA' );

if ( ! is_string( $directory ) || ! is_dir( $directory ) || 0 !== strpos( realpath( $directory ), '/private/tmp/' ) ) {
	exit( 'Private fixture directory required.' );
}

$path = $directory . '/browser-private.json';
$mode = $args[0] ?? 'setup';
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};

if ( 'owner' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	$entries = $ok( API::query_entries( [
		'form_id'  => $fixture['form'],
		'user_id'  => $fixture['owner'],
		'origin'   => 'submission',
		'include'  => 'full',
		'orderby'  => 'id',
		'order'    => 'DESC',
		'per_page' => 1
	] ) );

	if ( ! $entries['items'] ) {
		throw new RuntimeException( 'Expected a real signed-in owner submission.' );
	}

	$fixture['entry'] = $entries['items'][0]['id'];
	$fixture['edit'] = LogicalFormsFrontendEditing\Editor::url( $fixture['entry'], '', $fixture['public'] );
	file_put_contents( $path, wp_json_encode( $fixture ) );
	WP_CLI::line( 'Real owner submission recorded for both entry editors.' );
	return;
}

if ( 'capture' === $mode || 'verify' === $mode || 'fail' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );

	if ( 'fail' === $mode ) {
		$owned = array_column( $fixture['uploads'], 'path' );
		$block = static function ( string $file ) use ( $owned ): string {
			return in_array( $file, $owned, true ) ? '' : $file;
		};
		add_filter( 'wp_delete_file', $block );

		try {
			$outcome = $ok( LogicalForms\Privacy\Entries::scan( $fixture['email'], 0, LogicalForms\Privacy\Entries::upper(), true ) );
			$pending = $ok( LogicalForms\Privacy\Files::scan( $fixture['email'], 0, LogicalForms\Privacy\Files::upper(), true ) );
			$export = $ok( LogicalForms\Privacy\Files::scan( $fixture['email'], 0, LogicalForms\Privacy\Files::upper(), false ) );

			if ( ! $outcome['items_removed'] || ! $pending['items_retained'] || count( $export['data'] ) !== count( $owned ) ) {
				throw new RuntimeException( 'Failed file deletion was not retained and discoverable after entry erasure.' );
			}
		} finally {
			remove_filter( 'wp_delete_file', $block );
		}

		WP_CLI::line( 'Physical failure reported; failed file remains discoverable without its deleted entry.' );
		return;
	}

	if ( 'verify' === $mode ) {
		foreach ( $fixture['uploads'] ?? [] as $file ) {
			if ( get_post( $file['id'] ) || is_file( $file['path'] ) ) {
				throw new RuntimeException( 'Entry upload was not physically erased.' );
			}
		}

		$attachment_query = [
			'post_parent' => $fixture['copy_post'],
			'post_type'   => 'attachment',
		];

		if ( empty( $fixture['uploads'] ) || ! get_post( $fixture['copy_post'] ) || empty( get_children( $attachment_query ) ) ) {
			throw new RuntimeException( 'Independent post/media preservation failed.' );
		}

		WP_CLI::line( 'Real submitted upload and physical file removed; native post and copied media preserved.' );
		return;
	}

	$entries = $ok( API::query_entries( [
		'form_id'  => $fixture['form'],
		'include'  => 'full',
		'per_page' => 100
	] ) );
	$fixture['uploads'] = [];

	foreach ( $entries['items'] as $entry ) {
		foreach ( $entry['field_values'][3] ?? [] as $attachment ) {
			$file = LogicalForms\Uploads::entry_file( (int) $attachment, $entry['id'], $entry['form_id'] );
			$fixture['uploads'][] = [
				'id'   => (int) $attachment,
				'path' => $file['path']
			];
			$post = $ok( wp_insert_post( [
				'post_title'  => 'Privacy copied media QA',
				'post_status' => 'draft'
			], true ) );
			$fixture['copy_post'] = $post;
			file_put_contents( $path, wp_json_encode( $fixture ) );
			$copied = LogicalFormsCreatePosts\Media::apply( $post, 'privacyqa-' . wp_generate_uuid4(), [
				'media'    => [ (int) $attachment ],
				'featured' => []
			], [
				'entry_id' => $entry['id'],
				'form_id'  => $entry['form_id']
			] );

			if ( ! $copied ) {
				throw new RuntimeException( 'Native Create Posts media copy failed.' );
			}
		}
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	WP_CLI::line( 'Submitted upload and independent post/media copy recorded.' );
	return;
}

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	global $wpdb;
	$form = API::get_form( $fixture['form'] );

	if ( ! is_wp_error( $form ) ) {
		$form = $ok( API::update_form( $form['id'], [ 'status' => 'trash' ], $form['version'] ) );
		$ok( Loader::forms()->delete_trashed( $form['id'], $form['version'], (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) ) ) );
	}

	$archive = get_post_meta( $fixture['export'], '_export_file_name', true );

	if ( is_string( $archive ) && '' !== $archive && basename( $archive ) === $archive ) {
		require_once ABSPATH . 'wp-admin/includes/privacy-tools.php';
		wp_delete_file( trailingslashit( wp_privacy_exports_dir() ) . $archive );
	}

	wp_delete_post( $fixture['export'], true );
	wp_delete_post( $fixture['erase'], true );
	wp_delete_post( $fixture['page'] ?? 0, true );

	if ( ! empty( $fixture['owner'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $fixture['owner'] );
	}

	if ( ! empty( $fixture['copy_post'] ) ) {
		$attachment_query = [
			'post_parent' => $fixture['copy_post'],
			'post_type'   => 'attachment',
		];

		foreach ( get_children( $attachment_query ) as $attachment ) {
			wp_delete_attachment( $attachment->ID, true );
		}

		wp_delete_post( $fixture['copy_post'], true );
	}

	foreach ( $fixture['cookies'] as $cookie ) {
		$scheme = AUTH_COOKIE === $cookie['name'] ? 'auth' : 'logged_in';
		$parsed = wp_parse_auth_cookie( $cookie['value'], $scheme );

		if ( $parsed ) {
			WP_Session_Tokens::get_instance( get_current_user_id() )->destroy( $parsed['token'] );
		}
	}

	unlink( $path );
	WP_CLI::line( 'Owned browser fixtures and private cookie file removed.' );
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'Refuse to overwrite an existing fixture ledger.' );
}

$form = $ok( API::create_form( [ 'title' => 'Privacy browser QA ' . wp_generate_uuid4() ] ) );
$fixture = [
	'form'    => $form['id'],
	'export'  => 0,
	'erase'   => 0,
	'cookies' => []
];
$persist = static function () use ( $path, &$fixture ): void {
	file_put_contents( $path, wp_json_encode( $fixture ) );
	chmod( $path, 0600 );
};
$persist();

$field_types = [
	'email',
	'text',
	'file_upload',
];

foreach ( $field_types as $type ) {
	$form = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) )['form'];
}

$definition = $form['definition'];
$definition['actions']['items'][2]['enabled'] = false;
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$email = 'privacy_browser_' . wp_rand() . '@example.test';
$fixture['owner'] = $ok( wp_insert_user( [
	'user_login' => 'privacy_editor_' . wp_rand(),
	'user_email' => $email,
	'user_pass'  => wp_generate_password(),
	'role'       => 'subscriber'
] ) );
$persist();
$form = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'frontend_editing' => [ 'owner_editing_enabled' => true ] ] ], $form['version'] ) );
$entry = $ok( API::create_entry( $form['id'], [
	1 => $email,
	2 => 'Native privacy export answer'
], $form['version'], [ 'user_id' => $fixture['owner'] ] ) );
$fixture['entry'] = $entry['id'];
$fixture['email'] = $email;
$fixture['page'] = $ok( wp_insert_post( [
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => 'Privacy upload QA',
	'post_content' => '[logical_forms id="' . $form['id'] . '"]'
], true ) );
$fixture['public'] = get_permalink( $fixture['page'] );
$fixture['edit'] = LogicalFormsFrontendEditing\Editor::url( $entry['id'], '', $fixture['public'] );
$owner_session = WP_Session_Tokens::get_instance( $fixture['owner'] )->create( time() + HOUR_IN_SECONDS );
$fixture['owner_cookie'] = [
	'name'     => LOGGED_IN_COOKIE,
	'value'    => wp_generate_auth_cookie( $fixture['owner'], time() + HOUR_IN_SECONDS, 'logged_in', $owner_session ),
	'domain'   => '127.0.0.1',
	'path'     => '/',
	'httpOnly' => true,
	'secure'   => false
];
$fixture['home'] = home_url();
$fixture['settings'] = LogicalForms\Admin\Forms\Settings\FormSettings::url( $form['id'], 'privacy' );
$fixture['export'] = $ok( wp_create_user_request( $email, 'export_personal_data' ) );
$fixture['erase'] = $ok( wp_create_user_request( $email, 'remove_personal_data' ) );
$fixture['export_nonce'] = wp_create_nonce( 'wp-privacy-export-personal-data-' . $fixture['export'] );
$fixture['erase_nonce'] = wp_create_nonce( 'wp-privacy-erase-personal-data-' . $fixture['erase'] );
$fixture['export_index'] = array_search( 'logical-forms', array_keys( apply_filters( 'wp_privacy_personal_data_exporters', [] ) ), true ) + 1;
$fixture['erase_index'] = array_search( 'logical-forms', array_keys( apply_filters( 'wp_privacy_personal_data_erasers', [] ) ), true ) + 1;
$expiry = time() + HOUR_IN_SECONDS;
$session = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $expiry );
$cookie_schemes = [
	AUTH_COOKIE      => 'auth',
	LOGGED_IN_COOKIE => 'logged_in',
];

foreach ( $cookie_schemes as $name => $scheme ) {
	$value = wp_generate_auth_cookie( get_current_user_id(), $expiry, $scheme, $session );
	$fixture['cookies'][] = [
		'name'     => $name,
		'value'    => $value,
		'domain'   => '127.0.0.1',
		'path'     => '/',
		'httpOnly' => true,
		'secure'   => false
	];
	$_COOKIE[ $name ] = $value;
}

$fixture['export_nonce'] = wp_create_nonce( 'wp-privacy-export-personal-data-' . $fixture['export'] );
$fixture['erase_nonce'] = wp_create_nonce( 'wp-privacy-erase-personal-data-' . $fixture['erase'] );
$persist();
WP_CLI::line( 'Owned privacy browser fixture prepared.' );
