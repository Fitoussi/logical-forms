<?php
/**
 * Disposable builder forms and one administrator session for field-limit QA.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$path = LFORMS_PATH . '.cache/field-limits/fixture.json';
$mode = getenv( 'LFORMS_LIMITS_QA' );
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		WP_CLI::error( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		WP_CLI::error( 'Existing field-limit fixture needs cleanup first.' );
	}

	wp_mkdir_p( dirname( $path ) );
	$fixture = [
		'title' => 'Field limits QA ' . wp_generate_uuid4(),
		'forms' => [],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$definitions = [
		'add'   => [
			'fields' => [
				1 => [ 'type' => 'text' ],
				2 => [ 'type' => 'page_break' ],
				3 => [ 'type' => 'text' ],
				4 => [ 'type' => 'section' ],
			],
			'layout' => [
				'rows' => [
					[
						'id'     => 'r_first',
						'fields' => [ 1 ]
					],
					[
						'id'     => 'r_break',
						'fields' => [ 2 ]
					],
					[
						'id'     => 'r_last',
						'fields' => [ 3 ]
					],
					[
						'id'     => 'r_section',
						'fields' => [ 4 ]
					],
				],
			],
		],
		'group' => [
			'fields' => [
				1 => [ 'type' => 'text' ],
				2 => [ 'type' => 'page_break' ],
				3 => [ 'type' => 'section' ],
				4 => [ 'type' => 'captcha' ],
			],
			'layout' => [
				'rows'   => [
					[
						'id'     => 'r_first',
						'fields' => [ 1 ]
					],
					[
						'id'     => 'r_break',
						'fields' => [ 2 ]
					],
					[
						'id'     => 'r_group',
						'fields' => [ 3 ]
					],
				],
				'groups' => [
					3 => [
						'rows' => [
							[
								'id'     => 'r_challenge',
								'fields' => [ 4 ],
							],
						],
					],
				],
			],
		],
	];

	foreach ( $definitions as $name => $definition ) {
		$form = $ok( API::create_form( [
			'title'      => $fixture['title'] . ' ' . $name,
			'definition' => $definition
		] ) );
		$fixture['forms'][ $name ] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	$expires = time() + HOUR_IN_SECONDS;
	$user = get_current_user_id();
	$token = WP_Session_Tokens::get_instance( $user )->create( $expires );
	$fixture['user'] = $user;
	$fixture['session'] = $token;
	$fixture['cookies'] = [
		[
			'name'     => SECURE_AUTH_COOKIE,
			'value'    => wp_generate_auth_cookie( $user, $expires, 'secure_auth', $token ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'secure'   => true,
			'httpOnly' => true
		],
		[
			'name'     => LOGGED_IN_COOKIE,
			'value'    => wp_generate_auth_cookie( $user, $expires, 'logged_in', $token ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'secure'   => true,
			'httpOnly' => true
		],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Two disposable builder fixtures ready; no CAPTCHA credentials changed.';
	return;
}

if ( 'cleanup' !== $mode || ! file_exists( $path ) ) {
	WP_CLI::error( 'Choose setup or cleanup with a known fixture.' );
}

$fixture = json_decode( file_get_contents( $path ), true );
global $wpdb;

foreach ( $fixture['forms'] as $id ) {
	$form = $ok( API::get_form( $id ) );

	if ( ! str_starts_with( $form['title'], $fixture['title'] ) ) {
		WP_CLI::error( 'Fixture ownership mismatch.' );
	}

	$wpdb->delete( Installer::table(), [ 'id' => $id ] );
}

if ( isset( $fixture['session'] ) ) {
	WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['session'] );
}

unlink( $path );
echo 'Disposable builder forms and exact QA session removed.';
