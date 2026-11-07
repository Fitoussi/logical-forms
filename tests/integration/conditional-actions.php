<?php
/**
 * Multiple responses, shared action predicates and durable task acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Actions\Action;
use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\Planner;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Isolated, tracked local fixtures and private session ledger.

global $wpdb;
$ledger = LFORMS_PATH . '.cache/conditional-actions-fixture.json';
$mail_guard = WPMU_PLUGIN_DIR . '/logical-forms-conditional-qa.php';
$out = LFORMS_PATH . 'artifacts/conditional-actions/';
$checks = [];
$assert = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'cleanup' === getenv( 'LF_CONDITIONAL_MODE' ) ) {
	$fixture = json_decode( file_get_contents( $ledger ), true );
	$form = $ok( API::get_form( $fixture['form_id'] ) );
	$assert( str_starts_with( $form['title'], 'LF Conditional QA ' ), 'Fixture ownership verified' );

	foreach ( array_reverse( Installer::tables() ) as $table ) {
		$wpdb->delete( $table, [ Installer::table() === $table ? 'id' : 'form_id' => $form['id'] ] );
	}

	wp_delete_post( $fixture['page_id'], true );
	WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['token'] );
	$assert( hash_file( 'sha256', $mail_guard ) === hash_file( 'sha256', LFORMS_PATH . 'tests/fixtures/conditional-actions-mail.php' ), 'Only owned mail interceptor removed' );
	unlink( $mail_guard );
	unlink( $ledger );
	echo "Conditional fixtures, page, session and mail interceptor removed.\n";
	return;
}

$assert( ! file_exists( $ledger ) && ! file_exists( $mail_guard ), 'No existing QA fixture is overwritten' );
wp_mkdir_p( $out );
copy( LFORMS_PATH . 'tests/fixtures/conditional-actions-mail.php', $mail_guard );
require $mail_guard;
add_filter( 'logical_forms_action_background_request', '__return_false' );
$fields = [
	1  => [
		'type'     => 'text',
		'settings' => [
			'label'    => 'Customer',
			'required' => true
		]
	],
	2  => [
		'type'     => 'email',
		'settings' => [ 'label' => 'Email' ]
	],
	3  => [
		'type'     => 'number',
		'settings' => [ 'label' => 'Amount' ]
	],
	4  => [
		'type'     => 'page_break',
		'settings' => [ 'label' => 'Details' ]
	],
	5  => [
		'type'     => 'text',
		'settings' => [ 'label' => 'Later page' ]
	],
	6  => [
		'type'     => 'checkboxes',
		'settings' => [ 'label' => 'Options' ]
	],
	7  => [
		'type'     => 'name',
		'settings' => [ 'label' => 'Name' ]
	],
	8  => [
		'type'     => 'text',
		'settings' => [
			'label'      => 'Internal',
			'visibility' => 'internal'
		]
	],
	9  => [
		'type'     => 'text',
		'settings' => [
			'label'      => 'Hidden',
			'visibility' => 'hidden'
		]
	],
	10 => [
		'type'              => 'text',
		'settings'          => [ 'label' => 'Conditional source' ],
		'conditional_logic' => [
			'enabled'  => true,
			'action'   => 'show',
			'relation' => 'all',
			'rules'    => [
				[
					'field'    => 1,
					'input'    => '',
					'operator' => 'is',
					'value'    => 'show',
				],
			],
		]
	],
];
$rows = [];

foreach ( array_keys( $fields ) as $id ) {
	$rows[] = [
		'id'     => 'qa_row_' . $id,
		'fields' => [ $id ]
	];
}

$form = $ok( API::create_form( [
	'title'      => 'LF Conditional QA ' . wp_generate_uuid4(),
	'status'     => 'active',
	'definition' => [
		'fields' => $fields,
		'layout' => [ 'rows' => $rows ]
	]
] ) );
$qa_id = $form['id'];
$expiry = time() + 4 * HOUR_IN_SECONDS;
$token = WP_Session_Tokens::get_instance( get_current_user_id() )->create( $expiry );
$page_id = $ok( wp_insert_post( [
	'post_title'   => 'LF Conditional QA Submit',
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_content' => '[logical_forms id="' . $qa_id . '"]'
], true ) );
$fixture = [
	'form_id'    => $qa_id,
	'page_id'    => $page_id,
	'user'       => get_current_user_id(),
	'token'      => $token,
	'public_url' => get_permalink( $page_id ),
	'cookies'    => []
];
$schemes = [ 'http', 'https' ];

foreach ( $schemes as $scheme ) {
	$fixture['cookies'][] = [
		'name'  => LOGGED_IN_COOKIE,
		'value' => wp_generate_auth_cookie( get_current_user_id(), $expiry, 'logged_in', $token ),
		'url'   => set_url_scheme( home_url( '/' ), $scheme )
	];
	$fixture['cookies'][] = [
		'name'  => 'https' === $scheme ? SECURE_AUTH_COOKIE : AUTH_COOKIE,
		'value' => wp_generate_auth_cookie( get_current_user_id(), $expiry, 'https' === $scheme ? 'secure_auth' : 'auth', $token ),
		'url'   => set_url_scheme( home_url( '/' ), $scheme )
	];
}

file_put_contents( $ledger, wp_json_encode( $fixture ) );
chmod( $ledger, 0600 );
$read = static function () use ( $qa_id ) { return API::get_form( $qa_id ); };
$update = static function ( $id, $patch ) use ( $qa_id, $read, $ok ) { return $ok( API::update_form_action( $qa_id, $id, $patch, $read()['version'] ) ); };
$group = static function ( $field = 1, $value = 'vip', $operator = 'is', $input = '' ) { return [
	'enabled'  => true,
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => $field,
			'input'    => $input,
			'operator' => $operator,
			'value'    => $value,
		],
	],
]; };
$add = static function ( $name, $logic, $enabled = true ) use ( $qa_id, $read, $ok ) {
	return $ok( API::add_form_action( $qa_id, [
		'type'              => 'confirmation',
		'name'              => $name,
		'enabled'           => $enabled,
		'conditional_logic' => $logic,
		'settings'          => [ 'message' => $name ]
	], $read()['version'] ) )['action_id'];
};

try {
	$assert( ! isset( $form['definition']['actions']['items'][1]['conditional_logic'] ), 'Unconfigured saved actions gain no injected condition member' );
	$update( 1, [ 'settings' => [ 'message' => 'Default fallback' ] ] );
	$one = $add( 'First VIP', $group() );
	$two = $add( 'Second VIP', $group() );
	$always = $add( 'Always alternative', Action::condition_defaults(), false );
	$assert( [ $one, $two, $always, 1 ] === $read()['definition']['actions']['order']['confirmations'], 'Alternatives insert before protected default in visible priority order' );
	$assert( is_wp_error( API::update_form_action( $qa_id, 1, [ 'enabled' => false ], $read()['version'] ) ), 'Default cannot be disabled' );
	$assert( is_wp_error( API::update_form_action( $qa_id, 1, [ 'conditional_logic' => $group() ], $read()['version'] ) ), 'Default cannot gain conditions' );
	$assert( is_wp_error( API::delete_form_action( $qa_id, 1, $read()['version'] ) ), 'Default cannot be deleted' );
	$assert( is_wp_error( API::reorder_form_actions( $qa_id, 'confirmations', [ 1, $one, $two, $always ], $read()['version'] ) ), 'Default cannot move before alternatives' );
	$assert( is_wp_error( API::reorder_form_actions( $qa_id, 'confirmations', [ $one, $one, $always, 1 ], $read()['version'] ) ), 'Reorder rejects duplicate and omitted identities' );
	$assert( is_wp_error( API::reorder_form_actions( $qa_id, 'confirmations', [ [], $two, $always, 1 ], $read()['version'] ) ), 'Malformed order is rejected without array warnings' );
	$held = $read()['version'];
	$ok( API::reorder_form_actions( $qa_id, 'confirmations', [ $two, $one, $always, 1 ], $held ) );
	$assert( is_wp_error( API::reorder_form_actions( $qa_id, 'confirmations', [ $one, $two, $always, 1 ], $held ) ), 'Reorder rejects stale form version' );
	$registry = Registry::core();
	$dispatcher = new Dispatcher( $registry );
	$values = [
		1  => 'vip',
		2  => 'qa@example.test',
		3  => '12',
		5  => 'later',
		6  => [ 'first', 'third' ],
		7  => [
			'first'  => 'Ada',
			'middle' => '',
			'last'   => 'Lovelace'
		],
		8  => 'private',
		9  => 'hidden',
		10 => 'unavailable'
	];
	$entry = $ok( API::create_entry( $qa_id, $values, $read()['version'] ) );
	$reply = static function ( $candidate = null, $document = null ) use ( $dispatcher, $read, $entry ) {
		$form = $document ?? $read();
		return $dispatcher->after_submission( $candidate ?? $entry, $form, [], $form['definition']['actions'] );
	};
	$assert( 'Second VIP' === $reply()['message'], 'First matching enabled alternative wins in saved order' );
	$update( $two, [ 'enabled' => false ] );
	$assert( 'First VIP' === $reply()['message'], 'Disabled higher-priority alternative is skipped' );
	$other = $entry;
	$other['field_values'][1] = 'ordinary';
	$assert( 'Default fallback' === $reply( $other )['message'], 'No alternative match uses the required default' );
	$update( $always, [ 'enabled' => true ] );
	$assert( 'Always alternative' === $reply( $other )['message'], 'Enabled alternative without conditions is unconditional' );
	$update( $always, [ 'enabled' => false ] );
	$update( $one, [ 'conditional_logic' => $group( 9999, '', 'is_empty' ) ] );
	$assert( 'Default fallback' === $reply()['message'], 'Missing source does not match even an is-empty predicate' );
	$any = $group( 9999, 'x', 'is_not' );
	$any['relation'] = 'any';
	$any['rules'][] = $group()['rules'][0];
	$update( $one, [ 'conditional_logic' => $any ] );
	$assert( 'First VIP' === $reply()['message'], 'Any group can match an available sibling despite a missing source' );
	$invalid = $group( 3, 'not numeric', 'greater' );
	$assert( is_wp_error( API::update_form_action( $qa_id, $one, [ 'conditional_logic' => $invalid ], $read()['version'] ) ), 'Known typed operands are validated before configuration writes' );
	$update( $one, [ 'conditional_logic' => $group() ] );
	$provider = $ok( $registry->create( $read()['definition']['actions']['items'][ $one ] ) );
	$assert( $provider->to_array()['conditional_logic'] === $group(), 'Configured Action serializes its predicate independently of settings' );
	$bad_selection = static function ( $selected ) { $selected['settings']['message'] = 'forged'; return $selected; };
	add_filter( 'logical_forms_confirmation_selected', $bad_selection );
	$assert( 'Default fallback' === $reply()['message'], 'Selection filters cannot forge configurations outside the eligible snapshot' );
	remove_filter( 'logical_forms_confirmation_selected', $bad_selection );
	$update( 2, [
		'settings'          => [
			'subject' => 'LF Conditional QA original',
			'message' => 'Original {field:1}'
		],
		'conditional_logic' => $group()
	] );
	$email_id = $ok( API::add_form_action( $qa_id, [
		'type'              => 'email',
		'name'              => 'Later-page email',
		'settings'          => [ 'subject' => 'LF Conditional QA later' ],
		'conditional_logic' => $group( 5, 'later' )
	], $read()['version'] ) )['action_id'];
	$planner = new Planner( $registry );
	$runs = $ok( $planner->save( $entry, $read(), [
		'reason' => 'resend',
		'key'    => wp_generate_uuid4()
	], [] ) );
	$assert( 2 === count( $runs ) && 'queued' === $runs[0]['status'] && 'queued' === $runs[1]['status'], 'Matching notifications run independently, including a later-page source' );
	$frozen = $runs[0];
	$plan = static function ( $logic ) use ( $update, $planner, $entry, $read, $ok ) {
		$update( 2, [ 'conditional_logic' => $logic ] );
		return $ok( $planner->save( $entry, $read(), [
			'reason' => 'resend',
			'key'    => wp_generate_uuid4()
		], [], 2 ) )[0];
	};
    $unavailable_groups = [ $group( 8, 'private' ), $group( 10, '', 'is_empty' ), $group( 9999, '', 'is_empty' ) ];

	foreach ( $unavailable_groups as $logic ) {
		$run = $plan( $logic );
		$assert( 'skipped' === $run['status'] && null === $run['payload'] && 'Conditions not met.' === $run['last_error_summary'], 'Internal, excluded or missing source skips without retaining an email payload' );
	}

	$skipped = $run;
	$assert( is_wp_error( API::retry_action_run( $skipped['id'], $skipped['version'], [ 'request_key' => wp_generate_uuid4() ] ) ), 'Retry cannot bypass a skipped predicate' );

	$typed_groups = [ $group( 3, '10', 'greater' ), $group( 6, 'third' ), $group( 7, 'Ada', 'is', 'first' ), $group( 9, 'hidden' ) ];

	foreach ( $typed_groups as $logic ) {
		$assert( 'queued' === $plan( $logic )['status'], 'Numeric, multiple, compound and static-hidden values use shared typed matching' );
	}

	$update( 2, [
		'settings'          => [
			'subject' => 'LF Conditional QA changed',
			'message' => 'Changed'
		],
		'conditional_logic' => $group( 1, 'never' )
	] );
	$wpdb->update( RunStorage::table(), [
		'status'               => 'failed',
		'execution_started_at' => null
	], [ 'id' => $frozen['id'] ] );
	$retried = $ok( API::retry_action_run( $frozen['id'], $frozen['version'], [ 'request_key' => wp_generate_uuid4() ] ) );
	$retained = RunStorage::get( $retried['id'] );
	$assert( $retained['payload'] === $frozen['payload'], 'Retry retains original addressing/body and eligibility despite current nonmatching rules' );
	$resent = $ok( API::resend_entry_action( $entry['id'], 2, $entry['version'], $read()['version'], wp_generate_uuid4() ) );
	$assert( 'skipped' === $resent['status'], 'Resend evaluates current rules and records a new skipped decision' );
	$update( 2, [ 'conditional_logic' => $group() ] );
	$resent = $ok( API::resend_entry_action( $entry['id'], 2, $entry['version'], $read()['version'], wp_generate_uuid4() ) );
	$assert( 'LF Conditional QA changed' === RunStorage::get( $resent['id'] )['payload']['subject'], 'Eligible Resend prepares current notification settings' );
	$assert( is_wp_error( API::resend_entry_action( $entry['id'], 2, $entry['version'], $held, wp_generate_uuid4() ) ), 'Resend retains form-version conflict checks' );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
	$preview_markup    = $ok( Loader::renderer()->preview( $qa_id ) );
	$appearance_markup = $ok( Loader::renderer()->preview( $qa_id, true ) );
	preg_match_all( '/type="hidden" name="logical_forms\[([a-z_]+)\]" value="([^"]*)"/', $preview_markup, $controls );
	$request = Browser::controls( array_combine( $controls[1], $controls[2] ) );
	$assert( $qa_id === $ok( Browser::verify( $request ) )['form_id'] && ! in_array( 'preview', $controls[1], true ), 'Active Preview uses ordinary signed submission controls' );
	$assert( ! str_contains( $appearance_markup, 'name="logical_forms[attempt]"' ) && ! str_contains( $appearance_markup, '<form ' ), 'Appearance Preview renders no native form or signed attempt' );

	$request['website'] = '';
	$run_count = API::query_action_runs( [ 'form_id' => $qa_id ] )['total'];
	$assert( is_wp_error( Loader::submissions()->submit( $request, [] ) ) && $run_count === API::query_action_runs( [ 'form_id' => $qa_id ] )['total'], 'Rejected full-form validation creates no action runs' );
	$accepted = $ok( Loader::submissions()->submit( $request, $values ) );
	$run_count = API::query_action_runs( [ 'form_id' => $qa_id ] )['total'];
	$replay = $ok( Loader::submissions()->submit( $request, $values ) );
	$assert( $accepted['entry_id'] === $replay['entry_id'] && \LogicalForms\Actions\Responses::fallback() === $replay['confirmation'], 'Accepted submission retries retain generic confirmation without selecting actions twice' );
	$assert( $run_count === API::query_action_runs( [ 'form_id' => $qa_id ] )['total'], 'Accepted replay creates no additional task intents' );
	$assert( 'First VIP' === $accepted['confirmation']['message'], 'Actual validated submission dispatches the matching configured confirmation' );
	$public = API::render_form( $qa_id );
	$assert( ! str_contains( $public, 'First VIP' ) && ! str_contains( $public, 'LF Conditional QA original' ), 'Private action rules and messages are not exported into public form markup' );
	$fixture['one'] = $one;
	$fixture['two'] = $two;
	$fixture['always'] = $always;
	$fixture['email_id'] = $email_id;
	file_put_contents( $ledger, wp_json_encode( $fixture ) );
	file_put_contents( $out . 'integration.json', wp_json_encode( [
		'checks' => $checks,
		'passed' => count( $checks )
	], JSON_PRETTY_PRINT ) );
	echo count( $checks ) . " conditional action checks passed.\n";
} catch ( Throwable $failure ) {
	file_put_contents( $out . 'integration.json', wp_json_encode( [
		'checks'  => $checks,
		'failure' => $failure->getMessage()
	], JSON_PRETTY_PRINT ) );
	throw $failure;
}
