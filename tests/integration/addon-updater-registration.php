<?php
/**
 * Verify suite updates after normal WordPress bootstrap, without explicit updater calls.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\AddOns\Registry;
use LogicalForms\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'LFORMS_UPDATER_TEST' ) || ! LFORMS_UPDATER_TEST || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ) {
	throw new RuntimeException( 'Use an isolated, offline updater test installation.' );
}

$mode = $args[0] ?? '';
$expected_products = (int) ( $args[1] ?? -1 );
$expected_priority = 'idle' === $mode ? false : 5;
$callback = [ Plugin::class, 'register_addon_updaters' ];

if ( $expected_priority !== has_action( 'init', $callback ) || count( Registry::all() ) !== $expected_products ) {
	throw new RuntimeException( 'Unexpected suite registration or add-on lifecycle timing.' );
}

$headers = get_file_data( LFORMS_PLUGIN_FILE, [ 'UpdateURI' => 'Update URI' ] );

if ( '' !== $headers['UpdateURI'] || defined( 'LFORMS_BETA_UPDATES' ) ) {
	throw new RuntimeException( 'Free Core must use the WordPress.org update channel.' );
}

$products = [
	372552 => 'logical-forms-pro',
	372553 => 'logical-forms-create-posts',
];
$expected = 'local' === $mode || 'network' === $mode ? $products : [];
$expected_url = 'network' === $mode ? 'https://network-license.example.test' : home_url();
$requests = [];
$intercept = static function ( $response, $options, $url ) use ( &$requests, $expected, $expected_url, $mode ) {
	parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
	$item = (int) ( $query['item_id'] ?? 0 );

	if (
		! isset( $expected[ $item ] )
		|| 'get_version' !== ( $query['edd_action'] ?? '' )
		|| $expected[ $item ] !== ( $query['slug'] ?? '' )
		|| 'fixture-' . $mode !== ( $query['license'] ?? '' )
		|| $expected_url !== ( $query['url'] ?? '' )
	) {
		throw new RuntimeException( 'Unexpected update request or license context.' );
	}

	$requests[] = $item;
	$offer = [
		'new_version' => '99.0.0',
		'icons'       => [],
		'banners'     => [],
	];

	return [
		'response' => [ 'code' => 200 ],
		'body'     => wp_json_encode( $offer ),
	];
};

// A directory offer for Core must survive every paid add-on registration state.
$directory_offer = (object) [
	'plugin'      => LFORMS_BASENAME,
	'new_version' => '99.1.0',
	'package'     => 'https://downloads.wordpress.org/plugin/logical-forms.99.1.0.zip',
];
$updates = new stdClass();
$updates->response = [ LFORMS_BASENAME => clone $directory_offer ];

add_filter( 'pre_http_request', $intercept, PHP_INT_MAX, 3 );
add_filter( 'wpgeo_framework_disable_version_cache', '__return_true' );

try {
	$updates = apply_filters( 'pre_set_site_transient_update_plugins', $updates, 'update_plugins' );
} finally {
	remove_filter( 'pre_http_request', $intercept, PHP_INT_MAX );
	remove_filter( 'wpgeo_framework_disable_version_cache', '__return_true' );
}

if ( (array) $directory_offer !== (array) ( $updates->response[ LFORMS_BASENAME ] ?? [] ) ) {
	throw new RuntimeException( 'The WordPress.org update offer for Free Core changed.' );
}

sort( $requests );

if ( array_keys( $expected ) !== $requests ) {
	throw new RuntimeException( 'Expected exactly one check per eligible installed companion.' );
}

foreach ( $expected as $slug ) {
	$file = $slug . '/' . $slug . '.php';

	if ( '99.0.0' !== ( $updates->response[ $file ]->new_version ?? '' ) ) {
		throw new RuntimeException( 'Missing WordPress update offer for ' . $slug );
	}
}

echo wp_json_encode( [
	'mode'     => $mode,
	'products' => $expected_products,
	'offers'   => count( $requests ),
] );
