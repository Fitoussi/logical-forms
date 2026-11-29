<?php
/**
 * Exercise shared-pass SDK update offers and native upgrades on owned fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Licensing\LicenseManager;
use OddlyLogical\Licensing\PluginUpdater;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if (
    ! defined( 'WP_CLI' )
    || 0 !== strpos( ABSPATH, '/private/tmp/lf-addon-updates-20261127-' )
    || 0 !== strpos( DB_NAME, 'lf_addon_updates_20261127_' )
    || ! defined( 'LF_ADDON_UPDATER_FIXTURE_MANIFEST' )
) {
	throw new RuntimeException( 'Only the owned isolated updater fixture is allowed.' );
}

/**
 * Fail acceptance independently of PHP assertion configuration.
 *
 * @param bool $passed Expected condition.
 * @param string $message Failure description.
 * @return void
 */
function lf_addon_update_check( bool $passed, string $message ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	++$GLOBALS['lf_addon_update_checks'];
}

$GLOBALS['lf_addon_update_checks'] = 0;
$GLOBALS['lf_addon_update_requests'] = [];
$manifest = json_decode( file_get_contents( LF_ADDON_UPDATER_FIXTURE_MANIFEST ), true );
$mode = $args[0] ?? 'offers';
$expected_home = $args[1] ?? home_url();
$license = get_option( 'lforms_license' );
$active = get_option( 'active_plugins' );
$network = get_site_option( 'active_sitewide_plugins' );
require_once ABSPATH . 'wp-admin/includes/update.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

if ( 'network-read' === $mode || 'network-upgrade' === $mode ) {
	$transient = get_site_transient( 'update_plugins' );

	foreach ( $manifest as $row ) {
		$plugin = $row['slug'] . '/' . $row['slug'] . '.php';
		lf_addon_update_check( isset( $transient->response[ $plugin ] ), 'Network can read the licensed subsite offer: ' . $row['slug'] );
	}
} else {
	// Registering twice must retain exactly one SDK callback per plugin identity.
	$manager = new LicenseManager();
	$manager->register_addon_updaters();
	$manager->register_addon_updaters();
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	$transient = get_site_transient( 'update_plugins' );
	$requests = $GLOBALS['lf_addon_update_requests'];

	if ( 'empty' === $mode || 'foreign' === $mode ) {
		lf_addon_update_check( [] === $requests, 'Missing/foreign suite records perform no add-on HTTP.' );

		foreach ( $manifest as $row ) {
			$plugin = $row['slug'] . '/' . $row['slug'] . '.php';
			lf_addon_update_check( ! isset( $transient->response[ $plugin ] ), 'No unauthorized offer: ' . $row['slug'] );
		}
	} else {
		lf_addon_update_check( 6 === count( array_unique( array_column( $requests, 'id' ) ) ), 'All six native product identities are requested.' );
		$updaters = [];

		foreach ( $GLOBALS['wp_filter']['pre_set_site_transient_update_plugins']->callbacks ?? [] as $entries ) {
			foreach ( $entries as $entry ) {
				$callback = $entry['function'];

				if ( is_array( $callback ) && $callback[0] instanceof PluginUpdater && 'check_update' === $callback[1] ) {
					$updaters[] = spl_object_id( $callback[0] );
				}
			}
		}

		lf_addon_update_check( 6 === count( $updaters ), 'Exactly six SDK callback owners despite repeated registration.' );

		foreach ( $requests as $request ) {
			lf_addon_update_check( ( 'denied' !== $mode ) === $request['shared_key'], 'Every add-on receives the selected suite key.' );
			lf_addon_update_check( $expected_home === $request['site'], 'Update authorization uses the licensed site URL.' );
			lf_addon_update_check( $request['current_slot'], 'Current EDD slot is selected for beta versions.' );
		}

		foreach ( $manifest as $row ) {
			$plugin = $row['slug'] . '/' . $row['slug'] . '.php';
			$offer = 'current' === $mode ? ( $transient->no_update[ $plugin ] ?? null ) : ( $transient->response[ $plugin ] ?? null );
			lf_addon_update_check( is_object( $offer ), 'Native update entry exists: ' . $row['slug'] );
			lf_addon_update_check( $row['version'] === $offer->new_version, 'Expected offered version: ' . $row['slug'] );
			lf_addon_update_check( $plugin === $offer->plugin, 'Correct plugin file identity: ' . $row['slug'] );
			lf_addon_update_check( ( 'denied' !== $mode ) === ( '' !== $offer->package ), 'Store controls licensed package availability: ' . $row['slug'] );
		}

		if ( 'upgrade' === $mode ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			$plugins = [];

			foreach ( $manifest as $row ) {
				$plugins[] = $row['slug'] . '/' . $row['slug'] . '.php';
			}

			ob_start();
			$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
			$results = $upgrader->bulk_upgrade( $plugins, [ 'clear_update_cache' => false ] );
			ob_end_clean();

			foreach ( $manifest as $row ) {
				$plugin = $row['slug'] . '/' . $row['slug'] . '.php';
				lf_addon_update_check( is_array( $results[ $plugin ] ?? null ), 'Native upgrade succeeds: ' . $row['slug'] );
				$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
				lf_addon_update_check( $row['version'] === $data['Version'], 'Installed header matches released ZIP: ' . $row['slug'] );
			}
		}

		if ( 'automatic' === $mode ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-automatic-updater.php';
			$automatic = new WP_Automatic_Updater();
			$previous = get_site_option( 'auto_update_plugins', false );
			$plugins = [];

			foreach ( $manifest as $row ) {
				$plugins[] = $row['slug'] . '/' . $row['slug'] . '.php';
			}

			update_site_option( 'auto_update_plugins', [] );
			$first = $transient->response[ $plugins[0] ];
			lf_addon_update_check( ! $automatic->should_update( 'plugin', $first, WP_PLUGIN_DIR ), 'Background upgrading requires the native opt-in.' );
			update_site_option( 'auto_update_plugins', $plugins );

			foreach ( $manifest as $row ) {
				$plugin = $row['slug'] . '/' . $row['slug'] . '.php';
				$offer = $transient->response[ $plugin ];
				lf_addon_update_check( $automatic->should_update( 'plugin', $offer, WP_PLUGIN_DIR ), 'Native opt-in permits background upgrading: ' . $row['slug'] );
				ob_start();
				$result = $automatic->update( 'plugin', $offer );
				ob_end_clean();
				lf_addon_update_check( true === $result || is_array( $result ), 'Background upgrade succeeds: ' . $row['slug'] );
				$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
				lf_addon_update_check( $row['version'] === $data['Version'], 'Background-installed version matches ZIP: ' . $row['slug'] );
			}

			if ( false === $previous ) {
				delete_site_option( 'auto_update_plugins' );
			} else {
				update_site_option( 'auto_update_plugins', $previous );
			}
		}
	}
}

