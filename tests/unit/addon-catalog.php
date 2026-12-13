<?php
/**
 * Verify product identity and merge behavior without a database or remote store.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI ) {
	exit;
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_PLUGIN_DIR', '/plugins' );
define( 'LFORMS_VERSION', '0.1.0-beta.39' );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {

	public $code;

	public function __construct( $code, $message = '' ) {
		$this->code = $code;
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function __( $value, $domain = '' ) {
	return $value;
}

function sanitize_text_field( $value ) {
	return strip_tags( $value );
}

function esc_url_raw( $value, $protocols = [] ) {
	return 'https' === parse_url( $value, PHP_URL_SCHEME ) ? $value : '';
}

function absint( $value ) {
	return abs( (int) $value );
}

function validate_file( $file ) {
	return false !== strpos( str_replace( '\\', '/', $file ), '../' ) ? 1 : 0;
}

function did_action( $hook ) {
	return 0;
}

function add_action( $hook, $callback, $priority = 10, $accepted = 1 ) {}

function do_action( $hook, ...$args ) {}

class CatalogTestProfile {

	public static function runtime() {
		return new self();
	}

	public function origin() {
		return 'https://store.example.test';
	}
}

class_alias( CatalogTestProfile::class, 'OddlyLogical\Licensing\Compatibility\WPGeo\StoreEndpointProfile' );

class CatalogTestDatabase {

	public $dbname = 'catalog_fixture';
	public $base_prefix = 'wp_';
	public $available = true;
	public $acquired = 0;
	public $released = 0;

	public function prepare( $query, ...$args ) {
		return vsprintf( $query, $args );
	}

	public function get_var( $query ) {
		if ( 0 === strpos( $query, 'SELECT GET_LOCK(' ) ) {
			if ( ! $this->available ) {
				return '0';
			}

			++$this->acquired;
		} else {
			++$this->released;
		}

		return '1';
	}
}

$GLOBALS['wpdb'] = new CatalogTestDatabase();

function get_current_network_id() {
	return 1;
}

function get_option( $key, $default = false ) {
	return $GLOBALS['catalog_site_preferences'][ $key ] ?? $default;
}

function get_site_option( $key, $default = false ) {
	return $GLOBALS['catalog_options'][ $key ] ?? $default;
}

function update_site_option( $key, $value ) {
	$GLOBALS['catalog_options'][ $key ] = $value;
}

function get_site_transient( $key ) {
	return $GLOBALS['catalog_transients'][ $key ] ?? false;
}

function set_site_transient( $key, $value, $ttl = 0 ) {
	$GLOBALS['catalog_transients'][ $key ] = $value;
}

function wp_safe_remote_get( $url, $args ) {
	$GLOBALS['catalog_requests'][] = $url;

	if ( ! empty( $GLOBALS['catalog_throw'] ) ) {
		throw new RuntimeException( 'Synthetic transport exception.' );
	}

	return $GLOBALS['catalog_response'];
}

function wp_remote_retrieve_response_code( $response ) {
	return $response['code'];
}

function wp_remote_retrieve_body( $response ) {
	return $response['body'];
}

function wp_remote_retrieve_header( $response, $header ) {
	return 'application/json';
}

require dirname( __DIR__, 2 ) . '/src/Core/Plugin.php';
require dirname( __DIR__, 2 ) . '/src/AddOns/Product.php';
require dirname( __DIR__, 2 ) . '/src/AddOns/Registry.php';

$checks = 0;
$assert = static function ( $condition ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( 'Catalog assertion ' . ( $checks + 1 ) . ' failed.' );
	}

	++$checks;
};
$seventh = [
	'plugin'        => 'logical-forms-seventh/custom.php',
	'product_id'    => 'seventh-product',
	'package_id'    => 'standard',
	'item_id'       => 900007,
	'license_group' => 'logical-forms-all-access',
	'name'          => 'Seventh add-on',
];
$normalized = \LogicalForms\AddOns\Product::normalize( $seventh );
$assert( ! is_wp_error( $normalized ) );
$assert( 'logical-forms-seventh' === $normalized['slug'] );
$assert( 'seventh-product' === $normalized['product_id'] );
$assert( 900007 === $normalized['item_id'] );
$assert( ! is_wp_error( \LogicalForms\AddOns\Product::normalize( array_replace( $seventh, [ 'product_id' => 'seventh_product' ] ) ) ) );
$assert( is_wp_error( \LogicalForms\AddOns\Product::normalize( array_replace( $seventh, [ 'product_id' => '' ] ) ) ) );
$assert( true === \LogicalForms\AddOns\Registry::register( $seventh ) );
$assert( true === \LogicalForms\AddOns\Registry::register( $seventh ) );
$assert( 1 === count( \LogicalForms\AddOns\Registry::all() ) );
$assert( is_wp_error( \LogicalForms\AddOns\Registry::register( array_replace( $seventh, [ 'item_id' => 1 ] ) ) ) );
$assert( is_wp_error( \LogicalForms\AddOns\Registry::register( array_replace( $seventh, [ 'plugin' => 'another/plugin.php' ] ) ) ) );
$invalid = [ '../outside.php', 'logical-forms-seventh/../../outside.php', 'https://foreign.test/plugin.php' ];

foreach ( $invalid as $file ) {
	$assert( is_wp_error( \LogicalForms\AddOns\Product::normalize( array_replace( $seventh, [ 'plugin' => $file ] ) ) ) );
}

$assert( is_wp_error( \LogicalForms\AddOns\Product::normalize( array_replace( $seventh, [ 'item_id' => '900007garbage' ] ) ) ) );
$incomplete = [
	'package_id' => '',
	'item_id'    => 0,
];
$assert( ! is_wp_error( \LogicalForms\AddOns\Product::normalize( array_replace( $seventh, $incomplete ) ) ) );
require dirname( __DIR__, 2 ) . '/src/AddOn.php';

class FutureCatalogAddon extends \LogicalForms\AddOn {

	protected function slug(): string {
		return 'future';
	}

	protected function minimum_core_version(): string {
		return '99.0';
	}

	protected function licensing(): array {
		return [
			'plugin'     => 'logical-forms-future/custom.php',
			'product_id' => 'future-product',
			'item_id'    => 900008,
			'package_id' => 'standard',
		];
	}

	protected function register_hooks(): void {
		throw new RuntimeException( 'Incompatible features must not start.' );
	}
}

$assert( is_wp_error( \LogicalForms\AddOn::register( FutureCatalogAddon::class ) ) );
$assert( 900008 === \LogicalForms\AddOns\Registry::all()['logical-forms-future']['item_id'] );
require dirname( __DIR__, 2 ) . '/src/AddOns/Catalog.php';
require dirname( __DIR__, 2 ) . '/src/Database/AdvisoryLock.php';
require dirname( __DIR__, 2 ) . '/src/AddOns/StoreCatalog.php';
require dirname( __DIR__, 2 ) . '/src/AddOns/Inventory.php';
$remote = [
	'product_id'         => 'seventh-product',
	'plugin_slug'        => 'logical-forms-seventh',
	'main_file'          => 'custom.php',
	'name'               => 'Seventh store title',
	'description'        => 'Published after the Core package.',
	'product_url'        => 'https://store.example.test/seventh/',
	'latest_version'     => '2.0',
	'family'             => [ 'slug' => 'logical-forms' ],
	'update_item_id'     => 900007,
	'install_package_id' => 'standard',
];
$unrelated = [
	'plugin_slug' => 'other-family',
	'product_id'  => 'other',
	'family'      => [ 'slug' => 'unrelated' ],
];
$broken = [
	'plugin_slug' => 'broken',
	'main_file'   => '../outside.php',
];
$GLOBALS['catalog_response'] = [
	'code' => 200,
	'body' => json_encode( [
		'schema_version' => 1,
		'products'       => [
			$remote,
			array_replace( $remote, $unrelated ),
			array_replace( $remote, $broken ),
		],
	] ),
];
$consent_option = \LogicalForms\AddOns\StoreCatalog::CONSENT_OPTION;
$assert( [] === \LogicalForms\AddOns\StoreCatalog::read() );
$assert( empty( $GLOBALS['catalog_requests'] ) && 0 === $GLOBALS['wpdb']->acquired );
$GLOBALS['catalog_site_preferences'][ $consent_option ] = '1';
$directory = \LogicalForms\AddOns\StoreCatalog::read();
$assert( ! is_wp_error( $directory ) && 1 === count( $directory ) );
$assert( 900007 === $directory['logical-forms-seventh']['item_id'] );
$inventory = \LogicalForms\AddOns\Inventory::all( $directory );
$assert( 'Seventh add-on' === $inventory['logical-forms-seventh']['name'] );
$assert( '2.0' === $inventory['logical-forms-seventh']['latest_version'] );
$assert( 'Published after the Core package.' === $inventory['logical-forms-seventh']['description'] );
$assert( ! isset( $inventory['other-family'] ) );
$assert( 'logical-forms-seventh/custom.php' === \LogicalForms\AddOns\Catalog::plugin( 'logical-forms-seventh' ) );
$assert( 'seventh-product' === \LogicalForms\AddOns\Catalog::package( 'logical-forms-seventh' )['product_id'] );
$assert( 372552 === $inventory['logical-forms-pro']['item_id'] );
\LogicalForms\AddOns\StoreCatalog::read();
$assert( 1 === count( $GLOBALS['catalog_requests'] ) );
$GLOBALS['catalog_site_preferences'][ $consent_option ] = '0';
$assert( [] === \LogicalForms\AddOns\StoreCatalog::read() );
$assert( 1 === count( $GLOBALS['catalog_requests'] ) );
$local_inventory = \LogicalForms\AddOns\Inventory::all( [], false );
$assert( '' === $local_inventory['logical-forms-seventh']['latest_version'] );
$GLOBALS['catalog_site_preferences'][ $consent_option ] = '1';
$GLOBALS['catalog_transients'] = [];
$GLOBALS['catalog_response'] = [
	'code' => 503,
	'body' => ''
];
$assert( is_wp_error( \LogicalForms\AddOns\StoreCatalog::read() ) );
$assert( isset( \LogicalForms\AddOns\StoreCatalog::cached()['logical-forms-seventh'] ) );
$conflicting = array_replace( $directory['logical-forms-seventh'], [ 'item_id' => 1 ] );
$inventory = \LogicalForms\AddOns\Inventory::all( [ 'logical-forms-seventh' => $conflicting ] );
$assert( 900007 === $inventory['logical-forms-seventh']['item_id'] );
$assert( ! empty( $inventory['logical-forms-seventh']['conflict'] ) );
$assert( [] === \LogicalForms\AddOns\Catalog::package( 'unknown-product' ) );
$assert( $GLOBALS['wpdb']->acquired === $GLOBALS['wpdb']->released );
$requests = count( $GLOBALS['catalog_requests'] );
$GLOBALS['wpdb']->available = false;
$assert( isset( \LogicalForms\AddOns\StoreCatalog::read()['logical-forms-seventh'] ) );
$assert( $requests === count( $GLOBALS['catalog_requests'] ) );
$GLOBALS['catalog_options'] = [];
$assert( is_wp_error( \LogicalForms\AddOns\StoreCatalog::read() ) );
$assert( $requests === count( $GLOBALS['catalog_requests'] ) );
$GLOBALS['wpdb']->available = true;
$GLOBALS['catalog_transients'] = [];
$GLOBALS['catalog_throw'] = true;

try {
	\LogicalForms\AddOns\StoreCatalog::read();
	$assert( false );
} catch ( RuntimeException $failure ) {
	$assert( 'Synthetic transport exception.' === $failure->getMessage() );
}

$assert( $GLOBALS['wpdb']->acquired === $GLOBALS['wpdb']->released );
echo $checks . " add-on catalog assertions passed.\n";
