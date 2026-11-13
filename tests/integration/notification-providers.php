<?php
/**
 * Task extension, hook, lease, lifecycle and native command edge cases.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Action;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Runner;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Actions\Runs;
use LogicalForms\Actions\FormActions;
use LogicalForms\Admin\Entries\ActionRuns;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

require_once WP_PLUGIN_DIR . '/logical-forms/tests/support/Fields.php';

require_once LFORMS_PATH . 'examples/task-action/AuditTask.php';
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Disposable local CLI fixtures, fault injection and private evidence files.

global $wpdb;
$fixture  = json_decode( file_get_contents( LFORMS_PATH . '.cache/notification-fixtures.json' ), true );
$qa_id    = $fixture['forms'][0];
$entry_id = $fixture['entry_id'];
$checks   = [];
$failure  = null;
$ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_code() . ': ' . $value->get_error_message() ) );
	}

	return $value;
};
$assert   = static function ( $value, $label ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( esc_html( $label ) );
	}

	$checks[] = $label;
};
$resend   = static fn() => API::resend_entry_action(
	$entry_id,
	2,
	API::get_entry( $entry_id )['version'],
	API::get_form( $qa_id )['version'],
	wp_generate_uuid4(),
	[
		'acknowledge_possible_duplicate' => true,
	]
);
$runner   = new Runner( Registry::core() );
try {
	$qa_order = [];
	$global   = static function ( $value ) use ( &$qa_order ) {
		$qa_order[] = 'global';
		return $value;
	};
	$scoped   = static function ( $value ) use ( &$qa_order ) {
		$qa_order[] = 'scoped';
		return $value;
	};
	add_filter( 'logical_forms_action_should_run', $global );
	add_filter( 'logical_forms_action_should_run_' . $qa_id, $scoped );
	$run = $ok( $resend() );
	remove_filter( 'logical_forms_action_should_run', $global );
	remove_filter( 'logical_forms_action_should_run_' . $qa_id, $scoped );
	$assert(
		[
			'global',
			'scoped',
		] === $qa_order,
		'Eligibility filters run global then form-scoped'
	);
	$veto = static fn() => false;
	add_filter( 'logical_forms_action_before_execute', $veto );
	$runner->run( $run['id'] );
	remove_filter( 'logical_forms_action_before_execute', $veto );
	$assert( 'skipped' === API::get_action_run( $run['id'] )['status'] && null === RunStorage::get( $run['id'] )['payload'], 'Final execution veto skips and purges without invoking mail' );
	$inject = static function ( $message ) {
		$message['to'] = [
			"bad@example.test\r\nBcc: bad@example.test",
		];
		return $message;
	};
	add_filter( 'logical_forms_email_message', $inject );
	$invalid = $ok( $resend() );
	remove_filter( 'logical_forms_email_message', $inject );
	$assert( 'failed' === $invalid['status'] && ! $invalid['payload_available'], 'Filtered typed mail data is revalidated before persistence' );
	$assert(
		is_wp_error(
			API::retry_action_run(
				$invalid['id'],
				$invalid['version'],
				[
					'request_key' => wp_generate_uuid4(),
				]
			)
		),
		'Missing prepared payload requires current-data resend rather than blind retry'
	);
	$run = $ok( $resend() );
	$wpdb->update(
		RunStorage::table(),
		[
			'payload_version' => 99,
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->run( $run['id'] );
	$blocked = $ok( API::get_action_run( $run['id'] ) );
	$assert( 'blocked' === $blocked['status'] && $blocked['payload_available'], 'Unsupported payload versions block without silently changing providers' );
	$assert(
		is_wp_error(
			API::retry_action_run(
				$blocked['id'],
				$blocked['version'],
				[
					'request_key' => wp_generate_uuid4(),
				]
			)
		),
		'Unsupported frozen payload version cannot be retried'
	);
	$wpdb->update(
		RunStorage::table(),
		[
			'payload_version' => 1,
		],
		[
			'id' => $run['id'],
		]
	);
	$retry = $ok(
		API::retry_action_run(
			$blocked['id'],
			$blocked['version'],
			[
				'request_key' => wp_generate_uuid4(),
			]
		)
	);
	$runner->run( $retry['id'] );
	$assert( 'sent' === API::get_action_run( $run['id'] )['status'], 'Restored compatible provider version permits deliberate retry' );

	$registry = Registry::core();
	$assert( true === $registry->register( new \Acme\LogicalForms\AuditTask() ), 'An external TaskAction registers without core modifications' );
	$fields = new \LogicalForms\Fields\Registry();
	$fields->register( new \LogicalForms\Fields\Text() );
	$fields->register( new \LogicalForms\Fields\Email() );
	$forms     = new \LogicalForms\Forms( new \LogicalForms\Forms\Definition( $fields, $registry ), $fields, $registry );
	$actions   = new FormActions( $forms, $registry );
	$commands  = new Runs( $forms, $registry );
	$qa_action = $ok(
		$actions->add(
			$qa_id,
			[
				'type' => 'acme_audit',
				'name' => 'Example integration task',
			],
			API::get_form( $qa_id )['version']
		)
	);
	$external  = $ok( $commands->resend( $entry_id, $qa_action['action_id'], API::get_entry( $entry_id )['version'], API::get_form( $qa_id )['version'], wp_generate_uuid4() ) );
	$runner->run( $external['id'] );
	$assert( 'blocked' === API::get_action_run( $external['id'] )['status'], 'Unavailable external provider retains its prepared payload and blocks' );
	$external = $ok(
		$commands->retry(
			$external['id'],
			API::get_action_run( $external['id'] )['version'],
			[
				'request_key' => wp_generate_uuid4(),
			]
		)
	);
	( new Runner( $registry ) )->run( $external['id'] );
	$assert( 'sent' === API::get_action_run( $external['id'] )['status'], 'The external provider executes through the shared runner after restoration' );
	$ok(
		API::update_form_action(
			$qa_id,
			$qa_action['action_id'],
			[
				'enabled' => false,
			],
			API::get_form( $qa_id )['version']
		)
	);
	$assert( ! API::get_form_action( $qa_id, $qa_action['action_id'] )['enabled'], 'Unavailable provider can be disabled without erasing its settings' );
	$ok( API::delete_form_action( $qa_id, $qa_action['action_id'], API::get_form( $qa_id )['version'] ) );

	$run = $ok( $resend() );
	$wpdb->update(
		RunStorage::table(),
		[
			'status'           => 'running',
			'claim_token'      => str_repeat( 'a', 64 ),
			'lease_expires_at' => '2000-01-01 00:00:00',
			'recovery_count'   => 3,
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->maintain();
	$assert( 'failed' === API::get_action_run( $run['id'] )['status'] && 'recovery_limit' === API::get_action_run( $run['id'] )['last_error_code'], 'Repeated safe claim recoveries stop at a bounded limit' );
	$run         = $ok( $resend() );
	$lost_result = static fn( $sql ) => str_contains( $sql, "SET status='sent'" ) && str_contains( $sql, RunStorage::table() ) ? str_replace( '`' . RunStorage::table() . '`', '`lforms_qa_absent_table`', $sql ) : $sql;
	add_filter( 'query', $lost_result );
	$prior       = $wpdb->suppress_errors();
	$runner->run( $run['id'] );
	$wpdb->suppress_errors( $prior );
	remove_filter( 'query', $lost_result );
	$assert( 'running' === API::get_action_run( $run['id'] )['status'], 'Lost outcome write retains the execution marker instead of claiming success' );
	$wpdb->update(
		RunStorage::table(),
		[
			'lease_expires_at' => '2000-01-01 00:00:00',
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->maintain();
	$assert( 'unknown' === API::get_action_run( $run['id'] )['status'], 'Lost post-handoff outcome recovers to Unknown without duplicate sending' );

	$run                = $ok( $resend() );
	$cancel_during_send = static function ( $pre, $mail ) use ( $run, $ok ) {
		$headers = is_array( $mail['headers'] ) ? implode( '\n', $mail['headers'] ) : $mail['headers'];

		if ( str_contains( $headers, 'X-Logical-Forms-Run: ' . $run['id'] ) ) {
			$ok( API::cancel_action_run( $run['id'], API::get_action_run( $run['id'] )['version'] ) );
		}

		return $pre;
	};
	add_filter( 'pre_wp_mail', $cancel_during_send, 100, 2 );
	$runner->run( $run['id'] );
	remove_filter( 'pre_wp_mail', $cancel_during_send, 100 );
	$after = API::get_action_run( $run['id'] );
	$assert( $after['cancel_requested'] && 'sent' === $after['status'], 'In-flight cancellation is recorded without pretending mail was recalled' );
	$assert( ! has_filter( 'wp_mail_from_name' ), 'Temporary sender-name filter is removed after the mail call' );

	$run           = $ok( $resend() );
	$cancel_events = [];
	$observe       = static function ( $metadata ) use ( &$cancel_events ) {
		$cancel_events[] = $metadata;
	};
	add_action( 'logical_forms_action_run_finished', $observe );
	$entry = API::get_entry( $entry_id );
	$ok(
		API::update_entry(
			$entry_id,
			[
				'status' => 'spam',
			],
			$entry['version']
		)
	);
	remove_action( 'logical_forms_action_run_finished', $observe );
	$assert( 'canceled' === API::get_action_run( $run['id'] )['status'] && count( $cancel_events ) > 0, 'Spam cancellation publishes a persisted postcommit lifecycle outcome' );
	$entry = $ok(
		API::update_entry(
			$entry_id,
			[
				'status' => 'accepted',
			],
			API::get_entry( $entry_id )['version']
		)
	);
	$run   = $ok( $resend() );
	$form  = API::get_form( $qa_id );
	$ok(
		API::update_form(
			$qa_id,
			[
				'status' => 'inactive',
			],
			$form['version']
		)
	);
	$runner->run( $run['id'] );
	$assert( 'sent' === API::get_action_run( $run['id'] )['status'], 'Inactive forms may finish work accepted while available' );
	$ok(
		API::update_form(
			$qa_id,
			[
				'status' => 'active',
			],
			API::get_form( $qa_id )['version']
		)
	);
	$run = $ok( $resend() );
	$ok(
		API::update_form(
			$qa_id,
			[
				'status' => 'trash',
			],
			API::get_form( $qa_id )['version']
		)
	);
	$assert( 'canceled' === API::get_action_run( $run['id'] )['status'], 'Trashing a form cancels pending work' );
	$ok(
		API::update_form(
			$qa_id,
			[
				'status' => 'active',
			],
			API::get_form( $qa_id )['version']
		)
	);
	$run = $ok( $resend() );
	$run = $ok( API::cancel_action_run( $run['id'], $run['version'] ) );
	$wpdb->update(
		RunStorage::table(),
		[
			'finished_at' => '2000-01-01 00:00:00',
		],
		[
			'id' => $run['id'],
		]
	);
	$runner->maintain();
	$assert( is_wp_error( API::get_action_run( $run['id'] ) ), 'Terminal run metadata is deleted after the retention period' );

	$editor = new ActionSettings();
	$form   = API::get_form( $qa_id );
	$item   = $form['definition']['actions']['items'][2];
	$screen = [
		'form'    => $form,
		'tab'     => Notifications::screen(),
		'section' => 'notifications',
	];
	$data   = $editor->prepare( $screen, '2' );
	$input  = [
		'action_id'         => '2',
		'version'           => (string) $form['version'],
		'command'           => 'save',
		'complete'          => '1',
		'name'              => 'Native QA notification',
		'enabled'           => '1',
		'settings'          => array_map( 'strval', $item['settings'] ),
		'conditional_logic' => wp_json_encode( $item['conditional_logic'] ?? Action::condition_defaults() ),
		'_wpnonce'          => wp_create_nonce( 'lforms_action_settings:' . $qa_id . ':notifications:2:save' ),
	];
	$ok( $editor->process( $input, $data ) );
	$assert( 'Native QA notification' === API::get_form_action( $qa_id, 2 )['name'], 'Complete native/no-JS POST uses the shared versioned Action API' );
	$screen['form'] = API::get_form( $qa_id );
	$data          = $editor->prepare( $screen, '2' );
	$assert( is_wp_error( $editor->process( $input, $data ) ) && (int) $input['version'] === $data['held_version'], 'Repeated stale native settings POST cannot overwrite a newer form' );
	$input['version']  = (string) $screen['form']['version'];
	$input['_wpnonce'] = wp_create_nonce( 'lforms_action_settings:' . ( $qa_id + 1 ) . ':notifications:2:save' );
	$assert( is_wp_error( $editor->process( $input, $data ) ), 'Native notification nonce cannot be moved to another form' );
	$list    = $editor->prepare( $screen, '' );
	$command = [
		'action_id' => '2',
		'version'   => $input['version'],
		'command'   => 'delete',
		'complete'  => '1',
		'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $qa_id . ':notifications:2:toggle' ),
	];
	$assert( is_wp_error( $editor->process( $command, $list ) ) && ! is_wp_error( API::get_form_action( $qa_id, 2 ) ), 'A row toggle nonce cannot authorize notification deletion' );
	$latest_run = $ok(
		$resend(
			[
				'acknowledge_possible_duplicate' => true,
			]
		)
	);
	$runner->run( $latest_run['id'] );
	ob_start();
	ActionRuns::render( API::get_entry( $entry_id ), API::get_form( $qa_id ) );
	$panel = ob_get_clean();
	$dom   = new DOMDocument();
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $panel, LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath  = new DOMXPath( $dom );
	$native = [];

	foreach ( $xpath->query( '//form[.//input[@name="operation" and @value="resend"]][1]//input' ) as $node ) {
		$native[ $node->getAttribute( 'name' ) ] = $node->getAttribute( 'value' );
	}

	$native['acknowledge_possible_duplicate'] = '1';
	$controller                               = new ActionRuns();
	$native_saved                             = $ok( $controller->process( $native ) );
	$correlated                               = API::get_action_run( $native_saved['run_id'] );
	$assert( $latest_run['id'] === $correlated['parent_run_id'], 'Native current-data resend links the latest visible prior attempt' );
	$assert( ! str_contains( $panel, 'qa@example.test' ) && ! str_contains( $panel, 'private@example.test' ), 'Entry run controls expose no prepared recipients or BCC' );
	$native['nonce'] = 'invalid';
	$assert( is_wp_error( $controller->process( $native ) ), 'Native entry recovery rejects a forged nonce' );

	$entry = API::get_entry( $entry_id );
	$other = $ok(
		API::create_entry(
			$qa_id,
			[
				1 => 'Delete run owner',
				2 => 'delete@example.test',
			],
			API::get_form( $qa_id )['version']
		)
	);
	$owned = $ok( API::resend_entry_action( $other['id'], 2, $other['version'], API::get_form( $qa_id )['version'], wp_generate_uuid4() ) );
	$ok( API::delete_entry( $other['id'], $other['version'] ) );
	$assert( is_wp_error( API::get_action_run( $owned['id'] ) ), 'Permanent entry deletion erases owned run records' );
} catch ( Throwable $error ) {
	$failure = $error->getMessage();
} finally {
	file_put_contents(
		LFORMS_PATH . 'artifacts/notifications/providers.json',
		wp_json_encode(
			[
				'passed'  => count( $checks ),
				'checks'  => $checks,
				'failure' => $failure,
			],
			JSON_PRETTY_PRINT
		)
	);
}

if ( $failure ) {
	WP_CLI::error( $failure );
}

echo wp_json_encode(
	[
		'passed' => count( $checks ),
	]
) . PHP_EOL;
