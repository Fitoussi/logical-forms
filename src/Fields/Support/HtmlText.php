<?php
/**
 * Convert formatted field values and agreement wording to readable text.
 *
 * @package LogicalForms\Fields\Support
 */

namespace LogicalForms\Fields\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share text formatting between fields that use HTML.
 */
final class HtmlText {

	/**
	 * Decode entities and collapse block and Unicode whitespace.
	 *
	 * @param string $html HTML value.
	 *
	 * @return string Readable text.
	 */
	public static function plain_text( string $html ): string {
		$html = preg_replace( '#<(script|style|iframe|object|embed|form|textarea|button|select)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$html = preg_replace( '#<br\b[^>]*>|</(?:p|div|h[1-6]|li|blockquote|pre)>#i', ' ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/[\s\x{00a0}]+/u', ' ', $text ) ?? '' );
	}
}
