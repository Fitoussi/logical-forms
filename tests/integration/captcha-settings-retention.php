<?php
/**
 * Verify CAPTCHA settings saves and imports with an undeclared stored key.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Settings\CaptchaTab;
use LogicalForms\API;
use LogicalForms\Captcha\Settings;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-captcha-settings.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated CAPTCHA settings QA site.' );
}

$checks = 0;
$assert = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$option  = 'logical_forms_captcha';
$current = [
	'provider'   => 'turnstile',
	'site_key'   => 'QASiteKey',
	'secret_key' => 'QASecretKey',
	'theme'      => 'light',
];
$unused  = [ 'qa_unused_captcha' => [ 'value' => 'Retain this stored value.' ] ];
$assert( add_option( $option, $current + $unused, '', false ), 'Seed the native option with an unused value.' );
$assert( $current === Settings::get(), 'The settings reader exposes only declared keys.' );

$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST                     = [
	'_captcha_nonce'   => 'invalid',
	'captcha_settings' => [
		'provider'   => 'turnstile',
		'site_key'   => 'QAUpdatedSiteKey',
		'secret_key' => '',
		'theme'      => 'dark',
	],
];
$error = CaptchaTab::load();
$assert( is_wp_error( $error ) && 'logical_forms_captcha_nonce' === $error->get_error_code() && ( $current + $unused ) === get_option( $option ), 'A forged native save leaves all values intact.' );
$_POST['_captcha_nonce'] = wp_create_nonce( 'logical_forms_captcha_settings' );
$result                  = CaptchaTab::load();
$assert( ! is_wp_error( $result ) && __( 'CAPTCHA settings saved.', 'logical-forms' ) === $result['data']['message'], 'A nonce-checked native save succeeds.' );
$current['site_key'] = 'QAUpdatedSiteKey';
$current['theme']    = 'dark';
$assert( ( $current + $unused ) === get_option( $option ), 'The save updates the site key and theme and retains the saved secret and unused value.' );

$bundle = API::export_settings();
$assert( ! is_wp_error( $bundle ) && $current === $bundle['settings']['captcha'], 'Export includes only declared settings.' );
$bundle['settings']['captcha']['theme']     = 'auto';
$bundle['settings']['captcha']['secret_key'] = '';
$invalid                                    = $bundle;
$invalid['settings']['captcha']            += $unused;
$invalid['settings']['email']['mode']       = 'synchronous';
$email                                      = get_option( Delivery::OPTION, null );
$error                                      = API::import_settings( $invalid );
$assert( is_wp_error( $error ) && 'logical_forms_captcha_settings' === $error->get_error_code(), 'Import rejects an undeclared key that already exists in storage.' );
$assert( ( $current + $unused ) === get_option( $option ) && $email === get_option( Delivery::OPTION, null ), 'The invalid import leaves CAPTCHA and Email Delivery untouched.' );

$result                = API::import_settings( $bundle );
$current['theme']      = 'auto';
$current['secret_key'] = '';
$assert( ! is_wp_error( $result ) && in_array( 'captcha', $result['applied'], true ), 'Import accepts the declared CAPTCHA settings.' );
$assert( ( $current + $unused ) === get_option( $option ), 'Valid import updates the theme, clears the destination secret, and retains the unused value.' );

WP_CLI::success( "CAPTCHA settings retention: $checks checks passed." );
