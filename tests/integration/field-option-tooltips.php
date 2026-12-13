<?php
/**
 * Verify builder-only help presentation without changing definitions or values.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ui = new Controls( [
	'prefix'   => LFORMS_SLUG,
	'instance' => 'field-help-test'
] );
$registry = Loader::fields();
$definitions = $registry->definitions();

foreach ( $definitions as $type => $definition ) {
	$field = $registry->create( 12, [ 'type' => $type ] );
	$assert( ! is_wp_error( $field ), $type . ' prepares normally' );
	$before = $field->to_array();
	ob_start();
	$field->render_builder_settings( $ui );
	$html = ob_get_clean();
	$assert( ! str_contains( $html, 'class="logical-forms-config-help"' ), $type . ' has no inline setting descriptions' );
	$assert( $before === $field->to_array(), $type . ' retains its configured values after rendering' );
	$assert( ! array_filter( array_column( $definition['settings'], 'description' ) ), $type . ' declares optional help explicitly as tooltip metadata' );

	if ( 'address' === $type ) {
		$assert( str_contains( $html, 'Leave empty to allow all countries and territories.' ) && str_contains( $html, 'aria-label="Help for Allowed countries"' ), 'Allowed countries uses the shared help disclosure' );
	}

	if ( 'text' === $type ) {
		$assert( str_contains( $html, 'Classes are added to the outer field wrapper so you can target this field with custom CSS. Separate class names with spaces.' ), 'Existing tooltip and description are combined without losing instructions' );
	}
}

$assert( $definitions === $registry->definitions(), 'The field declaration metadata is unchanged' );
$option = [
	'type'        => 'text',
	'value_type'  => 'string',
	'tooltip'     => '',
	'description' => 'Keep this instruction.',
	'attributes'  => []
];
$args = [
	'id'          => 'field-help-probe',
	'name'        => 'probe',
	'label'       => 'Probe',
	'value'       => '',
	'description' => $option['description'],
	'error'       => 'Keep this error.'
];
ob_start();
SettingControls::render( $ui, $args, $option, [
	'surface' => 'builder',
	'field'   => []
] );
$field_html = ob_get_clean();
$assert( str_contains( $field_html, 'id="field-help-probe-help"' ) && ! str_contains( $field_html, 'data-settings-tooltip' ), 'Explicit extension descriptions remain inline without automatic conversion' );
$assert( str_contains( $field_html, 'role="alert">Keep this error.' ), 'Validation errors remain inline' );
ob_start();
SettingControls::render( $ui, $args, $option, [
	'surface' => 'builder',
	'action'  => []
] );
$action_html = ob_get_clean();
$assert( str_contains( $action_html, 'class="logical-forms-config-help"' ) && ! str_contains( $action_html, 'data-settings-tooltip' ), 'Action and other settings retain their existing presentation' );
$field = $registry->create( 12, [
	'type'     => 'text',
	'settings' => [ 'help' => 'Visitor-facing description.' ]
] );
$html = $field->render( '', [
	'id_prefix' => 'field-help',
	'surface'   => 'frontend'
] );
$assert( is_string( $html ) && str_contains( $html, 'Visitor-facing description.' ) && str_contains( $html, 'logical-forms-field-description' ), 'Frontend field descriptions remain visible' );
echo count( $checks ) . ' field-option tooltip checks passed.';
