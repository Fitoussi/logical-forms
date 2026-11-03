<?php
/**
 * Numeric component providers, hooks and mixed structured entry updates.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;
use LogicalForms\Fields\Number;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Exercise the same numeric projection contract for a named extension component.
 */
class LogicalFormsNumberComponent extends Number {

	/**
	 * Fixture-only field identity.
	 *
	 * @var string
	 */
	protected string $type = 'number_component_qa';

	/**
	 * Name the numeric component without changing its value or kind.
	 *
	 * @param string $value Canonical value.
	 *
	 * @return array Query descriptors.
	 */
	public function get_query_values( $value ) {
		$rows = parent::get_query_values( $value );
		$rows[0]['component'] = 'amount';
		return $rows;
	}

}

/**
 * Observe public hooks without sending mail or writing a different value.
 */
class LogicalFormsNumberHooks {

	/**
	 * Retain the observed canonical numeric value.
	 *
	 * @var string
	 */
	public static string $seen = '';

	/**
	 * Apply an additional business restriction to Number values.
	 *
	 * @param bool $valid Prior outcome.
	 * @param mixed $value Canonical value.
	 * @param array $field Configured field array.
	 *
	 * @return true|WP_Error Additional validation outcome.
	 */
	public static function validate( bool $valid, $value, array $field ) {
		if ( 'number' === $field['type'] ) {
			self::$seen = $value;

			if ( '13' === $value ) {
				return new WP_Error( 'number_business', 'This quantity is unavailable.' );
			}
		}

		return $valid;
	}

	/**
	 * Extend Number markup through the existing attribute hook.
	 *
	 * @param array $attributes Native attributes.
	 *
	 * @return array Extended attributes.
	 */
	public static function attributes( array $attributes ): array {
		$attributes['data-number-extension'] = 'yes';
		return $attributes;
	}

}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$registry = Loader::fields();
$field = $ok( $registry->create( 12, [ 'type' => 'number' ] ) );
add_filter( 'logical_forms_field_validation', [ LogicalFormsNumberHooks::class, 'validate' ], 10, 3 );
$assert( ! is_wp_error( $field->process( '0012.500' ) ) && '12.5' === LogicalFormsNumberHooks::$seen, 'Shared validation hooks observe the canonical numeric string' );
$assert( 'number_business' === $field->process( '13' )->get_error_code(), 'Shared hooks can add Number business validation' );
remove_filter( 'logical_forms_field_validation', [ LogicalFormsNumberHooks::class, 'validate' ] );
add_filter( 'logical_forms_field_attributes', [ LogicalFormsNumberHooks::class, 'attributes' ] );
$assert( str_contains( $field->render( '0' ), 'data-number-extension="yes"' ), 'Existing field attribute hooks extend Number markup' );
remove_filter( 'logical_forms_field_attributes', [ LogicalFormsNumberHooks::class, 'attributes' ] );
$ok( $registry->register( new LogicalFormsNumberComponent() ) );
$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$ids = [];
$types = [ 'name', 'address', 'number_component_qa' ];

foreach ( $types as $type ) {
	$added = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
	$form = $added['form'];
	$ids[ $type ] = $added['field_id'];
}

$number_id = $fixture['number_id'];
$values = [
	1                           => 'design',
	2                           => '0',
	3                           => 'Mixed numeric QA',
	$number_id                  => '1.2',
	$ids['name']                => [
		'first' => 'Ada',
		'last'  => 'Lovelace'
	],
	$ids['address']             => [
		'city'    => 'Boston',
		'country' => 'us'
	],
	$ids['number_component_qa'] => '10.5',
];
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
global $wpdb;
$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id=%d AND field_id<>%d ORDER BY id', Installer::index_table(), $entry['id'], $number_id ), ARRAY_A );
$changed = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $number_id => '2.2' ] ], $entry['version'], $form['version'] ) );
$after = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE entry_id=%d AND field_id<>%d ORDER BY id', Installer::index_table(), $entry['id'], $number_id ), ARRAY_A );
$assert( $rows === $after && $changed['field_values'][ $ids['name'] ] === $entry['field_values'][ $ids['name'] ] && $changed['field_values'][ $ids['address'] ] === $entry['field_values'][ $ids['address'] ], 'Editing Number preserves unrelated scalar, choice and structured values/index rows exactly' );
$changed = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $ids['name'] => [ 'first' => 'Grace' ] ] ], $changed['version'], $form['version'] ) );
$assert( '2.2' === $changed['field_values'][ $number_id ] && '2.200000000000000000000000000000' === $wpdb->get_var( $wpdb->prepare( 'SELECT value_number FROM %i WHERE entry_id=%d AND field_id=%d', Installer::index_table(), $entry['id'], $number_id ) ), 'Editing a structured value retains the untouched numeric projection' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'     => $ids['number_component_qa'],
				'component' => 'amount',
				'type'      => 'number',
				'compare'   => '>',
				'value'     => '10'
			],
		],
	],
] ) );
$assert( 1 === $query['total'], 'Extensions can project and query named numeric components through the shared API' );
$user = get_current_user_id();
wp_set_current_user( 0 );
try {
	$assert( is_wp_error( API::query_entries( [ 'form_id' => $form['id'] ] ) ) && is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ $number_id => '3.2' ] ], $changed['version'], $form['version'] ) ), 'Anonymous callers cannot query or edit numeric entries' );
} finally {
	wp_set_current_user( $user );
}

$assert( true === API::delete_entry( $entry['id'], $changed['version'] ), 'Mixed numeric/structured entry deletion uses the existing guarded API' );
$deleted = $ok( API::delete_field( $form['id'], $ids['number_component_qa'], $form['version'] ) );
$assert( ! isset( $deleted['form']['definition']['fields'][ $ids['number_component_qa'] ] ), 'Fixture extension is removed without leaving an unavailable provider on the test form' );
file_put_contents( LFORMS_PATH . 'artifacts/number-field/extensions.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Number extension/mixed-value checks passed.\n";
