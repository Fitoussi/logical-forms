<?php
/**
 * Verify real product mappings and native EDD master-pass operations in isolation.
 *
 * @package LogicalForms\Tests
 */

use EDD\SoftwareLicensing\Licenses\License;
use EDD\SoftwareLicensing\RemoteRequests\Requests\Activate;
use EDD\SoftwareLicensing\RemoteRequests\Requests\Check;
use EDD\SoftwareLicensing\RemoteRequests\Requests\Deactivate;
use LogicalForms\AddOns\Catalog;
use LogicalForms\Licensing\LicenseManager;
use LogicalForms\Licensing\LicenseUIHelper;
use WPGeoAccountService\Catalog\ProductCatalog;
use WPGeoAccountService\Packages\EddAllAccessEntitlementResolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || '/private/tmp/lforms-pass-integration-20261124/' !== ABSPATH || ! current_user_can( 'manage_options' ) || defined( 'LFORMS_LICENSE_ITEM_ID' ) ) {
	exit( 'The owned disposable administrator fixture with the default product identity is required.' );
}

define( 'EDD_DOING_TESTS', true );

/**
 * Dispatch SDK requests to the actual native EDD remote handlers, in process.
 */
final class LogicalFormsPassTransport {

	/**
	 * Credential-free operation receipts.
	 *
	 * @var array
	 */
	public static $requests = [];

	/**
	 * Whether to simulate an unavailable store.
	 *
	 * @var bool
	 */
	public static $offline = false;

	/**
	 * Native handlers do not all return their test response.
	 *
	 * @var array
	 */
	private static $response = [];

	/**
	 * Capture an unchanged native response when its handler has no return value.
	 *
	 * @param array $response Native EDD response.
	 * @return array
	 */
	public static function capture( array $response ): array {
		self::$response = $response;
		return $response;
	}

	/**
	 * Reuse EDD's complete response and site-activation behavior without a network.
	 *
	 * @param mixed $preempt Existing HTTP short circuit.
	 * @param array $options WordPress HTTP options.
	 * @param string $url Requested store URL.
	 * @return array|WP_Error
	 */
	public static function respond( $preempt, array $options, string $url ) {
		$query = [];
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?: '', $query );
		$handlers = [
			'activate_license'   => Activate::class,
			'check_license'      => Check::class,
			'deactivate_license' => Deactivate::class,
		];
		$action = $query['edd_action'] ?? '';

		if ( 'https' !== wp_parse_url( $url, PHP_URL_SCHEME ) || 'geomywp.com' !== wp_parse_url( $url, PHP_URL_HOST ) || ! isset( $handlers[ $action ] ) ) {
			return new WP_Error( 'fixture_offline', 'Unrecognized external transport is blocked.' );
		}

		self::$requests[] = [
			'action'  => $action,
			'item_id' => (int) ( $query['item_id'] ?? 0 ),
		];

		if ( self::$offline ) {
			return new WP_Error( 'fixture_offline', 'Synthetic store outage.' );
		}

		$handler = $handlers[ $action ];
		$hooks = [
			'check_license'      => 'edd_remote_license_check_response',
			'deactivate_license' => 'edd_remote_license_deactivation_response',
		];
		$hook = $hooks[ $action ] ?? 'edd_remote_license_activation_response';
		self::$response = [];
		add_filter( $hook, [ self::class, 'capture' ], PHP_INT_MAX );

		try {
			$returned = ( new $handler() )->handle( $query );
			$body = is_array( $returned ) ? $returned : self::$response;
		} finally {
			remove_filter( $hook, [ self::class, 'capture' ], PHP_INT_MAX );
			self::$response = [];
		}

		return [
			'response' => [ 'code' => 200 ],
			'headers'  => [ 'content-type' => 'application/json' ],
			'body'     => wp_json_encode( $body ),
		];
	}
}

