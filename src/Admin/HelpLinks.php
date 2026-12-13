<?php
/**
 * Consistent external setup links for administrator-owned screens.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render trusted presentation metadata without reading or saving settings.
 */
final class HelpLinks {

	/**
	 * Render add-on-owned guidance once in an existing action settings group.
	 *
	 * @param string $group Native group key.
	 * @param string $type Registered action type.
	 *
	 * @return void
	 */
	public static function render_action_group( string $group, string $type ): void {
		/**
		 * Supply informational guide links without changing action settings.
		 *
		 * @param array  $links HTTPS label/URL pairs.
		 * @param string $group Existing visible settings group.
		 * @param string $type Registered action type.
		 */
		$links = apply_filters( 'logical_forms_action_settings_group_help_links', [], $group, $type );

		if ( is_array( $links ) ) {
			self::render( $links );
		}
	}

	/**
	 * Validate optional labels and absolute HTTPS destinations without remote I/O.
	 *
	 * @param mixed $links Proposed presentation metadata.
	 *
	 * @return bool Whether every link has the supported shape.
	 */
	public static function valid( $links ): bool {
		if ( ! is_array( $links ) || ! array_is_list( $links ) ) {
			return false;
		}

		$allowed = [
			'label',
			'url',
		];

		foreach ( $links as $link ) {
			if (
				! is_array( $link )
				|| array_diff( array_keys( $link ), $allowed )
				|| ! is_string( $link['label'] ?? null )
				|| '' === trim( $link['label'] )
				|| ! is_string( $link['url'] ?? null )
				|| 'https' !== wp_parse_url( $link['url'], PHP_URL_SCHEME )
				|| ! wp_parse_url( $link['url'], PHP_URL_HOST )
			) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Open explicit external help in another tab while retaining the local draft.
	 *
	 * @param array $links Labels and HTTPS URLs declared by the screen owner.
	 *
	 * @return void
	 */
	public static function render( array $links ): void {
		if ( ! $links || ! self::valid( $links ) ) {
			return;
		}

		echo '<p class="logical-forms-help-links">';

		foreach ( $links as $link ) {
			echo '<a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link['label'] ) . ' <span aria-hidden="true">↗</span><span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'logical-forms' ) . '</span></a>';
		}

		echo '</p>';
	}
}
