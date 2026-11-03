<?php
/**
 * Verify text placement settings and real PHP DOM order without database writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use LogicalForms\Forms\Settings;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$assert = static function ( $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$create = static function ( string $type, array $settings = [] ) {
	return Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => $settings,
	] );
};
$dom = static function ( string $html ): DOMXPath {
	$document = new DOMDocument();
	@$document->loadHTML( '<?xml encoding="UTF-8">' . $html );
	return new DOMXPath( $document );
};
$before = static function ( DOMXPath $xpath, string $a, string $b ): bool {
	$left = $xpath->query( $a )->item( 0 );
	$right = $xpath->query( $b )->item( 0 );

	if ( ! $left || ! $right ) {
		return false;
	}

	foreach ( $xpath->query( 'following::*', $left ) as $node ) {
		if ( $node->isSameNode( $right ) ) {
			return true;
		}
	}

	return false;
};
$defaults = Settings::defaults();
$assert( 'above' === $defaults['description_position'] && 'above' === $defaults['validation_position'] && 'above' === $defaults['sub_label_position'], 'Form defaults above' );
$assert( is_wp_error( Settings::prepare( [ 'description_position' => 'sideways' ] ) ), 'Invalid form placement rejected' );
$assert( is_wp_error( $create( 'text', [ 'validation_position' => 'sideways' ] ) ), 'Invalid field placement rejected' );
$kinds = [ 'description', 'validation' ];
$positions = [ 'above', 'below' ];

foreach ( $positions as $position ) {
	$form = [
		'definition' => [
			'settings' => [
				'description_position' => $position,
				'validation_position'  => $position,
				'sub_label_position'   => $position,
			],
		],
	];
	$context = [
		'id_prefix' => 'placement',
		'form'      => $form,
		'error'     => 'Correct this field',
	];
	$field = $create( 'text', [ 'help' => 'Instructions' ] );
	$xpath = $dom( $field->render( '', $context ) );

	foreach ( $kinds as $kind ) {
		$message = 'description' === $kind ? 'description' : 'error';
		$a = '//*[@id="placement-1-' . $message . '"]';
		$b = '//*[@id="placement-1"]';
		$assert( 'above' === $position ? $before( $xpath, $a, $b ) : $before( $xpath, $b, $a ), $kind . ' inherited DOM order ' . $position );
	}

	$assert( 'placement-1-description placement-1-error' === $xpath->query( '//*[@id="placement-1"]' )->item( 0 )->getAttribute( 'aria-describedby' ), 'Associations retained ' . $position );
	$override = 'above' === $position ? 'below' : 'above';
	$field = $create( 'text', [
		'help'                 => 'Instructions',
		'description_position' => $override,
		'validation_position'  => $override,
	] );
	$xpath = $dom( $field->render( '', $context ) );
	$assert( 'above' === $override ? $before( $xpath, '//*[@id="placement-1-error"]', '//*[@id="placement-1"]' ) : $before( $xpath, '//*[@id="placement-1"]', '//*[@id="placement-1-error"]' ), 'Explicit field overrides form ' . $override );
	$compound_types = [ 'name', 'address' ];

	foreach ( $compound_types as $type ) {
		$prototype = $create( $type );
		$inputs = $prototype->get_setting( 'inputs' );
		$key = $inputs[0]['key'];
		$inputs[0]['description'] = 'Component instructions';
		$field = $create( $type, [ 'inputs' => $inputs ] );
		$context['input_errors'] = [ $key => [ 'message' => 'Component error' ] ];
		$xpath = $dom( $field->render( $field->empty_value(), $context ) );
		$id = 'placement-1-' . $key;
		$control = '//*[@id="' . $id . '"]';
		$label = '//label[@for="' . $id . '"]';
		$description = '//*[@id="' . $id . '-description"]';
		$error = '//*[@id="' . $id . '-error"]';
		$assert( 'above' === $position ? $before( $xpath, $label, $control ) : $before( $xpath, $control, $label ), $type . ' label ' . $position );
		$assert( 'above' === $position ? $before( $xpath, $description, $control ) : $before( $xpath, $control, $description ), $type . ' description ' . $position );
		$assert( 'above' === $position ? $before( $xpath, $error, $control ) : $before( $xpath, $control, $error ), $type . ' error ' . $position );
	}

	unset( $context['input_errors'] );
	$field = $create( 'time', [
		'hour_label'         => 'Hours',
		'sub_label_position' => 'inherit',
	] );
	$xpath = $dom( $field->render( '', $context ) );
	$assert( 'above' === $position ? $before( $xpath, '//*[@id="placement-1-hour-caption"]', '//*[@id="placement-1-hour"]' ) : $before( $xpath, '//*[@id="placement-1-hour"]', '//*[@id="placement-1-hour-caption"]' ), 'Time explicit inheritance ' . $position );
}

$time = $create( 'time', [ 'hour_label' => 'HH' ] );
$assert( 'below' === $time->get_text_position( 'sub_label' ), 'Time provider keeps below default' );
$date = $create( 'date', [ 'input_style' => 'dropdowns' ] );
$assert( ! isset( $date->get_settings_fields()['sub_label_position'] ), 'Date has no irrelevant sub-label placement' );
$assert( ! str_contains( $date->render( '' ), 'temporal-sub-label' ), 'Date dropdown prompts unchanged' );
$types = [ 'hidden', 'content', 'section', 'page_break' ];

foreach ( $types as $type ) {
	$assert( ! isset( $create( $type )->get_settings_fields()['description_position'] ), $type . ' excludes irrelevant placement controls' );
}

echo $checks . " text placement PHP checks passed.\n";
