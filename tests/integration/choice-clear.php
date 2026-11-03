<?php
/**
 * Verify opt-in Dropdown and Multi-select clearing without changing saved forms.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$types = [ 'select', 'multiselect' ];
$enhancements = [ false, true ];

foreach ( $types as $type ) {
	foreach ( $enhancements as $enhanced ) {
		$settings = [ 'enhanced' => $enhanced ];
		$field = Loader::fields()->create( 1, [
			'type'     => $type,
			'settings' => $settings,
		] );
		$value = 'select' === $type ? 'first' : [ 'first' ];
		$empty = 'select' === $type ? '' : [];
		$assert( ! is_wp_error( $field ), $type . ': field creation succeeds' );
		$option = $field->get_settings_fields()['show_clear_selection'];
		$assert( 'checkbox' === $option['type'] && 'general' === $option['group'] && false === $option['default'], $type . ': General checkbox is opt-in' );
		$assert( ! str_contains( $field->render( $value ), 'data-clear-choice' ), $type . ': default output has no clear button' );
		$settings['show_clear_selection'] = true;
		$field = Loader::fields()->create( 1, [
			'type'     => $type,
			'settings' => $settings,
		] );
		$assert( str_contains( $field->render( $value ), 'data-clear-choice hidden' ), $type . ': optional clear control uses progressive enhancement' );
		$assert( $value === $field->process( $value )['value'] && $empty === $field->process( $empty )['value'], $type . ': selected and cleared values retain their canonical storage shape' );
		$settings['required'] = true;
		$field = Loader::fields()->create( 1, [
			'type'     => $type,
			'settings' => $settings,
		] );
		$assert( true === $field->get_setting( 'show_clear_selection' ) && ! str_contains( $field->render( $value ), 'data-clear-choice' ), $type . ': Required suppresses the control and retains the preference' );
		$assert( is_wp_error( $field->process( $empty ) ), $type . ': Required still rejects an empty submission' );
	}

	$invalid = Loader::fields()->create( 1, [
		'type'     => $type,
		'settings' => [ 'show_clear_selection' => 'yes' ],
	] );
	$assert( is_wp_error( $invalid ), $type . ': API rejects a nonboolean preference' );
}

echo $checks . " Dropdown/Multi-select clear-selection checks passed.\n";
