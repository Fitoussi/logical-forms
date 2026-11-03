<?php
/**
 * Disposable Turnstile acceptance fixtures; never modify owner forms.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$path = LFORMS_PATH . '.cache/captcha/fixture.json';
$mode = getenv( 'LFORMS_CAPTCHA_QA' );
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		WP_CLI::error( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$save = static function ( array $fixture ) use ( $path ): void {
	file_put_contents( $path, wp_json_encode( $fixture ) );
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		WP_CLI::error( 'CAPTCHA fixture already exists.' );
	}

	wp_mkdir_p( dirname( $path ) );
	$fixture = [
		'title'  => 'CAPTCHA QA ' . wp_generate_uuid4(),
		'forms'  => [],
		'pages'  => [],
		'option' => get_option( 'logical_forms_captcha', null ),
	];
	$save( $fixture );
	$ok( LogicalForms\Captcha\Settings::save(
		[
			'provider'   => 'turnstile',
			'site_key'   => '1x00000000000000000000AA',
			'secret_key' => '1x0000000000000000000000000000000AA',
			'theme'      => 'auto',
		]
	) );
	$modes = [ 'ajax', 'reload', 'js', 'plain' ];

	foreach ( $modes as $method ) {
		$form = $ok( API::create_form( [ 'title' => $fixture['title'] . ' ' . $method ] ) );
		$fixture['forms'][ $method ] = $form['id'];
		$save( $fixture );
		$ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) );
		$form = $ok( API::get_form( $form['id'] ) );
		$result = $ok( API::add_field( $form['id'], [
			'type'     => 'text',
			'settings' => [ 'required' => true ],
		], [], $form['version'] ) );
		$form = $result['form'];

		if ( 'plain' !== $method ) {
			$result = $ok( API::add_field( $form['id'], [ 'type' => 'captcha' ], [], $form['version'] ) );
			$form = $result['form'];
			$result = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
				'kind'   => 'row',
				'before' => $form['definition']['layout']['rows'][1]['id']
			], $form['version'] ) );
			$form = $result['form'];
		}

		$form = $ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'submission_method' => 'plain' === $method ? 'ajax' : $method ] ], $form['version'] ) );
		$page = $ok( wp_insert_post(
			[
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $fixture['title'] . ' ' . $method,
				'post_content' => '[logical_forms id="' . $form['id'] . '"]',
			],
			true
		) );
		$fixture['pages'][] = $page;
		$fixture['urls'][ $method ] = set_url_scheme( get_permalink( $page ), 'https' );
		$save( $fixture );
	}

	$expiration = time() + HOUR_IN_SECONDS;
	$user = get_current_user_id();
	$token = WP_Session_Tokens::get_instance( $user )->create( $expiration );
	$fixture['session'] = [
		'user'  => $user,
		'token' => $token,
	];
	$fixture['cookies'] = [];
	$schemes = [
		'logged_in'   => LOGGED_IN_COOKIE,
		'secure_auth' => SECURE_AUTH_COOKIE,
	];

	foreach ( $schemes as $scheme => $name ) {
		$fixture['cookies'][] = [
			'name'     => $name,
			'value'    => wp_generate_auth_cookie( $user, $expiration, $scheme, $token ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'httpOnly' => true,
			'secure'   => true,
		];
	}

	$save( $fixture );
	echo 'CAPTCHA fixtures ready; only official dummy credentials installed temporarily.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

if ( 'cleanup' !== $mode ) {
	WP_CLI::error( 'Choose setup or cleanup.' );
}

global $wpdb;

foreach ( $fixture['forms'] as $id ) {
	$form = $ok( API::get_form( $id ) );

	if ( ! str_starts_with( $form['title'], $fixture['title'] ) ) {
		WP_CLI::error( 'Fixture ownership mismatch.' );
	}

	$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) );

	foreach ( $entries as $entry_id ) {
		$entry = $ok( API::get_entry( (int) $entry_id ) );
		$ok( API::delete_entry( (int) $entry_id, $entry['version'] ) );
	}

	$wpdb->delete( Installer::table(), [ 'id' => $id ] );
}

foreach ( $fixture['pages'] as $id ) {
	wp_delete_post( $id, true );
}

if ( isset( $fixture['session'] ) ) {
	WP_Session_Tokens::get_instance( $fixture['session']['user'] )->destroy( $fixture['session']['token'] );
}

if ( null === $fixture['option'] ) {
	delete_option( 'logical_forms_captcha' );
} else {
	update_option( 'logical_forms_captcha', $fixture['option'], false );
}

unlink( $path );
echo 'CAPTCHA fixtures removed; prior configuration restored.';
