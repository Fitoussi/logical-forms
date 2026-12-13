<?php
/**
 * Discover add-ons through bounded public store metadata.
 *
 * @package LogicalForms\AddOns
 */

namespace LogicalForms\AddOns;

use LogicalForms\Database\AdvisoryLock;
use OddlyLogical\Licensing\Compatibility\WPGeo\StoreEndpointProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remote discovery never grants entitlement or changes local plugin identities.
 */
final class StoreCatalog {

	/**
	 * Site-local administrator preference for online catalog discovery.
	 *
	 * @var string
	 */
	public const CONSENT_OPTION = 'lforms_online_addon_catalog';

	/**
	 * Check whether this site has opted into online catalog discovery.
	 *
	 * @return bool Whether the public catalog may be requested.
	 */
	public static function enabled(): bool {
		return '1' === get_option( self::CONSENT_OPTION );
	}

	/**
	 * Read the last valid public snapshot without an HTTP request.
	 *
	 * @return array Credential-free descriptors keyed by plugin directory.
	 */
	public static function cached(): array {
		$profile = class_exists( StoreEndpointProfile::class ) ? StoreEndpointProfile::runtime() : null;
		$data    = null !== $profile ? get_site_option( 'lforms_addon_directory_' . md5( $profile->origin() ) . '_last', [] ) : [];
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Retain known identities for installed products removed from public discovery.
	 *
	 * @return array Public descriptors; callers must check actual installed files.
	 */
	public static function known(): array {
		$profile = class_exists( StoreEndpointProfile::class ) ? StoreEndpointProfile::runtime() : null;
		$data    = null !== $profile ? get_site_option( 'lforms_addon_directory_' . md5( $profile->origin() ) . '_known', [] ) : [];
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Read short-lived public descriptors from the SDK's trusted store origin.
	 *
	 * No key, account identity, ticket or download URL is cached or returned.
	 *
	 * @return array|\WP_Error Products keyed by plugin directory, or unavailable.
	 */
	public static function read() {
		global $wpdb;

		if ( ! self::enabled() ) {
			return [];
		}

		$profile = class_exists( StoreEndpointProfile::class ) ? StoreEndpointProfile::runtime() : null;

		if ( null === $profile ) {
			return self::unavailable();
		}

		$cache         = 'lforms_addon_directory_' . md5( $profile->origin() );
		$lock          = 'lforms_catalog_' . substr( hash( 'sha256', $wpdb->dbname . '|' . $wpdb->base_prefix . '|' . get_current_network_id() . '|' . $profile->origin() ), 0, 40 );
		$file_basename = '.logical-forms-catalog-' . hash( 'sha256', $lock ) . '.lock';
		$lock          = AdvisoryLock::acquire_independent( $lock, 'lforms-catalog', 0, $file_basename );

		if ( '' === $lock ) {
			$products = self::cached();
			return [] !== $products ? $products : self::unavailable();
		}

		try {
			// Read the transient only after acquiring the lock, avoiding stale negative option caches.
			return self::refresh( $profile, $cache );
		} finally {
			AdvisoryLock::release( $lock );
		}
	}

	/**
	 * Reuse or fill the catalog cache while holding the network refresh lock.
	 *
	 * @param StoreEndpointProfile $profile Trusted store profile.
	 * @param string               $cache Network transient key.
	 * @return array|\WP_Error Current public products or an unavailable result.
	 */
	private static function refresh( StoreEndpointProfile $profile, string $cache ) {
		$cached = get_site_transient( $cache );

		if ( is_array( $cached ) ) {
			return ! empty( $cached['unavailable'] ) ? self::unavailable() : $cached['products'];
		}

		$response = wp_safe_remote_get(
			$profile->origin() . '/wp-json/wpgeo-account/v1/products',
			[
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 131073,
				'headers'             => [ 'Accept' => 'application/json' ],
			]
		);
		$type     = wp_remote_retrieve_header( $response, 'content-type' );
		$body     = wp_remote_retrieve_body( $response );
		$result   = 200 === wp_remote_retrieve_response_code( $response ) && is_string( $type ) && 'application/json' === strtolower( trim( explode( ';', $type )[0] ) ) && is_string( $body )
			? self::decode( $body ) : self::unavailable();

		if ( is_wp_error( $result ) ) {
			set_site_transient( $cache, [ 'unavailable' => true ], 30 );
			return $result;
		}

		update_site_option( $cache . '_last', $result );
		update_site_option( $cache . '_known', array_replace( self::known(), $result ) );
		set_site_transient( $cache, [ 'products' => $result ], 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Accept relevant products without requiring an entry in the bundled fallback.
	 *
	 * @param string $body Bounded public-directory JSON.
	 * @return array|\WP_Error Normalized products or a metadata failure.
	 */
	private static function decode( string $body ) {
		if ( 131072 < strlen( $body ) ) {
			return self::unavailable();
		}

		$data = json_decode( $body, true, 8 );

		if (
			! is_array( $data )
			|| 1 !== ( $data['schema_version'] ?? null )
			|| ! is_array( $data['products'] ?? null )
			|| array_values( $data['products'] ) !== $data['products']
			|| 200 < count( $data['products'] )
		) {
			return self::unavailable();
		}

		$products = [];
		$seen     = [];
		$bundled  = Catalog::all();

		foreach ( $data['products'] as $entry ) {
			$slug = is_array( $entry ) ? ( $entry['plugin_slug'] ?? null ) : null;

			if ( ! is_string( $slug ) || ( 'logical-forms' !== ( $entry['family']['slug'] ?? '' ) && ! isset( $bundled[ $slug ] ) ) ) {
				continue;
			}

			$version = $entry['latest_version'] ?? '';

			if ( ! is_string( $version ) || '' === trim( $version ) || ! is_string( $entry['main_file'] ?? null ) ) {
				continue;
			}

			$product = Product::normalize(
				[
					'plugin'         => $slug . '/' . $entry['main_file'],
					'product_id'     => $entry['product_id'] ?? '',
					'package_id'     => $entry['install_package_id'] ?? '',
					'item_id'        => $entry['update_item_id'] ?? 0,
					'name'           => $entry['name'] ?? $slug,
					'description'    => $entry['description'] ?? '',
					'url'            => $entry['product_url'] ?? '',
					'icon'           => $bundled[ $slug ]['icon'] ?? 'logical-forms-icon-star',
					'latest_version' => $version,
					'display_order'  => $entry['display_order'] ?? 9999,
				]
			);

			if ( is_wp_error( $product ) || isset( $products[ $slug ] ) || isset( $seen[ $product['product_id'] ] ) ) {
				continue;
			}

			$products[ $slug ]              = $product;
			$seen[ $product['product_id'] ] = true;
		}

		return $products;
	}

	/**
	 * Keep raw store payloads out of customer-facing notices.
	 *
	 * @return \WP_Error Stable information-refresh failure.
	 */
	private static function unavailable(): \WP_Error {
		return new \WP_Error( 'logical_forms_addon_catalog', __( 'Add-on information could not be refreshed. Showing the last available catalog and installed add-ons.', 'logical-forms' ) );
	}
}
