<?php
/**
 * Find a form shortcode without rendering its content.
 *
 * @package LogicalForms
 */

namespace LogicalForms\Frontend;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Match a particular form in a shortcode embed.
 */
final class Shortcodes {

	/**
	 * Look for a shortcode with a matching numeric form attribute.
	 *
	 * @param string $content Saved post content.
	 * @param string $tag Registered shortcode name.
	 * @param string $attribute Attribute identifying the form.
	 * @param int    $form_id Saved form ID.
	 *
	 * @return bool Whether the content contains the requested shortcode.
	 */
	public static function contains_form( string $content, string $tag, string $attribute, int $form_id ): bool {
		preg_match_all( '/' . get_shortcode_regex( [ $tag ] ) . '/s', $content, $matches, PREG_SET_ORDER );

		foreach ( $matches as $match ) {
			$attributes = shortcode_parse_atts( $match[3] );
			$id         = $attributes[ $attribute ] ?? '';

			if ( ! ( '[' === $match[1] && ']' === $match[6] ) && is_string( $id ) && ctype_digit( $id ) && $form_id === (int) $id ) {
				return true;
			}
		}

		return false;
	}
}
