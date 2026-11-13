<?php
/**
 * Isolated entries admin fixtures and preservation ledger for local acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$path     = LFORMS_PATH . '.cache/entries-admin-fixtures.json';
$mode     = getenv( 'LFORMS_ENTRIES_QA_MODE' );
$ok       = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$snapshot = static function () use ( $wpdb ) {
	$tables = [
		Installer::table(),
		Installer::entries_table(),
		Installer::index_table(),
		Installer::notes_table(),
	];
	$rows   = [];

	foreach ( $tables as $table ) {
		$rows[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
	}

	return $rows;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Fixture ledger already exists.' );
	}

	umask( 0077 );
	$fixture = [
		'forms'   => [],
		'users'   => [],
		'entries' => [],
		'before'  => $snapshot(),
	];
	$save    = static function () use ( &$fixture, $path ) {
		file_put_contents( $path, wp_json_encode( $fixture ) );
	};
	$save();

	$roles = [
		'administrator',
		'subscriber',
	];

	foreach ( $roles as $role ) {
		$id                        = $ok(
			wp_insert_user(
				[
					'user_login' => 'lforms_entries_qa_' . bin2hex( random_bytes( 5 ) ),
					'user_pass'  => wp_generate_password( 40 ),
					'role'       => $role,
				]
			)
		);
		$fixture['users'][ $role ] = $id;
		$save();
		$expiration                  = time() + HOUR_IN_SECONDS;
		$token                       = WP_Session_Tokens::get_instance( $id )->create( $expiration );
		$fixture['cookies'][ $role ] = [
			[
				'name'     => LOGGED_IN_COOKIE,
				'value'    => wp_generate_auth_cookie( $id, $expiration, 'logged_in', $token ),
				'domain'   => 'gmwdev.local',
				'path'     => '/',
				'httpOnly' => true,
				'secure'   => false,
				'sameSite' => 'Lax',
			],
			[
				'name'     => SECURE_AUTH_COOKIE,
				'value'    => wp_generate_auth_cookie( $id, $expiration, 'secure_auth', $token ),
				'domain'   => 'gmwdev.local',
				'path'     => '/',
				'httpOnly' => true,
				'secure'   => false,
				'sameSite' => 'Lax',
			],
		];
		$save();
	}

	$titles = [
		'Contact',
		'Newsletter',
	];

	foreach ( $titles as $title ) {
		$form               = $ok(
			API::create_form(
				[
					'title'      => 'Entries QA ' . $title,
					'definition' => [
						'fields' => [
							1 => [
								'type'     => 'text',
								'settings' => [
									'label' => 'Name',
								],
							],
							2 => [
								'type'     => 'email',
								'settings' => [
									'label' => 'Email',
								],
							],
							3 => [
								'type'     => 'paragraph',
								'settings' => [
									'label' => 'Message',
								],
							],
							4 => [
								'type'     => 'text',
								'settings' => [
									'label' => 'Optional',
								],
							],
						],
						'layout' => [
							'rows' => [
								[
									'id'     => 'r_identity',
									'fields' => [
										1,
										2,
									],
								],
								[
									'id'     => 'r_message',
									'fields' => [
										3,
										4,
									],
								],
							],
						],
					],
				]
			)
		);
		$fixture['forms'][] = $form['id'];
		$save();

		$names = [
			'Ada',
			'Grace',
			'Linus',
			'Morgan',
		];

		foreach ( $names as $name ) {
			$entry                = $ok(
				API::create_entry(
					$form['id'],
					[
						1 => $name,
						2 => strtolower( $name ) . '@example.test',
						3 => "Line one\n<script>alert('qa')</script> O'Reilly \\path",
						4 => '',
					],
					$form['version']
				)
			);
			$fixture['entries'][] = $entry['id'];
			$save();
		}
	}

	$fixture['url'] = admin_url( 'admin.php?page=logical-forms-entries&form_id=' . $fixture['forms'][0] );
	$save();
	echo "Entries admin fixtures ready.\n";
	return;
}

if ( ! file_exists( $path ) ) {
	throw new RuntimeException( 'No ledger.' ); }

$fixture = json_decode( file_get_contents( $path ), true );

if ( 'cookies' === $mode ) {
	foreach ( $fixture['users'] as $role => $id ) {
		$expiration                  = time() + HOUR_IN_SECONDS;
		$token                       = WP_Session_Tokens::get_instance( $id )->create( $expiration );
		$fixture['cookies'][ $role ] = [];

		$schemes = [
			LOGGED_IN_COOKIE   => 'logged_in',
			AUTH_COOKIE        => 'auth',
			SECURE_AUTH_COOKIE => 'secure_auth',
		];

		foreach ( $schemes as $name => $scheme ) {
			$fixture['cookies'][ $role ][] = [
				'name'     => $name,
				'value'    => wp_generate_auth_cookie( $id, $expiration, $scheme, $token ),
				'domain'   => 'gmwdev.local',
				'path'     => '/',
				'httpOnly' => true,
				'secure'   => false,
				'sameSite' => 'Lax',
			];
		}
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo "Fixture sessions refreshed.\n";
}


if ( 'cleanup' === $mode ) {
	foreach ( $fixture['forms'] as $form_id ) {
		$wpdb->delete( Installer::notes_table(), [ 'form_id' => $form_id ] );
		$wpdb->delete(
			Installer::index_table(),
			[
				'form_id' => $form_id,
			]
		);
		$wpdb->delete(
			Installer::entries_table(),
			[
				'form_id' => $form_id,
			]
		);
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $form_id,
			]
		);
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';

	foreach ( $fixture['users'] as $id ) {
		wp_delete_user( $id ); }

	$identical = $fixture['before'] === $snapshot();
	file_put_contents(
		LFORMS_PATH . 'artifacts/entries-admin/preservation.json',
		wp_json_encode(
			[
				'preexisting_rows_identical' => $identical,
				'fixtures_removed'           => true,
			],
			JSON_PRETTY_PRINT
		)
	);

	if ( ! $identical ) {
		throw new RuntimeException( 'Preexisting rows changed; preserving ledger for review.' ); }

	unlink( $path );
	echo "Entries fixtures removed; preexisting rows identical.\n";
}
