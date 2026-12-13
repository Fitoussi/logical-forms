<?php
/**
 * Verify CAPTCHA contracts, acceptance ordering, errors and token nonpersistence.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Captcha\Settings;
use LogicalForms\Captcha\Turnstile;
use LogicalForms\Fields\Captcha;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/captcha/fixture.json' ), true );
$checks = 0;
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		WP_CLI::error( $message );
	}

	++$checks;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		WP_CLI::error( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$form = $ok( API::get_form( $fixture['forms']['ajax'] ) );
global $wpdb;
$baseline_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );
$original_settings = get_option( 'logical_forms_captcha', null );
register_shutdown_function(
	static function () use ( $original_settings ): void {
		update_option( 'logical_forms_captcha', $original_settings, false );
	}
);
$definition = $form['definition'];
$registry = Loader::fields();
$field = $ok( $registry->create( 2, $definition['fields'][2] ) );
$assert( $field->is_display_only() && $field->is_full_row() && $field->is_empty( 'token' ), 'Challenge is full-row display-only' );
$assert( ! isset( $field->get_settings_fields()['visibility'], $field->get_settings_fields()['default'] ), 'No visibility or value controls' );
$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'yes',
		],
	],
];
$candidate = $definition['fields'][2];
$candidate['conditional_logic'] = $logic;
$assert( is_wp_error( $registry->create( 2, $candidate ) ), 'Conditional challenge rejected' );
$assert( is_wp_error( API::add_field( $form['id'], [ 'type' => 'captcha' ], [], $form['version'] ) ), 'Second CAPTCHA rejected by field API' );
$after = API::get_form( $form['id'] );
$assert( $form['definition'] === $after['definition'] && $form['version'] === $after['version'], 'Failed add preserves definition/version; allocated IDs may leave gaps' );
$form = $after;
$candidate = $definition;
$candidate['fields'][3]['conditional_logic'] = $logic;
$validator = new LogicalForms\Forms\Definition( $registry );
$assert( is_wp_error( $validator->prepare( $candidate, $definition, $form ) ), 'Conditional CAPTCHA page rejected on complete save' );
$candidate = $definition;
$rows = $candidate['layout']['rows'];
$candidate['layout']['rows'] = [ $rows[2], $rows[1], $rows[0] ];
$assert( is_wp_error( $validator->prepare( $candidate, $definition, $form ) ), 'CAPTCHA before final page rejected' );
$instances = [];

foreach ( $definition['fields'] as $id => $configuration ) {
	$instances[ $id ] = $ok( $registry->create( $id, $configuration ) );
}

$assert( true === Captcha::validate_form( $instances, $definition['layout'], $definition['settings']['pagination'] ?? [] ), 'Valid final-page placement' );
$group = $ok( $registry->create( 4, [ 'type' => 'section' ] ) );
$instances[4] = $group;
$layout = $definition['layout'];
$layout['rows'][2]['fields'] = [ 4 ];
$layout['rows'][2]['spans'] = [ 4 => 12 ];
$layout['groups'] = [ 4 => [ 'rows' => [ $definition['layout']['rows'][2] ] ] ];
$assert( true === Captcha::validate_form( $instances, $layout ), 'Unconditional Section allowed' );
$instances[4] = $ok( $registry->create( 4, [
	'type'              => 'section',
	'conditional_logic' => $logic,
] ) );
$assert( is_wp_error( Captcha::validate_form( $instances, $layout ) ), 'Conditional Section cannot hide challenge' );
$builder = new LogicalForms\Admin\Forms\Builder\Fields( Loader::forms(), $registry );
$assert( is_wp_error( $builder->request( $form['id'], [
	'version'    => $form['version'],
	'field'      => [ 'type' => 'captcha' ],
	'definition' => $definition,
], true ) ), 'REST creation refuses duplicate before allocation' );
$html = $ok( API::render_form( $form['id'] ) );
$assert( str_contains( $html, 'logical_forms[verification][2]' ) && ! str_contains( $html, 'logical_forms[fields][2]' ), 'Separate browser token name' );
$assert( ! str_contains( $html, Settings::get()['secret_key'] ), 'No secret in visitor markup' );
$preview = $ok( $field->render( '', [
	'surface' => 'builder_preview',
	'form'    => $form
] ) );
$assert( ! str_contains( $preview, 'data-captcha-widget' ) && str_contains( $preview, 'Cloudflare Turnstile' ), 'Builder has inert challenge preview' );
$saved = Settings::get();
$patch = $saved;
$patch['secret_key'] = '';
$ok( Settings::save( $patch ) );
$assert( $saved === Settings::get(), 'Empty secret retains saved key' );
wp_set_current_user( 0 );
$assert( is_wp_error( Settings::save( $patch ) ), 'Guests cannot save credentials' );
wp_set_current_user( $fixture['session']['user'] );
$controller = new LogicalForms\Http\CaptchaController();
$request = new WP_REST_Request( 'POST', '/logical-forms/v1/captcha/test' );
$assert( ! $controller->permission( $request ), 'Setup test requires REST nonce' );
$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
$assert( $controller->permission( $request ), 'Admin REST nonce permits setup test' );
$request->set_param( 'token', 'XXXX.DUMMY.TOKEN.XXXX' );
$assert( ! is_wp_error( $controller->handle( $request ) ), 'Setup verification accepts a successful official dummy-key response' );

// Exercise production-like context checks deterministically, without sending fake keys.
$real = $saved;
$real['site_key'] = 'qa-site-key';
$real['secret_key'] = 'qa-secret-key';
update_option( 'logical_forms_captcha', $real, false );
$reply = [
	'success'  => true,
	'hostname' => wp_parse_url( home_url(), PHP_URL_HOST ),
	'action'   => 'logical_forms_' . $form['id'],
];
$calls = [];
$http = static function ( $preempt, $args, $url ) use ( &$reply, &$calls ) {
	if ( 'https://challenges.cloudflare.com/turnstile/v0/siteverify' !== $url ) {
		return $preempt;
	}

	$calls[] = $args;
	return is_wp_error( $reply ) ? $reply : [
		'response' => [ 'code' => 200 ],
		'body'     => is_string( $reply ) ? $reply : wp_json_encode( $reply ),
	];
};
add_filter( 'pre_http_request', $http, 10, 3 );
$provider = new Turnstile();
$context = [
	'action'   => 'logical_forms_' . $form['id'],
	'identity' => 'qa',
];
$assert( true === $provider->verify( 'qa-token', $context ), 'Expected hostname and action accepted' );
$provider->verify( 'qa-token', $context );
$request_keys = [ 'secret', 'response' ];
$assert( $request_keys === array_keys( $calls[0]['body'] ) && $request_keys === array_keys( $calls[1]['body'] ), 'Verification sends only the provider secret and challenge token' );
$assert( 0 === $calls[0]['redirection'] && 8 === $calls[0]['timeout'], 'Provider request bounded, redirects disabled' );
$reply['hostname'] = 'other.example';
$assert( is_wp_error( $provider->verify( 'qa-token', $context ) ), 'Wrong hostname rejected' );
$reply['hostname'] = wp_parse_url( home_url(), PHP_URL_HOST );
$reply['action'] = 'wrong';
$assert( is_wp_error( $provider->verify( 'qa-token', $context ) ), 'Wrong action rejected' );
$reply['action'] = $context['action'];
$reply['success'] = false;
$assert( is_wp_error( $provider->verify( 'qa-token', $context ) ), 'Invalid/spent token rejected' );
$reply['error-codes'] = [ 'invalid-input-secret' ];
$assert( 'logical_forms_captcha_configuration' === $provider->verify( 'qa-token', $context )->get_error_code(), 'Invalid saved secret is a configuration failure' );
$reply = '{bad json';
$assert( is_wp_error( $provider->verify( 'qa-token', $context ) ), 'Malformed provider response rejected' );
$reply = new WP_Error( 'timeout', 'Private transport detail' );
$count = count( $calls );
$assert( ! str_contains( $provider->verify( 'qa-token', $context )->get_error_message(), 'Private' ), 'Transport failures are safe and fail closed' );
$assert( $count + 1 === count( $calls ), 'Transport failure makes one request without an internal retry' );
$count = count( $calls );
$assert( is_wp_error( $provider->verify( '', $context ) ) && is_wp_error( $provider->verify( str_repeat( 'a', 2049 ), $context ) ) && $count === count( $calls ), 'Empty/oversize tokens fail before HTTP' );
$reply = [
	'success'  => true,
	'hostname' => wp_parse_url( home_url(), PHP_URL_HOST ),
	'action'   => $context['action'],
];

// Submit through the same signed browser workflow used by REST and native POST.
$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
$command = Browser::issue( $form );
$command['complete'] = $command['token'];
$count = count( $calls );
$assert( is_wp_error( Loader::submissions()->submit( $command, [ 1 => '' ], [], [ 2 => 'qa-token' ] ) ) && count( $calls ) === $count, 'Ordinary validation precedes provider HTTP' );
$command['website'] = 'bot';
$assert( is_wp_error( Loader::submissions()->submit( $command, [ 1 => 'yes' ], [], [ 2 => 'qa-token' ] ) ) && count( $calls ) === $count, 'Honeypot rejection precedes provider HTTP' );
$command['website'] = '';
$missing = Loader::submissions()->submit( $command, [ 1 => 'yes' ] );
$assert( is_wp_error( $missing ) && isset( $missing->get_error_data()['fields'][2] ), 'Missing CAPTCHA is a field error' );
$reply = new WP_Error( 'timeout', 'Private detail' );
$unavailable = Loader::submissions()->submit( $command, [ 1 => 'yes' ], [], [ 2 => 'qa-token' ] );
$assert( is_wp_error( $unavailable ) && 503 === $unavailable->get_error_data()['status'], 'Provider outage returns safe field feedback with retryable HTTP status' );
$reply = [
	'success'     => false,
	'hostname'    => wp_parse_url( home_url(), PHP_URL_HOST ),
	'action'      => $context['action'],
	'error-codes' => [ 'timeout-or-duplicate' ],
];
$spent = Loader::submissions()->submit( $command, [ 1 => 'yes' ], [], [ 2 => 'qa-token' ] );
$assert( is_wp_error( $spent ) && 422 === $spent->get_error_data()['status'], 'A token consumed before a lost response is rejected on reuse' );
global $wpdb;
$assert( count( $baseline_ids ) === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) ), 'Rejected attempts create no entries' );
$reply['success'] = true;
unset( $reply['error-codes'] );
$accepted = Loader::submissions()->submit( $command, [ 1 => 'yes' ], [], [ 2 => 'fresh-qa-token' ] );
$assert( ! is_wp_error( $accepted ) && $accepted['accepted'], 'Fresh verification after a spent token accepts the same submission attempt' );
$count = count( $calls );
$retry = Loader::submissions()->submit( $command, [ 1 => 'yes' ], [], [ 2 => 'spent-token' ] );
$assert( ! is_wp_error( $retry ) && $retry['accepted'] && count( $calls ) === $count, 'Accepted retry uses receipt without spending another token' );
$assert( is_wp_error( Loader::submissions()->submit( $command, [ 1 => 'changed' ], [], [ 2 => 'qa-token' ] ) ) && count( $calls ) === $count, 'Tampered accepted retry rejected before CAPTCHA' );
$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ), ARRAY_A );
$created = [];

foreach ( $rows as $row ) {
	if ( ! in_array( (string) $row['id'], $baseline_ids, true ) ) {
		$created[] = $row;
	}
}

$rows = $created;
$assert( 1 === count( $rows ) && ! str_contains( wp_json_encode( $rows ), 'qa-token' ), 'One entry, no CAPTCHA token persisted' );
$entry = $ok( API::get_entry( (int) $rows[0]['id'] ) );
$assert( ! isset( $entry['field_values'][2] ), 'Challenge absent from saved field values' );
$api_entry = $ok( API::create_entry( $form['id'], [ 1 => 'trusted' ], $form['version'] ) );
$assert( $count === count( $calls ), 'Protected entry API does not require visitor CAPTCHA' );
$ok( API::delete_entry( $api_entry['id'], $api_entry['version'] ) );
$ok( API::delete_entry( $entry['id'], $entry['version'] ) );
remove_filter( 'pre_http_request', $http, 10 );
update_option( 'logical_forms_captcha', $saved, false );
echo $checks . ' CAPTCHA PHP checks passed.';
