<?php
/**
 * Verify the standalone Geolocation declaration and disposable site Settings writes.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\AddOn;
use LogicalForms\Admin\Dashboard;
use LogicalForms\Admin\Dashboard\Framework;
use LogicalForms\API;
use LogicalForms\Captcha\Settings as CaptchaSettings;
use LogicalForms\Export\Settings as ExportSettings;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Import\Settings as ImportSettings;
use LogicalForms\Messages;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$example  = 'lforms_geo_example';
$slug     = 'site_tabs_qa_' . substr( wp_generate_uuid4(), 0, 18 );
$option   = 'logical_forms_site_settings_' . $slug;
$dormant  = $slug . '-inactive';
$dormant_option = 'logical_forms_site_settings_' . $dormant;
$controls_slug = $slug . '-controls';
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
	$addon = new class( $slug, $tab ) extends AddOn {

		public function __construct( private string $id, private array $tab ) {}

		protected function slug(): string {
			return $this->id;
		}

		protected function site_settings(): array {
			return array_replace( $this->tab, [ 'title' => 'Disposable site settings' ] );
		}
	};
	$ok( AddOn::register( $addon ) );
	$assert( isset( SiteTabs::all()[ $slug ] ) && null === SettingsRegistry::get( $slug ), 'An add-on can register only site settings.' );
	$assert( is_wp_error( AddOn::register( clone $addon ) ), 'The Add-On API reports duplicate declarations from the settings registry.' );
	$restricted = $slug . '-locked';
	$ok( SiteTabs::register( $restricted, array_replace( $tab, [ 'capability' => 'do_not_allow' ] ) ) );
	$assert( is_wp_error( SiteTabs::submit( $restricted, [], '' ) ) && ! isset( $ok( SiteTabs::export() )[ $restricted ] ), 'The extension capability applies to saves and exports.' );
	$initial = $ok( SiteTabs::state( $slug ) );
	$plan    = $ok( SiteTabs::import_plan( [ $slug => [ 'provider' => 'osm' ] ] ) );
	$assert( 'osm' === $initial['values']['provider'] && '' === $initial['values']['api_key'] && null === get_option( $option, null ), 'Defaults are readable without a database write.' );

	$example_settings = $ok( SiteTabs::values( $example ) );
	$captcha_settings = CaptchaSettings::get();
	$email_settings   = $ok( Delivery::settings() );
	$message_settings = $ok( Messages::settings() );
	wp_set_current_user( 0 );
	$assert( ! is_admin() && ! is_user_logged_in(), 'The PHP read checks run in a logged-out frontend context.' );
	$assert( $captcha_settings === API::get_site_settings( 'captcha' ), 'Guest PHP can read core CAPTCHA configuration.' );
	$assert( [ 'mode' => $email_settings['mode'] ] === API::get_site_settings( 'email' ), 'Guest PHP can read the saved sending mode.' );
	$assert( $message_settings['values'] === API::get_site_settings( 'messages' ), 'Guest PHP can read the validation message preferences.' );
	$assert( $example_settings === API::get_site_settings( $example ), 'Guest PHP can read the registered Geolocation tab.' );
	$assert( is_wp_error( API::get_site_settings( $slug . '-missing' ) ), 'An unregistered settings slug returns a read error.' );
	wp_set_current_user( $admin );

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
			'provider'      => 'google',
			'api_key'       => $secret,
			'support_email' => 'geo@example.com',
		],
	];

	$prepare->invoke( $dashboard, 'settings', [ 'lforms_tab' => $example ], [], 'GET' );
	ob_start();
	$dashboard->render_page();
	$html = ob_get_clean();
	$assert( strpos( $html, '>Email</a>' ) < strpos( $html, '>Geolocation</a>' ) && strpos( $html, '>Geolocation</a>' ) < strpos( $html, '>Messages</a>' ), 'The example appears at its declared position.' );
	$assert( str_contains( $html, 'name="settings[provider]"' ) && str_contains( $html, 'type="password"' ) && str_contains( $html, 'name="settings[_clear][api_key]"' ), 'The dashboard renders native controls and credential removal.' );
	$assert( str_contains( $html, 'type="email"' ) && str_contains( $html, 'name="settings[support_email]"' ), 'The Geolocation tab renders the shared Email control.' );

	$prepare->invoke( $dashboard, 'settings', $route, array_replace( $request, [ 'lforms_main_nonce' => wp_create_nonce( 'lforms_main_save:settings:' . $example ) ] ), 'POST' );
	$assert( 'settings_nonce' === $view->getValue( $dashboard )['error']->get_error_code() && null === get_option( $option, null ), 'Another tab’s nonce cannot save.' );
	ob_start();
	$dashboard->render_page();
	$assert( ! str_contains( ob_get_clean(), $secret ), 'A failed POST does not reflect a submitted credential.' );

	$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
	$saved = $ok( SiteTabs::state( $slug ) );
	$assert( $secret === $saved['values']['api_key'] && 'google' === $saved['values']['provider'] && str_contains( $redirect->getValue( $dashboard ), 'lforms_saved=1' ), 'Native POST saves and prepares its normal redirect.' );
	$assert( 'geo@example.com' === $saved['values']['support_email'], 'The native POST stores the email string.' );
	$assert( is_wp_error( SiteTabs::import( $slug, $plan[ $slug ] ) ) && $saved === SiteTabs::state( $slug ), 'An import planned before the first save cannot overwrite it.' );
	$prepare->invoke( $dashboard, 'settings', $route, [], 'GET' );
	ob_start();
	$dashboard->render_page();
	$assert( ! str_contains( ob_get_clean(), $secret ), 'A stored credential is never prefilled in the editor.' );

	$prepare->invoke( $dashboard, 'settings', $route, $request, 'POST' );
	$assert( 'logical_forms_site_settings_conflict' === $view->getValue( $dashboard )['error']->get_error_code(), 'An older editor version cannot overwrite changes.' );
	$invalid_settings = [
		'provider'      => 'unsupported',
		'api_key'       => '',
		'support_email' => 'geo@example.com',
	];
	$assert( is_wp_error( SiteTabs::submit( $slug, $invalid_settings, $saved['version'] ) ) && $saved === SiteTabs::state( $slug ), 'An invalid provider leaves settings intact.' );
	$invalid_settings['provider'] = 'osm';
	$invalid_settings['support_email'] = 'invalid-email';
	$assert( is_wp_error( SiteTabs::submit( $slug, $invalid_settings, $saved['version'] ) ) && $saved === SiteTabs::state( $slug ), 'An invalid email leaves settings intact.' );
	$assert( is_wp_error( SiteTabs::submit( $slug, [ 'provider' => 'osm' ], $saved['version'] ) ), 'An incomplete POST cannot save.' );

	$edited = [
		'provider'      => 'osm',
		'api_key'       => '',
		'support_email' => 'geo@example.com',
	];
	$ok( SiteTabs::submit( $slug, $edited, $saved['version'] ) );
	$assert( $secret === $ok( SiteTabs::values( $slug ) )['api_key'], 'A blank password preserves the stored credential.' );
	$bundle = $ok( ( new ExportSettings() )->data() );
	$assert( [ 'provider' => 'osm' ] === $bundle['settings'][ $slug ] && ! isset( $bundle['settings']['extensions'] ) && ! str_contains( wp_json_encode( $bundle ), $secret ), 'Export puts the allowlisted value directly under its slug.' );

	$importer   = new ImportSettings();
	$core_names = [
		'email',
		'captcha',
		'messages',
	];
	$core       = array_intersect_key( $bundle['settings'], array_flip( $core_names ) );
	$bundle['settings'] = $core + [ $slug => [ 'provider' => 'google' ] ];
	$assert( $core === $ok( ImportSettings::prepare( $core ) ), 'Existing core-only exports still validate.' );
	$invalid = $bundle;
	$invalid['settings'][ $slug ]['api_key'] = 'forged';
	$assert( is_wp_error( $importer->run( $invalid ) ), 'Import rejects a forged credential key.' );
	$inactive_values     = [
		'provider' => 'osm',
		'api_key'  => $secret,
	];
	add_option( $dormant_option, $inactive_values, '', false );
	$assert( ! isset( $ok( ( new ExportSettings() )->data() )['settings'][ $dormant ] ), 'Export omits an unregistered group whose option still exists.' );
	$invalid['settings'] = $core + [ $dormant => [ 'provider' => 'google' ] ];
	$assert( is_wp_error( $importer->run( $invalid ) ), 'Import rejects an unavailable extension before applying settings.' );

	// Use the current core values and suppress writes to the real CAPTCHA option.
	$keep_captcha = static function () use ( $captcha ) {
		return $captcha;
	};
	add_filter( 'pre_update_option_logical_forms_captcha', $keep_captcha );
	try {
		$result   = $ok( $importer->run( $bundle ) );
		$expected = [
			'provider'      => 'google',
			'api_key'       => $secret,
			'support_email' => 'geo@example.com',
		];
		$assert( in_array( $slug, $result['applied'], true ) && $expected === $ok( SiteTabs::values( $slug ) ), 'A native import updates the portable value and retains the destination credential.' );
		$assert( $inactive_values === get_option( $dormant_option ), 'A site settings import leaves an inactive add-on option intact.' );
	} finally {
		remove_filter( 'pre_update_option_logical_forms_captcha', $keep_captcha );
	}

	$current = $ok( SiteTabs::state( $slug ) );
	wp_set_current_user( 0 );
	$assert( $expected === API::get_site_settings( $slug ), 'Guest PHP receives saved values including the disposable credential.' );
	$assert( is_wp_error( CaptchaSettings::save( $captcha_settings ) ) && is_wp_error( Delivery::update( $email_settings['mode'], $email_settings['version'] ) ) && is_wp_error( Messages::save( $message_settings['values'], $message_settings['version'] ) ), 'Guest PHP cannot save core settings.' );
	$assert( is_wp_error( SiteTabs::submit( $slug, $request['settings'], $current['version'] ) ) && is_wp_error( ( new ExportSettings() )->data() ) && is_wp_error( $importer->run( $bundle ) ), 'Unauthenticated requests cannot save, export or import.' );
	wp_set_current_user( $admin );
	$clear = [
		'provider'      => 'google',
		'api_key'       => '',
		'support_email' => 'geo@example.com',
		'_clear'        => [ 'api_key' => '1' ],
	];
	$ok( SiteTabs::submit( $slug, $clear, $current['version'] ) );
	$assert( '' === $ok( SiteTabs::values( $slug ) )['api_key'], 'Explicit removal clears the stored credential.' );

	$map_fields = SettingsRegistry::get( $example )['sections']['map']['fields'];
	$controls   = [
		'map_provider' => $map_fields['provider'],
		'map_layers'   => $map_fields['geo_example_map_layers'],
		'connection'   => [
			'type'       => 'geo_example_geocoder',
			'value_type' => 'integer',
			'label'      => 'Example custom adapter',
			'default'    => 0,
		],
	];
	$text_controls = [
		'url',
		'date',
		'search',
		'editor',
	];

	foreach ( $text_controls as $type ) {
		$controls[ $type ] = [
			'type'       => $type,
			'value_type' => 'string',
			'label'      => ucfirst( $type ),
			'default'    => '',
		];
	}

	$ok(
		SiteTabs::register(
			$controls_slug,
			[
				'title'  => 'Disposable shared controls',
				'fields' => $controls,
			]
		)
	);
	$input = [
		'map_provider' => 'google',
		'map_layers'   => [ 'terrain' ],
		'connection'   => '0',
		'url'          => 'https://example.com/map',
		'date'         => '2028-02-29',
		'search'       => 'Seattle',
		'editor'       => '<p>Map instructions</p>',
	];
	$initial = $ok( SiteTabs::state( $controls_slug ) );
	$invalid = $input;
	$invalid['date'] = '2027-02-29';
	$assert( is_wp_error( SiteTabs::submit( $controls_slug, $invalid, $initial['version'] ) ), 'The date setting rejects an impossible date.' );
	$invalid = $input;
	$invalid['url'] = 'javascript:alert(1)';
	$assert( is_wp_error( SiteTabs::submit( $controls_slug, $invalid, $initial['version'] ) ), 'The URL setting rejects unsupported schemes.' );
	$ok( SiteTabs::submit( $controls_slug, $input, $initial['version'] ) );
	$saved = $ok( SiteTabs::state( $controls_slug ) );
	$assert( array_replace( $input, [ 'connection' => 0 ] ) === $saved['values'], 'Shared controls and the custom adapter store their declared native values.' );
	$input['map_layers'] = '';
	$ok( SiteTabs::submit( $controls_slug, $input, $saved['version'] ) );
	$assert( [] === $ok( SiteTabs::values( $controls_slug ) )['map_layers'], 'Site Settings also saves an explicitly cleared multi-select as an empty list.' );
	$assert( $before === $snapshot(), 'The three built-in site options match the starting snapshot.' );
} finally {
	wp_set_current_user( $admin );
	delete_option( $option );
	delete_option( $dormant_option );
	delete_option( 'logical_forms_site_settings_' . $controls_slug );
}

WP_CLI::success( "$checks site settings tab checks passed." );
