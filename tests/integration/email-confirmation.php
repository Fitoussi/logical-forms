<?php
/**
 * Email confirmation transport, configured fields, API writes and visitor retries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$registry = Loader::fields();
$off = $ok( $registry->create( 4, [ 'type' => 'email' ] ) );
$on = $ok( $registry->create( 4, [
	'type'     => 'email',
	'settings' => [
		'confirmation'             => true,
		'confirmation_label'       => 'Repeat & email',
		'confirmation_placeholder' => 'Again "please"',
		'default'                  => 'default@example.com',
	],
] ) );
$assert( false === $off->get_setting( 'confirmation' ), 'Confirmation is opt-in with existing Email defaults unchanged' );
$assert( ! str_contains( $off->render( '', [ 'id_prefix' => 'email-qa' ] ), 'data-email-confirmation' ), 'Disabled confirmation adds no frontend repeat input' );
$builder = $off->render( '', [
	'id_prefix' => 'email-qa',
	'surface'   => 'builder_preview'
] );
$assert( str_contains( $builder, 'logical-forms-email-confirmation" hidden' ), 'Builder retains an inert hidden scaffold for local toggles' );
$html = $on->render( '', [
	'id_prefix' => 'email-qa',
	'initial'   => true
] );
$assert( str_contains( $html, 'logical_forms[fields][4]' ) && str_contains( $html, 'logical_forms[confirmations][4]' ), 'Primary and browser-only repeat have separate names under one field identity' );
$assert( str_contains( $html, 'Repeat &amp; email' ) && str_contains( $html, 'Again &quot;please&quot;' ), 'Confirmation labels and placeholders are escaped' );
$assert( 1 === substr_count( $html, 'value="default@example.com"' ) && str_contains( $html, 'value=""' ), 'Primary defaults never prefill the confirmation input' );
$assert( [] === $on->get_inputs(), 'Repeated email is not a stored compound input or conditional source' );
$pairs = [
	[ '', null, true ],
	[ '', '', true ],
	[ 'a@example.com', ' a@example.com ', true ],
	[ 'A@example.com', 'A@example.com', true ],
	[ 'A@example.com', 'a@example.com', false ],
	[ 'a@example.com', null, false ],
	[ 'a@example.com', '', false ],
	[ '', 'a@example.com', false ],
	[ 'a@example.com', [], false ],
];

foreach ( $pairs as $index => $pair ) {
	$assert( ( true === $on->validate_confirmation( $pair[0], $pair[1] ) ) === $pair[2], 'PHP trim/case/blank/shape policy #' . $index );
}

$assert( ! is_wp_error( $on->process( ' a@example.com ' ) ) && is_wp_error( $on->process( 'invalid' ) ), 'Ordinary Field processing retains one validated email string' );
$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Disposable form ownership mismatch.' );
}

$declarations = [
	[
		'type'     => 'email',
		'settings' => [
			'confirmation' => true,
			'required'     => true
		],
	],
	[
		'type'     => 'email',
		'settings' => [
			'confirmation' => true,
			'label'        => 'Optional email',
			'default'      => 'default@example.com'
		],
	],
	[
		'type'     => 'email',
		'settings' => [
			'confirmation' => true,
			'required'     => true,
			'label'        => 'Conditional email'
		],
	],
];

foreach ( $declarations as $declaration ) {
	$result = $ok( API::add_field( $form['id'], $declaration, [], $form['version'] ) );
	$form = $result['form'];
}

$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'design',
		],
	],
];
$result = $ok( API::update_field( $form['id'], 6, [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$fixture['email_id'] = 4;
$fixture['email_optional_id'] = 5;
$fixture['email_conditional_id'] = 6;
file_put_contents( $path, wp_json_encode( $fixture ) );
$values = [
	1 => 'support',
	2 => '0',
	3 => 'Email PHP',
	4 => 'a@example.com',
	5 => ''
];
$repeated = [
	4 => ' a@example.com ',
	5 => '',
	6 => 'forged mismatch'
];
$prepared = $ok( FieldValues::prepare( $registry, $values, $form, submission: true, confirmations: $repeated ) );
$assert( 'a@example.com' === $prepared['field_values'][4] && ! isset( $prepared['field_values'][6] ), 'Submission preparation validates matching email and prunes hidden email despite a forged repeat' );
$assert( ! isset( $prepared['field_values']['confirmations'] ) && count( $prepared['values'][4] ) === 1, 'Repeat values produce no canonical or query projection' );
$missing = FieldValues::prepare( $registry, $values, $form, submission: true );
$assert( 'logical_forms_email_confirmation' === $missing->get_error_data()['fields'][4]['code'], 'Missing confirmation fails PHP even when JavaScript is bypassed' );
$bad_primary = $values;
$bad_primary[4] = 'invalid';
$invalid = FieldValues::prepare( $registry, $bad_primary, $form, submission: true, confirmations: [ 4 => 'invalid' ] );
$assert( 'logical_forms_email_invalid' === $invalid->get_error_data()['fields'][4]['code'], 'Matching malformed addresses still fail normal Email validation first' );
$bad_primary[4] = '';
$invalid = FieldValues::prepare( $registry, $bad_primary, $form, submission: true, confirmations: [] );
$assert( isset( $invalid->get_error_data()['fields'][4] ), 'Required primary validation remains authoritative' );
$api_values = $values;
$api_values[6] = 'hidden-api@example.com';
$entry = $ok( API::create_entry( $form['id'], $api_values, $form['version'] ) );
$assert( 'a@example.com' === $entry['field_values'][4] && is_string( $entry['field_values'][4] ), 'Privileged entry creation requires only a single email even with confirmation enabled' );
$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 4 => 'updated@example.com' ] ], $entry['version'], $form['version'] ) );
$assert( 'updated@example.com' === $entry['field_values'][4], 'Partial Entry API editing also accepts only one validated address' );
$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 4 => 'stale@example.com' ] ], $entry['version'] - 1, $form['version'] ) ), 'Email editing preserves optimistic entry versions' );
$cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'e', 64 );

try {
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$workflow = Loader::submissions();
	$failure = $workflow->submit( $request, $values, [ 4 => 'wrong@example.com' ] );
	$assert( is_wp_error( $failure ) && 422 === $failure->get_error_data()['status'], 'Real visitor workflow rejects mismatches before persistence' );
	$assert( is_wp_error( $workflow->submit( $request, $values, [ 4 => [] ] ) ), 'Malformed confirmation transport is rejected' );
	$accepted = $ok( $workflow->submit( $request, $values, $repeated ) );
	$assert( isset( $accepted['confirmation'] ), 'Corrected repeat can retry the same rejected attempt successfully' );
	$ok( $workflow->submit( $request, $values, $repeated ) );
	$changed = $repeated;
	$changed[4] = 'different@example.com';
	$assert( is_wp_error( $workflow->submit( $request, $values, $changed ) ), 'Accepted attempt fingerprint includes the repeated input' );
	$entries = $ok( API::query_entries( [
		'form_id' => $form['id'],
		'include' => 'full'
	] ) );
	$assert( 2 === $entries['total'], 'Identical accepted replay creates no duplicate entry' );
	global $wpdb;
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', LogicalForms\Actions\RunStorage::table(), $form['id'] ) ), 'Rejected attempts and disabled fixture notifications create no background email jobs' );
	$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE form_id=%d ORDER BY id DESC LIMIT 1', Installer::entries_table(), $form['id'] ) );
	$assert( ! str_contains( $raw, 'confirmations' ) && ! str_contains( $raw, 'forged' ) && is_string( json_decode( $raw, true )[4] ), 'Durable JSON stores only the primary address, with no repeated or hidden values' );
} finally {
	if ( null === $cookie ) {
		unset( $_COOKIE[ Browser::COOKIE ] );
	} else {
		$_COOKIE[ Browser::COOKIE ] = $cookie;
	}
}

file_put_contents( LFORMS_PATH . 'artifacts/email-confirmation/integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Email confirmation integration checks passed.\n";
