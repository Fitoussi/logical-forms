<?php
/**
 * Collect extension-owned update identities without starting their features.
 *
 * @package LogicalForms
 */

namespace LogicalForms\AddOns;

use LogicalForms\Core\Plugin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep runtime declarations independent of the store discovery list.
 */
final class Registry {

	/**
	 * Request-local normalized descriptors indexed by plugin directory.
	 *
	 * @var array
	 */
	private static array $products = [];

	/**
	 * Collect one product, refusing a conflicting reassignment of its identity.
	 *
	 * @param array $data Extension-owned parameters.
	 * @return true|\WP_Error Registration outcome.
	 */
	public static function register( array $data ) {
		$product = Product::normalize( $data );

		if ( is_wp_error( $product ) ) {
			return $product;
		}

		foreach ( self::$products as $existing ) {
			if ( $existing['slug'] === $product['slug'] || $existing['product_id'] === $product['product_id'] ) {
				$keys = [ 'plugin', 'product_id', 'package_id', 'item_id', 'license_group' ];

				foreach ( $keys as $key ) {
					if ( $existing[ $key ] !== $product[ $key ] ) {
						return new \WP_Error( 'logical_forms_product_conflict', __( 'Two add-ons declared conflicting update identities.', 'logical-forms' ) );
					}
				}
			}
		}

		self::$products[ $product['slug'] ] = $product;

		if ( 0 < $product['item_id'] && 'logical-forms-all-access' === $product['license_group'] ) {
			Plugin::schedule_addon_updaters();
		}

		return true;
	}

	/**
	 * Return this request's product declarations.
	 *
	 * @return array Normalized products keyed by slug.
	 */
	public static function all(): array {
		return self::$products;
	}
}
