<?php
/**
 * Normalize product identity independently of installed features or credentials.
 *
 * @package LogicalForms
 */

namespace LogicalForms\AddOns;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share one descriptor between inventory, installation and update registration.
 */
final class Product {

	/**
	 * Normalize trusted local declarations or validated store directory metadata.
	 *
	 * @param array $data Product metadata without credentials.
	 * @return array|\WP_Error Canonical descriptor or identity failure.
	 */
	public static function normalize( array $data ) {
		$plugin  = $data['plugin'] ?? '';
		$product = $data['product_id'] ?? '';
		$package = $data['package_id'] ?? '';
		$group   = $data['license_group'] ?? 'logical-forms-all-access';
		$item    = $data['item_id'] ?? 0;
		$slug    = is_string( $plugin ) ? dirname( $plugin ) : '';

		if ( ! is_string( $product ) || '' === trim( $product ) || ! is_string( $group ) || '' === trim( $group ) ) {
			return new \WP_Error( 'logical_forms_product_identity', __( 'The add-on product identity is incomplete.', 'logical-forms' ) );
		}

		if ( ! is_string( $plugin ) || 0 !== validate_file( $plugin ) || 2 !== count( explode( '/', $plugin ) ) || '' === $slug || '.' === $slug || 'php' !== pathinfo( $plugin, PATHINFO_EXTENSION ) ) {
			return new \WP_Error( 'logical_forms_product_identity', __( 'The add-on must identify a PHP file inside its plugin directory.', 'logical-forms' ) );
		}

		if ( ! is_string( $package ) || ! is_int( $item ) || 0 > $item ) {
			return new \WP_Error( 'logical_forms_product_identity', __( 'The add-on package or update product ID is invalid.', 'logical-forms' ) );
		}

		$result = [
			'slug'           => $slug,
			'plugin'         => $plugin,
			'product_id'     => $product,
			'package_id'     => $package,
			'item_id'        => $item,
			'license_group'  => $group,
			'name'           => $slug,
			'description'    => '',
			'icon'           => 'logical-forms-icon-star',
			'url'            => '',
			'latest_version' => '',
			'display_order'  => 9999,
		];
		$text   = [ 'name', 'description', 'icon', 'latest_version' ];

		foreach ( $text as $key ) {
			if ( isset( $data[ $key ] ) && is_string( $data[ $key ] ) ) {
				$result[ $key ] = sanitize_text_field( $data[ $key ] );
			}
		}

		$result['url']           = isset( $data['url'] ) && is_string( $data['url'] ) ? esc_url_raw( $data['url'], [ 'https' ] ) : '';
		$result['display_order'] = min( 9999, absint( $data['display_order'] ?? 9999 ) );
		return $result;
	}
}
