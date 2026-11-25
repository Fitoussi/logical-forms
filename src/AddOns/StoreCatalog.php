<?php
/**
 * Enrich bundled add-on cards with bounded public store metadata.
 *
 * @package LogicalForms\AddOns
 */

namespace LogicalForms\AddOns;

use OddlyLogical\Licensing\Compatibility\WPGeo\StoreEndpointProfile;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Remote discovery never grants entitlement or changes local plugin identities.
 */
final class StoreCatalog {

	/**
	 * Read short-lived public version data from the SDK's trusted store origin.
	 *
	 * No key, account identity, ticket or download URL is cached or returned.
	 *
	 * @return array|\WP_Error Versions keyed by known add-on slug, or unavailable.
	 */
	public static function read() {
		$profile = class_exists( StoreEndpointProfile::class ) ? StoreEndpointProfile::runtime() : null;

		if ( null === $profile ) {
			return self::unavailable();
		}

		$cache = 'lforms_addon_catalog_' . md5( $profile->origin() );
		$body  = get_transient( $cache );

		if ( is_string( $body ) ) {
			return self::decode( $body );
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
		set_transient( $cache, is_wp_error( $result ) ? '' : $body, is_wp_error( $result ) ? 30 : 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Accept only public versions that match exact bundled plugin identities.
	 *
	 * @param string $body Bounded public-directory JSON.
	 * @return array|\WP_Error Known versions or a bounded metadata failure.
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

		$versions = [];

		foreach ( $data['products'] as $product ) {
			$slug = is_array( $product ) ? ( $product['plugin_slug'] ?? null ) : null;

			if ( ! is_string( $slug ) || '' === Catalog::plugin( $slug ) ) {
				continue;
			}

			$package          = Catalog::package( $slug );
			$version          = $product['latest_version'] ?? null;
			$expected_product = $package['product_id'];
			$expected_file    = $slug . '.php';
			$actual_product   = $product['product_id'] ?? null;
			$actual_file      = $product['main_file'] ?? null;

			if (
				isset( $versions[ $slug ] )
				|| $expected_product !== $actual_product
				|| $expected_file !== $actual_file
				|| ! is_string( $version )
				|| ! preg_match( '/\A[0-9][0-9A-Za-z.+-]{0,63}\z/', $version )
			) {
				return self::unavailable();
			}

			$versions[ $slug ] = $version;
		}

		return $versions;
	}

	/**
	 * Keep raw store payloads out of customer-facing notices.
	 *
	 * @return \WP_Error Stable information-refresh failure.
	 */
	private static function unavailable(): \WP_Error {
		return new \WP_Error( 'logical_forms_addon_catalog', __( 'Add-on information could not be refreshed. Try again later. Installed add-ons remain available.', 'logical-forms' ) );
	}
}
