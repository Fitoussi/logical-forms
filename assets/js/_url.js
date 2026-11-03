/**
 * Mirror Url::normalize_value without fetching a destination or changing URL tails.
 *
 * @param {*} raw Current native value.
 * @return {*} Scheme-normalized string, or the unchanged non-string candidate.
 */
export function normalizeUrl( raw ) {
	if ( typeof raw !== 'string' ) {
		return raw;
	}
	const value = raw.replace( /^[\x00\x09-\x0d ]+|[\x00\x09-\x0d ]+$/g, '' );
	if ( ! value ) {
		return '';
	}
	if ( value.startsWith( '//' ) ) {
		return 'https:' + value;
	}
	if (
		/^[a-z][a-z0-9+.-]*:/i.test( value ) &&
		! /^(?:\[[0-9a-f:]+\]|[a-z0-9.-]+):[0-9]+(?:[/?#]|$)/i.test( value )
	) {
		return value;
	}
	return 'https://' + value;
}
