<?php
/**
 * Verify blank fallback, complete imports and validation extension boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Messages;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/global-messages/fixture.json';
$fixture = json_decode( file_get_contents( $path ), true );
$expected = $fixture['test_values'];
$checks = [];
$assert = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$save = static function ( $values ) {
	$current = Messages::settings();
	$result = Messages::save( $values, $current['version'] );

	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}
};
$assert( $expected === get_option( Messages::OPTION ), 'Edge tests own the exact recorded settings' );
$original_other = [
	'email'   => get_option( LogicalForms\Notifications\Delivery::OPTION ),
	'captcha' => get_option( 'logical_forms_captcha' ),
];
$hook = static function () {
	return new WP_Error( 'extension_rejected', 'Extension feedback stays intact.' );
};

try {
	$blank = Messages::prepare( [] );
	$save( $blank );
	$field = Loader::fields()->create( 1, [
		'type'     => 'email',
		'settings' => [ 'required' => true ],
	] );
	$assert( 'This field is required.' === $field->process( '' )->get_error_message(), 'Blank Required uses the provider translation' );
	$assert( 'Enter a valid email address.' === $field->process( 'bad' )->get_error_message(), 'Blank family/global invalid uses the provider translation' );
	$assert( '' === $field->get_validation_options()['invalid_format_message'], 'Blank overrides retain native JS syntax feedback' );
	$blank['invalid'] = 'Generic invalid.';
	$save( $blank );
	$assert( 'Generic invalid.' === $field->process( 'bad' )->get_error_message(), 'Generic invalid is the fallback for an unconfigured format family' );
	$blank['email_invalid'] = '100% email: {unknown}.';
	$save( $blank );
	$assert( '100% email: {unknown}.' === $field->process( 'bad' )->get_error_message(), 'Specific format wins; percent signs and unknown braces stay literal' );
	$assert( '100% email: {unknown}.' === $field->get_validation_options()['invalid_format_message'], 'PHP and JS receive the same literal format text' );
	add_filter( 'logical_forms_field_validation', $hook );
	$assert( 'Extension feedback stays intact.' === $field->process( 'valid@example.com' )->get_error_message(), 'Extension validation errors are not replaced by global messages' );
	remove_filter( 'logical_forms_field_validation', $hook );
	$bundle = API::export_settings();
	$bundle['settings']['messages'] = $expected;
	$result = API::import_settings( $bundle );
	$expected_applied = [ 'email', 'captcha', 'messages' ];
	$assert( ! is_wp_error( $result ) && $expected_applied === $result['applied'], 'Complete site settings import applies Messages through its owner' );
	$assert( $expected === API::export_settings()['settings']['messages'], 'Imported Messages round trip without lost blanks or tokens' );
	$assert( $original_other === [
		'email'   => get_option( LogicalForms\Notifications\Delivery::OPTION ),
		'captcha' => get_option( 'logical_forms_captcha' ),
	], 'Message import preserves unchanged Email and CAPTCHA configuration' );
} finally {
	remove_filter( 'logical_forms_field_validation', $hook );
	$save( $expected );
}

file_put_contents( LFORMS_PATH . '.cache/global-messages/edge-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Messages edge checks passed.\n";
