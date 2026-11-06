<?php
/**
 * Verify compact settings reuse the normal controls and ordered extension groups.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;
use LogicalForms\Fields\Text;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Add one extension group without changing the runtime providers.
 */
class LogicalFormsOptionGroupsProbe extends Text {

	/**
	 * Declare a setting in a custom group.
	 *
	 * @return array Editable settings.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		$settings['extension_note'] = $this->text_setting( [
			'label' => 'Extension note',
			'group' => 'geolocation',
		] );
		return $settings;
	}

	/**
	 * Insert an extension group between built-in groups.
	 *
	 * @param array $groups Original ordered map.
	 *
	 * @return array Extended ordered map.
	 */
	public static function groups( array $groups ): array {
		return array_slice( $groups, 0, 1, true ) + [ 'geolocation' => 'Geolocation' ] + array_slice( $groups, 1, null, true );
	}
}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$create = static function ( $type, $settings = [] ) {
	$field = Loader::fields()->create( 4, [
		'type'     => $type,
		'settings' => $settings,
	] );

	if ( is_wp_error( $field ) ) {
		throw new RuntimeException( $field->get_error_message() );
	}

	return $field;
};
$ui = new Controls( [
	'prefix'   => 'lforms',
	'instance' => 'groups-test',
] );
$render = static function ( $field, $errors = [] ) use ( $ui ) {
	ob_start();
	$field->render_builder_settings( $ui, $errors );
	return ob_get_clean();
};
$types = [ 'text', 'paragraph', 'email', 'number', 'phone', 'url', 'select', 'date', 'time' ];

foreach ( $types as $type ) {
	$field = $create( $type );
	$schema = $field->get_settings_fields();
	$assert( 'appearance' === $schema['placeholder']['group'], $type . ' placeholder belongs to Appearance' );
	$html = $render( $field );
	preg_match( '/data-setting-group="appearance"[^>]*>(.*?)<\/details>/s', $html, $appearance );
	preg_match( '/data-setting-key="([^"]+)"/', $appearance[1], $first_setting );
	$assert( 'placeholder' === $first_setting[1], $type . ' placeholder starts Appearance' );
}

$assert( 'appearance' === $create( 'email' )->get_settings_fields()['confirmation_placeholder']['group'], 'Email confirmation placeholder belongs to Appearance' );
$date = $create( 'date', [
	'input_style' => 'dropdowns',
	'format'      => 'd/m/Y',
] );
$date_html = $render( $date, [ 'day_placeholder' => 'Test feedback' ] );
$assert( str_contains( $date_html, '<legend class="lforms-config-label">Placeholders</legend>' ), 'Date has one shared placeholder heading' );
$assert( strpos( $date_html, 'data-component-setting-row="day_placeholder"' ) < strpos( $date_html, 'data-component-setting-row="month_placeholder"' ), 'Date row order follows the chosen format' );
$assert( str_contains( $date_html, 'name="settings[4][day_placeholder]"' ) && str_contains( $date_html, 'data-setting-key="day_placeholder"' ), 'Compact controls retain native names and local bindings' );
$assert( str_contains( $date_html, 'aria-invalid="true"' ) && str_contains( $date_html, 'Test feedback' ), 'Compact controls retain associated Settings UI feedback' );
$time = $create( 'time' );
$time_schema = $time->get_settings_fields();
$assert( 'general' === $time_schema['hour_label']['group'] && 'appearance' === $time_schema['hour_placeholder']['group'], 'Time separates General captions from Appearance prompts' );
$time_html = $render( $time );
$assert( 2 === substr_count( $time_html, 'data-component-settings' ) && 6 === substr_count( $time_html, 'data-component-setting-row=' ), 'Time declares two compact three-component collections' );
$assert( str_contains( $time_html, '>Sub-labels</legend>' ) && str_contains( $time_html, '>Hour</label>' ), 'Time rows have concise associated labels' );
$assert( strpos( $date_html, 'data-component-setting-row="day_placeholder"' ) < strpos( $date_html, 'data-setting-key="css_class"' ), 'Date component placeholders precede CSS classes' );
$assert( strpos( $time_html, 'data-component-setting-row="hour_placeholder"' ) < strpos( $time_html, 'data-setting-key="css_class"' ), 'Time component placeholders precede CSS classes' );
add_filter( 'logical_forms_field_settings_groups', [ LogicalFormsOptionGroupsProbe::class, 'groups' ] );

try {
	$probe_html = $render( new LogicalFormsOptionGroupsProbe() );
	$assert( strpos( $probe_html, 'data-setting-group="general"' ) < strpos( $probe_html, 'data-setting-group="geolocation"' ) && strpos( $probe_html, 'data-setting-group="geolocation"' ) < strpos( $probe_html, 'data-setting-group="appearance"' ), 'Extensions position custom groups between core groups' );
	$assert( str_contains( $probe_html, '>Geolocation</summary>' ) && str_contains( $probe_html, 'data-setting-key="extension_note"' ), 'Custom groups retain normal Settings UI controls' );
} finally {
	remove_filter( 'logical_forms_field_settings_groups', [ LogicalFormsOptionGroupsProbe::class, 'groups' ] );
}

$fallback_html = $render( new LogicalFormsOptionGroupsProbe() );
$assert( str_contains( $fallback_html, '>Geolocation</summary>' ), 'Unknown groups retain readable fallback labels' );
echo count( $checks ) . " field option group checks passed.\n";
