<?php
/**
 * Disposable Actions fixtures, sessions and owner-data preservation ledger.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$allowed_values = [
	'field-deletion',
	'confirmation-editor',
];
$scope    = in_array( getenv( 'LFORMS_ACTION_QA_SCOPE' ), $allowed_values, true ) ? getenv( 'LFORMS_ACTION_QA_SCOPE' ) : 'actions';
$ledgers  = [
	'actions'             => 'action-fixtures.json',
	'field-deletion'      => 'deletion-fixtures.json',
	'confirmation-editor' => 'editor-fixtures.json',
];
$ledger   = LFORMS_PATH . '.cache/' . $ledgers[ $scope ];
$out      = LFORMS_PATH . 'artifacts/' . $scope . '/';
$mode     = getenv( 'LFORMS_ACTION_QA_MODE' );
$ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$snapshot = static function () use ( $wpdb ): array {
	$result = [];
    $tables = [
		Installer::table(),
		Installer::entries_table(),
		Installer::index_table(),
	];

	foreach ( $tables as $table ) {
		$result[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
	}

	return $result;
};

if ( 'snapshot' === $mode ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );
	$rows    = $wpdb->get_results( $wpdb->prepare( 'SELECT id,field_values,status,version FROM %i WHERE form_id=%d ORDER BY id', Installer::entries_table(), $fixture['forms'][0] ), ARRAY_A );
	echo wp_json_encode( $rows );
	return;
}

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );

	foreach ( $fixture['forms'] as $id ) {
		$tables_2 = [
			\LogicalForms\Actions\RunStorage::table(),
			Installer::index_table(),
			Installer::entries_table(),
		];

		foreach ( $tables_2 as $table ) {
			$wpdb->delete(
				$table,
				[
					'form_id' => $id,
				]
			);
		}

		$wpdb->delete(
			Installer::table(),
			[
				'id' => $id,
			]
		);
	}

	foreach ( $fixture['pages'] as $id ) {
		wp_delete_post( $id, true );
	}

	WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['token'] );
	$after  = $snapshot();
	$before = json_decode( file_get_contents( $out . 'site-before.json' ), true );
	file_put_contents( $out . 'site-after.json', wp_json_encode( $after ) );
	file_put_contents(
		$out . 'data-preservation.json',
		wp_json_encode(
			[
				'preexisting_rows_identical' => $before === $after,
				'fixtures_removed'           => true,
				'temporary_session_removed'  => true,
			],
			JSON_PRETTY_PRINT
		)
	);
	unlink( $ledger );
	echo $before === $after ? "Actions fixtures/session removed; owner rows identical.\n" : "Actions fixtures/session removed; live owner edits preserved for review.\n";
	return;
}

if ( file_exists( $ledger ) ) {
	throw new RuntimeException( 'Actions fixture ledger already exists.' );
}

umask( 0077 );
$fixture = [
	'forms' => [],
	'pages' => [],
	'user'  => get_current_user_id(),
	'token' => '',
];
$save    = static function () use ( &$fixture, $ledger ): void {
	file_put_contents( $ledger, wp_json_encode( $fixture ) );
};
file_put_contents( $out . 'site-before.json', wp_json_encode( $snapshot() ) );
$save();
$form               = $ok(
	API::create_form(
		[
			'title'      => 'Actions QA Contact',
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
				],
				'layout' => [
					'rows' => [
						[
							'id'     => 'qa_identity',
							'fields' => [
								1,
								2,
							],
							'spans'  => [
								1 => 5,
								2 => 5,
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

$contents = [
	'Actions QA Submit'    => '[logical_forms id="' . $form['id'] . '"]',
	'Actions QA Thank you' => 'Synthetic confirmation target.',
];

foreach ( $contents as $title => $content ) {
	$fixture['pages'][] = $ok(
		wp_insert_post(
			[
				'post_title'   => $title,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
			],
			true
		)
	);
	$save();
}

$expiry             = time() + 3 * HOUR_IN_SECONDS;
$fixture['token']   = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $expiry );
$fixture['cookies'] = [];

$schemes = [
	AUTH_COOKIE        => 'auth',
	SECURE_AUTH_COOKIE => 'secure_auth',
	LOGGED_IN_COOKIE   => 'logged_in',
];

foreach ( $schemes as $name => $scheme ) {
	$fixture['cookies'][] = [
		'name'     => $name,
		'value'    => wp_generate_auth_cookie( get_current_user_id(), $expiry, $scheme, $fixture['token'] ),
		'domain'   => 'gmwdev.local',
		'path'     => '/',
		'httpOnly' => true,
		'secure'   => false,
		'sameSite' => 'Lax',
	];
}

$fixture['url']        = \LogicalForms\Admin\Forms\Settings\Confirmations::url( $form['id'] );
$fixture['public_url'] = get_permalink( $fixture['pages'][0] );
$fixture['target_url'] = get_permalink( $fixture['pages'][1] );
$save();
echo "Actions fixtures ready.\n";
