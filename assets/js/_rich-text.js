/**
 * Project HTML into readable text without executing markup or fetching resources.
 * Matches HtmlText::plain_text: block boundaries and Unicode whitespace become
 * one space; entities are decoded once and emoji remain Unicode code points.
 *
 * @param {string} html Editor or native textarea content.
 * @return {string} Readable text for Required, length and conditions.
 */
export function richTextPlain( html ) {
	const template = document.createElement( 'template' );
	template.innerHTML = String( html )
		.replace(
			/<(script|style|iframe|object|embed|form|textarea|button|select)\b[^>]*>[\s\S]*?<\/\1\s*>/gi,
			''
		)
		.replace( /<br\b[^>]*>|<\/(?:p|div|h[1-6]|li|blockquote|pre)>/gi, ' ' );
	return template.content.textContent.replace( /[\s\u00a0]+/gu, ' ' ).trim();
}
