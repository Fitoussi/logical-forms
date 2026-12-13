/**
 * Match the exact positions compiled by PHP, including whole optional endings.
 * Library isComplete deliberately does not own acceptance of optional groups.
 *
 * @param {Object} compiled Shared literal/token positions.
 * @param {string} value Normalized formatted candidate.
 * @return {boolean} Whether the value matches; Required owns empty values.
 */
export function validMask( compiled, value ) {
	if ( ! value || ! compiled?.tokens?.length ) {
		return true;
	}
	const characters = Array.from( value );
	if (
		characters.length !== compiled.required &&
		characters.length !== compiled.tokens.length
	) {
		return false;
	}
	const patterns = { 9: /^[0-9]$/, a: /^[a-zA-Z]$/, '*': /^[a-zA-Z0-9]$/ };
	for ( const [ index, character ] of characters.entries() ) {
		const token = compiled.tokens[ index ];
		if (
			token.type === 'literal'
				? character !== token.value
				: ! patterns[ token.type ].test( character )
		) {
			return false;
		}
	}
	return true;
}

/**
 * Produce an inert local example while the administrator edits a draft pattern.
 * Save owns grammar validation; no server request is needed for this hint.
 *
 * @param {string} pattern Draft expression.
 * @return {string} Example without optional delimiters or escape markers.
 */
export function maskExample( pattern ) {
	let example = '';
	let escaped = false;
	for ( const character of pattern || '' ) {
		if ( ! escaped && character === '\\' ) {
			escaped = true;
			continue;
		}
		if ( escaped ) {
			example += character;
		} else if ( character === '9' ) {
			example += '0';
		} else if ( character === 'a' || character === '*' ) {
			example += 'A';
		} else if ( character !== '[' && character !== ']' ) {
			example += character;
		}
		escaped = false;
	}
	return example;
}

/**
 * Check that a vendor formatting operation only inserted known literals.
 * Reject a bulk edit if the library dropped, changed or truncated user data.
 *
 * @param {Object} compiled Shared positions.
 * @param {string} raw Pasted/autofilled candidate.
 * @param {string} formatted Vendor-formatted candidate, possibly incomplete.
 * @return {boolean} Whether every supplied character survives in order.
 */
export function preservesMaskInput( compiled, raw, formatted ) {
	const characters = Array.from( raw );
	let position = 0;
	for ( const [ index, character ] of Array.from( formatted ).entries() ) {
		const token = compiled.tokens[ index ];
		if ( ! token ) return false;
		if ( token.type === 'literal' ) {
			if ( characters[ position ] === character ) position++;
		} else {
			if ( characters[ position ] !== character ) return false;
			position++;
		}
	}
	return position === characters.length;
}
