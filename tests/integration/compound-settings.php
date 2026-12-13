<?php
/**
 * Verify native PHP sub-input settings and presentation extension points.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use LogicalForms\Fields\Name;
use LogicalForms\Admin\Dashboard\UI\Controls;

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
$declarations = static function ( $settings, $field, $input ) {
	if ( 'first' === $input['key'] ) {
		$settings['placeholder']['description'] = 'Added by a PHP extension.';
		$settings['placeholder']['attributes']['data-extension-probe'] = 'retained';
	}

	return $settings;
};
$output = static function ( $html, $field, $input, $key ) {
	if ( 'first' === $input['key'] && 'placeholder' === $key ) {
		$html .= '<span data-extension-output>Custom PHP output</span>';
	}

	return $html;
};
$countries = static function () {
	return [
		'us' => 'United States',
		'ca' => 'Canada',
	];
};
add_filter( 'logical_forms_compound_input_settings', $declarations, 10, 3 );
add_filter( 'logical_forms_compound_input_setting_html', $output, 10, 4 );
add_filter( 'logical_forms_address_countries', $countries );
$types = [
	'name'    => 3,
	'address' => 6,
];

try {
	foreach ( $types as $type => $count ) {
		$field = Loader::fields()->create( 101, [ 'type' => $type ] );
		$assert( ! is_wp_error( $field ), $type . ' configured field is available' );
		$ui = new Controls(
			[
				'prefix'   => LFORMS_SLUG,
				'instance' => 'compound-qa-' . $type,
			]
		);
		ob_start();
		$field->render_builder_settings( $ui );
		$html = ob_get_clean();
		file_put_contents( LFORMS_PATH . 'artifacts/compound-settings/' . $type . '-settings.html', $html );
		$assert( substr_count( $html, 'data-' . $type . '-input-row=' ) === $count, $type . ' rows exist in PHP output before JavaScript runs' );
		$assert( substr_count( $html, 'data-' . $type . '-input-setting=' ) === $count * 5, $type . ' renders all five controls per input through PHP' );
		$assert( str_contains( $html, 'logical-forms-settings-field--textarea' ) && str_contains( $html, 'logical-forms-config-check' ), $type . ' uses shared textarea and checkbox markup' );
		$assert( substr_count( $html, 'data-setting-key="inputs"' ) === 1 && ! str_contains( $html, 'name="settings[101][inputs][' ), $type . ' retains one JSON transport independent of editor control names' );
		$assert( str_contains( $html, 'data-' . $type . '-input-title' ) && str_contains( $html, 'logical-forms-icon-settings' ), $type . ' retains expandable row chrome and settings icons' );

		if ( 'name' === $type ) {
			$assert( substr_count( $html, 'data-name-input-handle ' ) === 3, 'Name keeps three drag handles' );
			$assert( str_contains( $html, 'Added by a PHP extension.' ) && str_contains( $html, 'data-extension-probe="retained"' ) && str_contains( $html, 'data-extension-output' ), 'PHP declaration and output filters customize nested controls' );
		} else {
			$assert( ! str_contains( $html, 'data-address-input-handle' ), 'Address remains fixed order without handles' );
			$assert( str_contains( $html, 'country Default value' ) && str_contains( $html, '>United States</option>' ) && str_contains( $html, '>Canada</option>' ), 'Country defaults use the PHP-filtered effective catalog' );
		}
	}

	$inputs = Name::input_defaults();
	$inputs[0]['placeholder'] = '"><script>alert(1)</script>';
	$field = new Name( 102 );
	$args = [
		'id'         => 'compound-escape',
		'name'       => 'settings[102][inputs]',
		'label'      => 'Name inputs',
		'value'      => $inputs,
		'error'      => '',
		'attributes' => [],
	];
	$html = Name::render_inputs_setting( $args, [], [ 'ui' => $ui ] );
	$assert( ! str_contains( $html, '<script>' ) && str_contains( $html, '&lt;script&gt;' ), 'Raw editor values remain escaped by the shared UI' );
} finally {
	remove_filter( 'logical_forms_compound_input_settings', $declarations, 10 );
	remove_filter( 'logical_forms_compound_input_setting_html', $output, 10 );
	remove_filter( 'logical_forms_address_countries', $countries );
}

file_put_contents( LFORMS_PATH . 'artifacts/compound-settings/integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " PHP compound-settings checks passed.\n";
