<?php
/**
 * Disposable worker fixtures, selective mail capture and cron-disabled acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Configuration;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- Owned local fixtures/private ledgers and temporary MU capture.
global $wpdb;
$qa_path = LFORMS_PATH . '.cache/immediate-worker-fixtures.json';
$qa_mu   = WPMU_PLUGIN_DIR . '/logical-forms-worker-qa.php';
$qa_mode = getenv( 'LFORMS_WORKER_QA_MODE' );
$qa_ok   = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_code() . ': ' . $value->get_error_message() ) );
	}

	return $value;
};

if ( 'setup' === $qa_mode ) {
	if ( file_exists( $qa_path ) || file_exists( $qa_mu ) ) {
		throw new RuntimeException( 'Existing QA work must be cleaned first.' );
	}

	umask( 0077 );
	$qa_fixture = [
		'forms'             => [],
		'pages'             => [],
		'expires'           => time() + 2 * HOUR_IN_SECONDS,
		'user'              => get_current_user_id(),
		'token'             => '',
		'baseline_delivery' => get_option( Delivery::OPTION, null ),
		'last_delivery'     => get_option( Delivery::OPTION, null ),
		'baseline_warning'  => get_transient( 'lforms_worker_dispatch_error' ),
	];
	file_put_contents( $qa_path, wp_json_encode( $qa_fixture ) );
	$qa_actions                                      = Configuration::defaults();
	$qa_actions['items'][2]['settings']['to_source'] = 'static';
	$qa_actions['items'][2]['settings']['to_emails'] = 'worker-qa@example.test';
	$qa_form               = $qa_ok(
		API::create_form(
			[
				'title'      => 'Worker QA Contact',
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
					],
					'layout'  => [
						'rows' => [
							[
								'id'     => 'worker_identity',
								'fields' => [
									1,
								],
								'spans'  => [
									1 => 12,
								],
							],
						],
					],
					'actions' => $qa_actions,
				],
			]
		)
	);
	$qa_fixture['forms'][] = $qa_form['id'];
	file_put_contents( $qa_path, wp_json_encode( $qa_fixture ) );
	$qa_fixture['pages'][] = $qa_ok(
		wp_insert_post(
			[
				'post_title'   => 'Worker QA Submit',
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => '[logical_forms id="' . $qa_form['id'] . '"]',
			],
			true
		)
	);
	$qa_expiry             = time() + 2 * HOUR_IN_SECONDS;
	$qa_fixture['token']   = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $qa_expiry );
	$qa_fixture['cookies'] = [];

	$qa_schemes_2 = [
		'http://gmwdev.local/'  => [
			LOGGED_IN_COOKIE => 'logged_in',
			AUTH_COOKIE      => 'auth',
		],
		'https://gmwdev.local/' => [
			LOGGED_IN_COOKIE   => 'logged_in',
			SECURE_AUTH_COOKIE => 'secure_auth',
		],
	];

	foreach ( $qa_schemes_2 as $qa_url => $qa_schemes ) {
		foreach ( $qa_schemes as $qa_name => $qa_scheme ) {
			$qa_fixture['cookies'][] = [
				'name'  => $qa_name,
				'value' => wp_generate_auth_cookie( $qa_fixture['user'], $qa_expiry, $qa_scheme, $qa_fixture['token'] ),
				'url'   => $qa_url,
			];
		}
	}

	$qa_fixture['url']        = \LogicalForms\Admin\Forms\Settings\Notifications::url( $qa_form['id'] );
	$qa_fixture['public_url'] = get_permalink( $qa_fixture['pages'][0] );
	$qa_fixture['worker_url'] = \LogicalForms\Http\Routes::url( \LogicalForms\Http\ActionWorkerController::PATH );
	file_put_contents( $qa_path, wp_json_encode( $qa_fixture ) );
	file_put_contents( LFORMS_PATH . '.cache/immediate-worker-control.json', '{}' );
	file_put_contents( LFORMS_PATH . '.cache/immediate-worker-mail.jsonl', '' );
	file_put_contents( LFORMS_PATH . '.cache/immediate-worker-requests.jsonl', '' );
	copy( LFORMS_PATH . 'tests/fixtures/immediate-worker-mu.php', $qa_mu );
	echo "Worker fixtures ready. Temporary cron-disabled capture installed.\n";
	return;
}

$qa_fixture = json_decode( file_get_contents( $qa_path ), true );

if ( 'cleanup' === $qa_mode ) {
	foreach ( $qa_fixture['forms'] as $qa_id ) {
		$qa_form = $qa_ok( API::get_form( $qa_id ) );

		if ( ! str_starts_with( $qa_form['title'], 'Worker QA' ) ) {
			throw new RuntimeException( 'Fixture ownership mismatch; nothing removed.' );
		}

		foreach ( array_reverse( Installer::tables() ) as $qa_table ) {
			$wpdb->delete(
				$qa_table,
				[
					Installer::table() === $qa_table ? 'id' : 'form_id' => $qa_id,
				]
			);
		}
	}

	foreach ( $qa_fixture['pages'] as $qa_page ) {
		wp_delete_post( $qa_page, true );
	}

	WP_Session_Tokens::get_instance( $qa_fixture['user'] )->destroy( $qa_fixture['token'] );
	$qa_current = get_option( Delivery::OPTION, null );
	file_put_contents(
		LFORMS_PATH . 'artifacts/immediate-worker/setting-cleanup.json',
		wp_json_encode(
			[
				'baseline'        => $qa_fixture['baseline_delivery'],
				'last_test_write' => $qa_fixture['last_delivery'],
				'current'         => $qa_current,
				'can_restore'     => $qa_current === $qa_fixture['last_delivery'],
			],
			JSON_PRETTY_PRINT
		)
	);

	if ( $qa_current === $qa_fixture['last_delivery'] ) {
		if ( null === $qa_fixture['baseline_delivery'] ) {
			delete_option( Delivery::OPTION );
		} else {
			update_option( Delivery::OPTION, $qa_fixture['baseline_delivery'], false );
		}
	} else {
		echo "Preserved a concurrent owner sending-setting change.\n";
	}

	delete_transient( 'lforms_worker_dispatch_error' );

	if ( false !== $qa_fixture['baseline_warning'] ) {
		set_transient( 'lforms_worker_dispatch_error', $qa_fixture['baseline_warning'], 10 * MINUTE_IN_SECONDS );
	}

	$qa_requests = file( LFORMS_PATH . '.cache/immediate-worker-requests.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES );

	foreach ( $qa_requests as $qa_line ) {
		$qa_request = json_decode( $qa_line, true );
		delete_option( 'lforms_worker_ticket_' . hash( 'sha256', $qa_request['ticket'] ) );
	}

	unlink( $qa_mu );
	unlink( $qa_path );
	unlink( LFORMS_PATH . '.cache/immediate-worker-control.json' );
	echo "Worker fixtures/session/capture removed; automatic cron restored.\n";
	return;
}

if ( 'enqueue' === $qa_mode ) {
	$qa_ids   = [];
	$qa_count = max( 1, min( 15, (int) getenv( 'LFORMS_WORKER_QA_COUNT' ) ) );

	for ( $qa_index = 0; $qa_index < $qa_count; ++$qa_index ) {
		$qa_form  = $qa_ok( API::get_form( $qa_fixture['forms'][0] ) );
		$qa_entry = $qa_ok(
			API::create_entry(
				$qa_form['id'],
				[
					1 => 'Worker QA',
				],
				$qa_form['version']
			)
		);
		$qa_run   = $qa_ok( API::resend_entry_action( $qa_entry['id'], 2, $qa_entry['version'], $qa_form['version'], wp_generate_uuid4() ) );
		$qa_ids[] = $qa_run['id'];
	}

	echo wp_json_encode( $qa_ids );
} elseif ( 'status' === $qa_mode ) {
	$qa_rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,entry_id,status,attempt_count FROM %i WHERE form_id=%d ORDER BY id', RunStorage::table(), $qa_fixture['forms'][0] ), ARRAY_A );
	echo wp_json_encode( $qa_rows );
} elseif ( 'cron' === $qa_mode ) {
	do_action( 'logical_forms_action_tick' );
	echo "External cron pass completed.\n";
}
