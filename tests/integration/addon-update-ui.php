<?php
/**
 * Reproduce subsite update-row and fresh network-check behavior in isolation.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '/private/tmp/lf-addon-updates-20261127-multi/' !== ABSPATH || 'lf_addon_updates_20261127_multi' !== DB_NAME ) {
	throw new RuntimeException( 'Owned test network only.' );
}

/**
 * Supply a real-shaped changelog independently of store content availability.
 *
 * @param mixed $response Existing isolated HTTP response.
 * @return mixed
 */
function lf_update_ui_changelog( $response ) {
	if ( is_array( $response ) && is_string( $response['body'] ?? null ) ) {
		$body = json_decode( $response['body'] );

		if ( is_object( $body ) && isset( $body->new_version ) ) {
			$body->sections = (object) [ 'changelog' => '<p>Beta update acceptance changelog.</p>' ];
			$body->name = 'Logical Forms Help Scout';
			$body->author = 'Oddly Logical';
			$body->version = $body->new_version;
			$body->download_link = $body->package ?? '';
			$response['body'] = wp_json_encode( $body );
		}
	}

	return $response;
}

add_filter( 'pre_http_request', 'lf_update_ui_changelog', PHP_INT_MAX );
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
require_once ABSPATH . 'wp-admin/includes/update.php';

if ( 'panel' === ( $args[0] ?? '' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	require_once ABSPATH . 'wp-admin/includes/template.php';
	set_current_screen( 'plugin-install-network' );
	$GLOBALS['hook_suffix'] = 'plugin-install.php';
	$GLOBALS['pagenow'] = 'plugin-install.php';
	register_admin_color_schemes();
	$GLOBALS['tab'] = 'plugin-information';
	$_REQUEST['plugin'] = 'logical-forms-help-scout';
	$_REQUEST['section'] = 'changelog';
	install_plugin_information();
	return;
}

$plugin = 'logical-forms-help-scout/logical-forms-help-scout.php';
$before = get_site_transient( 'update_plugins' );
$before_offer = isset( $before->response[ $plugin ] );
wp_update_plugins( [ 'isolated_ui_regression' => true ] );
$after = get_site_transient( 'update_plugins' );
$offer = $after->response[ $plugin ] ?? null;
ob_start();

if ( is_network_admin() ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-screen.php';
	require_once ABSPATH . 'wp-admin/includes/screen.php';
	set_current_screen( 'plugins-network' );
	wp_plugin_update_row( $plugin, get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false ) );
} else {
	do_action( 'after_plugin_row', $plugin, get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false ) );
}

$html = ob_get_clean();
$information = plugins_api( 'plugin_information', (object) [ 'slug' => 'logical-forms-help-scout' ] );
$sections = is_object( $information ) ? ( $information->sections ?? null ) : null;
$changelog = is_array( $sections ) ? ( $sections['changelog'] ?? null ) : ( is_object( $sections ) ? ( $sections->changelog ?? null ) : null );
$updates_page = get_plugin_updates();
$request_sites = array_values( array_unique( array_column( $GLOBALS['lf_addon_update_requests'] ?? [], 'site' ) ) );
echo wp_json_encode( [
	'blog_id'                             => get_current_blog_id(),
	'network_admin'                       => is_network_admin(),
	'core_loaded'                         => defined( 'LFORMS_VERSION' ),
	'core_version'                        => defined( 'LFORMS_VERSION' ) ? LFORMS_VERSION : null,
	'key_present'                         => ! empty( get_option( 'lforms_license', [] )['key'] ),
	'offer_before_refresh'                => $before_offer,
	'offer_after_refresh'                 => is_object( $offer ),
	'offer_has_sections'                  => is_object( $offer ) && ! empty( $offer->sections ),
	'row_shows_available_version'         => false !== strpos( $html, '0.1.0-beta.9' ),
	'row_has_details_link'                => false !== strpos( $html, 'open-plugin-details-modal' ),
	'row_has_update_link'                 => false !== strpos( $html, 'update-link' ),
	'plugin_information_has_changelog'    => ! empty( $changelog ),
	'native_updates_page_includes_plugin' => isset( $updates_page[ $plugin ] ),
	'request_sites'                       => $request_sites,
] );
