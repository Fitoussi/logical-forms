<?php
/**
 * Verify site settings across Geolocation declaration changes on isolated WordPress.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\API;
use LogicalForms\Settings\Schema;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'lf-site-settings.test' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	throw new RuntimeException( 'Run as an administrator on the isolated site settings QA site.' );
}

$phase         = $args[0] ?? '';
$slug          = 'lforms_geo_example';
$bundle_option = 'lf_qa_site_settings_original_export';
$secret        = 'isolated-qa-key';
$email         = 'geo@example.test';
$checks        = 0;
$assert        = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok            = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$tab           = SiteTabs::all()[ $slug ] ?? null;
$state         = $ok( SiteTabs::state( $slug ) );

if ( 'original' === $phase ) {
	$assert( null === $state['raw'] && in_array( 'support_email', $tab['portable'], true ), 'Start with both test settings declared portable and no stored option.' );
	$values = [
		'provider'      => 'google',
		'api_key'       => $secret,
		'support_email' => $email,
	];
	$ok( SiteTabs::submit( $slug, $values, $state['version'] ) );
	$assert( $values === $ok( API::get_site_settings( $slug ) ), 'The active settings and private key are saved.' );
	$bundle   = $ok( API::export_settings() );
	$expected = [
		'provider'      => 'google',
		'support_email' => $email,
	];
	$assert( $expected === $bundle['settings'][ $slug ], 'The original export includes the two portable settings.' );
	update_option( $bundle_option, $bundle, false );
} elseif ( 'removed' === $phase ) {
	$assert( ! isset( $tab['fields']['support_email'] ) && [ 'provider' ] === $tab['portable'], 'The add-on stays active with the reduced declaration.' );
	$assert( $email === $state['raw']['support_email'] && ! array_key_exists( 'support_email', $ok( API::get_site_settings( $slug ) ) ), 'The validated reader exposes current values and the stored email survives.' );

	require_once ABSPATH . 'wp-admin/includes/admin.php';
	set_current_screen( 'logical-forms-settings' );
	$dashboard = new Dashboard();
	$ok( $dashboard->register() );
	$prepare  = new ReflectionMethod( Framework::class, 'prepare' );
	$view     = new ReflectionProperty( Framework::class, 'view' );
	$redirect = new ReflectionProperty( Framework::class, 'redirect' );
	$route    = [ 'lforms_tab' => $slug ];
	$request  = [
		'lforms_main_action'  => 'save',
		'lforms_main_version' => $state['version'],
		'lforms_main_nonce'   => wp_create_nonce( 'lforms_main_save:settings:' . $slug ),
		'settings'            => [
			'provider' => 'osm',
			'api_key'  => '',
		],
	];
	$prepare->invoke( $dashboard, 'settings', $route, [], 'GET' );
	ob_start();
	$dashboard->render_page();
	$html = ob_get_clean();
	$assert( str_contains( $html, 'name="settings[provider]"' ) && ! str_contains( $html, 'name="settings[support_email]"' ) && ! str_contains( $html, $secret ), 'The dashboard renders only declared controls and masks the credential.' );

	$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
	$saved = $ok( SiteTabs::state( $slug ) );
	$assert( 'osm' === $saved['values']['provider'] && str_contains( $redirect->getValue( $dashboard ), 'lforms_saved=1' ), 'The native POST saves the remaining provider and redirects.' );
	$assert( $email === $saved['raw']['support_email'] && $secret === $saved['values']['api_key'], 'A native save retains the unused email and a blank credential input retains the key.' );

	$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
	$assert( 'logical_forms_site_settings_conflict' === $view->getValue( $dashboard )['error']->get_error_code(), 'A stale dashboard save is rejected.' );
	$invalid = $request['settings'] + [ 'support_email' => 'changed@example.test' ];
	$assert( is_wp_error( SiteTabs::submit( $slug, $invalid, $saved['version'] ) ) && $saved === SiteTabs::state( $slug ), 'A submitted undeclared value cannot change the option.' );

	$bundle = $ok( API::export_settings() );
	$assert( [ 'provider' => 'osm' ] === $bundle['settings'][ $slug ], 'Export includes only currently portable settings.' );
	$assert( is_wp_error( API::import_settings( get_option( $bundle_option ) ) ) && $saved === SiteTabs::state( $slug ), 'Import rejects a bundle containing the removed key before updating the option.' );
	$bundle['settings'][ $slug ]['provider'] = 'google';
	$result = $ok( API::import_settings( $bundle ) );
	$state  = $ok( SiteTabs::state( $slug ) );
	$assert( in_array( $slug, $result['applied'], true ) && 'google' === $state['values']['provider'], 'Import applies a declared portable setting from the exported format.' );
	$assert( $email === $state['raw']['support_email'] && $secret === $state['values']['api_key'], 'Import retains the unused setting and the private destination credential.' );
	$assert( [ 'provider' => 'google' ] === $ok( API::export_settings() )['settings'][ $slug ], 'The import result can be exported again with the same portable scope.' );
	$assert( is_wp_error( Schema::values( [ 'support_email' => $email ], [] ) ), 'The shared schema still rejects an undeclared key.' );
} elseif ( 'redeclared' === $phase ) {
	$expected = [
		'provider'      => 'google',
		'support_email' => $email,
	];
	$assert( $email === $state['values']['support_email'] && $secret === $state['values']['api_key'], 'Restoring the declaration makes the original value available again.' );
	$assert( $expected === $ok( API::export_settings() )['settings'][ $slug ], 'The restored portable field can be exported again.' );
} else {
	throw new RuntimeException( 'Choose the original, removed or redeclared test phase.' );
}

WP_CLI::success( "Site settings retention ($phase): $checks checks passed." );
