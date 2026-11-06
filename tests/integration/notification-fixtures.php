<?php
/**
 * Disposable Notifications fixtures and preservation/session ledger.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Disposable local CLI fixtures, fault injection and private evidence files.

global $wpdb;
$ledger   = LFORMS_PATH . '.cache/notification-fixtures.json';
$qa_mode  = getenv( 'LFORMS_NOTIFICATION_QA_MODE' );
$snapshot = static function () use ( $wpdb ): array {
	$data = [];

	foreach ( Installer::tables() as $table ) {
		$data[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
	}

	return $data;
};
$ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_code() . ': ' . $value->get_error_message() ) );
	}

	return $value;
};

if ( 'cleanup' === $qa_mode ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );

	foreach ( $fixture['forms'] as $qa_id ) {
		$form = API::get_form( $qa_id );

		if ( is_wp_error( $form ) || ! str_starts_with( $form['title'], 'Notification QA' ) ) {
			throw new RuntimeException( 'Fixture ownership mismatch.' );
		}

		foreach ( array_reverse( Installer::tables() ) as $table ) {
			$wpdb->delete(
				$table,
				[
					Installer::table() === $table ? 'id' : 'form_id' => $qa_id,
				]
			);
		}
	}

	foreach ( $fixture['pages'] as $qa_id ) {
		wp_delete_post( $qa_id, true );
	}

	WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['token'] );
	$after  = $snapshot();
	$before = json_decode( file_get_contents( LFORMS_PATH . 'artifacts/notifications/site-before.json' ), true );
	file_put_contents(
		LFORMS_PATH . 'artifacts/notifications/fixture-preservation.json',
		wp_json_encode(
			[
				'preexisting_rows_identical' => $after === $before,
				'fixtures_removed'           => true,
				'session_removed'            => true,
			],
			JSON_PRETTY_PRINT
		)
	);
	unlink( $ledger );

	if ( $after !== $before ) {
		throw new RuntimeException( 'Owner data changed; current state retained for review.' );
	}

	echo "Notifications fixtures/session removed; owner rows identical.\n";
	return;
}

if ( file_exists( $ledger ) ) {
	throw new RuntimeException( 'Notification ledger already exists.' );
}

umask( 0077 );
file_put_contents( LFORMS_PATH . 'artifacts/notifications/site-before.json', wp_json_encode( $snapshot() ) );
$form    = $ok(
	API::create_form(
		[
			'title'      => 'Notification QA Contact',
			'status'     => 'active',
			'definition' => [
				'fields' => [
					1 => [
						'type'     => 'text',
						'settings' => [
							'label'    => 'Name',
							'required' => true,
						],
					],
					2 => [
						'type'     => 'email',
						'settings' => [
							'label'    => 'Email',
							'required' => true,
						],
					],
					3 => [
						'type'     => 'paragraph',
						'settings' => [
							'label' => 'Message',
						],
					],
				],
				'layout' => [
					'rows' => [
						[
							'id'     => 'qa_identity',
							'fields' => [
								1,
								2,
							],
						],
						[
							'id'     => 'qa_message',
							'fields' => [
								3,
							],
						],
					],
				],
			],
		]
	)
);
$qa_page = $ok(
	wp_insert_post(
		[
			'post_title'   => 'Notification QA Submit',
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		],
		true
	)
);
$expiry  = time() + 4 * HOUR_IN_SECONDS;
$token   = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $expiry );
$cookies = [];
$schemes = [
	'http',
	'https',
];

foreach ( $schemes as $scheme ) {
	$url       = set_url_scheme( home_url( '/' ), $scheme );
	$cookies[] = [
		'name'  => LOGGED_IN_COOKIE,
		'value' => wp_generate_auth_cookie( get_current_user_id(), $expiry, 'logged_in', $token ),
		'url'   => $url,
	];
	$cookies[] = [
		'name'  => 'https' === $scheme ? SECURE_AUTH_COOKIE : AUTH_COOKIE,
		'value' => wp_generate_auth_cookie( get_current_user_id(), $expiry, 'https' === $scheme ? 'secure_auth' : 'auth', $token ),
		'url'   => $url,
	];
}

$entry   = $ok(
	API::create_entry(
		$form['id'],
		[
			1 => 'QA & visitor',
			2 => 'qa@example.test',
			3 => "Message <script>literal</script>\nSecond line",
		],
		$form['version']
	)
);
$fixture = [
	'forms'      => [
		$form['id'],
	],
	'pages'      => [
		$qa_page,
	],
	'entry_id'   => $entry['id'],
	'user'       => get_current_user_id(),
	'token'      => $token,
	'cookies'    => $cookies,
	'public_url' => get_permalink( $qa_page ),
	'url'        => \LogicalForms\Admin\Forms\Settings\Notifications::url( $form['id'] ),
];
file_put_contents( $ledger, wp_json_encode( $fixture ) );
echo "Notification fixtures ready.\n";
