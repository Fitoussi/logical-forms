<?php
/**
 * Verify help presentation and boolean switches without changing stored field values.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Settings\Schema;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ui = new Controls( [
	'prefix'   => 'lforms',
	'instance' => 'help-test',
] );
$option = [
	'type'        => 'toggle',
	'value_type'  => 'boolean',
	'label'       => 'Feature',
	'default'     => false,
	'tooltip'     => 'More <img src=x onerror=alert(1)> information.',
	'description' => 'Keep this instruction visible.',
];
$schema = Schema::declarations( [ 'feature' => $option ] );
$assert( ! is_wp_error( $schema ), 'A toggle accepts the normal boolean declaration' );
$assert( Schema::native_control( 'toggle' ) && SettingControls::supports( 'toggle' ), 'Toggle is a built-in control on both contracts' );
$args = [
	'id'          => $ui->id( 'feature' ),
	'name'        => 'settings[feature]',
	'label'       => $option['label'],
	'value'       => true,
	'description' => $option['description'],
	'error'       => 'Keep this error visible.',
	'attributes'  => [ 'data-setting-key' => 'feature' ],
];
ob_start();
$ui->scope_start( true );
SettingControls::render( $ui, $args, $option );
$ui->scope_end();
$html = ob_get_clean();
$assert( str_contains( $html, 'type="checkbox"' ) && str_contains( $html, 'role="switch"' ), 'A toggle remains a native checkbox with switch semantics' );
$assert( str_contains( $html, ' checked' ) && str_contains( $html, 'value="0"' ) && str_contains( $html, 'value="1"' ), 'Native checked and unchecked form values remain unchanged' );
$assert( str_contains( $html, 'data-setting-control="toggle"' ) && str_contains( $html, 'data-setting-key="feature"' ), 'Builder bindings remain on the actual input' );
$assert( str_contains( $html, '<details' ) && str_contains( $html, 'data-settings-tooltip' ), 'Help has a native no-JS disclosure' );
$assert( str_contains( $html, 'aria-label="Help for Feature"' ) && str_contains( $html, 'aria-controls="lforms-help-test-feature-tooltip"' ), 'Help identifies the setting and its associated text' );
$assert( ! str_contains( $html, '<img' ) && str_contains( $html, '&lt;img' ), 'Tooltip text is escaped, never executable HTML' );
$assert( str_contains( $html, 'aria-describedby="lforms-help-test-feature-help lforms-help-test-feature-error"' ), 'Visible description and error remain associated with the input' );
$assert( str_contains( $html, 'role="alert">Keep this error visible.' ), 'Validation errors remain inline' );
$assert( ! preg_match( '/aria-labelledby="[^"]*tooltip/', $html ), 'Help text does not become the switch label' );
ob_start();
$ui->label( [
	'id'      => 'custom-setting',
	'label'   => 'Custom setting',
	'tooltip' => 'Help for a custom renderer.',
] );
$custom_label = ob_get_clean();
$assert( str_contains( $custom_label, 'for="custom-setting"' ) && str_contains( $custom_label, 'data-settings-tooltip' ), 'Custom controls can reuse the shared PHP label/help markup' );
ob_start();
$ui->input( [
	'id'    => 'plain-setting',
	'name'  => 'plain',
	'label' => 'Plain setting',
] );
$plain = ob_get_clean();
$assert( ! str_contains( $plain, 'data-settings-tooltip' ) && ! str_contains( $plain, 'settings-label-row' ), 'Existing controls without tooltip retain their plain label markup' );

$native_types = [
	'text',
	'number',
	'textarea',
	'select',
	'checkbox',
];

foreach ( $native_types as $type ) {
	$current = $option;
	$current['type'] = $type;
	$current['value_type'] = 'checkbox' === $type ? 'boolean' : 'string';
	$current['options'] = [ 'one' => 'One' ];
	$current_args = $args;
	$current_args['id'] = $ui->id( 'control-' . $type );
	$current_args['value'] = 'checkbox' === $type ? false : 'one';
	ob_start();
	SettingControls::render( $ui, $current_args, $current );
	$markup = ob_get_clean();
	$assert( 1 === substr_count( $markup, 'data-settings-tooltip' ), $type . ' shares the PHP help renderer' );
	$assert( ! str_contains( $markup, 'role="switch"' ), $type . ' retains its original semantics' );
}

$without = $option;
unset( $without['tooltip'] );
$prepared = Schema::declarations( [ 'feature' => $without ] );
$assert( '' === $prepared['feature']['tooltip'], 'Tooltip defaults to empty' );
$invalid = $option;
$invalid['tooltip'] = [ 'not text' ];
$assert( is_wp_error( Schema::declarations( [ 'feature' => $invalid ] ) ), 'Malformed tooltip metadata is rejected' );
$invalid = $option;
$invalid['value_type'] = 'string';
$invalid['default'] = '';
$assert( is_wp_error( Schema::declarations( [ 'feature' => $invalid ] ) ), 'A switch must declare boolean values' );
$assert( false === SettingControls::submitted( [], $schema )['feature'], 'Absent native switch submits false' );
$assert( false === SettingControls::submitted( [ 'feature' => '0' ], $schema )['feature'], 'Unchecked switch submits false' );
$assert( true === SettingControls::submitted( [ 'feature' => '1' ], $schema )['feature'], 'Checked switch submits true' );
$assert( is_wp_error( SettingControls::submitted( [ 'feature' => 'true' ], $schema ) ), 'Switch does not loosen the existing transport validation' );
$assert( is_wp_error( Schema::values( [ 'feature' => '1' ], $schema ) ), 'PHP and JSON APIs still require real booleans' );

$field_types = [
	'email',
	'select',
	'multiselect',
];

foreach ( $field_types as $type ) {
	$field = Loader::fields()->create( 9, [ 'type' => $type ] );
	$assert( ! is_wp_error( $field ), $type . ' still creates through the Field API' );
	$key = 'email' === $type ? 'confirmation' : 'enhanced';
	$fields = $field->get_settings_fields();
	$assert( 'toggle' === $fields[ $key ]['type'] && 'boolean' === $fields[ $key ]['value_type'], $type . ' feature uses a boolean switch' );
	$assert( 'checkbox' === $fields['required']['type'], $type . ' Required stays a checkbox' );
	$assert( is_bool( $field->get_setting( $key ) ), $type . ' retains the native saved value type' );
}

$email = Loader::fields()->create( 10, [
	'type'     => 'email',
	'settings' => [ 'confirmation' => true ],
] );
$assert( ! is_wp_error( $email ) && true === $email->get_setting( 'confirmation' ), 'Existing enabled email confirmation loads unchanged' );
ob_start();
$email->render_builder_settings( $ui );
$email_html = ob_get_clean();
$assert( str_contains( $email_html, 'role="switch"' ) && str_contains( $email_html, 'data-settings-tooltip' ), 'Real field options use the shared switch/help output' );
ob_start();
LogicalForms\Admin\ConditionsEditor::render( 10, LogicalForms\Conditions::defaults() );
$conditions = ob_get_clean();
$assert( str_contains( $conditions, 'data-condition-key="enabled"' ) && str_contains( $conditions, 'role="switch"' ), 'Conditional logic retains its local enabled binding with a shared switch' );
$assert( ! str_contains( $conditions, 'type="hidden" name="conditions' ), 'Conditional switch adds no second draft transport' );

if ( getenv( 'LFORMS_HELP_FIXTURE' ) ) {
	file_put_contents( LFORMS_PATH . '.cache/settings-help/controls.html', $html );
}

echo count( $checks ) . " settings help/switch checks passed.\n";
