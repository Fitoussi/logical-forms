<?php
/**
 * Transactional notifications, recovery, lifecycle and extension acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Loader;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Runner;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Actions\Providers\Email;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Disposable local CLI fixtures, fault injection and private evidence files.

global $wpdb;
$fixture  = json_decode( file_get_contents( LFORMS_PATH . '.cache/notification-fixtures.json' ), true );
$qa_id    = $fixture['forms'][0];
$checks   = [];
$assert   = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $label ) );
	}

	$checks[] = $label;
};
$ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_code() . ': ' . $value->get_error_message() ) );
	}

	return $value;
};
$read     = static fn() => API::get_form( $qa_id );
$update   = static fn( $patch, $qa_action = 2 ) => API::update_form_action( $qa_id, $qa_action, $patch, API::get_form( $qa_id )['version'] );
$latest   = static fn() => API::query_action_runs(
	[
		'form_id'  => $qa_id,
		'per_page' => 100,
	]
)['items'];
$retry    = static fn( $run, $options = [] ) => API::retry_action_run(
	$run['id'],
	$run['version'],
	[
		'request_key' => wp_generate_uuid4(),
	] + $options
);
$resend   = static fn( $options = [], $key = null, $qa_action = 2 ) => API::resend_entry_action( $fixture['entry_id'], $qa_action, API::get_entry( $fixture['entry_id'] )['version'], $read()['version'], $key ?? wp_generate_uuid4(), $options );
$runner   = new Runner( Registry::core() );
$provider = new Email();
$failures = null;
try {
	$form = $ok( $read() );
	$assert( 2 === count( $form['definition']['actions']['items'] ) && $form['definition']['actions']['items'][2]['enabled'], 'New forms start with one Confirmation and one enabled admin notification' );
	$assert( [] === $latest(), 'Creating entries through the management API queues no actions' );
	$added = $ok(
		API::add_form_action(
			$qa_id,
			[
				'type'     => 'email',
				'name'     => 'Visitor receipt',
				'enabled'  => false,
				'settings' => [
					'to' => '{field:2}',
				],
			],
			$form['version']
		)
	);
	$assert( 3 === $added['action_id'] && 4 === $added['form']['definition']['actions']['next_id'], 'Shared API allocates sequential task IDs on the server' );
	$assert(
		is_wp_error(
			API::add_form_action(
				$qa_id,
				[
					'type' => 'email',
				],
				$form['version']
			)
		),
		'Stale addition is rejected'
	);
	$ok( API::delete_form_action( $qa_id, 3, $read()['version'] ) );
	$added = $ok(
		API::add_form_action(
			$qa_id,
			[
				'type'    => 'email',
				'name'    => 'Disabled copy',
				'enabled' => false,
			],
			$read()['version']
		)
	);
	$assert( 4 === $added['action_id'], 'Deleted task IDs are not reused' );
	$assert( is_wp_error( API::delete_form_action( $qa_id, 1, $read()['version'] ) ), 'Required Confirmation remains protected' );
	$ok(
		$update(
			[
				'settings' => [
					'to'         => 'first@example.test,second@example.test',
					'reply_to'   => '{field:2}',
					'from_name'  => 'QA Sender',
					'from_email' => 'sender@example.test',
					'cc'         => 'cc@example.test',
					'bcc'        => 'private@example.test',
					'subject'    => 'Hello {field:1} #{entry_id}',
					'message'    => '<h2>Thanks {field:1}</h2>{all_fields}',
				],
			]
		)
	);

	$bads = [
		[
			'to' => "first@example.test\nBcc: injected@example.test",
		],
		[
			'subject' => "Hello\r\nInjected",
		],
		[
			'reply_to' => 'one@example.test,{field:2}',
		],
		[
			'to' => 'good@example.test,invalid',
		],
		[
			'from_email' => 'one@example.test,two@example.test',
		],
	];

	foreach ( $bads as $bad ) {
		$before = $read();
		$assert(
			is_wp_error(
				$update(
					[
						'settings' => $bad,
					]
				)
			) && $before === $read(),
			'Invalid recipients/header settings are rejected without a write'
		);
	}

	$event_log = [];
	$created   = static function ( $run ) use ( &$event_log ) {
		$event_log[] = [
			'created',
			$run,
		];
	};
	$finished  = static function ( $run ) use ( &$event_log ) {
		$event_log[] = [
			'finished',
			$run,
		];
	};
	add_action( 'logical_forms_action_run_created', $created );
	add_action( 'logical_forms_action_run_finished', $finished );
	$key = wp_generate_uuid4();
	$run = $ok( $resend( [], $key ) );
	$assert( 'queued' === $run['status'] && ! isset( $run['payload'], $run['claim_token'] ), 'Explicit resend queues safe metadata, not mail content or BCC' );
	$assert( $ok( $resend( [], $key ) )['id'] === $run['id'], 'Repeated manual resend request is deduplicated' );
	$private = $ok( RunStorage::get( $run['id'] ) );
	$assert(
		2 === count( $private['payload']['to'] ) && 'qa@example.test' === $private['payload']['reply_to'] && [
			'private@example.test',
		] === $private['payload']['bcc'],
		'Typed To, Reply-To and BCC resolve from canonical values'
	);
	$assert( str_contains( $private['payload']['message'], 'QA &amp; visitor' ) && ! str_contains( $private['payload']['message'], '<script>' ), 'All-fields content escapes user values and current labels' );
	$ok(
		$update(
			[
				'settings' => [
					'message' => '<p>Changed after queuing</p>',
				],
			]
		)
	);
	$assert( RunStorage::get( $run['id'] )['payload'] === $private['payload'], 'Queued payload remains frozen after later notification edits' );
	$assert( $runner->run( $run['id'] ), 'Worker claims pending work' );
	$sent = $ok( API::get_action_run( $run['id'] ) );
	$assert( 'sent' === $sent['status'] && 1 === $sent['attempt_count'] && null === RunStorage::get( $run['id'] )['payload'], 'Successful mail handoff is recorded and the payload is purged' );
	$assert( ! $runner->run( $run['id'] ), 'Another worker cannot execute a completed run' );
	$assert( is_wp_error( $retry( $sent ) ), 'Successful runs cannot be retried implicitly' );
	$assert( count( $event_log ) >= 2 && ! isset( $event_log[0][1]['payload'] ), 'Created/finished hooks expose safe persisted metadata' );
	remove_action( 'logical_forms_action_run_created', $created );
	remove_action( 'logical_forms_action_run_finished', $finished );

	$reject_mail = static fn() => false;
	add_filter( 'pre_wp_mail', $reject_mail, 100 );
	$run         = $ok( $resend() );
	$runner->run( $run['id'] );
	$failed = $ok( API::get_action_run( $run['id'] ) );
	$assert( 'failed' === $failed['status'] && $failed['execution_started_at'], 'wp_mail false records a post-execution failure' );
	$assert( is_wp_error( $retry( $failed ) ), 'Potentially partial mail failure requires duplicate acknowledgement' );
	$token   = wp_generate_uuid4();
	$retried = $ok(
		API::retry_action_run(
			$failed['id'],
			$failed['version'],
			[
				'request_key'                    => $token,
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$assert( 'queued' === $retried['status'], 'Explicit acknowledged retry requeues the same run' );
	$assert(
		$ok(
			API::retry_action_run(
				$failed['id'],
				$failed['version'],
				[
					'request_key' => $token,
				]
			)
		)['version'] === $retried['version'],
		'Repeated retry command does not create another attempt'
	);
	remove_filter( 'pre_wp_mail', $reject_mail, 100 );
	$runner->run( $retried['id'] );
	$assert( 2 === API::get_action_run( $retried['id'] )['attempt_count'], 'Manual retry retains run identity and increments actual execution attempts' );

	$throw_mail = static function () {
		throw new RuntimeException( 'PRIVATE transport details' );
	};
	add_filter( 'pre_wp_mail', $throw_mail, 100 );
	$run = $ok( $resend() );
	$runner->run( $run['id'] );
	remove_filter( 'pre_wp_mail', $throw_mail, 100 );
	$unknown = $ok( API::get_action_run( $run['id'] ) );
	$assert( 'unknown' === $unknown['status'] && ! str_contains( wp_json_encode( $unknown ), 'PRIVATE' ), 'Transport exception becomes Unknown without exposing raw errors' );
	$assert(
		is_wp_error(
			$retry(
				$unknown,
				[
					'acknowledge_possible_duplicate' => true,
				]
			)
		),
		'Unknown attempts are never reopened as retries'
	);
	$assert( is_wp_error( $resend() ), 'Ambiguous prior attempt requires acknowledgement even without a parent ID' );
	$run = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
				'parent_run_id'                  => $unknown['id'],
			]
		)
	);
	$assert( $run['id'] !== $unknown['id'] && $run['parent_run_id'] === $unknown['id'], 'Acknowledged resend creates a new run linked to its parent' );
	$ok( API::cancel_action_run( $run['id'], $run['version'] ) );
	$assert( null === RunStorage::get( $run['id'] )['payload'], 'Manual cancellation purges prepared addresses and body' );

	$before_count               = count( $latest() );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
	$issue                      = static function () use ( $qa_id, $ok ) {
		$request             = $ok( Browser::issue( API::get_form( $qa_id ) ) );
		$request['complete'] = $request['token'];
		$request['website']  = '';
		return $request;
	};
	$request                    = $issue();
	$field_values                    = [
		1 => 'Submission visitor',
		2 => 'submit@example.test',
		3 => 'Hello',
	];
	$assert( is_wp_error( Loader::submissions()->submit( $request, [] ) ) && count( $latest() ) === $before_count, 'Invalid submission queues no notification' );
	$spam            = $issue();
	$spam['website'] = 'spam';
	$assert( is_wp_error( Loader::submissions()->submit( $spam, $field_values ) ) && count( $latest() ) === $before_count, 'Spam rejection queues no notification' );
	$accepted = $ok( Loader::submissions()->submit( $request, $field_values ) );
	$assert( $accepted['accepted'] && count( $latest() ) === $before_count + 1, 'Valid submission atomically persists exactly one enabled task intent' );
	$ok( Loader::submissions()->submit( $request, $field_values ) );
	$assert( count( $latest() ) === $before_count + 1, 'Accepted browser retry creates no new task intent' );
	$queued = $latest()[0];
	$assert( 'submission' === $queued['reason'] && 'queued' === $queued['status'], 'Confirmation returns while notification remains queued' );
	$fail_insert = static fn( $sql ) => str_starts_with( $sql, 'INSERT INTO `' . RunStorage::table() . '`' ) ? str_replace( '`' . RunStorage::table() . '`', '`lforms_qa_absent_table`', $sql ) : $sql;
	$entry_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $qa_id ) );
	add_filter( 'query', $fail_insert );
	$prior  = $wpdb->suppress_errors();
	$result = Loader::submissions()->submit( $issue(), $field_values );
	$wpdb->suppress_errors( $prior );
	remove_filter( 'query', $fail_insert );
	$assert( is_wp_error( $result ) && $entry_count === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $qa_id ) ), 'Run-intent insert failure rolls back entry and indexes without sending' );
	$throw_observer = static function () {
		throw new RuntimeException( 'Observer failed' );
	};
	add_action( 'logical_forms_submission_accepted', $throw_observer );
	$ok( Loader::submissions()->submit( $issue(), $field_values ) );
	remove_action( 'logical_forms_submission_accepted', $throw_observer );
	$assert( 'queued' === $latest()[0]['status'], 'Postcommit observer failure cannot lose a durable intent' );

	$run = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$wpdb->update(
		RunStorage::table(),
		[
			'status'               => 'running',
			'claim_token'          => str_repeat( 'b', 64 ),
			'lease_expires_at'     => '2000-01-01 00:00:00',
			'execution_started_at' => null,
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->maintain();
	$recovered = RunStorage::get( $run['id'] );
	$assert( 'queued' === $recovered['status'] && 1 === $recovered['recovery_count'], 'Stale claim before execution is safely requeued with backoff' );
	$wpdb->update(
		RunStorage::table(),
		[
			'status'               => 'running',
			'claim_token'          => str_repeat( 'c', 64 ),
			'lease_expires_at'     => '2000-01-01 00:00:00',
			'execution_started_at' => '2000-01-01 00:00:00',
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->maintain();
	$assert( 'unknown' === API::get_action_run( $run['id'] )['status'], 'Stale post-execution claim becomes Unknown without automatic resend' );
	$run = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$wpdb->update(
		RunStorage::table(),
		[
			'payload_expires_at' => '2000-01-01 00:00:00',
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->maintain();
	$assert( 'expired' === API::get_action_run( $run['id'] )['status'] && null === RunStorage::get( $run['id'] )['payload'], 'Seven-day expiry purges payload and prevents late sends' );
	$run = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$ok(
		$update(
			[
				'enabled' => false,
			]
		)
	);
	$assert( 'canceled' === API::get_action_run( $run['id'] )['status'] && null === RunStorage::get( $run['id'] )['payload'], 'Disabling an action cancels and purges queued work transactionally' );
	$ok(
		$update(
			[
				'enabled' => true,
			]
		)
	);
	$run   = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$entry = API::get_entry( $fixture['entry_id'] );
	$entry = $ok( API::trash_entry( $entry['id'], $entry['version'] ) );
	$assert( 'canceled' === API::get_action_run( $run['id'] )['status'], 'Trashing an entry cancels its pending tasks' );
	$entry = $ok( API::restore_entry( $entry['id'], 'accepted', $entry['version'] ) );
	$assert( 'canceled' === API::get_action_run( $run['id'] )['status'], 'Restoring an entry never revives canceled mail' );
	$run      = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$form     = $read();
	$document = $form['definition'];
	unset( $document['fields'][3] );
	array_pop( $document['layout']['rows'] );
	$ok(
		API::update_form(
			$qa_id,
			[
				'definition' => $document,
			],
			$form['version'],
			[
				'confirm_delete_fields' => [
					3,
				],
			]
		)
	);
	$assert( null === RunStorage::get( $run['id'] )['payload'] && ! isset( API::get_entry( $entry['id'] )['field_values'][3] ), 'Saved field deletion erases canonical values and retained outgoing payloads' );
	$assert(
		is_wp_error(
			API::retry_action_run(
				$run['id'],
				1,
				[
					'request_key' => wp_generate_uuid4(),
				]
			)
		),
		'Stale run versions cannot execute commands'
	);
	$user = get_current_user_id();
	wp_set_current_user( 0 );
	$assert( is_wp_error( API::query_action_runs() ) && is_wp_error( API::get_action_run( $run['id'] ) ) && is_wp_error( API::process_pending_actions() ), 'Anonymous callers cannot query or execute protected action runs' );
	wp_set_current_user( $user );
	$editor = new ActionSettings();
	$data   = $editor->prepare(
		[
			'form'    => API::get_form( $qa_id ),
			'tab'     => Notifications::screen(),
			'section' => 'notifications',
		],
		'2'
	);
	$assert( is_wp_error( $editor->process( [], $data ) ), 'Native notification POST rejects missing nonce/target/version' );
} catch ( Throwable $error ) {
	$failures = $error->getMessage();
} finally {
	file_put_contents(
		LFORMS_PATH . 'artifacts/notifications/integration.json',
		wp_json_encode(
			[
				'passed'  => count( $checks ),
				'checks'  => $checks,
				'failure' => $failures,
			],
			JSON_PRETTY_PRINT
		)
	);
}

if ( $failures ) {
	WP_CLI::error( $failures );
}

echo wp_json_encode(
	[
		'passed' => count( $checks ),
	]
) . PHP_EOL;
