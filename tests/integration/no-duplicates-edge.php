<?php
/**
 * Check scope, masks, applicability and side effects using a second owned form.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/no-duplicates/fixture.json';
$fixture = json_decode( file_get_contents( $path ), true );
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$assert = static function ( $condition, $label ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$form = $ok( API::create_form( [
	'title'  => 'No duplicates edge QA',
	'status' => 'active'
] ) );
$fixture['extra_forms'][] = $form['id'];
file_put_contents( $path, wp_json_encode( $fixture ) );
$fields = [
	[
		'type'     => 'text',
		'settings' => [ 'unique' => true ]
	],
	[
		'type'     => 'text',
		'settings' => [
			'unique'     => true,
			'input_mask' => '99-99'
		]
	],
	[
		'type'     => 'phone',
		'settings' => [
			'unique' => true,
			'format' => 'international'
		]
	],
	[
		'type'     => 'text',
		'settings' => [ 'unique' => true ]
	],
];

foreach ( $fields as $field ) {
	$result = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) );
	$form = $result['form'];
}

$ok( API::create_entry( $form['id'], [
	1 => 'Café',
	4 => 'Café'
], $form['version'] ) );
$assert( true, 'Same value is allowed in different fields and different forms' );
$ok( API::create_entry( $form['id'], [ 2 => '01-02' ], $form['version'] ) );
$masked = API::create_entry( $form['id'], [ 2 => '01-02' ], $form['version'] );
$assert( is_wp_error( $masked ) && 'logical_forms_duplicate_value' === $masked->get_error_code(), 'Formatted mask value reserves its canonical presentation' );
$invalid = API::create_entry( $form['id'], [ 2 => '0102' ], $form['version'] );
$assert( is_wp_error( $invalid ) && 'logical_forms_entry_validation' === $invalid->get_error_code(), 'Provider syntax validation precedes uniqueness' );
$ok( API::create_entry( $form['id'], [ 3 => '+44 20 7123 4567 ext 9' ], $form['version'] ) );
$phone = API::create_entry( $form['id'], [ 3 => '44 (20) 7123-4567 x9' ], $form['version'] );
$assert( is_wp_error( $phone ) && 'logical_forms_duplicate_value' === $phone->get_error_code(), 'International punctuation ignored with extension preserved' );
$ok( API::create_entry( $form['id'], [ 3 => '20 7123 4567 ext 9' ], $form['version'] ) );
$ok( API::create_entry( $form['id'], [ 3 => '+44 20 7123 4567 ext 10' ], $form['version'] ) );
$assert( true, 'International country digits are not guessed and extensions stay distinct' );
$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'show'
		],
	],
];
$result = $ok( API::update_field( $form['id'], 4, [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$definition = $form['definition'];
$definition['actions']['items'][2]['enabled'] = false;
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$submit = static function ( array $values ) use ( &$form, $ok ) {
	$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	return Loader::submissions()->submit( $request, $values );
};
$ok( $submit( [ 4 => 'Café' ] ) );
$ok( $submit( [ 4 => 'Café' ] ) );
$assert( true, 'Conditionally inactive unique values are omitted' );
$logic['enabled'] = false;
$result = $ok( API::update_field( $form['id'], 4, [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$result = $ok( API::update_field( $form['id'], 4, [
	'settings' => [
		'visibility' => 'internal',
		'default'    => 'server-owned'
	],
], $form['version'] ) );
$form = $result['form'];
$ok( $submit( [ 4 => 'forged-one' ] ) );

global $wpdb;
$snapshot = static function () use ( $wpdb, &$form ) {
	$rows = [];

	foreach ( Installer::tables() as $table ) {
		$column = Installer::table() === $table ? 'id' : 'form_id';
		$rows[ $table ] = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE %i=%d ORDER BY id', $table, $column, $form['id'] ), ARRAY_A );
	}

	return $rows;
};
$before = $snapshot();
$planned = 0;
$mail = 0;
add_filter( 'logical_forms_action_should_run', static function ( $run ) use ( &$planned ) {
	++$planned;
	return $run;
} );
add_filter( 'pre_wp_mail', static function ( $result ) use ( &$mail ) {
	++$mail;
	return true;
} );
$failure = $submit( [ 4 => 'forged-two' ] );
$assert( is_wp_error( $failure ) && 'logical_forms_duplicate_value' === $failure->get_error_code() && isset( $failure->get_error_data()['fields'][4] ), 'Internal checks the server default, not forged visitor input' );
$assert( $before === $snapshot() && 0 === $planned && 0 === $mail, 'Failed uniqueness writes no entry/index/task, plans no actions and sends no mail' );
$trusted = API::create_entry( $form['id'], [ 4 => 'server-owned' ], $form['version'] );
$assert( is_wp_error( $trusted ) && 'logical_forms_duplicate_value' === $trusted->get_error_code(), 'Trusted API values on Internal fields remain checked' );
$calls = 0;
$filter = static function ( $duplicate, $field, $value, $context_form, $entry_id, $is_test ) use ( &$calls, $assert, &$form ) {
	++$calls;
	$assert( $field->get_id() === 1 && 'CAFE' === $value && $context_form['id'] === $form['id'] && 0 === $entry_id && false === $is_test, 'Duplicate filter receives the configured context' );
	return false;
};
add_filter( 'logical_forms_field_is_duplicate', $filter, 10, 6 );
$ok( API::create_entry( $form['id'], [ 1 => 'CAFE' ], $form['version'] ) );
remove_filter( 'logical_forms_field_is_duplicate', $filter, 10 );
$assert( 1 === $calls, 'Provider result hook can deliberately override matching' );
file_put_contents( LFORMS_PATH . '.cache/no-duplicates/edge-result.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' additional uniqueness checks passed.';
