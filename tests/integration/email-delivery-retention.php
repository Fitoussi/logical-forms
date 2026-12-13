<?php
/**
 * Verify Email Delivery saves and imports with an undeclared stored key.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Settings\EmailTab;
use LogicalForms\API;
use LogicalForms\Messages;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-email-delivery.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated Email Delivery QA site.' );
}

$checks = 0;
$assert = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$initial = [
	'mode'    => 'background',
	'version' => 1,
];
$assert( null === get_option( Delivery::OPTION, null ) && $initial === Delivery::settings(), 'Start with the default mode and no stored option.' );
$original                    = $initial;
$original['qa_unused_email'] = [ 'value' => 'Retain this stored value.' ];
$assert( add_option( Delivery::OPTION, $original, '', false ), 'Seed an unused key next to the declared settings.' );
$assert( $initial === Delivery::settings() && 'background' === Delivery::mode(), 'Read the declared settings with the unused key present in storage.' );

$email_tab = new EmailTab();
$request   = [
	'nonce'    => wp_create_nonce( 'lforms_email_delivery' ),
	'command'  => 'delivery',
	'mode'     => 'synchronous',
	'version'  => '1',
	'complete' => '1',
];
$expected  = [
	'mode'    => 'synchronous',
	'version' => 2,
];
$stored    = $expected + array_diff_key( $original, $initial );
$assert( $expected === $email_tab->process( $request ), 'The nonce-checked native save updates the mode and increments the version.' );
$assert( $stored === get_option( Delivery::OPTION ) && 'synchronous' === Delivery::mode(), 'The write preserves the unused value and the runtime uses the saved mode.' );
$assert( is_wp_error( $email_tab->process( $request ) ) && $stored === get_option( Delivery::OPTION ), 'A stale native save leaves the option intact.' );
$assert( $expected === Delivery::update( 'synchronous', 2 ) && $stored === get_option( Delivery::OPTION ), 'An unchanged mode retains the version and the unused value.' );

global $wpdb;
$concurrent                    = $stored;
$concurrent['qa_unused_email'] = [ 'value' => 'A newer unused value.' ];
$assert( 1 === $wpdb->update( $wpdb->options, [ 'option_value' => maybe_serialize( $concurrent ) ], [ 'option_name' => Delivery::OPTION ] ), 'Simulate another writer changing only the unused key behind the cached snapshot.' );
$error = Delivery::update( 'background', 2 );
$assert( is_wp_error( $error ) && 'logical_forms_delivery_conflict' === $error->get_error_code() && $concurrent === get_option( Delivery::OPTION ), 'The atomic write rejects a changed raw option even when its mode and version match.' );

$bundle = API::export_settings();
$assert( ! is_wp_error( $bundle ) && [ 'mode' => 'synchronous' ] === $bundle['settings']['email'], 'Export includes only the sending mode.' );
$bundle['settings']['email']['mode']             = 'background';
$invalid                                         = $bundle;
$invalid['settings']['email']['qa_unused_email'] = $concurrent['qa_unused_email'];
$invalid['settings']['messages']['required']     = 'This invalid import must write nothing.';
$messages                                        = get_option( Messages::OPTION, null );
$error                                           = API::import_settings( $invalid );
$assert( is_wp_error( $error ) && 'logical_forms_settings_import' === $error->get_error_code(), 'Import rejects the unused key even when it already exists in storage.' );
$assert( $concurrent === get_option( Delivery::OPTION ) && $messages === get_option( Messages::OPTION, null ), 'The invalid import leaves Email Delivery and Validation Messages untouched.' );

$result                = API::import_settings( $bundle );
$concurrent['mode']    = 'background';
$concurrent['version'] = 3;
$assert( ! is_wp_error( $result ) && in_array( 'email', $result['applied'], true ), 'Import accepts the declared sending mode.' );
$assert( $concurrent === get_option( Delivery::OPTION ) && 'background' === Delivery::mode(), 'Valid import updates the sending mode and preserves the newer unused value.' );

WP_CLI::success( "Email Delivery retention: $checks checks passed." );
