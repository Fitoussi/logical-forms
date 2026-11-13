<?php
/**
 * Verify Validation Messages saves and imports with an undeclared stored key.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\API;
use LogicalForms\Messages;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-messages.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated Validation Messages QA site.' );
}

$checks = 0;
$assert = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$original = [
	'required'          => 'Original required message.',
	'number_min'        => 'Minimum is {min}.',
	'qa_unused_message' => 'Retain this stored value.',
];
$assert( add_option( Messages::OPTION, $original, '', false ), 'Start without a stored Validation Messages option.' );

require_once ABSPATH . 'wp-admin/includes/admin.php';
set_current_screen( 'logical-forms-settings' );
$dashboard = new Dashboard();
$assert( ! is_wp_error( $dashboard->register() ), 'Register the native dashboard settings.' );
$prepare  = new ReflectionMethod( Framework::class, 'prepare' );
$view     = new ReflectionProperty( Framework::class, 'view' );
$redirect = new ReflectionProperty( Framework::class, 'redirect' );
$route    = [ 'lforms_tab' => 'messages' ];
$prepare->setAccessible( true );
$view->setAccessible( true );
$redirect->setAccessible( true );

$prepare->invoke( $dashboard, 'settings', $route, [], 'GET' );
$loaded = $view->getValue( $dashboard );
$assert( $original['required'] === ( $loaded['values']['required'] ?? null ) && ! array_key_exists( 'qa_unused_message', $loaded['values'] ), 'Load the current dashboard controls with the unused key present in storage.' );
$request                         = [
	'lforms_main_action'  => 'save',
	'lforms_main_version' => $loaded['version'],
	'lforms_main_nonce'   => wp_create_nonce( 'lforms_main_save:settings:messages/general' ),
	'settings'            => $loaded['values'],
];
$request['settings']['required'] = 'Updated required message.';
$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
$expected             = $original;
$expected['required'] = $request['settings']['required'];
$assert( false !== strpos( (string) $redirect->getValue( $dashboard ), 'lforms_saved=1' ), 'The native dashboard POST redirects after saving.' );
$assert( $expected === get_option( Messages::OPTION ), 'The save changes the current message and preserves the other section and unused value.' );

$prepare->invoke( $dashboard, 'settings', $route, [], 'GET' );
$request['lforms_main_version']  = $view->getValue( $dashboard )['version'];
$request['settings']['required'] = 'Stale dashboard edit.';
$expected['qa_unused_message']   = 'A newer unused value.';
update_option( Messages::OPTION, $expected, false );
$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
$error = $view->getValue( $dashboard )['error'];
$assert( is_wp_error( $error ) && 'logical_forms_messages_conflict' === $error->get_error_code() && $expected === get_option( Messages::OPTION ), 'A concurrent edit of only the unused value invalidates the held version.' );

$bundle = API::export_settings();
$assert( ! is_wp_error( $bundle ), 'Export succeeds with the unused key still stored.' );
$assert( $expected['required'] === $bundle['settings']['messages']['required'] && ! array_key_exists( 'qa_unused_message', $bundle['settings']['messages'] ), 'Export includes the current message and omits the unused key.' );
$bundle['settings']['messages']['required']           = 'Imported required message.';
$bundle['settings']['messages']['number_min']         = '';
$invalid                                              = $bundle;
$invalid['settings']['messages']['qa_unused_message'] = $expected['qa_unused_message'];
$invalid['settings']['email']['mode']                 = 'synchronous';
$email                                                = get_option( Delivery::OPTION, null );
$error                                                = API::import_settings( $invalid );
$assert( is_wp_error( $error ) && 'logical_forms_messages_settings' === $error->get_error_code(), 'Import rejects an undeclared message even when its exact value already exists in storage.' );
$assert( $expected === get_option( Messages::OPTION ) && $email === get_option( Delivery::OPTION, null ), 'The invalid import leaves Messages and Email Delivery untouched.' );

$result               = API::import_settings( $bundle );
$expected['required'] = $bundle['settings']['messages']['required'];
unset( $expected['number_min'] );
$assert( ! is_wp_error( $result ) && in_array( 'messages', $result['applied'], true ), 'Import accepts the declared message settings.' );
$assert( $expected === get_option( Messages::OPTION ), 'Valid import applies current overrides and preserves the unused value.' );

WP_CLI::success( "Validation Messages retention: $checks checks passed." );