$checks = [];
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$readback = json_decode( file_get_contents( $args[0] ?? '' ), true );
$records = array_column( $readback['products'] ?? [], null, 'id' );
$expected = [
	'logical-forms-pro'               => 372552,
	'logical-forms-create-posts'      => 372553,
	'logical-forms-frontend-editing'  => 372554,
	'logical-forms-user-registration' => 372555,
	'logical-forms-geo-my-wp'         => 372556,
	'logical-forms-help-scout'        => 372557,
];
$ids = array_values( $expected );
$non_deliverables = [
	372558,
	372559,
];
$all_ids = array_merge( $ids, $non_deliverables );
$assert( 8 === count( $records ), 'Trusted native store readback contains all eight products' );
$assert( ! defined( 'LFORMS_LICENSE_ITEM_ID' ) && 372558 === LicenseManager::ITEM_ID, 'Normal Core uses the real master pass without a configuration override' );

foreach ( $all_ids as $id ) {
	$assert( isset( $records[ $id ] ) && 'draft' === $records[ $id ]['status'] && ! get_post( $id ), 'Store product remains Draft; its exact ID is unused in the disposable database: ' . $id );
}

global $wpdb;
$wpdb->query( 'START TRANSACTION' );
add_filter( 'pre_http_request', [ LogicalFormsPassTransport::class, 'respond' ], PHP_INT_MAX, 3 );

