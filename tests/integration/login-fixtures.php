<?php
/**
 * Owned login-access fixtures and exact cleanup for local acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/login-required/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_LOGIN_QA' );
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$save = static function ( array $fixture ) use ( $path ): void {
	file_put_contents( $path, wp_json_encode( $fixture ) );
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Login fixture already exists.' );
	}

	$fixture = [
		'title' => 'Login QA ' . wp_generate_uuid4(),
		'forms' => [],
		'pages' => [],
	];
	$save( $fixture );
	$methods = [ 'ajax', 'reload', 'js', 'public' ];

	foreach ( $methods as $method ) {
		$form = $ok( API::create_form( [ 'title' => $fixture['title'] . ' ' . $method ] ) );
		$fixture['forms'][ $method ] = $form['id'];
		$save( $fixture );
		$form = $ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) );
		$form = $ok( API::get_form( $fixture['forms'][ $method ] ) );
		$types = [ 'text', 'file_upload', 'text' ];

		foreach ( $types as $type ) {
			$result = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
			$form = $result['form'];
		}

		$result = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
			'kind'   => 'row',
			'before' => $form['definition']['layout']['rows'][2]['id'],
		], $form['version'] ) );
		$form = $result['form'];
		$form = $ok( API::update_form_settings( $form['id'], [
			'settings' => [
				'require_login'     => 'public' !== $method,
				'login_message'     => "Members only.\nPlease sign in.",
				'submission_method' => 'public' === $method ? 'ajax' : $method,
			],
		], $form['version'] ) );
		$page = $ok( wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $fixture['title'] . ' ' . $method,
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		], true ) );
		$fixture['pages'][ $method ] = $page;
		$fixture['urls'][ $method ] = set_url_scheme( get_permalink( $page ), 'https' );
		$save( $fixture );
	}

	$fixture['subscriber'] = $ok( wp_insert_user( [
		'user_login' => 'lf-login-' . wp_generate_password( 12, false ),
		'user_pass'  => wp_generate_password( 32 ),
		'user_email' => 'lf-login-' . wp_generate_password( 12, false ) . '@example.test',
		'role'       => 'subscriber',
	] ) );
	$save( $fixture );
	$fixture['sessions'] = [];
	$users = [
		'admin'      => get_current_user_id(),
		'subscriber' => $fixture['subscriber'],
	];
	$expiration = time() + HOUR_IN_SECONDS;

	foreach ( $users as $role => $id ) {
		$token = WP_Session_Tokens::get_instance( $id )->create( $expiration );
		$fixture['sessions'][ $role ] = [
			'user'  => $id,
			'token' => $token,
		];
		$fixture['cookies'][ $role ] = [];
		$schemes = [
			'logged_in'   => LOGGED_IN_COOKIE,
			'secure_auth' => SECURE_AUTH_COOKIE,
		];

		foreach ( $schemes as $scheme => $name ) {
			$fixture['cookies'][ $role ][] = [
				'name'     => $name,
				'value'    => wp_generate_auth_cookie( $id, $expiration, $scheme, $token ),
				'domain'   => 'gmwdev.local',
				'path'     => '/',
				'httpOnly' => true,
				'secure'   => true,
			];
		}

		$save( $fixture );
	}

	echo 'Owned login fixtures ready; email actions disabled.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

foreach ( $fixture['forms'] as $id ) {
	$form = $ok( API::get_form( $id ) );

	if ( ! str_starts_with( $form['title'], $fixture['title'] ) ) {
		throw new RuntimeException( 'Fixture ownership mismatch.' );
	}
}

if ( 'cleanup' === $mode ) {
	global $wpdb;

	foreach ( $fixture['forms'] as $id ) {
		$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) );

		foreach ( $entries as $entry_id ) {
			$entry = $ok( API::get_entry( (int) $entry_id ) );
			$ok( API::delete_entry( (int) $entry_id, $entry['version'] ) );
		}

		$attachments = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM %i WHERE meta_key=%s AND meta_value LIKE %s", $wpdb->postmeta, '_logical_forms_upload', '%"form_id":' . $id . ',%' ) );

		foreach ( $attachments as $attachment ) {
			wp_delete_attachment( (int) $attachment, true );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $id ] );
	}

	foreach ( $fixture['pages'] as $id ) {
		wp_delete_post( $id, true );
	}

	foreach ( $fixture['sessions'] ?? [] as $session ) {
		WP_Session_Tokens::get_instance( $session['user'] )->destroy( $session['token'] );
	}

	if ( isset( $fixture['subscriber'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $fixture['subscriber'] );
	}

	unlink( $path );
	echo 'Owned login fixtures, files, user and sessions removed.';
}
