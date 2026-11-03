<?php
/**
 * Real visitor storage, mode changes, internal validation and permissions.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Conditions;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Disposable form ownership mismatch.' );
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$entries = API::query_entries( [
	'form_id' => $form['id'],
	'include' => 'full'
] );
$seen = [];
$historical = null;
global $wpdb;

foreach ( $entries['items'] as $entry ) {
	$label = $entry['field_values'][3] ?? '';

	if ( 'Visibility PHP' === $label ) {
		$historical = $entry;
		continue;
	}

	if ( 'Visibility browser' !== $label && 'Visibility noJS' !== $label ) {
		continue;
	}

	$seen[ $label ] = true;
	$values = $entry['field_values'];
	$assert( 'private-default-token' === $values[5] && '' === $values[6] && is_array( $values[12] ), $label . ': forged Internal values cannot replace server defaults/native shapes' );
	$assert( 'campaign' === $values[4] && 'hidden@example.com' === $values[9] && 'Ada' === $values[10]['first'] && [ 'a', 'b' ] === $values[11] && ! isset( $values[8] ), $label . ': Hidden string/map/list values survive; inactive values do not' );
	$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND field_id=5 AND value_text=%s', Installer::index_table(), $entry['id'], 'private-default-token' ) );
	$assert( '1' === $count, $label . ': Internal status uses the existing text index once' );
}

$assert( 2 === count( $seen ) && null !== $historical, 'Both real browser modes and the existing PHP/API entry are present' );
$result = API::update_field( $form['id'], 5, [ 'settings' => [ 'visibility' => 'visible' ] ], $form['version'] );

if ( is_wp_error( $result ) ) {
	throw new RuntimeException( $result->get_error_message() );
}

$form = $result['form'];
$retained = API::get_entry( $historical['id'] );
$assert( $retained['field_values'] === $historical['field_values'] && $retained['version'] === $historical['version'], 'Changing visibility never cleans up historical data or advances an entry version' );
$result = API::update_field( $form['id'], 5, [ 'settings' => [ 'visibility' => 'internal' ] ], $form['version'] );

if ( is_wp_error( $result ) ) {
	throw new RuntimeException( $result->get_error_message() );
}

$form = $result['form'];
$registry = Loader::fields();
$bad = $historical['field_values'];
$bad[6] = 'not a number';
$assert( is_wp_error( FieldValues::prepare( $registry, $bad, $form, submission: true ) ), 'Internal skips visitor Required, never provider validation of nonempty server data' );
$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 8,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'x'
		],
	],
];
$internal_config = $form['definition']['fields'][5];
$internal_config['conditional_logic'] = $logic;
$internal = $registry->create( 5, $internal_config );
$target = $registry->create( 8, $form['definition']['fields'][8] );
$resolved = Conditions::resolve( [
	5 => $internal,
	8 => $target
], [
	5 => 'private-default-token',
	8 => 'x'
], $form );
$assert( ! is_wp_error( $resolved ) && $resolved['visibility'][5] && ! $resolved['visibility'][8], 'Saved Internal target rules are retained but inactive, without a browser dependency cycle' );
$user = get_current_user_id();

try {
	wp_set_current_user( 0 );
	$assert( is_wp_error( API::get_entry( $historical['id'] ) ) && is_wp_error( API::update_entry( $historical['id'], [ 'field_values' => [ 5 => 'reviewed' ] ], $historical['version'], $form['version'] ) ), 'Internal values remain behind the existing Entry API permissions' );
} finally {
	wp_set_current_user( $user );
}

file_put_contents( LFORMS_PATH . 'artifacts/field-visibility/storage.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " field visibility storage/edge checks passed.\n";
