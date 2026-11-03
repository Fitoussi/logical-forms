<?php
/**
 * Name input settings normalize text while retaining native validation.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Fields\Name;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$inputs = Name::input_defaults();
$inputs[0]['label'] = ' First name ';
$inputs[0]['placeholder'] = 'Enter your name ';
$inputs[0]['default'] = ' Ada ';
$inputs[0]['description'] = " A description\nwith another line. ";
$field = Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $inputs ]
] );
$assert( ! is_wp_error( $field ), 'Ordinary whitespace in nested text settings normalizes instead of failing validation' );
$saved = $field->get_setting( 'inputs' );
$assert( 'First name' === $saved[0]['label'] && 'Enter your name' === $saved[0]['placeholder'] && 'Ada' === $saved[0]['default'], 'Single-line input settings use the same text normalization as ordinary field settings' );
$assert( "A description\nwith another line." === $saved[0]['description'], 'Description normalization preserves intentional line breaks' );
$inputs[0]['placeholder'] = '<b>Given name</b> ';
$field = Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $inputs ]
] );
$assert( ! is_wp_error( $field ) && 'Given name' === $field->get_setting( 'inputs' )[0]['placeholder'], 'Text normalization removes markup without a generic settings warning' );
$bad = $inputs;
$bad[0]['placeholder'] = [];
$assert( is_wp_error( Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $bad ]
] ) ), 'Normalization does not coerce invalid nested text types' );
$bad = $inputs;
$bad[0]['required'] = '1';
$assert( is_wp_error( Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $bad ]
] ) ), 'Required flags still need native booleans' );
$bad = $inputs;
$bad[0]['label'] = '   ';
$assert( is_wp_error( Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $bad ]
] ) ), 'A genuinely empty normalized label remains invalid' );
$bad = $inputs;
$bad[0]['placeholder'] = str_repeat( 'é', 256 );
$assert( is_wp_error( Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $bad ]
] ) ), 'Input text length limits remain enforced after normalization' );
$bad = $inputs;

foreach ( $bad as &$input ) {
	$input['enabled'] = false;
}

unset( $input );
$assert( is_wp_error( Loader::fields()->create( 1, [
	'type'     => 'name',
	'settings' => [ 'inputs' => $bad ]
] ) ), 'Name still requires at least one enabled input' );
file_put_contents( LFORMS_PATH . 'artifacts/name-field/settings-integration.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Name settings checks passed.\n";
