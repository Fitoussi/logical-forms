<?php
/**
 * Check real browser values, numeric indices, output hooks and field cleanup.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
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
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $fixture['title'] === $form['title'], 'Owned fixture checked before entry/storage work' );
$ids = $fixture['basic_fields'];
$entries = $ok( API::query_entries( [
	'form_id'  => $form['id'],
	'include'  => 'full',
	'per_page' => 100
] ) );
$ratings = [];
$sliders = [];

foreach ( $entries['items'] as $entry ) {
	$values = $entry['field_values'];
	$assert( ! isset( $values[ $ids['section'] ] ) && true === $values[ $ids['consent'] ]['accepted'], 'Browser entry omits Section and stores explicit acceptance' );
	$ratings[] = $values[ $ids['rating'] ];
	$sliders[] = $values[ $ids['slider'] ];
}

$assert( in_array( '4', $ratings, true ) && in_array( '2', $ratings, true ), 'Real JS/no-JS submissions stored the chosen ratings' );
$assert( in_array( '0.5', $sliders, true ) && in_array( '1.5', $sliders, true ), 'Real JS/no-JS submissions stored exact decimal slider values' );
global $wpdb;
$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], $ids['section'] ) );
$assert( '0' === $count, 'Section creates no index rows' );
$numeric_ids = [ $ids['slider'], $ids['rating'] ];

foreach ( $numeric_ids as $field_id ) {
	$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d AND value_number IS NOT NULL', Installer::index_table(), $form['id'], $field_id ) );
	$assert( (int) $count === count( $entries['items'] ), 'Every numeric browser value receives a typed index projection' );
}

$entry = $entries['items'][0];
$email = new LogicalForms\Actions\Providers\Email( $form['definition']['actions']['items'][2] );
$payload = $ok( $email->prepare( $entry, $form ) );
$assert( ! str_contains( $payload['message'], 'Your details' ) && str_contains( $payload['message'], 'Accepted' ) && str_contains( $payload['message'], 'Experience rating' ), 'Notification aggregates omit Section and format acceptance/numbers without sending mail' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => $ids['rating'],
				'type'    => 'number',
				'compare' => '>=',
				'value'   => '4',
			],
		],
	],
] ) );
$assert( $query['total'] > 0, 'Rating supports existing numeric entry searches' );
$seen = [];
$validation = static function ( $valid, $value, $field, $current_form, $context ) use ( &$seen ) {
	$seen[] = [ $value, $field['type'], $context['operation'] ?? '' ];
	return $valid;
};
add_filter( 'logical_forms_field_validation', $validation, 10, 5 );
try {
	$field = $ok( Loader::fields()->create( $ids['rating'], $form['definition']['fields'][ $ids['rating'] ] ) );
	$ok( $field->process( '3', $form, [
		'operation' => 'qa',
		'field_id'  => $ids['rating']
	] ) );
} finally {
	remove_filter( 'logical_forms_field_validation', $validation, 10 );
}
$assert( [ [ '3', 'rating', 'qa' ] ] === $seen, 'Shared validation filters receive the canonical value, configured field and context' );
$marker = static function ( $html, $field ) {
	return 'rating' === $field['type'] ? $html . '<!-- qa-rating -->' : $html;
};
add_filter( 'logical_forms_field_markup', $marker, 10, 2 );
try {
	$markup = $ok( $field->render( '3', [ 'id_prefix' => 'logical-forms-qa' ] ) );
} finally {
	remove_filter( 'logical_forms_field_markup', $marker, 10 );
}
$assert( str_contains( $markup, '<!-- qa-rating -->' ), 'Existing rendering hooks apply without a parallel provider pipeline' );
$error = API::delete_field( $form['id'], $ids['rating'], $form['version'] );
$assert( is_wp_error( $error ) && 'logical_forms_field_deletion_confirmation' === $error->get_error_code(), 'Stored Rating deletion uses the existing confirmation contract' );
$result = $ok( API::delete_field( $form['id'], $ids['rating'], $form['version'], [ 'confirm_delete_fields' => [ $ids['rating'] ] ] ) );
$entries = $ok( API::query_entries( [
	'form_id'  => $form['id'],
	'include'  => 'full',
	'per_page' => 100
] ) );

foreach ( $entries['items'] as $entry ) {
	$assert( ! array_key_exists( $ids['rating'], $entry['field_values'] ), 'Confirmed field deletion removes stored Rating values' );
}

$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND field_id=%d', Installer::index_table(), $form['id'], $ids['rating'] ) );
$assert( '0' === $count, 'Confirmed Rating deletion removes numeric search rows' );
file_put_contents( LFORMS_PATH . 'artifacts/basic-field-batch/storage.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " basic-field storage checks passed.\n";
