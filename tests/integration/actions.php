<?php
/**
 * Shared Actions contracts, compatibility, guards and actual submission outcomes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Configuration;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Responses;
use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Definition;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$ledger  = LFORMS_PATH . '.cache/action-fixtures.json';
$fixture = json_decode( file_get_contents( $ledger ), true );
$id      = $fixture['forms'][0];
$user    = get_current_user_id();
$checks  = [];
$assert  = static function ( $condition, $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok      = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$read    = static fn() => API::get_form( $id );
$update  = static function ( array $settings ) use ( $read, $id, $ok ) {
	return $ok(
		API::update_form_action(
			$id,
			1,
			[
				'settings' => $settings,
			],
			$read()['version']
		)
	)['form'];
};
$message = static fn( $text, $format = 'text' ) => [
	'mode'    => 'message',
	'format'  => $format,
	'message' => $text,
];
$form    = $ok( $read() );
$assert( Definition::VERSION === $form['schema_version'] && Configuration::readable( $form['definition']['actions'] ), 'New forms contain a readable action collection in the current schema' );
$all = $ok(
	API::get_form_actions(
		$id,
		[
			'area' => 'confirmations',
		]
	)
);
$assert( count( $all['items'] ) === 1 && $all['default_confirmation_id'] === 1 && $all['version'] === $form['version'], 'Shared collection includes explicit default and held version' );
$assert(
	API::get_form_actions(
		$id,
		[
			'area' => 'notifications',
		]
	)['items'][2]['type'] === 'email',
	'Other areas are filtered projections of the same collection'
);
$assert(
	is_wp_error(
		API::get_form_actions(
			$id,
			[
				'area' => 'invalid',
			]
		)
	),
	'Unknown area is rejected'
);
$assert( is_wp_error( API::get_form_action( $id, 99 ) ), 'Unknown action is not found' );
$assert( is_wp_error( API::add_form_action( $id, [], $form['version'] ) ) && $read()['definition']['actions']['next_id'] === 3, 'Incomplete action creation is rejected without spending an ID' );
$assert( is_wp_error( API::delete_form_action( $id, 1, $form['version'] ) ), 'Required default cannot be deleted' );
$assert(
	is_wp_error(
		API::update_form_action(
			$id,
			1,
			[
				'enabled' => false,
			],
			$form['version']
		)
	),
	'Required default cannot be disabled'
);
$assert(
	is_wp_error(
		API::update_form_action(
			$id,
			1,
			[
				'area' => 'integrations',
			],
			$form['version']
		)
	),
	'Clients cannot change provider area or role'
);
$changed  = [];
$observer = static function ( $action, $saved, $context ) use ( &$changed ): void {
	$changed[] = [
		$action['id'],
		$saved['id'],
		$context['area'],
	];
};
add_action( 'logical_forms_action_updated', $observer, 10, 3 );
$form = $update( $message( 'Hello {field:1}, thank you from {form_title}. Entry {entry_id}.' ) );
remove_action( 'logical_forms_action_updated', $observer );
$assert(
	$changed === [
		[
			1,
			$id,
			'confirmations',
		],
	],
	'Actual committed mutation emits the documented three-argument action observer'
);
$assert( $form['definition']['layout']['rows'][0]['spans'][1] === 5, 'Action save preserves field grid widths' );
$assert( API::update_form_action( $id, 1, [], $form['version'] )['form']['version'] === $form['version'], 'No-op action save retains version' );
$assert( is_wp_error( API::update_form_action( $id, 1, [], $form['version'] - 1 ) ), 'Stale version is rejected before mutation' );

$invalids = [
	$message( '' ),
	$message( str_repeat( 'x', 4001 ) ),
	[
		'mode'    => 'page',
		'page_id' => (string) $fixture['pages'][1],
	],
	[
		'mode'    => 'page',
		'page_id' => -1,
	],
];

foreach ( $invalids as $invalid ) {
	$assert(
		is_wp_error(
			API::update_form_action(
				$id,
				1,
				[
					'settings' => $invalid,
				],
				$read()['version']
			)
		),
		'Invalid native settings or unsafe message refused: ' . ( $invalid['mode'] ?? '' )
	);
}

$urls = [
	'javascript:alert(1)',
	'//example.test/path',
	'https://user:secret@example.test/path',
	"https://example.test/\r\nX-Injected:yes",
	'https://example.test/%0aInjected',
	'https://{field:1}/',
];

foreach ( $urls as $url ) {
	$assert( ! Responses::url( $url ), 'Unsafe static destination refused' );
}

$assert( Responses::url( 'https://example.test/thanks?source=form#done' ), 'Explicit external HTTPS redirect is supported' );
$form = $update(
	[
		'mode'    => 'page',
		'page_id' => $fixture['pages'][1],
	]
);
$assert( count( $form['definition']['actions']['items'][1]['settings'] ) === 2, 'Mode change clears inactive mode settings' );
$provider   = new Confirmation();
$entry      = $ok(
	API::create_entry(
		$id,
		[
			1 => '<strong>Ada & Co</strong>',
			2 => 'ada@example.test',
		],
		$form['version']
	)
);
$public     = \LogicalForms\Loader::forms()->get_public( $id );
$dispatcher = new Dispatcher( Registry::core() );
$context    = [
	'form_id'      => $id,
	'form_version' => $form['version'],
	'origin'       => 'submission',
	'user_id'      => $user,
];
$response   = $dispatcher->after_submission( $entry, $public, $context, $form['definition']['actions'] );
$assert( $response['type'] === 'redirect' && $response['url'] === $fixture['target_url'], 'Page mode resolves the current published permalink' );
wp_update_post(
	[
		'ID'          => $fixture['pages'][1],
		'post_status' => 'draft',
	]
);
$assert( $dispatcher->after_submission( $entry, $public, $context, $form['definition']['actions'] ) === Responses::fallback(), 'A destination unpublished after saving falls back after acceptance' );
wp_update_post(
	[
		'ID'          => $fixture['pages'][1],
		'post_status' => 'publish',
	]
);
$form                       = $update( $message( '<p>Thank you <strong>{field:1}</strong>.</p>', 'html' ) );
$unsafe_entry               = $entry;
$unsafe_entry['field_values'][1] = '<strong>Ada & Co</strong>';
$response                   = $dispatcher->after_submission( $unsafe_entry, $public, $context, $form['definition']['actions'] );
$assert( 'html' === $response['format'] && str_contains( $response['message'], '&lt;strong&gt;Ada &amp; Co&lt;/strong&gt;' ) && ! str_contains( $response['message'], '<script' ), 'HTML responses declare their format and escape substitutions' );
$plain = static fn() => [
	'type'    => 'message',
	'format'  => 'text',
	'message' => 'Plain callback',
];
add_filter( 'logical_forms_confirmation', $plain );
$assert( $dispatcher->after_submission( $entry, $public, $context, $form['definition']['actions'] ) === $plain(), 'Final filters can return an explicitly plain-text message' );
remove_filter( 'logical_forms_confirmation', $plain );
$throwing = static function () {
	throw new RuntimeException( 'private details' );
};
add_filter( 'logical_forms_confirmation', $throwing );
$assert( $dispatcher->after_submission( $entry, $public, $context, $form['definition']['actions'] ) === Responses::fallback(), 'Throwing response extensions yield generic success' );
remove_filter( 'logical_forms_confirmation', $throwing );
$assert( ! isset( $public['definition']['actions'] ), 'Private configuration is absent from public form projection' );

// Unsupported development documents fail without read-time repair.
$native     = $form['definition'];
$incomplete = $native;
unset( $incomplete['actions'] );
$wpdb->update(
	Installer::table(),
	[
		'schema_version' => 2,
		'definition'     => \LogicalForms\Forms\Definition::json( $incomplete ),
	],
	[
		'id' => $id,
	]
);
$before = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $id ), ARRAY_A );
$assert( is_wp_error( $read() ) && $before === $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $id ), ARRAY_A ), 'Obsolete schema is rejected without adapting or rewriting its data' );
$wpdb->update(
	Installer::table(),
	[
		'schema_version' => Definition::VERSION,
		'definition'     => \LogicalForms\Forms\Definition::json( $native ),
	],
	[
		'id' => $id,
	]
);
$assert(
	is_wp_error(
		API::update_form(
			$id,
			[
				'definition' => $incomplete,
			],
			$form['version']
		)
	),
	'Full replacements must retain the Actions collection'
);
$form     = $ok( $read() );
$form     = $update( $message( 'Thank you {field:1}.' ) );
$document = $form['definition'];
unset( $document['fields'][1] );
$document['layout']['rows'][0]['fields'] = [
	2,
];
$document['layout']['rows'][0]['spans']  = [
	2 => 5,
];
$result                                  = API::update_form(
	$id,
	[
		'definition' => $document,
	],
	$form['version']
);
$assert( is_wp_error( $result ) && 'logical_forms_field_deletion_confirmation' === $result->get_error_code(), 'Used-field deletion requires data approval without a confirmation reset' );
$result = API::update_form(
	$id,
	[
		'definition' => $document,
	],
	$form['version'],
	[
		'reset_confirmations' => [
			1,
		],
	]
);
$assert( is_wp_error( $result ) && 'logical_forms_entry_arguments' === $result->get_error_code(), 'The retired command is rejected as an unknown save option' );
$assert( $read()['version'] === $form['version'], 'Data confirmation and obsolete-command rejection precede every write' );
// A trusted form filter still passes the same reference-deletion guard.
$remove_reference = static function ( $candidate ) {
	unset( $candidate['definition']['fields'][1] );
	$candidate['definition']['layout']['rows'][0]['fields'] = [
		2,
	];
	$candidate['definition']['layout']['rows'][0]['spans']  = [
		2 => 5,
	];
	return $candidate;
};
add_filter( 'logical_forms_form_before_save', $remove_reference );
$result = API::update_form(
	$id,
	[
		'title' => 'Blocked reference deletion from filter',
	],
	$form['version']
);
remove_filter( 'logical_forms_form_before_save', $remove_reference );
$assert( is_wp_error( $result ) && 'logical_forms_field_deletion_confirmation' === $result->get_error_code(), 'Before-save field removals retain the value-deletion guard' );
$assert( $read()['version'] === $form['version'] && isset( $read()['definition']['fields'][1] ), 'Rejected filtered deletion preserves fields and held version' );

// Keep the browser fixture's fields; verify repair through a separate new form below.
$form    = $update( $message( 'Thank you {field:1}.' ) );
$decline = static fn() => new WP_Error( 'qa_veto', 'QA validation veto' );
add_filter( 'logical_forms_action_settings_validation', $decline );
$assert(
	is_wp_error(
		API::update_form_action(
			$id,
			1,
			[
				'name' => 'Blocked name',
			],
			$form['version']
		)
	),
	'Shared configuration validation filter can veto before commit'
);
remove_filter( 'logical_forms_action_settings_validation', $decline );
$admin  = new ActionSettings();
$screen = [
	'form'    => $ok( $read() ),
	'section' => 'confirmations',
	'tab'     => Confirmations::screen(),
];
$data   = $admin->prepare( $screen, '1' );
$post   = [
	'action_id' => '1',
	'version'   => (string) $screen['form']['version'],
	'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $id . ':confirmations:1:save' ),
	'command'   => 'save',
	'name'      => $data['item']['name'],
	'enabled'   => '1',
	'settings'  => $message( 'Native page update' ),
	'complete'  => '1',
];
$assert( ! is_wp_error( $admin->process( $post, $data ) ), 'Native editor uses the same shared writer' );
$screen['form']      = $ok( $read() );
$data                = $admin->prepare( $screen, '1' );
$post['version']     = (string) $screen['form']['version'];
$other               = $data;
$other['form']['id'] = $id + 1;
$assert( is_wp_error( $admin->process( $post, $other ) ), 'Native target identity is bound independently of the POST' );
$assert( is_wp_error( $admin->process( array_replace( $post, [ '_wpnonce' => 'invalid' ] ), $data ) ), 'Native editor refuses invalid nonce' );
$assert( is_wp_error( $admin->process( array_diff_key( $post, [ 'complete' => true ] ), $data ) ), 'Native incomplete input does not save' );
$assert( is_wp_error( $admin->process( array_replace( $post, [ 'enabled' => '0' ] ), $data ) ), 'Native editor cannot disable the default through a forged save' );
$list     = $admin->prepare( $screen, '' );
$commands = [ 'toggle', 'delete', 'up', 'down' ];

foreach ( $commands as $command ) {
	$list_post = [
		'action_id' => '1',
		'version'   => $post['version'],
		'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $id . ':confirmations:1:' . $command ),
		'command'   => $command,
		'complete'  => '1',
	];
	$assert( is_wp_error( $admin->process( $list_post, $list ) ), 'Native list protects the default from ' . $command );
}

$assert( $screen['form'] === $ok( $read() ), 'Rejected native commands leave the saved configuration identical' );
wp_set_current_user( 0 );
$assert( is_wp_error( API::get_form_actions( $id ) ) && is_wp_error( API::update_form_action( $id, 1, [], $form['version'] ) ), 'Anonymous action management remains protected' );
wp_set_current_user( $user );

// Exercise actual validated submissions and retry short-circuiting.
$form                       = $update( $message( 'Received {field:1}, entry {entry_id}.' ) );
$cookie                     = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
$issue                      = static function () use ( $id, $ok ) {
	$form                = \LogicalForms\Loader::forms()->get_public( $id );
	$request             = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website']  = '';
	return $request;
};
$called                     = 0;
$selected                   = static function ( $item ) use ( &$called ) {
	++$called;
	return $item;
};
add_filter( 'logical_forms_confirmation_selected', $selected );
$request = $issue();
$field_values = [
	1 => 'Ada',
	2 => 'ada@example.test',
];
$valid   = $ok( \LogicalForms\Loader::submissions()->submit( $request, $field_values ) );
$assert( $called === 1 && str_contains( $valid['confirmation']['message'], 'Received Ada, entry ' ), 'Winning accepted submission dispatches and formats its confirmation' );
$retry = $ok( \LogicalForms\Loader::submissions()->submit( $request, $field_values ) );
$assert( $called === 1 && $retry['confirmation'] === Responses::fallback(), 'Accepted retry does not redispatch providers or response hooks' );
$field_values[1] = 'Changed';
$assert( is_wp_error( \LogicalForms\Loader::submissions()->submit( $request, $field_values ) ) && $called === 1, 'Changed-payload retry conflicts without redispatch' );
$assert( is_wp_error( \LogicalForms\Loader::submissions()->submit( $issue(), [] ) ) && $called === 1, 'Validation errors dispatch no response action' );
$spam            = $issue();
$spam['website'] = 'spam';
$assert( is_wp_error( \LogicalForms\Loader::submissions()->submit( $spam, $field_values ) ) && $called === 1, 'Spam rejection dispatches no action' );
$ok( API::create_entry( $id, $field_values, $read()['version'] ) );
$assert( $called === 1, 'Entry API creation does not implicitly execute submission actions' );
remove_filter( 'logical_forms_confirmation_selected', $selected );

if ( null === $cookie ) {
	unset( $_COOKIE[ Browser::COOKIE ] );
} else {
	$_COOKIE[ Browser::COOKIE ] = $cookie;
}

$form = $update( ( new Confirmation() )->defaults() );
file_put_contents(
	LFORMS_PATH . 'artifacts/actions/integration.json',
	wp_json_encode(
		[
			'passed' => count( $checks ),
			'checks' => $checks,
		],
		JSON_PRETTY_PRINT
	)
);
echo wp_json_encode(
	[
		'passed' => count( $checks ),
	]
) . "\n";