try {
	$term = wp_insert_term( 'Logical Forms pass QA', 'download_category' );
	$assert( ! is_wp_error( $term ), 'Owned delivery category is created' );
	$category = (int) $term['term_id'];
	$definitions = [];

	foreach ( $records as $id => $record ) {
		$post_id = wp_insert_post( [
			'import_id'   => $id,
			'post_type'   => 'download',
			'post_status' => 'publish',
			'post_title'  => $record['title'],
			'post_name'   => $record['slug'],
		], true );
		$assert( $id === $post_id, 'Exact store ID recreated only inside the isolated transaction: ' . $id );

		foreach ( $record['meta'] as $key => $value ) {
			update_post_meta( $id, $key, $value );
		}

		if ( isset( $expected[ $record['slug'] ] ) ) {
			$slug = $record['slug'];
			$assert( $id === Catalog::all()[ $slug ]['item_id'], 'Bundled numeric mapping matches the real store: ' . $slug );
			$assert( $slug === $record['meta']['_wpgeo_account_product_id'] && 'standard' === $record['meta']['_wpgeo_account_prices'][0], 'Native store and SDK slug/package identities agree: ' . $slug );
			$assert( [ 762 ] === $record['categories'] && [ 761 ] === $record['families'], 'Store add-on has the exact delivery category and family: ' . $slug );
			wp_set_object_terms( $id, [ $category ], 'download_category' );
			// Enable fixture-only eligibility; the production readback stays disabled.
			update_post_meta( $id, '_wpgeo_account_dashboard_enabled', '1' );
			$definitions[ $slug ] = [
				'product_name'        => $record['title'],
				'version_download_id' => $id,
				'packages'            => [ 'standard' => 'Standard' ],
				'delivery_mode'       => 'edd_standard',
				'downloads'           => [ $id => [ 'prices' => [ 0 => 'standard' ] ] ],
			];
		}
	}

	$pass_settings = $records[372558]['meta']['_edd_all_access_settings'];
	$assert( [ '762' ] === $pass_settings['all_access_categories'] && '0' === $pass_settings['all_access_download_limit'], 'Real pass covers only the six-add-on category with unlimited downloads' );
	$pass_settings['all_access_categories'] = [ $category ];
	update_post_meta( 372558, '_edd_all_access_settings', $pass_settings );
	update_option( 'edd_all_access_products', [ 372558 ] );
	unset( $GLOBALS['edd_all_access_downloads'] );
	$catalog = new ProductCatalog( $definitions );
	$products = $catalog->products();
	$assert( is_array( $products ) && 6 === count( $products ), 'Native service accepts all six real-ID single-package definitions' );
	$manager = new LicenseManager();
	$assert( $manager->configured() && 372558 === $manager->get_config( 'item_id' ) && 'logical-forms-all-access' === $manager->get_catalog_id(), 'Native widget manager identifies the master pass, independently of Core and add-ons' );
	$assert( false === $manager->get_config( 'enable_updater' ) && false === $manager->get_config( 'enable_action_links' ), 'Free Core has no paid updater or paid action-link registration' );
	$assert( [] === LogicalFormsPassTransport::$requests, 'Empty startup and local mapping inspection send no licensing requests' );
	$prices = [
		0 => 1,
		1 => 3,
		2 => 20
	];
	$purchase = static function ( int $download, int $price, int $limit ): array {
		$customer = new EDD_Customer();
		$customer->create( [
			'email' => 'pass-' . $download . '-' . $price . '@example.invalid',
			'name'  => 'Owned guest pass fixture',
		] );
		$order = edd_add_order( [
			'status'         => 'complete',
			'customer_id'    => $customer->id,
			'email'          => $customer->email,
			'type'           => 'sale',
			'gateway'        => 'manual',
			'currency'       => 'USD',
			'total'          => 1,
			'date_created'   => gmdate( 'Y-m-d H:i:s', time() - 60 ),
			'date_completed' => gmdate( 'Y-m-d H:i:s' ),
		] );
		edd_add_order_item( [
			'order_id'   => $order,
			'product_id' => $download,
			'price_id'   => $price,
			'cart_index' => 0,
			'type'       => 'download',
			'status'     => 'complete',
			'quantity'   => 1,
			'amount'     => 1,
			'total'      => 1,
		] );
		$license = new License();
		$created = $license->create( $download, $order, $price, 0, [
			'activation_limit' => $limit,
			'expiration_date'  => time() + YEAR_IN_SECONDS,
		] );
		return [ $order, edd_software_licensing()->get_license( $created[0] ) ];
	};

	foreach ( $prices as $price => $limit ) {
		// Each plan represents a separate store request/customer. EDD caches the
		// current purchase's licenses globally for one request, without an ID key.
		unset( $GLOBALS['eddaa_existing_licenses'] );
		list( $order, $master ) = $purchase( 372558, $price, $limit );
		$pass = new EDD_All_Access_Pass( $order, 372558, $price );
		$pass->maybe_activate();
		$pass = new EDD_All_Access_Pass( $order, 372558, $price );
		$assert( 'active' === $pass->status && $price === (int) $master->price_id, 'Native pass activates for real plan price ID ' . $price );
		( new LicenseManager( $master->key ) )->activate();
		$saved = $manager->get_license_data();
		$assert( 'valid' === $manager->catalog_status() && 372558 === $saved['item_id'] && $price === (int) $saved['type_id'], 'The single saved suite record binds the real pass and plan ' . $price );
		$assert( $limit === (int) $saved['license_limit'] && 1 === (int) $saved['site_count'], 'Native EDD supplies the site limit and single activation for plan ' . $price );
		$coverage = ( new EddAllAccessEntitlementResolver() )->coverage( $master->key, $all_ids );
		$assert( $ids === $coverage, 'Exact master covers all six add-ons and excludes Free Core and the pass for plan ' . $price );

		foreach ( $products as $slug => $product ) {
			$grant = ( new EddAllAccessEntitlementResolver() )->resolve_for_key( $master, $product, 'standard' );
			$assert( is_array( $grant ) && 372558 === $grant['license_download_id'] && $master->ID === $grant['license_id'], 'Native service binds the same master purchase to ' . $slug . ' for plan ' . $price );
		}

		$manager->refresh();
		$assert( 'valid' === $manager->catalog_status() && 1 === (int) $manager->get_license_data()['site_count'], 'Refresh reuses one master activation for plan ' . $price );
		$checked = ( new LicenseManager( $master->key ) )->check();
		$assert( is_object( $checked ) && 'valid' === $checked->license, 'Native check verifies the same site-bound master for plan ' . $price );
		$ui = new LicenseUIHelper();
		$details = $ui->prepare_license_details();
		$assert( $records[372558]['prices'][ $price ]['raw']['name'] === $details['plan'], 'Native EDD plan without a custom price-name response has the exact approved label for plan ' . $price );
		$named = $saved;
		$named['type_name'] = 'Store-provided plan';
		update_option( 'lforms_license', $named );
		$assert( 'Store-provided plan' === $ui->prepare_license_details()['plan'], 'An explicit store plan label remains authoritative for plan ' . $price );
		$named['type_name'] = '';
		$named['type_id'] = 99;
		update_option( 'lforms_license', $named );
		$assert( 'N/A' === $ui->prepare_license_details()['plan'], 'An unknown plan receives no guessed label for plan ' . $price );
		$named['type_id'] = $price;
		$named['item_id'] = 372559;
		update_option( 'lforms_license', $named );
		$assert( 'N/A' === $ui->prepare_license_details()['plan'], 'A foreign cached identity receives no pass plan label for plan ' . $price );
		update_option( 'lforms_license', $saved );
		$html = $ui->get_license_block( [ 'collapsible' => false ] );
		$assert( false === strpos( $html, $master->key ) && false !== strpos( $html, 'data-action="remove"' ), 'Native widget masks the key and retains removal for plan ' . $price );
		$removed = ( new LicenseManager( $master->key ) )->deactivate();
		$assert( true === $removed['status'] && [] === $manager->get_license_data(), 'Native deactivation removes the single local suite record for plan ' . $price );
		( new LicenseManager( $master->key ) )->activate();
		LogicalFormsPassTransport::$offline = true;
		( new LicenseManager( $master->key ) )->activate();
		$assert( 'invalid' === $manager->catalog_status() && 'connection_failed' === $manager->get_license_data()['error'], 'Store outage cannot authorize installation for plan ' . $price );
		LogicalFormsPassTransport::$offline = false;
		$master->update( [ 'expiration' => time() - DAY_IN_SECONDS ] );
		( new LicenseManager( $master->key ) )->activate();
		$assert( 'expired' === $manager->catalog_status() && 'expired' === $manager->get_license_data()['error'], 'Expired native master cannot authorize installation for plan ' . $price );
		$assert( null === ( new EddAllAccessEntitlementResolver() )->coverage( $master->key, $ids ), 'Expired master loses native add-on coverage for plan ' . $price );
		$master->update( [ 'expiration' => time() + YEAR_IN_SECONDS ] );
		$master->remove_site( home_url() );

		for ( $site = 0; $site < $limit; ++$site ) {
			$master->add_site( 'https://owned-pass-qa-' . $site . '.example' );
		}

		( new LicenseManager( $master->key ) )->activate();
		$assert( 'invalid' === $manager->catalog_status() && 'no_activations_left' === $manager->get_license_data()['error'], 'Native site limit blocks activation on an additional site for plan ' . $price );
		$master->disable();
		( new LicenseManager( $master->key ) )->activate();
		$assert( 'invalid' === $manager->catalog_status() && 'disabled' === $manager->get_license_data()['error'], 'Disabled native master is rejected for plan ' . $price );
		$assert( null === ( new EddAllAccessEntitlementResolver() )->coverage( $master->key, $ids ), 'Disabled master loses native add-on coverage for plan ' . $price );
	}

	list( $order, $other ) = $purchase( 372552, 0, 1 );
	( new LicenseManager( $other->key ) )->activate();
	$assert( 'invalid_item_id' === $manager->get_license_data()['error'], 'An individual add-on key cannot activate the master-pass widget' );
	( new LicenseManager( 'unknown-owned-fixture-key' ) )->activate();
	$assert( 'invalid' === $manager->catalog_status(), 'An unknown key cannot authorize installation' );
	$assert( '' === Catalog::plugin( 'unknown-addon' ) && [] === Catalog::package( 'unknown-addon' ), 'Unmapped add-ons cannot supply installation identities' );

	foreach ( LogicalFormsPassTransport::$requests as $request ) {
		$assert( 372558 === $request['item_id'], 'Every SDK operation targets only the approved master pass' );
	}

	echo wp_json_encode( [
		'php'             => PHP_VERSION,
		'checks'          => $checks,
		'passed'          => count( $checks ),
		'product_ids'     => $expected,
		'native_requests' => LogicalFormsPassTransport::$requests,
		'external_http'   => 0,
	], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n";
} finally {
	remove_filter( 'pre_http_request', [ LogicalFormsPassTransport::class, 'respond' ], PHP_INT_MAX );
	$wpdb->query( 'ROLLBACK' );
	wp_cache_flush();
}
