<?php
/**
 * Date prompts and optional Time captions preserve transport and accessible names.
 *
 * @package LogicalForms\Tests
 */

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
$date = $create( 'date', [
	'input_style'       => 'dropdowns',
	'format'            => 'm/d/Y',
	'month_placeholder' => 'Select month',
	'day_placeholder'   => 'Day & choice',
] );
$date_html = $date->render( [
	'year'  => '2028',
	'month' => '',
	'day'   => '29',
] );
$settings = $date->get_settings_fields();
$assert( isset( $settings['day_placeholder'], $settings['month_placeholder'], $settings['year_placeholder'] ), 'Date exposes three prompt settings' );
$assert( ! isset( $settings['day_label'], $settings['month_label'], $settings['year_label'] ), 'Date has no separate caption settings' );
$assert( ! str_contains( $date_html, '<label' ), 'Date dropdowns have no visible sub-labels' );
$assert( str_contains( $date_html, '<option value="">Select month</option>' ), 'Custom prompt is the empty option' );
$assert( str_contains( $date_html, 'Day &amp; choice' ), 'Date prompt text is escaped' );
$assert( str_contains( $date_html, 'aria-label="Month"' ) && str_contains( $date_html, 'aria-label="Day"' ) && str_contains( $date_html, 'aria-label="Year"' ), 'Date names survive changed prompts and selected values' );
$assert( str_contains( $date_html, '[4][year]' ) && str_contains( $date_html, 'value="2028" selected' ) && str_contains( $date_html, 'value="29" selected' ), 'Part names and incomplete redisplay are unchanged' );
$assert( '2028-02-29' === $date->normalize_value( [
	'year'  => '2028',
	'month' => '2',
	'day'   => '29',
] ), 'Date components still normalize to one scalar' );
$assert( is_wp_error( $date->normalize_value( [ 'day' => '29' ] ) ), 'Incomplete Date still fails validation' );

$date_bounds = [
	'input_style'      => 'dropdowns',
	'format'           => 'd/m/Y',
	'min'              => '1800-03-01',
	'max'              => '1999-12-31',
	'year_placeholder' => 'Enter year',
];
$narrow_html = $create( 'date', $date_bounds )->render();
$assert( 3 === substr_count( $narrow_html, '<select' ) && 246 === substr_count( $narrow_html, '<option' ), 'An inclusive 200-year range keeps all three selects' );
$assert( str_contains( $narrow_html, '<option value="1800">' ) && str_contains( $narrow_html, '<option value="1999">' ), 'Both years at the boundaries are selectable' );

$date_bounds['max']  = '2000-12-31';
$wide_date          = $create( 'date', $date_bounds );
$wide_html          = $wide_date->render( '1900-04-03' );
$assert( 2 === substr_count( $wide_html, '<select' ) && 45 === substr_count( $wide_html, '<option' ), 'A 201-year range uses a year input with day and month selects' );
$assert( str_contains( $wide_html, 'name="logical_forms[fields][4][year]"' ) && str_contains( $wide_html, 'aria-label="Year"' ) && str_contains( $wide_html, 'inputmode="numeric" placeholder="Enter year" value="1900"' ), 'Year input keeps the field name, accessible name, prompt and value' );
$assert( strpos( $wide_html, 'data-temporal-part="day"' ) < strpos( $wide_html, 'data-temporal-part="year"' ), 'Year input follows the selected display format' );
$assert( str_contains( $wide_date->render( [ 'year' => '20<0' ] ), 'value="20&lt;0"' ), 'Rejected year text survives PHP redisplay and is escaped' );

$native_date = [
	'year'  => '1800',
	'month' => '2',
	'day'   => '28',
];
$assert( is_wp_error( $wide_date->process( $native_date ) ), 'PHP rejects dates below the minimum within a permitted year' );
$native_date['month'] = '3';
$assert( '1800-03-28' === $wide_date->process( $native_date )['value'], 'PHP accepts the native year input and stores a canonical date' );

$date_bounds['min']  = '0001-01-01';
$date_bounds['max']  = '9999-12-31';
$full_date          = $create( 'date', $date_bounds );
$native_date        = [
	'year'  => '1',
	'month' => '1',
	'day'   => '1',
];
$assert( '0001-01-01' === $full_date->process( $native_date )['value'], 'PHP accepts the earliest year' );
$native_date['year'] = '9999';
$assert( '9999-01-01' === $full_date->process( $native_date )['value'], 'PHP accepts the latest year' );
$native_date['year'] = '10000';
$assert( is_wp_error( $full_date->process( $native_date ) ), 'PHP rejects a year outside the canonical range' );

$date_bounds['min'] = '1950-01-01';
$date_bounds['max'] = '';
$assert( str_contains( $create( 'date', $date_bounds )->render(), 'inputmode="numeric"' ), 'A minimum alone leaves the full upper range available' );
$date_bounds['min'] = '';
$date_bounds['max'] = '2050-12-31';
$assert( str_contains( $create( 'date', $date_bounds )->render(), 'inputmode="numeric"' ), 'A maximum alone leaves the full lower range available' );

$time = $create( 'time', [
	'format'             => 'g:i A',
	'hour_placeholder'   => 'Enter hour',
	'minute_placeholder' => 'Enter minute',
	'hour_label'         => 'HH & hint',
] );
$time_html = $time->render();
$assert( str_contains( $time_html, 'placeholder="Enter hour"' ) && str_contains( $time_html, 'placeholder="Enter minute"' ), 'Time placeholders are configurable' );
$assert( str_contains( $time_html, 'aria-label="Hour"' ) && str_contains( $time_html, 'aria-label="Minute"' ) && str_contains( $time_html, 'aria-label="AM/PM"' ), 'Time accessible names are independent of captions/placeholders' );
$assert( 1 === substr_count( $time_html, 'class="logical-forms-temporal-sub-label"' ), 'Only configured Time captions render' );
$assert( str_contains( $time_html, 'HH &amp; hint' ), 'Time captions are escaped' );
$assert( strpos( $time_html, 'data-temporal-part="hour"' ) < strpos( $time_html, 'class="logical-forms-temporal-sub-label"' ), 'Time caption follows its input in DOM order' );
$assert( str_contains( $time_html, '-hour-caption"' ) && str_contains( $time_html, 'aria-describedby=' ), 'Optional Time caption is a linked description' );
$assert( ! str_contains( $create( 'time' )->render(), 'class="logical-forms-temporal-sub-label"' ), 'New Time fields have no visible captions by default' );
$assert( ! str_contains( $create( 'time' )->render(), '[period]' ), '24-hour mode still omits AM/PM' );
$assert( '13:30' === $time->normalize_value( [
	'hour'   => '1',
	'minute' => '30',
	'period' => 'PM',
] ), 'Time components still normalize to one scalar' );
$assert( is_wp_error( $time->normalize_value( [ 'hour' => '1' ] ) ), 'Incomplete Time still fails validation' );
$picker = $create( 'time', [
	'input_style' => 'picker',
	'placeholder' => 'Choose time',
] );
$assert( str_contains( $picker->render(), 'placeholder="Choose time"' ) && ! str_contains( $picker->render(), 'data-temporal-part=' ), 'Picker retains a single configured placeholder' );
echo count( $checks ) . " temporal prompt checks passed.\n";
