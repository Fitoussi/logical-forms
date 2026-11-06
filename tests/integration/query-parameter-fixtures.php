<?php
/**
 * Isolated query-parameter forms/pages/session and preservation ledger.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Configuration;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Owned local CLI fixtures and private ledgers.
global $wpdb;
$qa_ledger = LFORMS_PATH . '.cache/query-parameter-fixtures.json';
$qa_mode   = getenv( 'LFORMS_QUERY_QA_MODE' );
$qa_ok     = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_message() ) );
	}

	return $value;
};

if ( 'cleanup' === $qa_mode ) {
	$qa_fixture = json_decode( file_get_contents( $qa_ledger ), true );
	$qa_form    = $qa_ok( API::get_form( $qa_fixture['form_id'] ) );

	if ( ! str_starts_with( $qa_form['title'], 'Query QA' ) ) {
		throw new RuntimeException( 'Fixture ownership mismatch; nothing removed.' );
	}

	foreach ( array_reverse( Installer::tables() ) as $qa_table ) {
		$wpdb->delete(
			$qa_table,
			[
				Installer::table() === $qa_table ? 'id' : 'form_id' => $qa_form['id'],
			]
		);
	}

	foreach ( $qa_fixture['pages'] as $qa_post_id ) {
		wp_delete_post( $qa_post_id, true );
	}

	WP_Session_Tokens::get_instance( $qa_fixture['user'] )->destroy( $qa_fixture['token'] );
	unlink( $qa_ledger );
	echo "Query fixtures and dedicated session removed.\n";
	return;
}

if ( file_exists( $qa_ledger ) ) {
	throw new RuntimeException( 'Clean the existing query fixture ledger first.' );
}

umask( 0077 );
$qa_actions                        = Configuration::defaults();
$qa_actions['items'][2]['enabled'] = false;
$qa_form                           = $qa_ok(
	API::create_form(
		[
			'title'      => 'Query QA Contact & café',
			'status'     => 'active',
			'definition' => [
				'fields'  => [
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
				'layout'  => [
					'rows' => [
						[
							'id'     => 'qa_identity',
							'fields' => [
								1,
								2,
							],
						],
						[
							'id'     => 'qa_notes',
							'fields' => [
								3,
							],
						],
					],
				],
				'actions' => $qa_actions,
			],
		]
	)
);
$qa_fixture                        = [
	'form_id' => $qa_form['id'],
	'pages'   => [],
	'user'    => get_current_user_id(),
	'token'   => '',
	'cookies' => [],
];
$qa_save                           = static function () use ( &$qa_fixture, $qa_ledger ) {
	file_put_contents( $qa_ledger, wp_json_encode( $qa_fixture ) );
};
$qa_save();

$qa_contents = [
	'Query QA Submit' => '[logical_forms id="' . $qa_form['id'] . '"]',
	'Query QA Target' => 'Synthetic confirmation destination.',
];

foreach ( $qa_contents as $qa_title => $qa_content ) {
	$qa_fixture['pages'][] = $qa_ok(
		wp_insert_post(
			[
				'post_title'   => $qa_title,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $qa_content,
			],
			true
		)
	);
	$qa_save();
}

$qa_expiry           = time() + 4 * HOUR_IN_SECONDS;
$qa_fixture['token'] = WP_Session_Tokens::get_instance( $qa_fixture['user'] )->create( $qa_expiry );

$qa_schemes = [
	'http',
	'https',
];

foreach ( $qa_schemes as $qa_scheme ) {
	$qa_url                  = set_url_scheme( home_url( '/' ), $qa_scheme );
	$qa_fixture['cookies'][] = [
		'name'  => LOGGED_IN_COOKIE,
		'value' => wp_generate_auth_cookie( $qa_fixture['user'], $qa_expiry, 'logged_in', $qa_fixture['token'] ),
		'url'   => $qa_url,
	];
	$qa_fixture['cookies'][] = [
		'name'  => 'https' === $qa_scheme ? SECURE_AUTH_COOKIE : AUTH_COOKIE,
		'value' => wp_generate_auth_cookie( $qa_fixture['user'], $qa_expiry, 'https' === $qa_scheme ? 'secure_auth' : 'auth', $qa_fixture['token'] ),
		'url'   => $qa_url,
	];
}

$qa_fixture['url']        = \LogicalForms\Admin\Forms\Settings\Confirmations::url( $qa_form['id'] );
$qa_fixture['public_url'] = get_permalink( $qa_fixture['pages'][0] );
$qa_fixture['target_url'] = get_permalink( $qa_fixture['pages'][1] );
$qa_save();
echo "Query fixtures ready; all fixture notifications disabled.\n";