if ( 'network-upgrade' === $mode ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	$plugins = [];

	foreach ( $manifest as $row ) {
		$plugins[] = $row['slug'] . '/' . $row['slug'] . '.php';
	}

	ob_start();
	$upgrader = new Plugin_Upgrader( new Automatic_Upgrader_Skin() );
	$results = $upgrader->bulk_upgrade( $plugins, [ 'clear_update_cache' => false ] );
	ob_end_clean();

	foreach ( $manifest as $row ) {
		$plugin = $row['slug'] . '/' . $row['slug'] . '.php';
		lf_addon_update_check( is_array( $results[ $plugin ] ?? null ), 'Network upgrades the subsite-authorized package: ' . $row['slug'] );
		$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
		lf_addon_update_check( $row['version'] === $data['Version'], 'Network-installed version matches ZIP: ' . $row['slug'] );
	}
}

lf_addon_update_check( $license === get_option( 'lforms_license' ), 'Suite license record is unchanged.' );
lf_addon_update_check( $active === get_option( 'active_plugins' ), 'Site activation choices are unchanged.' );
lf_addon_update_check( $network === get_site_option( 'active_sitewide_plugins' ), 'Network activation choices are unchanged.' );
echo wp_json_encode( [
	'mode'                => $mode,
	'multisite'           => is_multisite(),
	'blog_id'             => get_current_blog_id(),
	'checks'              => $GLOBALS['lf_addon_update_checks'],
	'passed'              => true,
	'core_loaded'         => defined( 'LFORMS_VERSION' ),
	'core_network_active' => is_multisite() && is_plugin_active_for_network( 'logical-forms/logical-forms.php' ),
] );
