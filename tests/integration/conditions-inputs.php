<?php
/**
 * Add conditional enhanced/compound inputs only to the disposable choice fixture.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$form = API::get_form( $fixture['form_id'] );

if ( is_wp_error( $form ) || $form['title'] !== $fixture['title'] || ! str_starts_with( $fixture['title'], 'Choices QA ' ) ) {
	throw new RuntimeException( 'Fixture ownership mismatch.' );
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
$types = [ 'multiselect', 'checkboxes', 'name', 'address' ];

foreach ( $types as $type ) {
	$settings = [ 'label' => 'Conditional ' . $type ];

	if ( 'multiselect' === $type || 'checkboxes' === $type ) {
		$settings['defaults'] = [ 'first', 'second' ];
	}

	$result = API::add_field( $form['id'], [
		'type'              => $type,
		'settings'          => $settings,
		'conditional_logic' => $logic,
	], [], $form['version'] );

	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	$form = $result['form'];
	$fixture[ 'conditions_' . $type . '_id' ] = $result['field_id'];
}

$document = $form['definition'];
$number = $fixture['conditions_number_id'];
$document['layout']['rows'] = array_values( array_filter( $document['layout']['rows'], static function ( $row ) use ( $number ) {
	return ! in_array( 3, $row['fields'], true ) && ! in_array( $number, $row['fields'], true );
} ) );
$document['layout']['rows'][] = [
	'id'     => 'conditions_shared',
	'fields' => [ 3, $number ],
	'spans'  => [
		3       => 6,
		$number => 6,
	],
];
$result = API::update_form( $form['id'], [ 'definition' => $document ], $form['version'] );

if ( is_wp_error( $result ) ) {
	throw new RuntimeException( $result->get_error_message() );
}

file_put_contents( $path, wp_json_encode( $fixture ) );
echo "Conditional input fixtures ready; mail remains disabled.\n";
