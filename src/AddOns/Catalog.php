<?php
/**
 * Local identities and product information for official add-ons.
 *
 * @package LogicalForms\AddOns
 */

namespace LogicalForms\AddOns;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep marketing destinations separate from store package identities.
 */
final class Catalog {

	/**
	 * Return the bundled lineup without a network request or plugin execution.
	 *
	 * @return array Definitions keyed by their stable plugin slug.
	 */
	public static function all(): array {
		return [
			'logical-forms-pro'               => [
				'item_id'     => 372552,
				'name'        => 'Logical Forms Pro',
				'description' => __( 'Add advanced fields, calculations, conditional logic and multi-page forms.', 'logical-forms' ),
				'icon'        => 'logical-forms-icon-star',
				'url'         => 'https://logicalforms.io/add-ons/pro/',
			],
			'logical-forms-create-posts'      => [
				'item_id'     => 372553,
				'name'        => 'Create Posts',
				'description' => __( 'Create WordPress content from submissions and keep mapped posts up to date.', 'logical-forms' ),
				'icon'        => 'logical-forms-icon-file-plus',
				'url'         => 'https://logicalforms.io/add-ons/create-posts/',
			],
			'logical-forms-frontend-editing'  => [
				'item_id'     => 372554,
				'name'        => 'Front-end Editing',
				'description' => __( 'Let signed-in visitors find and edit their own submissions.', 'logical-forms' ),
				'icon'        => 'logical-forms-icon-edit',
				'url'         => 'https://logicalforms.io/add-ons/front-end-editing/',
			],
			'logical-forms-user-registration' => [
				'item_id'     => 372555,
				'name'        => 'User Registration',
				'description' => __( 'Create WordPress accounts, manage activation and let people update their profiles.', 'logical-forms' ),
				'icon'        => 'logical-forms-icon-user-plus',
				'url'         => 'https://logicalforms.io/add-ons/user-registration/',
			],
			'logical-forms-geo-my-wp'         => [
				'item_id'     => 372556,
				'name'        => 'GEO my WP',
				'description' => __( 'Save GEO my WP locations for posts and user profiles from mapped location fields.', 'logical-forms' ),
				'icon'        => 'logical-forms-icon-map',
				'url'         => 'https://logicalforms.io/add-ons/geo-my-wp/',
			],
			'logical-forms-help-scout'        => [
				'item_id'     => 372557,
				'name'        => 'Help Scout',
				'description' => __( 'Send form requests to your Help Scout inbox with the details your team needs.', 'logical-forms' ),
				'icon'        => 'logical-forms-help-scout-icon',
				'url'         => 'https://logicalforms.io/add-ons/help-scout/',
			],
		];
	}

	/**
	 * Resolve only an allowlisted canonical plugin file.
	 *
	 * @param string $slug Official add-on slug.
	 *
	 * @return string Empty for unknown identities.
	 */
	public static function plugin( string $slug ): string {
		return Inventory::get( $slug )['plugin'] ?? '';
	}

	/**
	 * Bind an official plugin to its stable store deliverable.
	 *
	 * Numeric item_id values in all() identify the approved EDD Downloads. The
	 * existing ticket protocol uses their stable catalog slugs and package names;
	 * keep that identity separate from the master pass used for license activation.
	 *
	 * @param string $slug Official add-on slug.
	 * @return array Trusted package identity, or empty for an unknown add-on.
	 */
	public static function package( string $slug ): array {
		$product = Inventory::get( $slug );

		if ( null === $product || '' === $product['package_id'] || ! empty( $product['conflict'] ) ) {
			return [];
		}

		return [
			'product_id' => $product['product_id'],
			'package_id' => $product['package_id'],
		];
	}
}
