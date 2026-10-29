<?php
/**
 * Shared worker execution and native sending-mode guards with WP-Cron disabled.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\BackgroundRequest;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Runner;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Admin\EmailDelivery;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Http\ActionWorkerController;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Private disposable acceptance ledgers and evidence.
$qa_fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/immediate-worker-fixtures.json' ), true );
$qa_checks  = [];
$qa_assert  = static function ( $value, $label ) use ( &$qa_checks ) {
	if ( ! $value ) {
		throw new RuntimeException( esc_html( $label ) );
	}

	$qa_checks[] = $label;
};
$qa_ok      = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_code() . ': ' . $value->get_error_message() ) );
	}

	return $value;
};
$qa_control = static fn( $data ) => file_put_contents( LFORMS_PATH . '.cache/immediate-worker-control.json', wp_json_encode( $data ) );
$qa_mail    = static fn() => array_map( static fn( $line ) => json_decode( $line, true ), file( LFORMS_PATH . '.cache/immediate-worker-mail.jsonl', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES ) );
$qa_mode    = static fn( $mode ) => Delivery::update( $mode, Delivery::settings()['version'] );
$qa_new     = static function () use ( $qa_fixture, $qa_ok ) {
	$form  = $qa_ok( API::get_form( $qa_fixture['forms'][0] ) );
	$entry = $qa_ok(
		API::create_entry(
			$form['id'],
			[
				1 => 'Worker QA',
			],
			$form['version']
		)
	);
	return $qa_ok( API::resend_entry_action( $entry['id'], 2, $entry['version'], $form['version'], wp_generate_uuid4() ) );
};
$qa_error   = null;
try {
	$qa_assert( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON, 'Real automatic WP-Cron is disabled throughout this acceptance request' );
	$qa_assert( 'background' === Delivery::mode(), 'Background is the default site-wide mode' );
	$qa_current = Delivery::settings();
	$qa_assert( Delivery::update( $qa_current['mode'], $qa_current['version'] ) === $qa_current, 'An unchanged setting retains its held version' );
	$qa_assert( is_wp_error( Delivery::update( 'invalid', $qa_current['version'] ) ), 'Unknown sending modes are rejected' );
	$qa_assert( is_wp_error( Delivery::update( 'synchronous', $qa_current['version'] + 1 ) ), 'Stale sending mode cannot overwrite the current preference' );
	$qa_user = get_current_user_id();
	wp_set_current_user( 0 );
	$qa_assert( is_wp_error( Delivery::update( 'synchronous', $qa_current['version'] ) ), 'Anonymous callers cannot alter site-wide sending mode' );
	wp_set_current_user( $qa_user );
	$qa_native          = new EmailDelivery();
	$qa_input           = [
		'nonce'    => wp_create_nonce( 'lforms_email_delivery:' . $qa_fixture['forms'][0] ),
		'form_id'  => (string) $qa_fixture['forms'][0],
		'command'  => 'delivery',
		'mode'     => 'synchronous',
		'version'  => (string) $qa_current['version'],
		'complete' => '1',
	];
	$qa_forged          = $qa_input;
	$qa_forged['nonce'] = 'forged';
	$qa_assert( is_wp_error( $qa_native->process( $qa_forged, $qa_fixture['forms'][0] ) ), 'Forged native sending-setting nonce is rejected' );
	$qa_forged            = $qa_input;
	$qa_forged['form_id'] = '999';
	$qa_assert( is_wp_error( $qa_native->process( $qa_forged, $qa_fixture['forms'][0] ) ), 'Native sending-setting page context must match' );
	$qa_saved = $qa_ok( $qa_native->process( $qa_input, $qa_fixture['forms'][0] ) );
	$qa_assert( 'synchronous' === $qa_saved['mode'] && $qa_saved['version'] > $qa_current['version'], 'Native preference save commits a new independent settings version' );
	$qa_assert( is_wp_error( $qa_native->process( $qa_input, $qa_fixture['forms'][0] ) ), 'Repeated stale native preference cannot silently resubmit' );
	$qa_before = count( $qa_mail() );
	$qa_control( [] );
	$qa_run = $qa_new();
	$qa_assert( 'sent' === $qa_run['status'] && 1 === $qa_run['attempt_count'], 'Synchronous resend returns its actual completed run state' );
	$qa_capture = $qa_mail();
	$qa_last    = end( $qa_capture );
	$qa_assert( count( $qa_capture ) === $qa_before + 1 && $qa_last['cli'] && ! $qa_last['ajax'] && $qa_last['cron_disabled'], 'During-submission mode attempts handoff in the initiating process without cron or loopback' );
	$qa_assert( ! ( new Runner( Registry::core() ) )->run( $qa_run['id'] ), 'A completed synchronous run cannot be claimed again' );
	$qa_form   = $qa_ok( API::get_form( $qa_fixture['forms'][0] ) );
	$qa_before = count( $qa_mail() );
	$qa_ok(
		API::create_entry(
			$qa_form['id'],
			[
				1 => 'API import does not send',
			],
			$qa_form['version']
		)
	);
	$qa_assert( count( $qa_mail() ) === $qa_before, 'Protected entry creation does not acquire automatic notification side effects in synchronous mode' );
	$qa_control(
		[
			'mail' => 'fail',
		]
	);
	$qa_failed = $qa_new();
	$qa_assert( 'failed' === $qa_failed['status'] && 1 === $qa_failed['attempt_count'], 'Known synchronous handoff failure is recorded without rolling back the entry' );
	$qa_assert(
		is_wp_error(
			API::retry_action_run(
				$qa_failed['id'],
				$qa_failed['version'],
				[
					'request_key' => wp_generate_uuid4(),
				]
			)
		),
		'An executed attempt still requires explicit duplicate acknowledgement for retry'
	);
	$qa_control( [] );
	$qa_retried = $qa_ok(
		API::retry_action_run(
			$qa_failed['id'],
			$qa_failed['version'],
			[
				'request_key'                    => wp_generate_uuid4(),
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$qa_assert( 'sent' === $qa_retried['status'] && 2 === $qa_retried['attempt_count'], 'An explicit synchronous retry reuses the same fenced run and returns its new outcome' );
	$qa_control(
		[
			'mail' => 'exception',
		]
	);
	$qa_unknown = $qa_new();
	$qa_assert( 'unknown' === $qa_unknown['status'] && 1 === $qa_unknown['attempt_count'], 'An uncertain synchronous execution is recorded as Unknown' );
	$qa_assert(
		is_wp_error(
			API::retry_action_run(
				$qa_unknown['id'],
				$qa_unknown['version'],
				[
					'request_key'                    => wp_generate_uuid4(),
					'acknowledge_possible_duplicate' => true,
				]
			)
		),
		'Unknown outcomes remain ineligible for ordinary retry'
	);
	$qa_ok( $qa_mode( 'background' ) );
	$qa_control(
		[
			'dispatch' => 'defer',
		]
	);
	$qa_before = count( $qa_mail() );
	$qa_queued = $qa_new();
	$qa_assert( 'queued' === $qa_queued['status'] && 0 === $qa_queued['attempt_count'] && count( $qa_mail() ) === $qa_before, 'Background configuration never sends inside the initiating request' );
	$qa_assert( false !== wp_next_scheduled( 'logical_forms_action_wake' ) && false !== wp_next_scheduled( 'logical_forms_action_tick' ), 'Immediate processing retains early and recurring cron recovery events' );
	$qa_worker     = new BackgroundRequest( new Runner( Registry::core() ) );
	$qa_controller = new ActionWorkerController( $qa_worker );
	$qa_assert(
		is_wp_error( $qa_worker->process( [] ) ) && is_wp_error(
			$qa_worker->process(
				[
					'ticket' => str_repeat( 'a', 64 ),
				]
			)
		),
		'Missing or guessed credentials cannot enumerate or run the queue'
	);
	$qa_assert(
		is_wp_error(
			$qa_worker->process(
				[
					'ticket' => str_repeat( 'a', 64 ),
					'ids'    => [
						$qa_queued['id'],
					],
				]
			)
		),
		'Caller-selected IDs are not accepted by the worker protocol'
	);
	$qa_routes = rest_get_server()->get_routes();
	$qa_assert( isset( $qa_routes['/logical-forms/v1/actions/worker'] ), 'The worker registers under the plugin REST namespace' );
	$qa_assert( ! has_action( 'wp_ajax_logical_forms_action_worker' ) && ! has_action( 'wp_ajax_nopriv_logical_forms_action_worker' ), 'No authenticated or anonymous admin-ajax worker adapter remains' );
	$qa_ticket = bin2hex( random_bytes( 32 ) );
	$qa_name   = 'lforms_worker_ticket_' . hash( 'sha256', $qa_ticket );
	$qa_proof  = [
		'expires' => time() + 300,
		'blog'    => get_current_blog_id(),
		'ids'     => [
			$qa_queued['id'],
		],
	];
	add_option( $qa_name, wp_json_encode( $qa_proof ), '', false );

	try {
		$qa_request = new WP_REST_Request( 'POST', '/logical-forms/v1/actions/worker' );
		$qa_request->set_header( 'Content-Type', 'application/json' );
		$qa_request->set_body(
			wp_json_encode(
				[
					'ticket' => $qa_ticket,
				]
			)
		);
		$qa_assert( true === $qa_controller->permission( $qa_request ) && true === $qa_controller->permission( $qa_request ), 'Repeated REST permission checks authorize without consuming a valid credential' );
		$qa_assert( false !== get_option( $qa_name, false ) && count( $qa_mail() ) === $qa_before, 'Permission and route discovery never execute providers or delete tickets' );
		$qa_actor = get_current_user_id();
		wp_set_current_user( 0 );
		$qa_assert( true === $qa_controller->permission( $qa_request ), 'A valid site-owned credential works independently of logged-in user sessions' );
		wp_set_current_user( $qa_actor );
		$qa_proof['expires'] = time() - 1;
		update_option( $qa_name, wp_json_encode( $qa_proof ), false );
		$qa_assert( is_wp_error( $qa_controller->handle( $qa_request ) ) && 'queued' === RunStorage::get( $qa_queued['id'] )['status'], 'The REST handler revalidates credentials that expire after its permission check' );
		$qa_assert( count( $qa_mail() ) === $qa_before, 'An authorization timing failure does not attempt provider execution' );
	} finally {
		delete_option( $qa_name );
	}
	$qa_before = count( $qa_mail() );
	$qa_actor  = get_current_user_id();
	wp_set_current_user( 0 );
	do_action( 'logical_forms_action_tick' );
	wp_set_current_user( $qa_actor );
	$qa_assert( 'sent' === RunStorage::get( $qa_queued['id'] )['status'] && count( $qa_mail() ) === $qa_before + 1, 'The registered cron callback can recover work when invoked by an external cron without a logged-in administrator' );
	$qa_count = count( $qa_mail() );
	do_action( 'logical_forms_action_tick' );
	$qa_assert( count( $qa_mail() ) === $qa_count, 'Repeated fallback passes do not replay completed or Unknown actions' );
	$qa_bad_filter = static fn() => 'bad-mode';
	add_filter( 'logical_forms_email_delivery_mode', $qa_bad_filter );
	$qa_assert( 'background' === Delivery::mode(), 'An invalid mode filter cannot introduce an unsupported execution path' );
	remove_filter( 'logical_forms_email_delivery_mode', $qa_bad_filter );
	$qa_control( [] );
} catch ( Throwable $failure ) {
	$qa_error = $failure->getMessage();
} finally {
	wp_set_current_user( $qa_fixture['user'] );
	file_put_contents(
		LFORMS_PATH . 'artifacts/immediate-worker/integration.json',
		wp_json_encode(
			[
				'passed'  => count( $qa_checks ),
				'checks'  => $qa_checks,
				'failure' => $qa_error,
			],
			JSON_PRETTY_PRINT
		)
	);
}

echo wp_json_encode(
	[
		'passed'  => count( $qa_checks ),
		'failure' => $qa_error,
	]
) . PHP_EOL;

if ( $qa_error ) {
	throw new RuntimeException( esc_html( $qa_error ) );
}
