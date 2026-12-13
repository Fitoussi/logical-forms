<?php
/**
 * Verify real card rendering and local activation across saved license states.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

$fixture = sys_get_temp_dir() . '/lf-addon-buttons-' . uniqid();
define( 'ABSPATH', $fixture . '/' );
define( 'WP_PLUGIN_DIR', $fixture . '/plugins' );
define( 'LFORMS_PATH', dirname( __DIR__, 2 ) . '/' );
define( 'LFORMS_PLUGIN_FILE', LFORMS_PATH . 'logical-forms.php' );
define( 'LFORMS_VERSION', '0.1.0-beta.44' );
mkdir( ABSPATH . 'wp-admin/includes', 0777, true );
file_put_contents( ABSPATH . 'wp-admin/includes/plugin.php', '<?php' );

class WP_Error {

	private $message;

	public function __construct( $code, $message = '' ) {
		$this->message = $message;
	}

	public function get_error_message() {
		return $this->message;
	}
}

class AddonButtonsLicenseBase {

	private $args;

	public function __construct( $key, $args ) {
		$this->args = $args;
	}

	public function get_config( $key, $default = null ) {
		return $this->args[ $key ] ?? $default;
	}

	public function get_license_data() {
		return $GLOBALS['addon_buttons_license'];
	}

	public function get_license_key() {
		return $this->get_license_data()['key'] ?? '';
	}

	protected function get_store_url( $endpoints = null ) {
		return 'https://store.example.test';
	}
}

class AddonButtonsCatalog {

	public static function enabled(): bool {
		return false;
	}

	public static function read() {
		return [];
	}

	public static function cached() {
		return [];
	}

	public static function known() {
		return [];
	}
}

class AddonButtonsHosted {}

class_alias( AddonButtonsLicenseBase::class, 'OddlyLogical\Licensing\Compatibility\WPGeo\LicenseManagerBase' );
class_alias( AddonButtonsLicenseBase::class, 'OddlyLogical\Licensing\LicenseManagerBase' );
class_alias( AddonButtonsCatalog::class, 'LogicalForms\AddOns\StoreCatalog' );
class_alias( AddonButtonsHosted::class, 'OddlyLogical\Licensing\Store\InstallationReceiver' );
class_alias( AddonButtonsHosted::class, 'OddlyLogical\Licensing\Compatibility\WPGeo\LicenseKeyInstaller' );

function __( $value, $domain = '' ) { return $value; }
function esc_html__( $value, $domain = '' ) { return esc_html( $value ); }
function esc_html_e( $value, $domain = '' ) { echo esc_html( $value ); }
function esc_attr( $value ) { return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
function esc_html( $value ) { return esc_attr( $value ); }
function esc_url( $value ) { return esc_attr( $value ); }
function esc_url_raw( $value, $protocols = [] ) { return $value; }
function wp_strip_all_tags( $value ) { return strip_tags( $value ); }
function sanitize_text_field( $value ) { return strip_tags( $value ); }
function sanitize_key( $value ) { return $value; }
function wp_unslash( $value ) { return $value; }
function get_option( $key, $default = false ) {
	return 'lforms_license' === $key ? $GLOBALS['addon_buttons_license'] : $default;
}

function absint( $value ) { return abs( (int) $value ); }
function validate_file( $value ) { return 0; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function current_user_can( $capability, ...$args ) { return ! in_array( $capability, $GLOBALS['addon_buttons_denied'] ?? [], true ); }
function wp_is_file_mod_allowed( $context ) { return true; }
function is_multisite() { return false; }
function is_network_only_plugin( $plugin ) { return false; }
function is_plugin_active_for_network( $plugin ) { return ! empty( $GLOBALS['addon_buttons_network_active'] ) && 'logical-forms-pro/logical-forms-pro.php' === $plugin; }
function is_wp_version_compatible( $version ) { return true; }
function is_php_version_compatible( $version ) { return true; }
function validate_plugin( $plugin ) { return 0; }
function get_plugins() { return $GLOBALS['addon_buttons_plugins']; }
function get_plugin_data( $file, $markup = true, $translate = true ) { return $GLOBALS['addon_buttons_plugins'][ str_replace( WP_PLUGIN_DIR . '/', '', $file ) ]; }
function is_plugin_active( $plugin ) { return in_array( $plugin, $GLOBALS['addon_buttons_active'], true ); }
function activate_plugin( $plugin, $redirect = '' ) { $GLOBALS['addon_buttons_active'][] = $plugin; return null; }
function deactivate_plugins( $plugin, $silent = false, $network = false ) { $GLOBALS['addon_buttons_active'] = array_values( array_diff( $GLOBALS['addon_buttons_active'], [ $plugin ] ) ); }
function wp_verify_nonce( $nonce, $action ) { return $nonce === 'proof:' . $action; }
function wp_nonce_field( $action, $name ) { echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="proof:' . esc_attr( $action ) . '">'; }
function disabled( $value ) { if ( $value ) { echo 'disabled="disabled"'; } }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }

$classes = [
	'AddOns/Product',
	'AddOns/Registry',
	'AddOns/Catalog',
	'AddOns/Inventory',
	'AddOns/Installer',
	'Licensing/LicenseManager',
	'Http/RequestFields',
	'Admin/AddOnsPage',
	'UI/Icons',
];

foreach ( $classes as $class ) {
	require LFORMS_PATH . 'src/' . $class . '.php';
}

$active = 'logical-forms-pro/logical-forms-pro.php';
$inactive = 'logical-forms-create-posts/logical-forms-create-posts.php';
$GLOBALS['addon_buttons_plugins'] = [];
$installed = [
	$active,
	$inactive,
];

foreach ( $installed as $plugin ) {
	$directory = WP_PLUGIN_DIR . '/' . dirname( $plugin ) . '/vendor';
	mkdir( $directory, 0777, true );
	file_put_contents( $directory . '/autoload.php', '<?php' );
	$GLOBALS['addon_buttons_plugins'][ $plugin ] = [
		'Name'            => $plugin,
		'Version'         => '1.0',
		'RequiresWP'      => '6.5',
		'RequiresPHP'     => '7.4',
		'RequiresPlugins' => ''
	];
}

$page = new \LogicalForms\Admin\AddOnsPage();
$valid = [
	'key'     => 'synthetic-buttons-key',
	'item_id' => 372558,
	'status'  => 'valid',
	'expires' => 'lifetime'
];
$with_error = static function ( $error ) use ( $valid ) {
	$record = $valid;
	$record['status'] = 'invalid';
	$record['error'] = $error;
	return $record;
};
$cases = [
	'no-key'            => [],
	'removed-key'       => array_replace( $valid, [ 'key' => '' ] ),
	'valid'             => $valid,
	'expired'           => array_replace( $valid, [ 'status' => 'expired' ] ),
	'expired-date'      => array_replace( $valid, [ 'expires' => '2000-01-01' ] ),
	'disabled'          => $with_error( 'disabled' ),
	'invalid'           => $with_error( 'invalid' ),
	'wrong-product'     => array_replace( $valid, [ 'item_id' => 1 ] ),
	'site-inactive'     => $with_error( 'site_inactive' ),
	'activation-limit'  => $with_error( 'no_activations_left' ),
	'unverified'        => array_replace( $valid, [ 'status' => '' ] ),
	'connection-failed' => $with_error( 'connection_failed' ),
	'last-valid'        => array_replace( $valid, [ 'error' => 'connection_failed' ] ),
];
$checks = 0;
$assert = static function ( $passed, $message ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$checks;
};
$render = static function ( $data ): DOMXPath {
	ob_start();
	require LFORMS_PATH . 'templates/admin/addons-cards.php';
	$html = ob_get_clean();
	$document = new DOMDocument();
	libxml_use_internal_errors( true );
	$document->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
	libxml_clear_errors();
	return new DOMXPath( $document );
};
$eligible_states = [
	'valid',
	'last-valid',
];
$operations = [
	'deactivate',
	'activate',
];

try {
	foreach ( $cases as $name => $record ) {
		$GLOBALS['addon_buttons_license'] = $record;
		$GLOBALS['addon_buttons_active'] = [ $active ];
		$data = $page->data();
		$before = $record;
		$xpath = $render( $data );
		$has_key = ! empty( $record['key'] );
		$eligible = in_array( $name, $eligible_states, true );
		$slug     = 'logical-forms-help-scout';
		$basename = $slug . '/' . $slug . '.php';
		$key      = \LogicalForms\AddOns\Installer::resolve_license( $slug, 'standard', $basename );
		$assert( ( $eligible ? $valid['key'] : '' ) === $key, $name . ': callback uses the current suite record' );
		$assert( '' === \LogicalForms\AddOns\Installer::resolve_license( $slug, 'different', $basename ), $name . ': another package is refused' );
		$assert( '' === \LogicalForms\AddOns\Installer::resolve_license( $slug, 'standard', $slug . '/other.php' ), $name . ': another basename is refused' );
		$assert( $has_key === $data['has_license_key'], $name . ': key presence is correct' );
		$assert( 1 === $xpath->query( '//article[@id="logical-forms-pro"]//button[normalize-space()="Deactivate" and not(@disabled)]' )->length, $name . ': active add-on remains controllable' );
		$assert( 1 === $xpath->query( '//article[@id="logical-forms-create-posts"]//button[normalize-space()="Activate" and not(@disabled)]' )->length, $name . ': inactive add-on remains controllable' );
		$assert( ( $has_key && ! $eligible ? 1 : 0 ) === $xpath->query( '//*[@id="logical-forms-addons-installation-note"]' )->length, $name . ': shared note appears once only when needed' );
		$missing = '//article[@data-state="missing"]';
		$assert( 4 === $xpath->query( $missing . '//a[contains(@class,"button")]' )->length, $name . ': each missing add-on retains Learn more' );
		$assert( ( $has_key ? 4 : 0 ) === $xpath->query( $missing . '//button[normalize-space()="Install"]' )->length, $name . ': Install visibility follows saved key' );
		$assert( ( $has_key && ! $eligible ? 4 : 0 ) === $xpath->query( $missing . '//button[@disabled and @aria-describedby="logical-forms-addons-installation-note"]' )->length, $name . ': disabled installation references the shared note' );
		$assert( ( $eligible ? 4 : 0 ) === $xpath->query( $missing . '//button[not(@disabled)]' )->length, $name . ': only valid licenses enable Install' );
		$assert( 0 === $xpath->query( '//*[contains(@value,"synthetic-buttons-key")]' )->length, $name . ': fragment contains no license key' );
		$_SERVER['REQUEST_METHOD'] = 'POST';

		foreach ( $operations as $operation ) {
			$result = $page->change_state( [
				'lforms_addon'        => 'logical-forms-pro',
				'lforms_addon_action' => $operation,
				'lforms_addon_nonce'  => 'proof:lforms_addon:' . $operation . ':logical-forms-pro'
			], false );
			$assert( true === $result, $name . ': existing ' . $operation . ' handler stays license-independent' );
			$assert( ( 'activate' === $operation ) === is_plugin_active( $active ), $name . ': ' . $operation . ' changes only local activation' );
		}

		$assert( $before === $GLOBALS['addon_buttons_license'], $name . ': no license mutation' );
		$fragment = $page->cards_html();
		$assert( false === strpos( $fragment, 'synthetic-buttons-key' ), $name . ': AJAX fragment stays credential-free' );
	}

	$GLOBALS['addon_buttons_license'] = $cases['expired'];
	$GLOBALS['addon_buttons_denied'] = [ 'deactivate_plugin' ];
	$xpath = $render( $page->data() );
	$assert( 1 === $xpath->query( '//article[@id="logical-forms-pro"]//button[@disabled]' )->length, 'Native deactivation permission still applies' );
	$assert( 1 === $xpath->query( '//article[@id="logical-forms-pro"]//p[contains(@class,"requirement")]' )->length, 'Card-specific restriction remains on its card' );
	$GLOBALS['addon_buttons_denied'] = [];
	$_GET['ollicense_installation'] = str_repeat( 'a', 64 );
	$GLOBALS['addon_buttons_license'] = $valid;
	$xpath = $render( $page->data() );
	$assert( 0 === $xpath->query( '//*[@data-logical-forms-installation-resume]' )->length, 'A browser return only renders local inventory' );
	$GLOBALS['addon_buttons_license'] = [];
	$xpath = $render( $page->data() );
	$assert( 0 === $xpath->query( '//*[@data-logical-forms-installation-resume]' )->length, 'Removing a key prevents automatic held completion' );
	$assert( 0 === $xpath->query( '//article[@data-state="missing"]//button' )->length, 'Removing a key returns missing add-ons to Learn more' );
	$GLOBALS['addon_buttons_license'] = $cases['expired'];
	$data = $page->data();
	$data['cards'] = [
		'logical-forms-pro'          => $data['cards']['logical-forms-pro'],
		'logical-forms-create-posts' => $data['cards']['logical-forms-create-posts'],
	];
	$xpath = $render( $data );
	$assert( 0 === $xpath->query( '//*[@id="logical-forms-addons-installation-note"]' )->length, 'An all-installed grid needs no installation notice' );
	$GLOBALS['addon_buttons_network_active'] = true;
	$xpath = $render( $page->data() );
	$assert( 1 === $xpath->query( '//article[@id="logical-forms-pro"]//button[@disabled]' )->length, 'Network-active restrictions remain native, independent of licensing' );
} finally {
	foreach ( $installed as $plugin ) {
		$directory = WP_PLUGIN_DIR . '/' . dirname( $plugin );
		unlink( $directory . '/vendor/autoload.php' );
		rmdir( $directory . '/vendor' );
		rmdir( $directory );
	}

	rmdir( WP_PLUGIN_DIR );
	unlink( ABSPATH . 'wp-admin/includes/plugin.php' );
	rmdir( ABSPATH . 'wp-admin/includes' );
	rmdir( ABSPATH . 'wp-admin' );
	rmdir( $fixture );
}

echo $checks . " add-on card and activation assertions passed.\n";
