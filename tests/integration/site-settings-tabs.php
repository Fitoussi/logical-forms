<?php
/**
 * Verify the standalone Geolocation declaration and disposable site Settings writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\Export\Settings as ExportSettings;
use LogicalForms\Import\Settings as ImportSettings;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$example  = 'lforms_geo_example';
$slug     = 'site_tabs_qa_' . substr( wp_generate_uuid4(), 0, 18 );
$option   = 'logical_forms_site_settings_' . $slug;
$admin    = get_current_user_id();
$checks   = 0;
$captcha  = get_option( 'logical_forms_captcha' );
$assert   = static function ( bool $passed, string $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$ok       = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$snapshot = static function (): array {
	return [
		get_option( 'logical_forms_captcha' ),
		get_option( 'lforms_email_delivery' ),
		get_option( \LogicalForms\Messages::OPTION ),
	];
};
$before   = $snapshot();

try {
	$assert( current_user_can( 'manage_options' ), 'An existing administrator runs the suite.' );
	$tab = SiteTabs::all()[ $example ] ?? null;
	$assert( is_array( $tab ), 'The standalone extension registered during init.' );
	$assert( is_wp_error( SiteTabs::register( $example, $tab ) ) && is_wp_error( SiteTabs::register( 'captcha', $tab ) ), 'Duplicate and core slugs are rejected.' );
	$assert( is_wp_error( SiteTabs::register( str_repeat( 'a', 41 ), $tab ) ), 'Invalid route identifiers cannot break dashboard registration.' );
	$assert( is_wp_error( SiteTabs::register( $slug, array_replace( $tab, [ 'portable' => [ 'api_key' ] ] ) ) ), 'Passwords cannot be declared portable.' );
	$ok( SiteTabs::register( $slug, array_replace( $tab, [ 'title' => 'Disposable site settings' ] ) ) );
	$restricted = $slug . '-locked';
	$ok( SiteTabs::register( $restricted, array_replace( $tab, [ 'capability' => 'do_not_allow' ] ) ) );
	$assert( is_wp_error( SiteTabs::submit( $restricted, [], '' ) ) && ! isset( $ok( SiteTabs::export() )[ $restricted ] ), 'The extension capability applies to saves and exports.' );
	$initial = $ok( SiteTabs::state( $slug ) );
	$plan    = $ok( SiteTabs::import_plan( [ $slug => [ 'provider' => 'osm' ] ] ) );
	$assert( 'osm' === $initial['values']['provider'] && '' === $initial['values']['api_key'] && null === get_option( $option, null ), 'Defaults are readable without a database write.' );

	require_once ABSPATH . 'wp-admin/includes/admin.php';
	set_current_screen( 'logical-forms-settings' );
	$dashboard = new Dashboard();
	$ok( $dashboard->register() );
	$prepare   = new ReflectionMethod( Framework::class, 'prepare' );
	$view      = new ReflectionProperty( Framework::class, 'view' );
	$redirect  = new ReflectionProperty( Framework::class, 'redirect' );
	$route     = [ 'lforms_tab' => $slug ];
	$secret    = 'test-only-' . wp_generate_uuid4();
	$request   = [
		'lforms_main_action'  => 'save',
		'lforms_main_version' => $initial['version'],
		'lforms_main_nonce'   => wp_create_nonce( 'lforms_main_save:settings:' . $slug ),
		'settings'            => [
			'provider' => 'google',
			'api_key'  => $secret,
		],
	];

	$prepare->invoke( $dashboard, 'settings', [ 'lforms_tab' => $example ], [], 'GET' );
	ob_start();
	$dashboard->render_page();
	$html = ob_get_clean();
	$assert( strpos( $html, '>Email</a>' ) < strpos( $html, '>Geolocation</a>' ) && strpos( $html, '>Geolocation</a>' ) < strpos( $html, '>Messages</a>' ), 'The example appears at its declared position.' );
	$assert( str_contains( $html, 'name="settings[provider]"' ) && str_contains( $html, 'type="password"' ) && str_contains( $html, 'name="settings[_clear][api_key]"' ), 'The dashboard renders native controls and credential removal.' );

	$prepare->invoke( $dashboard, 'settings', $route, array_replace( $request, [ 'lforms_main_nonce' => wp_create_nonce( 'lforms_main_save:settings:' . $example ) ] ), 'POST' );
	$assert( 'settings_nonce' === $view->getValue( $dashboard )['error']->get_error_code() && null === get_option( $option, null ), 'Another tab’s nonce cannot save.' );
	ob_start();
	$dashboard->render_page();
	$assert( ! str_contains( ob_get_clean(), $secret ), 'A failed POST does not reflect a submitted credential.' );

	$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
	$saved = $ok( SiteTabs::state( $slug ) );
	$assert( $secret === $saved['values']['api_key'] && 'google' === $saved['values']['provider'] && str_contains( $redirect->getValue( $dashboard ), 'lforms_saved=1' ), 'Native POST saves and prepares its normal redirect.' );
	$assert( is_wp_error( SiteTabs::import( $slug, $plan[ $slug ] ) ) && $saved === SiteTabs::state( $slug ), 'An import planned before the first save cannot overwrite it.' );
	$prepare->invoke( $dashboard, 'settings', $route, [], 'GET' );
	ob_start();
	$dashboard->render_page();
	$assert( ! str_contains( ob_get_clean(), $secret ), 'A stored credential is never prefilled in the editor.' );

	$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
	$assert( 'logical_forms_site_settings_conflict' === $view->getValue( $dashboard )['error']->get_error_code(), 'An older editor version cannot overwrite changes.' );
	$invalid_settings = [
		'provider' => 'unsupported',
		'api_key'  => '',
	];
	$assert( is_wp_error( SiteTabs::submit( $slug, $invalid_settings, $saved['version'] ) ) && $saved === SiteTabs::state( $slug ), 'An invalid provider leaves settings intact.' );
	$assert( is_wp_error( SiteTabs::submit( $slug, [ 'provider' => 'osm' ], $saved['version'] ) ), 'An incomplete POST cannot save.' );

	$edited = [
		'provider' => 'osm',
		'api_key'  => '',
	];
	$ok( SiteTabs::submit( $slug, $edited, $saved['version'] ) );
	$assert( $secret === $ok( SiteTabs::values( $slug ) )['api_key'], 'A blank password preserves the stored credential.' );
	$bundle = $ok( ( new ExportSettings() )->data() );
	$assert( [ 'provider' => 'osm' ] === $bundle['settings']['extensions'][ $slug ] && ! str_contains( wp_json_encode( $bundle ), $secret ), 'Export contains only the allowed extension setting.' );

	$importer                           = new ImportSettings();
	$legacy                             = $bundle;
	$bundle['settings']['extensions']   = [ $slug => [ 'provider' => 'google' ] ];
	unset( $legacy['settings']['extensions'] );
	$assert( ! isset( $ok( ImportSettings::prepare( $legacy['settings'] ) )['extensions'] ), 'Existing core-only exports still validate.' );
	$invalid = $bundle;
	$invalid['settings']['extensions'][ $slug ]['api_key'] = 'forged';
	$assert( is_wp_error( $importer->run( $invalid ) ), 'Import rejects a forged credential key.' );
	$invalid['settings']['extensions'] = [ 'uninstalled_provider' => [ 'provider' => 'google' ] ];
	$assert( is_wp_error( $importer->run( $invalid ) ), 'Import rejects an unavailable extension before applying settings.' );

	// Use the current core values and suppress writes to the real CAPTCHA option.
	$keep_captcha = static function () use ( $captcha ) {
		return $captcha;
	};
	add_filter( 'pre_update_option_logical_forms_captcha', $keep_captcha );
	try {
		$result   = $ok( $importer->run( $bundle ) );
		$expected = [
			'provider' => 'google',
			'api_key'  => $secret,
		];
		$assert( in_array( 'extensions.' . $slug, $result['applied'], true ) && $expected === $ok( SiteTabs::values( $slug ) ), 'A native import updates the portable value and retains the destination credential.' );
	} finally {
		remove_filter( 'pre_update_option_logical_forms_captcha', $keep_captcha );
	}

	$current = $ok( SiteTabs::state( $slug ) );
	wp_set_current_user( 0 );
	$assert( is_wp_error( SiteTabs::submit( $slug, $request['settings'], $current['version'] ) ) && is_wp_error( ( new ExportSettings() )->data() ) && is_wp_error( $importer->run( $bundle ) ), 'Unauthenticated requests cannot save, export or import.' );
	wp_set_current_user( $admin );
	$clear = [
		'provider' => 'google',
		'api_key'  => '',
		'_clear'   => [ 'api_key' => '1' ],
	];
	$ok( SiteTabs::submit( $slug, $clear, $current['version'] ) );
	$assert( '' === $ok( SiteTabs::values( $slug ) )['api_key'], 'Explicit removal clears the stored credential.' );
	$assert( $before === $snapshot(), 'The three built-in site options match the starting snapshot.' );
} finally {
	wp_set_current_user( $admin );
	delete_option( $option );
}

WP_CLI::success( "$checks site settings tab checks passed." );
