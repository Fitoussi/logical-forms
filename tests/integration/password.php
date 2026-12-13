<?php
/**
 * Verify password privacy and create disposable browser fixtures on loopback only.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Providers\Email;
use LogicalForms\Admin\MergeTags;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;
use LogicalForms\Submissions\Browser;
use LogicalForms\Submissions\Secrets;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

if ( defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';
	$field = Loader::fields()->create( 2, [
		'type'     => 'password',
		'settings' => [ 'confirmation' => true ]
	] );
	$vectors = [];
	$candidates = [
		'password',
		'Password123!',
		'12345678',
		'correct horse battery staple',
		'rare satellite apricot glacier 936!',
		'wK9!sV4@zR7#pN2$xD6%',
	];

	foreach ( $candidates as $candidate ) {
		$vectors[] = [
			'value' => $candidate,
			'score' => $field->strength( $candidate )
		];
	}

	file_put_contents( LogicalForms\Tests\javascript_fixture_path( '.cache/password/fixture.json' ), wp_json_encode( [
		'html'    => $field->render( '', [ 'id_prefix' => 'logical-forms-password-js' ] ),
		'vectors' => $vectors
	] ) );
	return;
}

$directory = getenv( 'LFORMS_PASSWORD_QA' );

if ( ! $directory || ! is_dir( $directory ) ) {
	WP_CLI::error( 'Set LFORMS_PASSWORD_QA to a fresh private directory.' );
}

$path = $directory . '/fixture.json';
$mode = $args[0] ?? 'setup';
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$checks = [];
$assert = static function ( $condition, string $message ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
	WP_CLI::log( 'PASS ' . $message );
};

if ( 'read' === $mode || 'cleanup' === $mode || 'verify' === $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	$entries = [];

	foreach ( $fixture['forms'] as $id ) {
		foreach ( $ok( API::query_entries( [ 'form_id' => $id ] ) )['items'] as $entry ) {
			$entries[] = $ok( API::get_entry( $entry['id'] ) );
		}
	}

	if ( 'read' === $mode ) {
		echo wp_json_encode( $entries );
		return;
	}

	if ( 'verify' === $mode ) {
		foreach ( $entries as $entry ) {
			$assert( ! array_key_exists( 2, $entry['field_values'] ), 'Saved entry ' . $entry['id'] . ' contains no Password answer' );
		}

		file_put_contents( $directory . '/storage-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
		return;
	}

	foreach ( $fixture['forms'] as $id ) {
		$form = $ok( API::get_form( $id ) );
		$form = $ok( API::update_form( $id, [ 'status' => 'trash' ], $form['version'] ) );
		$count = $ok( Loader::forms()->deletion_entry_count( $id ) );
		$ok( Loader::forms()->delete_trashed( $id, $form['version'], $count ) );
	}

	foreach ( $fixture['pages'] as $id ) {
		wp_delete_post( $id, true );
	}

	require_once ABSPATH . 'wp-admin/includes/user.php';

	foreach ( $fixture['users'] as $id ) {
		wp_delete_user( $id );
	}

	unlink( $path );
	WP_CLI::success( 'Only Password QA forms, entries, pages and users were removed.' );
	return;
}

if ( file_exists( $path ) ) {
	WP_CLI::error( 'Do not overwrite a Password fixture ledger.' );
}

$registry = Loader::fields();
$field = $ok( $registry->create( 2, [
	'type'     => 'password',
	'settings' => [
		'required'     => true,
		'confirmation' => true
	]
] ) );
$password = ' rare satellite apricot glacier 936! \\ ';
$assert( [] === $registry->errors() && $field->is_sensitive(), 'Core providers register without errors and Password declares sensitivity' );
$assert( ! $field->supports_prefill() && ! $field->supports_unique_values() && ! $field->supports_repeater(), 'Password cannot populate, index uniqueness or repeat as an ordinary answer' );
$assert( [] === $field->get_condition_inputs() && [] === $field->get_export_columns() && [] === $field->get_query_values( $password ), 'Password exposes no condition sources, export columns or index values' );
$assert( '' === $field->format_value( $password ) && '' === $field->default_value(), 'Formatting and defaults never expose a password' );
$assert( $password === $field->normalize_value( $password ), 'Normalization preserves whitespace, punctuation and backslashes exactly' );
$assert( is_wp_error( $field->process( $password ) ) && is_wp_error( $field->process_normalized( $password ) ), 'Both ordinary value-processing entry points reject credentials' );
$assert( true === $field->validate_secret( $password, $password ), 'A strong matching password validates on PHP' );
$assert( is_wp_error( $field->validate_secret( 'Password123!', 'Password123!' ) ), 'A predictable password fails PHP strength enforcement despite character variety' );
$assert( is_wp_error( $field->validate_secret( $password, $password . 'different' ) ), 'Confirmation uses exact equality without trimming' );
$assert( is_wp_error( $field->validate_secret( '', '' ) ), 'Required passwords cannot be omitted' );
$disabled = $ok( $registry->create( 2, [
	'type'     => 'password',
	'settings' => [ 'minimum_strength' => 'none' ]
] ) );
$assert( true === $disabled->validate_secret( 'x', '' ) && true === $disabled->validate_secret( '', '' ), 'Disabled strength permits short values and optional blanks' );
$assert( is_wp_error( $field->normalize_value( [ 'unexpected' ] ) ) && is_wp_error( $field->normalize_value( "bad\0password" ) ) && is_wp_error( $field->normalize_value( str_repeat( 'x', 4097 ) ) ), 'Malformed, NUL and oversized inputs fail without echoing their value' );
$html = $ok( $field->render( $password, [ 'id_prefix' => 'logical-forms-password-qa' ] ) );
$assert( ! str_contains( $html, $password ) && str_contains( $html, 'logical_forms[secrets][2][value]' ) && ! str_contains( $html, 'logical_forms[fields][2]' ), 'Rendered inputs start blank and use the dedicated secret channel' );
$assert( '' === $field->render_edit_input( $password ) && '' === $field->render( $password, [ 'owner_entry_edit' => true ] ), 'Neither entry-edit surface renders a Password input' );

$fixture = [
	'forms'   => [],
	'pages'   => [],
	'users'   => [],
	'cookies' => []
];
$persist = static function () use ( &$fixture, $path ): void {
	file_put_contents( $path, wp_json_encode( $fixture ) );
	chmod( $path, 0600 );
};
$persist();
$kinds = [
	'single',
	'pages',
];

foreach ( $kinds as $kind ) {
	$form = $ok( API::create_form( [ 'title' => 'Password QA ' . $kind . ' ' . wp_generate_uuid4() ] ) );
	$fixture['forms'][ $kind ] = $form['id'];
	$persist();
	$types = 'pages' === $kind ? [ 'text', 'password', 'page_break', 'text' ] : [ 'text', 'password', 'text' ];

	foreach ( $types as $type ) {
		$form = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) )['form'];
	}

	$definition = $form['definition'];
	$last = 'pages' === $kind ? 4 : 3;
	$definition['fields'][1]['settings']['label'] = 'Name';
	$definition['fields'][1]['settings']['required'] = true;
	$definition['fields'][2]['settings']['required'] = true;
	$definition['fields'][2]['settings']['confirmation'] = true;
	$definition['fields'][ $last ]['settings']['label'] = 'Reference';
	$definition['fields'][ $last ]['settings']['required'] = true;
	$definition['settings']['submission_method'] = 'single' === $kind ? 'ajax' : 'reload';
	$definition['actions']['items'][1]['settings']['message'] = 'Password QA saved. {field:2}';
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$page = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Password QA ' . $kind,
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	$fixture['pages'][ $kind ] = $page;
	$fixture['urls'][ $kind ] = get_permalink( $page );
	$persist();
	$settings_patch = [
		'settings' => [
			'frontend_editing' => [
				'owner_editing_enabled' => true,
				'edit_page_id'          => $page,
			],
		],
	];
	$form = $ok( API::update_form_settings( $form['id'], $settings_patch, $form['version'] ) );

	if ( 'single' !== $kind ) {
		continue;
	}

	$answers = [
		1 => 'Server password QA',
		3 => 'API baseline'
	];
	$entry = $ok( API::create_entry( $form['id'], $answers, $form['version'] ) );
	$assert( ! isset( $entry['field_values'][2] ), 'Trusted entry creation skips Password required validation and stores no password' );
	$assert( is_wp_error( API::create_entry( $form['id'], $answers + [ 2 => $password ], $form['version'] ) ), 'Protected entry creation rejects a forged Password answer' );
	$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => 'Updated normally' ] ], $entry['version'], $form['version'] ) );
	$assert( ! isset( $entry['field_values'][2] ), 'Entry updates preserve ordinary editing without requiring or saving a password' );
	$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 2 => $password ] ], $entry['version'], $form['version'] ) ), 'Protected entry updates reject forged passwords without changing the entry' );
	$mail_overrides = [
		'to'      => 'qa@example.test',
		'subject' => 'Password QA',
		'message' => '{all_fields}|{field:2}',
	];
	$mail_settings = array_replace( ( new Email() )->defaults(), $mail_overrides );
	$payload = $ok( ( new Email( [ 'settings' => $mail_settings ] ) )->prepare( $entry, $form ) );
	$assert( ! str_contains( wp_json_encode( $payload ), $password ) && '' === Resolver::value( 'field:2', $entry, $form, [ 'surface' => 'email_body' ] ), 'Notification payloads and manually typed Password merge tags contain no credential' );
	ob_start();
	MergeTags::render( $form, 'password-qa' );
	$picker = ob_get_clean();
	$assert( ! str_contains( $picker, 'data-merge-value="{field:2}"' ), 'The merge-tag picker omits Password fields' );
	$input = [
		2 => [
			'value'        => $password,
			'confirmation' => $password,
		],
	];
	$secrets = $ok( Secrets::prepare( $registry, $form, $answers, $input ) );
	$assert( '[]' === wp_json_encode( $secrets ) && ! str_contains( print_r( $secrets, true ), $password ), 'Secret containers redact JSON and debug output' );
	$blocked = false;

	try {
		serialize( $secrets );
	} catch ( LogicException $error ) {
		$blocked = true;
	}

	$assert( $blocked && $password === $secrets->take( 2 ) && null === $secrets->take( 2 ), 'PHP persistence is rejected and explicit consumers receive a password once' );
	$carry = $ok( Secrets::prepare( $registry, $form, $answers, $input, [] ) );
	$markup = $carry->populate_markup( $html );
	$tags = new WP_HTML_Tag_Processor( $markup );
	$tags->next_tag( 'INPUT' );
	$assert( $password === $tags->get_attribute( 'value' ) && null === $carry->take( 2 ), 'Native navigation inserts exact current inputs after normal markup hooks and immediately clears its private container' );
	$conditional = $form;
	$conditional['definition']['fields'][2]['conditional_logic'] = [
		'enabled'  => true,
		'action'   => 'hide',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => 1,
				'input'    => '',
				'operator' => 'is',
				'value'    => 'skip',
			],
		],
	];
	$inactive = $ok( Secrets::prepare( $registry, $conditional, [
		1 => 'skip',
		3 => 'Reference'
	], [] ) );
	$assert( null === $inactive->take( 2 ), 'A conditionally inactive Password is neither required nor handed to consumers' );
	$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$seen = [];
	$handoffs = 0;
	$consumer = static function ( Secrets $secret, array $saved ) use ( &$handoffs, &$seen, $password ): void {
		$handoffs++;
		$seen[] = $secret->take( 2 ) === $password && ! isset( $saved['field_values'][2] );
	};
	$observer = static function ( $value, ...$arguments ) use ( &$seen, $password ) {
		$seen[] = ! str_contains( wp_json_encode( [ $value, $arguments ] ), $password );
		return $value;
	};
	add_action( 'logical_forms_submission_secrets', $consumer, 10, 2 );
	add_filter( 'logical_forms_submission_values', $observer, 10, 4 );
	add_filter( 'logical_forms_field_validation', $observer, 10, 5 );
	$workflow = Loader::submissions();
	$accepted = $ok( $workflow->submit( $request, $answers, [], [], $input ) );
	$replay = $ok( $workflow->submit( $request, $answers, [], [], $input ) );
	remove_action( 'logical_forms_submission_secrets', $consumer, 10 );
	remove_filter( 'logical_forms_submission_values', $observer, 10 );
	remove_filter( 'logical_forms_field_validation', $observer, 10 );
	$assert( $accepted['accepted'] && $replay['accepted'] && 1 === $handoffs && ! in_array( false, $seen, true ), 'Accepted submissions hand credentials off once without exposing them to ordinary hooks or replays' );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$failed_input = [
		'fields'  => $answers,
		'secrets' => [
			2 => [
				'value'        => 'Password123!',
				'confirmation' => 'Password123!',
			],
		],
	];
	$failed = $workflow->request( array_merge( $request, $failed_input ) );
	$assert( isset( $failed['error'] ) && ! str_contains( wp_json_encode( $failed ), 'Password123!' ), 'Rejected submissions return errors without credential values' );
	$forged = $workflow->request( array_merge( $request, [ 'fields' => $answers + [ 2 => $password ] ] ) );
	$assert( isset( $forged['error'] ) && ! isset( $forged['values'][2] ) && ! str_contains( wp_json_encode( $forged ), $password ), 'Forged ordinary-channel passwords are rejected and redacted from renderer feedback' );
}

$roles = [
	'owner' => 'subscriber',
	'admin' => 'administrator',
];

foreach ( $roles as $key => $role ) {
	$id = $ok( wp_insert_user( [
		'user_login' => 'lf_password_' . $key . '_' . wp_rand( 100000, 999999 ),
		'user_pass'  => wp_generate_password( 32 ),
		'user_email' => 'password-' . $key . '-' . wp_rand( 100000, 999999 ) . '@example.test',
		'role'       => $role,
	] ) );
	$fixture['users'][ $key ] = $id;
	$persist();
	$expiration = time() + HOUR_IN_SECONDS;
	$token = WP_Session_Tokens::get_instance( $id )->create( $expiration );
	$schemes = [
		LOGGED_IN_COOKIE   => 'logged_in',
		AUTH_COOKIE        => 'auth',
		SECURE_AUTH_COOKIE => 'secure_auth',
	];

	foreach ( $schemes as $name => $scheme ) {
		$fixture['cookies'][ $key ][] = [
			'name'     => $name,
			'value'    => wp_generate_auth_cookie( $id, $expiration, $scheme, $token ),
			'domain'   => '127.0.0.1',
			'path'     => '/',
			'httpOnly' => true,
			'secure'   => false
		];
	}

	$persist();
}

file_put_contents( $directory . '/php-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
WP_CLI::success( count( $checks ) . ' Password checks passed; disposable browser fixtures are ready.' );
