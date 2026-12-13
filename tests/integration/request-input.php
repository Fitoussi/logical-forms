<?php
/**
 * Verify scoped input handling on explicitly owned disposable installations.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Admin\AddOnsPage;
use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\Admin\PreviewActivation;
use LogicalForms\Admin\Tools;
use LogicalForms\Admin\Entries\ActionRuns;
use LogicalForms\Admin\Entries\Activity;
use LogicalForms\Admin\Entries\Display;
use LogicalForms\Admin\Entries\Notes;
use LogicalForms\Admin\Entries\Screen as EntriesScreen;
use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Settings\EmailTab;
use LogicalForms\Forms\Appearance;
use LogicalForms\Forms\Templates;
use LogicalForms\Settings\SiteTabs;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'WP_CLI' ) || '1' !== getenv( 'LFORMS_DISPOSABLE_INPUT_QA' ) || 0 !== strpos( DB_NAME, 'lf_inputfix_' ) ) {
	throw new RuntimeException( 'Disposable input-audit sites only.' );
}

wp_set_current_user( 1 );
$_SERVER['REQUEST_METHOD'] = 'POST';
$checks = [];
$assert = static function ( $condition, string $label ) use ( &$checks ): void {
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
$dispatch = static function ( callable $call, array $post, array $get = [] ) use ( $assert ): array {
	$response = [];
	$die = static function () use ( &$response ) {
		return static function ( $message, $title, $args ) use ( &$response ): void {
			$response['status'] = $args['response'] ?? 0;
			throw new RuntimeException( 'input-audit-response' );
		};
	};
	$redirect = static function ( $url, $status ) use ( &$response ): void {
		$response = [
			'status' => $status,
			'url'    => $url,
		];
		throw new RuntimeException( 'input-audit-response' );
	};
	add_filter( 'wp_die_handler', $die );
	add_filter( 'wp_die_ajax_handler', $die );
	add_filter( 'wp_doing_ajax', '__return_true' );
	add_filter( 'wp_redirect', $redirect, 0, 2 );
	set_error_handler( static function ( $severity, $message ): void {
		throw new ErrorException( $message, 0, $severity );
	} );
	$_POST = wp_slash( $post );
	$_GET = wp_slash( $get );
	$unowned = (object) [ 'value' => "Unowned \\'quote\\' value" ];
	$original = $unowned->value;
	$observe_post = array_key_exists( 'unrelated', $post );
	$observe_get = array_key_exists( 'unrelated', $get );

	if ( $observe_post ) {
		$_POST['unrelated'] = $unowned;
	}

	if ( $observe_get ) {
		$_GET['unrelated'] = $unowned;
	}

	ob_start();

	try {
		$response['value'] = $call();
	} catch ( RuntimeException $error ) {
		if ( 'input-audit-response' !== $error->getMessage() ) {
			throw $error;
		}
	} finally {
		$response['output'] = ob_get_clean();
		restore_error_handler();
		remove_filter( 'wp_die_handler', $die );
		remove_filter( 'wp_die_ajax_handler', $die );
		remove_filter( 'wp_doing_ajax', '__return_true' );
		remove_filter( 'wp_redirect', $redirect, 0 );
		$_POST = [];
		$_GET = [];
	}

	if ( $observe_post || $observe_get ) {
		$assert( $original === $unowned->value, 'Native adapter leaves the unowned recursion observer untouched' );
	}

	return $response;
};
$form = $ok( API::create_form( [ 'title' => 'Synthetic input audit' ] ) );
$definition = $form['definition'];
$definition['actions']['items'][2]['enabled'] = false;
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$entry = $ok( API::create_entry( $form['id'], [], $form['version'] ) );
$forms = new FormsScreen( Loader::forms() );
$entries = new EntriesScreen( new Display( Loader::fields() ) );
$actions = new ActionSettings();
$email = new EmailTab();
$runs = new ActionRuns();
$new = new NewForm( Loader::forms() );
$addons = new AddOnsPage();
$extra = [ 'unrelated' => [ 'nested' => "Unowned 'value' \\ path" ] ];

// Strict top-level command contracts must continue rejecting unexpected keys.
$strict = [
	'form'          => [
		'call'  => [ $forms, 'process' ],
		'input' => [
			'command'  => 'deactivate',
			'form_id'  => (string) $form['id'],
			'version'  => (string) $form['version'],
			'_wpnonce' => wp_create_nonce( 'lforms_form_deactivate_' . $form['id'] . '_' . $form['version'] ),
		],
	],
	'form-bulk'     => [
		'call'  => [ $forms, 'process_bulk' ],
		'input' => [
			'command'  => 'deactivate',
			'selected' => [ $form['id'] . ':' . $form['version'] ],
			'proof'    => [ $form['id'] => [ 'deactivate' => wp_create_nonce( 'lforms_form_deactivate_' . $form['id'] . '_' . $form['version'] ) ] ],
			'_wpnonce' => wp_create_nonce( 'lforms_forms_bulk' ),
		],
	],
	'entry-columns' => [
		'call'  => [ $entries, 'process' ],
		'input' => [
			'command'    => 'columns',
			'list_state' => wp_json_encode( [ 'form_id' => $form['id'] ] ),
			'columns'    => [],
			'_wpnonce'   => wp_create_nonce( 'lforms_entry_columns_' . $form['id'] ),
		],
	],
	'email'         => [
		'call'  => [ $email, 'process' ],
		'input' => [
			'command'  => 'delivery',
			'complete' => '1',
			'mode'     => 'synchronous',
			'version'  => (string) Delivery::settings()['version'],
			'nonce'    => wp_create_nonce( 'lforms_email_delivery' ),
		],
	],
];

foreach ( $strict as $label => $probe ) {
	$assert( is_wp_error( call_user_func( $probe['call'], $probe['input'] + $extra ) ), $label . ': unknown top-level key rejected' );
	$bad = $probe['input'];
	$nonce_key = 'email' === $label ? 'nonce' : '_wpnonce';
	$bad[ $nonce_key ] = [ 'invalid' ];
	$assert( is_wp_error( call_user_func( $probe['call'], $bad ) ), $label . ': array nonce rejected' );
	wp_set_current_user( 0 );
	$assert( is_wp_error( call_user_func( $probe['call'], $probe['input'] ) ), $label . ': guest denied' );
	wp_set_current_user( 1 );
	$ok( call_user_func( $probe['call'], $probe['input'] ) );
	$assert( true, $label . ': valid native command accepted' );
}

$form = $ok( API::get_form( $form['id'] ) );
$token = str_repeat( 'a', 32 );
set_transient( 'lforms_forms_delete_1_' . $token, [
	'targets' => [],
	'state'   => FormsScreen::state( [] ),
], 300 );
$deletion = [
	'token'    => $token,
	'_wpnonce' => wp_create_nonce( 'lforms_forms_delete_' . $token ),
];
$assert( is_wp_error( $forms->process_deletion( $deletion + $extra ) ) && false !== get_transient( 'lforms_forms_delete_1_' . $token ), 'Deletion unknown key preserves confirmation' );
$ok( $forms->process_deletion( $deletion ) );
$assert( false === get_transient( 'lforms_forms_delete_1_' . $token ), 'Valid empty synthetic confirmation consumes its transient' );
$data = [
	'default_id' => 0,
	'area'       => 'confirmations',
	'section'    => 'confirmations',
	'selection'  => '',
	'form'       => $form,
	'tab'        => [ 'capability' => 'manage_options' ],
	'item'       => null,
	'items'      => [],
];
$action_input = [
	'action_id' => '0',
	'version'   => (string) $form['version'],
	'command'   => 'probe',
	'complete'  => '1',
	'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $form['id'] . ':confirmations:0:probe' ),
];
$assert( 'logical_forms_action_request' === $actions->process( $action_input + $extra, $data )->get_error_code(), 'Action list rejects unknown keys at request gate' );
$assert( 'logical_forms_action_request' !== $actions->process( $action_input, $data )->get_error_code(), 'Valid action proof reaches command validator' );
$run_input = [
	'operation'     => 'retry',
	'form_id'       => (string) $form['id'],
	'entry_id'      => (string) $entry['id'],
	'action_id'     => '2',
	'run_id'        => '999999',
	'run_version'   => '1',
	'entry_version' => (string) $entry['version'],
	'form_version'  => (string) $form['version'],
];
$run_input['nonce'] = wp_create_nonce( 'lforms_run:' . implode( ':', array_values( $run_input ) ) );
$assert( 'logical_forms_run_forbidden' === $runs->process( $run_input + $extra )->get_error_code(), 'Action run rejects unknown keys' );
$assert( 'logical_forms_run_forbidden' !== $runs->process( $run_input )->get_error_code(), 'Valid run proof reaches missing-run validator' );

// Whole-stack readers that select named values intentionally ignore unrelated keys.
$title = "Input café 'quoted' \\ path";
$created = $ok( $new->create( [
	'lforms_create_nonce' => wp_create_nonce( 'lforms_create_form' ),
	'template'            => 'blank',
	'title'               => $title,
] + $extra, Templates::all() ) );
$assert( $title === $created['title'], 'New form reads only owned controls and retains quotes/backslashes' );
$appearance = new FormSettings( 'appearance' );
$appearance_input = [
	'form_id'  => (string) $form['id'],
	'nonce'    => wp_create_nonce( 'lforms_appearance:' . $form['id'] ),
	'complete' => '1',
	'version'  => (string) $form['version'],
	'settings' => Appearance::defaults(),
];
$bad = $appearance_input;
$bad['settings']['unrelated'] = 'invalid';
$assert( is_wp_error( $appearance->process( $bad, $form['id'] ) ), 'Appearance rejects unexpected nested setting' );
$bad['settings'] = 'invalid';
$assert( is_wp_error( $appearance->process( $bad, $form['id'] ) ), 'Appearance rejects scalar settings' );
$ok( $appearance->process( $appearance_input + $extra, $form['id'] ) );
$assert( true, 'Appearance ignores unrelated top-level data while preserving valid nested settings' );
$payload = [
	'kind'   => 'synthetic',
	'values' => [
		'multiline' => "First 'quoted' \\ path\nSecond 日本語",
		'list'      => [ '0', '1' ],
	],
];
$_POST = wp_slash( [ 'payload' => wp_json_encode( $payload ) ] + $extra );
$assert( $payload === Tools::document( wp_unslash( $_POST ), [] ), 'Tools JSON retains nested structure, multiline text and one unslash' );
$_POST = [];
$assert( is_wp_error( Tools::document( [ 'payload' => [] ], [] ) ), 'Tools rejects non-string JSON payload' );
$fake_files = [
	'configuration' => [
		'error'    => UPLOAD_ERR_OK,
		'name'     => 'fixture.json',
		'tmp_name' => __FILE__,
	],
];
$assert( is_wp_error( Tools::document( [], $fake_files ) ), 'Tools rejects files without PHP upload provenance' );
$assert( FormsScreen::state( $extra ) === FormsScreen::state( [] ), 'Forms navigation ignores unrelated query keys' );
$assert( EntriesScreen::state( $extra ) === EntriesScreen::state( [] ), 'Entries navigation ignores unrelated query keys' );

$form_query_keys = [ 'lf_view', 'lf_search', 'lf_page' ];

foreach ( $form_query_keys as $key ) {
	$assert( is_wp_error( FormsScreen::state( [ $key => [] ] ) ), 'Forms navigation rejects array ' . $key );
}

$entry_query_keys = [ 'form_id', 'entry_id', 'print_entry', 'edit', 'field_values', 'entry_view' ];

foreach ( $entry_query_keys as $key ) {
	$response = $dispatch( [ $entries, 'load' ], [], [ $key => [] ] );
	$assert( is_wp_error( $response['value'] ?? null ), 'Native entries GET rejects array/forbidden ' . $key );
}

$addon_input = [
	'lforms_addon_action' => 'activate',
	'lforms_addon'        => 'input-audit-unknown',
	'lforms_addon_nonce'  => wp_create_nonce( 'lforms_addon:activate:input-audit-unknown' ),
];
$assert( 'logical_forms_addon_unknown' === $addons->change_state( $addon_input + $extra )->get_error_code(), 'Add-on controls ignore unrelated keys and reject unknown local target' );
$assert( is_wp_error( PreviewActivation::activate( $addon_input + $extra ) ), 'Preview activation uses the same target validation' );
$adapters = [
	'forms'        => [ $forms, 'handle' ],
	'forms-bulk'   => [ $forms, 'handle_bulk' ],
	'forms-delete' => [ $forms, 'handle_delete' ],
	'entries'      => [ $entries, 'handle' ],
	'action-runs'  => [ $runs, 'handle' ],
	'notes'        => [ Notes::class, 'handle' ],
	'activity'     => [ Activity::class, 'handle_delete' ],
	'tools'        => [ new Tools(), 'handle' ],
];

foreach ( $adapters as $label => $call ) {
	$response = $dispatch( $call, $extra );
	$assert( ( $response['status'] ?? 0 ) >= 400, $label . ': native POST refuses unowned-only request without warning' );
}

$notes_input = [
	'entry_id'   => (string) $entry['id'],
	'form_id'    => (string) $form['id'],
	'operation'  => 'add',
	'target'     => str_repeat( 'b', 32 ),
	'note'       => "First 'quoted' \\ path\nSecond 日本語",
	'list_state' => wp_json_encode( [ 'form_id' => $form['id'] ] ),
];
$notes_input['_wpnonce'] = wp_create_nonce( 'lforms_entry_note_add_' . $entry['id'] . '_' . $notes_input['target'] );
$response = $dispatch( [ Notes::class, 'handle' ], $notes_input + $extra );
$assert( 303 === ( $response['status'] ?? null ), 'Native note adapter accepts owned fields with unrelated data' );
$saved_notes = $ok( LogicalForms\Entries\Notes::for_entry( $entry['id'] ) );
$assert( $notes_input['note'] === $saved_notes[0]['body'], 'Native slashed note POST stores exact normalized quotes, slash and newline' );
$bad = $notes_input;
$bad['note'] = [];
$response = $dispatch( [ Notes::class, 'handle' ], $bad );
$assert( 400 === ( $response['status'] ?? null ) && 1 === count( LogicalForms\Entries\Notes::for_entry( $entry['id'] ) ), 'Array note rejected without extra storage' );
$bad = $notes_input;
$bad['list_state'] = wp_json_encode( [ 'form_id' => 999999 ] );
$response = $dispatch( [ Notes::class, 'handle' ], $bad );
$assert( 400 === ( $response['status'] ?? null ), 'Native note rejects mismatched form context' );

// The generic framework validates routes and envelope, then delegates nested settings.
require_once ABSPATH . 'wp-admin/includes/admin.php';
$dashboard = new Dashboard();
$ok( $dashboard->register() );
$prepare = new ReflectionMethod( Framework::class, 'prepare' );
$prepare->setAccessible( true );
$view = new ReflectionProperty( Framework::class, 'view' );
$view->setAccessible( true );
$prepare->invoke( $dashboard, 'settings', [ 'lforms_tab' => [] ] + $extra, [], 'GET' );
$assert( is_wp_error( $view->getValue( $dashboard )['error'] ), 'Framework rejects array route' );
$prepare->invoke( $dashboard, 'settings', [ 'lforms_subtab' => 'unknown' ], [], 'GET' );
$assert( is_wp_error( $view->getValue( $dashboard )['error'] ), 'Framework rejects orphan subtab' );
$request = [
	'lforms_main_action'  => 'save',
	'lforms_main_version' => '1',
	'lforms_main_nonce'   => [],
	'settings'            => [],
];
$prepare->invoke( $dashboard, 'settings', [ 'lforms_tab' => 'messages' ] + $extra, $request + $extra, 'POST' );
$assert( 'settings_invalid_input' === $view->getValue( $dashboard )['error']->get_error_code(), 'Framework rejects array nonce before provider save' );
$request['lforms_main_nonce'] = 'invalid';
$prepare->invoke( $dashboard, 'settings', [ 'lforms_tab' => 'messages' ], $request, 'POST' );
$assert( 'settings_nonce' === $view->getValue( $dashboard )['error']->get_error_code(), 'Framework rejects invalid scalar nonce' );
$_POST = [];
$_GET = [];
$json_adapters = [
	'addon-change'       => [ $addons, 'ajax_change' ],
	'addon-refresh'      => [ $addons, 'ajax_refresh' ],
	'preview-activation' => [ PreviewActivation::class, 'handle' ],
];

foreach ( $json_adapters as $label => $call ) {
	$response = $dispatch( $call, $extra );
	$json = json_decode( $response['output'], true );
	$assert( false === ( $json['success'] ?? null ), $label . ': native JSON adapter denies unowned-only request' );
}

$response = $dispatch( [ $addons, 'load' ], $extra );
$assert( is_array( $response['value'] ?? null ), 'Add-ons native page returns a controlled failed-command view' );
$response = $dispatch( [ $new, 'load' ], [ 'title' => [] ] + $extra );
$assert( '' === $response['value']['data']['title'] && is_wp_error( $response['value']['data']['error'] ), 'New-form adapter rejects malformed POST and keeps a string draft' );
$response = $dispatch( [ $email, 'load' ], [
	'command' => 'delivery',
	'nonce'   => [],
] + $extra );
$assert( is_wp_error( $response['value']['data']['error'] ), 'Email native page rejects malformed POST' );
$response = $dispatch( [ Tools::class, 'load' ], [
	'command' => 'upload',
	'nonce'   => [],
] + $extra );
$assert( ! empty( $response['value']['error'] ), 'Tools native upload loader denies invalid proof before document use' );
$response = $dispatch( [ $appearance, 'load' ], [ 'nonce' => [] ] + $extra, [ 'form_id' => (string) $form['id'] ] );
$assert( is_wp_error( $response['value']['data']['error'] ), 'Form settings native loader rejects malformed POST and keeps feedback' );
$confirmation_screen = new FormSettings( 'confirmations' );
$response = $dispatch( [ $confirmation_screen, 'load' ], [ '_wpnonce' => [] ] + $extra, [
	'form_id'      => (string) $form['id'],
	'confirmation' => [],
	'duplicate'    => [],
] );
$assert( is_wp_error( $response['value']['data']['error'] ) && '' === $response['value']['data']['selection'], 'Action native loader safely handles malformed selector and POST' );
$_SERVER['REQUEST_METHOD'] = 'GET';
$response = $dispatch( [ $forms, 'load' ], [], [ 'lf_view' => [] ] + $extra );
$assert( is_wp_error( $response['value'] ), 'Forms native GET rejects malformed state' );
$response = $dispatch( [ $forms, 'load' ], [], $extra );
$assert( is_array( $response['value']['data'] ?? null ), 'Forms native GET accepts unrelated query keys' );
$response = $dispatch( [ $entries, 'load' ], [], $extra );
$assert( is_array( $response['value']['data'] ?? null ), 'Entries native GET accepts unrelated query keys' );
$render_export = static function (): void {
	Tools::render( [ 'route' => [ 'tabs' => [ 'export', 'entries' ] ] ] );
};
$response = $dispatch( $render_export, [], [ 'form_id' => [] ] + $extra );
$assert( false === strpos( $response['output'], 'Unowned' ) && '' !== $response['output'], 'Tools entry-export GET renders controlled output for invalid form selector' );
$_SERVER['REQUEST_METHOD'] = 'POST';

// A registered extension chooses its own setting keys; a Core-only list would break it.
$slug = 'input_audit_extension';
$ok( SiteTabs::register( $slug, [
	'title'  => 'Synthetic input extension',
	'fields' => [
		'extension_note' => [
			'type'       => 'textarea',
			'value_type' => 'string',
			'label'      => 'Extension note',
			'default'    => '',
		],
	],
] ) );
$state = $ok( SiteTabs::state( $slug ) );
$text = "Extension 'quoted' \\ path\nSecond 日本語";
$native = new Dashboard();
$ok( $native->register() );
$request = [
	'lforms_main_action'  => 'save',
	'lforms_main_nonce'   => wp_create_nonce( 'lforms_main_save:settings:' . $slug ),
	'lforms_main_version' => $state['version'],
	'settings'            => [ 'extension_note' => $text ],
];
$response = $dispatch( static function () use ( $native ) {
	return $native->prepare_page( 'settings' );
}, $request + $extra, [ 'lforms_tab' => $slug ] + $extra );
$assert( 302 === ( $response['status'] ?? null ), 'Native framework adapter saves a registered extension with unrelated transport keys' );
$stored = $ok( SiteTabs::state( $slug ) );
$assert( $text === $stored['values']['extension_note'], 'Native framework preserves extension multiline text through one unslash and schema validation' );
$native = new Dashboard();
$ok( $native->register() );
$request['lforms_main_version'] = $stored['version'];
$request['settings']['unrelated'] = 'invalid';
$response = $dispatch( static function () use ( $native ) {
	return $native->prepare_page( 'settings' );
}, $request, [ 'lforms_tab' => $slug ] );
$assert( is_wp_error( $view->getValue( $native )['error'] ) && $stored === SiteTabs::state( $slug ), 'Native extension schema rejects unknown nested key without a write' );

$protected = API::get_form( $form['id'] );
$command = [
	'command'  => 'activate',
	'form_id'  => (string) $protected['id'],
	'version'  => (string) $protected['version'],
	'_wpnonce' => wp_create_nonce( 'lforms_form_activate_' . $protected['id'] . '_' . $protected['version'] ),
];
$response = $dispatch( [ $forms, 'handle' ], $command + $extra );
$assert( 400 === ( $response['status'] ?? null ) && $protected === API::get_form( $form['id'] ), 'Native strict command rejects unknown input without changing saved form' );
$request['settings'] = [ 'extension_note' => 'Guest attempt' ];
wp_set_current_user( 0 );
$native = new Dashboard();
$ok( $native->register() );
$response = $dispatch( static function () use ( $native ) {
	return $native->prepare_page( 'settings' );
}, $request, [ 'lforms_tab' => $slug ] );
$assert( is_wp_error( $view->getValue( $native )['error'] ) && $stored === SiteTabs::state( $slug ), 'Native framework rejects a guest without changing extension settings' );
wp_set_current_user( 1 );

$protected = $ok( API::get_form( $form['id'] ) );
$command = [
	'command'  => 'activate',
	'form_id'  => (string) $protected['id'],
	'version'  => (string) $protected['version'],
	'_wpnonce' => wp_create_nonce( 'lforms_form_activate_' . $protected['id'] . '_' . $protected['version'] ),
];
$response = $dispatch( [ $forms, 'handle' ], $command );
$assert( 303 === ( $response['status'] ?? null ) && 'active' === API::get_form( $form['id'] )['status'], 'Native strict form command still saves valid owned input' );
$protected = $ok( API::get_form( $form['id'] ) );
$command = [
	'command'  => 'deactivate',
	'selected' => [ $protected['id'] . ':' . $protected['version'] ],
	'proof'    => [ $protected['id'] => [ 'deactivate' => wp_create_nonce( 'lforms_form_deactivate_' . $protected['id'] . '_' . $protected['version'] ) ] ],
	'_wpnonce' => wp_create_nonce( 'lforms_forms_bulk' ),
];
$response = $dispatch( [ $forms, 'handle_bulk' ], $command );
$assert( 303 === ( $response['status'] ?? null ) && 'inactive' === API::get_form( $form['id'] )['status'], 'Native bulk command retains nested selected/proof arrays' );
$response = $dispatch( [ $entries, 'handle' ], [
	'command'    => 'columns',
	'list_state' => wp_json_encode( [ 'form_id' => $form['id'] ] ),
	'columns'    => [],
	'_wpnonce'   => wp_create_nonce( 'lforms_entry_columns_' . $form['id'] ),
] );
$assert( 303 === ( $response['status'] ?? null ), 'Native entry columns command still accepts valid owned input' );
$token = str_repeat( 'c', 32 );
set_transient( 'lforms_forms_delete_1_' . $token, [
	'targets' => [],
	'state'   => FormsScreen::state( [] ),
], 300 );
$response = $dispatch( [ $forms, 'handle_delete' ], [
	'token'    => $token,
	'_wpnonce' => wp_create_nonce( 'lforms_forms_delete_' . $token ),
] );
$assert( 303 === ( $response['status'] ?? null ) && false === get_transient( 'lforms_forms_delete_1_' . $token ), 'Native deletion adapter preserves its owned confirmation lifecycle' );
$protected = $ok( API::get_form( $form['id'] ) );
$notification_screen = new FormSettings( 'notifications' );
$command = [
	'action_id' => '2',
	'version'   => (string) $protected['version'],
	'command'   => 'toggle',
	'complete'  => '1',
	'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $form['id'] . ':notifications:2:toggle' ),
];
$response = $dispatch( [ $notification_screen, 'load' ], $command + [ 'event' => 'submission' ], [ 'form_id' => (string) $form['id'] ] );
$assert( 'logical_forms_action_request' === $response['value']['data']['error']->get_error_code() && $protected === API::get_form( $form['id'] ), 'Action adapter preserves command-specific unexpected event rejection' );
$response = $dispatch( [ $notification_screen, 'load' ], $command, [ 'form_id' => (string) $form['id'] ] );
$assert( 303 === ( $response['status'] ?? null ) && true === API::get_form( $form['id'] )['definition']['actions']['items'][2]['enabled'], 'Native built-in action command still saves valid owned input' );
$delivery = $ok( Delivery::settings() );
$response = $dispatch( [ $email, 'load' ], [
	'command'  => 'delivery',
	'complete' => '1',
	'mode'     => 'synchronous',
	'version'  => (string) $delivery['version'],
	'nonce'    => wp_create_nonce( 'lforms_email_delivery' ),
] );
$assert( 303 === ( $response['status'] ?? null ), 'Native email adapter still saves valid owned input' );

// Reuse real host callbacks with a different trusted envelope and route contract.
$configuration = new ReflectionMethod( Dashboard::class, 'configuration' );
$configuration->setAccessible( true );
$custom_config = $configuration->invoke( $native );
$custom_config['prefix'] = 'inputcustom';
$custom_config['instance'] = 'second';
$custom_config['routing'] = [
	'tab_key'    => 'input_section',
	'subtab_key' => 'input_child',
];
$custom = new class( $custom_config ) extends Framework {

	/**
	 * Trusted configuration under test.
	 *
	 * @var array
	 */
	private array $config;

	/**
	 * Receive the copied host contract.
	 *
	 * @param array $config Trusted configuration.
	 */
	public function __construct( array $config ) {
		$this->config = $config;
	}

	/**
	 * Supply independent route and envelope names.
	 *
	 * @return array Host contract.
	 */
	protected function configuration(): array {
		return $this->config;
	}

};
$ok( $custom->register() );
$stored = $ok( SiteTabs::state( $slug ) );
$response = $dispatch( static function () use ( $custom ) {
	return $custom->prepare_page( 'settings' );
}, [
	'inputcustom_second_action'  => 'save',
	'inputcustom_second_nonce'   => wp_create_nonce( 'inputcustom_second_save:settings:' . $slug ),
	'inputcustom_second_version' => $stored['version'],
	'settings'                   => [ 'extension_note' => $text ],
] + $extra, [ 'input_section' => $slug ] + $extra );
$assert( 302 === ( $response['status'] ?? null ) && $text === SiteTabs::state( $slug )['values']['extension_note'], 'Framework derives custom prefix, instance and routing keys without filtering extension settings' );
$held_form = $ok( API::get_form( $form['id'] ) );
$held_entry = $ok( API::get_entry( $entry['id'] ) );
$recovery_input = [
	'operation'     => 'retry',
	'form_id'       => (string) $held_form['id'],
	'entry_id'      => (string) $held_entry['id'],
	'action_id'     => '2',
	'run_id'        => '999999',
	'run_version'   => '1',
	'entry_version' => (string) $held_entry['version'],
	'form_version'  => (string) $held_form['version'],
];
$recovery_input['nonce'] = wp_create_nonce( 'lforms_run:' . implode( ':', array_values( $recovery_input ) ) );
$response = $dispatch( [ $runs, 'handle' ], $recovery_input );
$assert( 303 === ( $response['status'] ?? null ), 'Authorized missing-run recovery still redirects to a safe receipt' );
parse_str( wp_parse_url( $response['url'], PHP_URL_QUERY ), $receipt_query );
$_GET['run_receipt'] = $receipt_query['run_receipt'];
$receipt = ActionRuns::receipt( $held_entry );
$assert( ! empty( $receipt['failed'] ) && $held_entry['id'] === $receipt['entry_id'], 'Recovery receipt retains the authorized failure and owning entry' );
$_GET = [];
$response = $dispatch( [ $runs, 'handle' ], $recovery_input + $extra );
$assert( 403 === ( $response['status'] ?? null ), 'Unexpected action-run fields remain forbidden even with a valid bound proof' );
$recovery_input['form_version'] = [];
$response = $dispatch( [ $runs, 'handle' ], $recovery_input );
$assert( 400 === ( $response['status'] ?? null ), 'Malformed action-run identity remains a controlled error before proof construction' );
global $wpdb;
$sqlite = defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE;
$database_version = $sqlite ? $wpdb->get_var( 'SELECT sqlite_version()' ) : $wpdb->get_var( 'SELECT VERSION()' );
$assert( is_string( $database_version ) && '' !== $database_version, 'Native database version queried independently of compatibility emulation' );
echo wp_json_encode( [
	'wordpress' => get_bloginfo( 'version' ),
	'php'       => PHP_VERSION,
	'database'  => $database_version,
	'driver'    => get_class( $wpdb ),
	'db_engine' => $sqlite ? 'sqlite' : 'mysql',
	'checks'    => $checks,
], JSON_PRETTY_PRINT ) . "\n";
