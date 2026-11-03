/**
 * Read a US editing candidate without losing a country prefix or extension.
 *
 * Partial e/ex/ext/x markers remain editable. This is a presentation parser,
 * not PHP validation: malformed pastes return null and stay visible unchanged.
 *
 * @param {string} raw Current telephone input.
 * @return {?Object} National digits, literal prefix and extension suffix.
 */
function usPhoneParts( raw ) {
	const extension = raw.match(
		/^(.*?)([ \t]*(?:ext\.?|ex|e|x)[ \t]*[0-9]*)$/i
	);
	const base = extension ? extension[ 1 ] : raw;
	const suffix = extension ? extension[ 2 ] : '';

	if ( ! /^\+?[0-9() .\t-]*$/.test( base ) ) {
		return null;
	}

	let digits = base.replace( /\D/g, '' );
	let prefix = '';

	if ( base.startsWith( '+' ) ) {
		if ( digits && ! digits.startsWith( '1' ) ) {
			return null;
		}
		prefix = digits ? '+1' : '+';
		digits = digits.slice( 1 );
	} else if (
		digits.startsWith( '1' ) &&
		( digits.length === 11 || /^1[ .\t(-]/.test( base ) )
	) {
		prefix = '1';
		digits = digits.slice( 1 );
	}

	if ( digits.length > 10 || ( suffix && digits.length !== 10 ) ) {
		return null;
	}

	return { digits, prefix, suffix, baseEnd: base.length };
}

/**
 * Format national digits progressively; never truncate or repair invalid content.
 *
 * A leading 1 becomes a country prefix when explicit or when eleven digits are
 * present. Ten-digit numbers beginning with 1 retain their national digits.
 *
 * @param {string} raw Current display value.
 * @return {string} US presentation or the unchanged incompatible candidate.
 */
export function formatUsPhone( raw ) {
	const parts = usPhoneParts( raw );

	if ( ! parts ) {
		return raw;
	}

	const { digits, prefix, suffix } = parts;
	let number = '';

	if ( digits ) {
		number = '(' + digits.slice( 0, 3 );
		if ( digits.length >= 3 ) {
			number += ')';
		}
		if ( digits.length > 3 ) {
			number += ' ' + digits.slice( 3, 6 );
		}
		if ( digits.length > 6 ) {
			number += '-' + digits.slice( 6 );
		}
	}

	let formatted = prefix + ( prefix && number ? ' ' : '' ) + number;
	if ( suffix ) {
		formatted += /^[ \t]/.test( suffix ) ? suffix : ' ' + suffix;
	} else if ( /[ \t]$/.test( raw ) && formatted ) {
		// Keep a typed separator so an extension can be entered next.
		formatted += ' ';
	}
	return formatted;
}

/**
 * Map a cursor by editable characters instead of formatter-added punctuation.
 *
 * @param {string} raw Unformatted candidate.
 * @param {string} formatted New display value.
 * @param {number} position Cursor/selection edge before formatting.
 * @return {number} Corresponding position after formatting.
 */
function phoneCursor( raw, formatted, position ) {
	let remaining = ( raw.slice( 0, position ).match( /[0-9a-z+]/gi ) || [] )
		.length;
	let cursor = 0;

	while ( cursor < formatted.length && remaining > 0 ) {
		if ( /[0-9a-z+]/i.test( formatted[ cursor ] ) ) {
			remaining--;
		}
		cursor++;
	}
	if ( position > 0 ) {
		while (
			cursor < formatted.length &&
			/[() .\t-]/.test( formatted[ cursor ] )
		) {
			cursor++;
		}
	}
	return cursor;
}

/**
 * Update the real named telephone input and retain its current selection.
 *
 * @param {HTMLInputElement} input Native telephone input.
 * @return {void}
 */
function formatPhoneInput( input ) {
	const raw = input.value;
	const formatted = formatUsPhone( raw );
	if ( raw === formatted ) {
		return;
	}
	const start = input.selectionStart;
	const end = input.selectionEnd;
	const direction = input.selectionDirection;
	input.value = formatted;
	if ( document.activeElement === input && start !== null && end !== null ) {
		input.setSelectionRange(
			phoneCursor( raw, formatted, start ),
			phoneCursor( raw, formatted, end ),
			direction
		);
	}
}

/**
 * Delete the nearest digit when Backspace/Delete encounters generated punctuation.
 *
 * Extension editing is left native. This avoids a closing parenthesis or hyphen
 * being immediately reinserted and making deletion appear stuck.
 *
 * @param {HTMLInputElement} input Native telephone input.
 * @param {InputEvent} event Pending browser edit.
 * @return {void}
 */
function deletePhoneSeparator( input, event ) {
	const backwards = event.inputType === 'deleteContentBackward';
	const forwards = event.inputType === 'deleteContentForward';
	const parts = usPhoneParts( input.value );
	const cursor = input.selectionStart;
	if (
		! ( backwards || forwards ) ||
		! parts ||
		cursor !== input.selectionEnd
	) {
		return;
	}
	let index = backwards ? cursor - 1 : cursor;
	if (
		index >= parts.baseEnd ||
		! /[() .\t-]/.test( input.value[ index ] || '' )
	) {
		return;
	}
	while (
		index >= 0 &&
		index < parts.baseEnd &&
		/[() .\t-]/.test( input.value[ index ] )
	) {
		index += backwards ? -1 : 1;
	}
	if (
		index >= 0 &&
		index < parts.baseEnd &&
		/[0-9]/.test( input.value[ index ] )
	) {
		event.preventDefault();
		input.setRangeText( '', index, index + 1, 'start' );
		// A single native event reaches existing conditional logic after formatting.
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	}
}

/**
 * Enhance US inputs inside one form; international fields remain untouched.
 *
 * Capture-phase input formatting runs before the existing conditional listeners.
 * No hidden value, maxlength, network request or per-field widget is introduced.
 *
 * @param {HTMLFormElement} form Owning frontend form.
 * @return {void}
 */
export function enhanceUsPhones( form ) {
	const selector =
		'input[data-phone-format="us"]:not(:disabled):not([readonly])';

	/**
	 * Restore presentation after native reset or browser history restoration.
	 *
	 * @return {void}
	 */
	function refresh() {
		for ( const input of form.querySelectorAll( selector ) ) {
			formatPhoneInput( input );
		}
	}

	form.addEventListener( 'beforeinput', ( event ) => {
		const input = event.target;
		if ( ! input.matches( selector ) || event.isComposing ) {
			return;
		}
		// Bulk replacement/autofill/paste must retain malformed candidates for PHP.
		if (
			event.inputType === 'insertText' &&
			event.data?.length === 1 &&
			/[^0-9]/.test( event.data )
		) {
			const candidate =
				input.value.slice( 0, input.selectionStart ) +
				event.data +
				input.value.slice( input.selectionEnd );
			if ( ! usPhoneParts( candidate ) ) {
				event.preventDefault();
			}
		}
		deletePhoneSeparator( input, event );
	} );
	form.addEventListener(
		'input',
		( event ) => {
			if ( event.target.matches( selector ) && ! event.isComposing ) {
				formatPhoneInput( event.target );
			}
		},
		true
	);
	form.addEventListener( 'compositionend', ( event ) => {
		if ( event.target.matches( selector ) ) {
			formatPhoneInput( event.target );
		}
	} );
	form.addEventListener( 'reset', () => queueMicrotask( refresh ) );
	form.addEventListener( 'logicalforms:repeater.row_added', refresh );
	window.addEventListener( 'pageshow', refresh );
	refresh();
}
