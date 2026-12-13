<?php
/**
 * Merge online discovery, extension declarations and bundled offline identities.
 *
 * @package LogicalForms
 */

namespace LogicalForms\AddOns;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolve one product identity consistently for cards, installers and updates.
 */
final class Inventory {

	/**
	 * Merge descriptors without loading inactive plugins or changing credentials.
	 *
	 * @param array|null $remote Valid directory products; null uses the last snapshot.
	 * @param bool       $include_known Include previously discovered identities for installed add-ons.
	 * @return array Products keyed by plugin directory.
	 */
	public static function all( ?array $remote = null, bool $include_known = true ): array {
		$products = [];

		foreach ( Catalog::all() as $slug => $definition ) {
			$products[ $slug ] = Product::normalize(
				$definition + [
					'plugin'     => $slug . '/' . $slug . '.php',
					'product_id' => $slug,
					'package_id' => 'standard',
				]
			);
		}

		$discovered = null === $remote ? StoreCatalog::cached() : $remote;
		$known      = $include_known ? StoreCatalog::known() : [];

		foreach ( $known as $slug => $product ) {
			if ( ! isset( $discovered[ $slug ] ) && is_readable( WP_PLUGIN_DIR . '/' . $product['plugin'] ) ) {
				$discovered[ $slug ] = $product;
			}
		}

		foreach ( $discovered as $slug => $product ) {
			if ( ! isset( $products[ $slug ] ) ) {
				$products[ $slug ] = $product;
			} elseif ( self::same_identity( $products[ $slug ], $product ) ) {
				if ( ! $product['item_id'] ) {
					unset( $product['item_id'] );
				}

				if ( '' === $product['package_id'] ) {
					unset( $product['package_id'] );
				}

				$products[ $slug ] = array_replace( $products[ $slug ], $product );
			} else {
				$products[ $slug ]['conflict'] = true;
			}
		}

		foreach ( Registry::all() as $slug => $product ) {
			$previous     = $products[ $slug ] ?? [];
			$conflict     = $previous && ! self::same_identity( $previous, $product );
			$presentation = [ 'name', 'description', 'url', 'icon' ];

			foreach ( $presentation as $key ) {
				if ( '' === $product[ $key ] && isset( $previous[ $key ] ) ) {
					unset( $product[ $key ] );
				}
			}

			$product['latest_version'] = $previous['latest_version'] ?? '';
			$products[ $slug ]         = array_replace( $previous, $product, [ 'registered' => true ] );

			if ( $conflict ) {
				$products[ $slug ]['conflict'] = true;
			}
		}

		return $products;
	}

	/**
	 * Resolve a selected product from server-owned current inventory.
	 *
	 * @param string $slug Plugin directory selected by the caller.
	 * @param bool   $refresh Refresh public discovery before an operation.
	 * @return array|null Product descriptor, if known.
	 */
	public static function get( string $slug, bool $refresh = false ): ?array {
		if ( $refresh ) {
			StoreCatalog::read();
		}

		return self::all()[ $slug ] ?? null;
	}

	/**
	 * Match a hosted intent's stable catalog ID without treating it as a folder.
	 *
	 * @param string $id Stable store product ID.
	 * @return array|null Matching current product.
	 */
	public static function product( string $id ): ?array {
		foreach ( self::all() as $product ) {
			if ( $id === $product['product_id'] ) {
				return $product;
			}
		}

		return null;
	}

	/**
	 * Compare only technical identity, allowing missing public optional fields.
	 *
	 * @param array $local Existing descriptor.
	 * @param array $other Incoming descriptor.
	 * @return bool Whether merging cannot retarget the existing product.
	 */
	private static function same_identity( array $local, array $other ): bool {
		$keys = [ 'plugin', 'product_id', 'license_group' ];

		foreach ( $keys as $key ) {
			if ( $local[ $key ] !== $other[ $key ] ) {
				return false;
			}
		}

		return ( ! $local['item_id'] || ! $other['item_id'] || $local['item_id'] === $other['item_id'] )
			&& ( '' === $local['package_id'] || '' === $other['package_id'] || $local['package_id'] === $other['package_id'] );
	}
}
