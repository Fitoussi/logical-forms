import { placeFieldError } from './_field-layout.js';

/**
 * Compare email strings using the same whitespace and case policy as PHP trim().
 *
 * This checks agreement, not ownership or email syntax. Those remain separate.
 *
 * @param {string} primary Primary address.
 * @param {string} repeated Repeated address.
 * @return {boolean} Whether both trimmed addresses agree, including two blanks.
 */
export function emailConfirmationMatches( primary, repeated ) {
	const whitespace = /^[ \t\n\r\0\x0B]+|[ \t\n\r\0\x0B]+$/g;
	return primary.replace( whitespace, '' ) === repeated.replace( whitespace, '' );
}

/**
 * Attach repeated-email feedback to one actual form, independent of duplicate IDs.
 *
 * Native validation messages complement the inline accessible error. The form's
 * existing novalidate POST still reaches PHP for syntax and required validation.
 * No repeat value is copied into the primary value or submitted field-value map.
 *
 * @param {HTMLFormElement} form Actual rendered form or saved Preview.
 * @return {void}
 */
export function enhanceEmailConfirmation( form ) {
	const pairs = [];

	for ( const repeated of form.querySelectorAll( '[data-email-confirmation]' ) ) {
		const field = repeated.closest( '.logical-forms-field' );
		const primary = field?.querySelector( '[data-email-primary]' );

		if ( ! primary ) {
			continue;
		}

		// A rejected POST is redisplay data, never the repeat's reset default.
		const current = repeated.value;
		repeated.defaultValue = '';
		repeated.value = current;

		const serverId = repeated.dataset.confirmationServerError;
		const serverError = serverId
			? [ ...field.querySelectorAll( '.logical-forms-field-error' ) ].find(
					( node ) => node.id === serverId
			  )
			: null;
		pairs.push( { primary, repeated, field, error: serverError, revealed: !! serverError } );
	}

	/**
	 * Update an owned error association without touching unrelated server feedback.
	 *
	 * @param {HTMLElement} input Native input.
	 * @param {string} id Owned error ID.
	 * @param {boolean} add Whether to retain the association.
	 * @return {void}
	 */
	function describe( input, id, add ) {
		const ids = new Set( ( input.getAttribute( 'aria-describedby' ) || '' ).split( ' ' ) );
		ids.delete( '' );
		ids.delete( id );
		if ( add ) {
			ids.add( id );
		}
		if ( ids.size ) {
			input.setAttribute( 'aria-describedby', [ ...ids ].join( ' ' ) );
		} else {
			input.removeAttribute( 'aria-describedby' );
		}
	}

	/**
	 * Recheck a pair and optionally reveal feedback after interaction or submission.
	 *
	 * @param {Object} pair Scoped controls and owned feedback state.
	 * @param {boolean} [reveal=false] Show a mismatch immediately.
	 * @return {boolean} Whether this active pair matches.
	 */
	function validate( pair, reveal = false ) {
		const { primary, repeated } = pair;
		const matches =
			primary.disabled ||
			repeated.disabled ||
			emailConfirmationMatches( primary.value, repeated.value );
		repeated.setCustomValidity( matches ? '' : repeated.dataset.confirmationMessage );
		pair.revealed = ! matches && ( pair.revealed || reveal );

		if ( pair.revealed ) {
			if ( ! pair.error ) {
				pair.error = document.createElement( 'div' );
				pair.error.className = 'logical-forms-input-error';
				pair.error.id = repeated.id + '-error';
				pair.error.setAttribute( 'role', 'alert' );
				placeFieldError( pair.field, pair.error );
			}
			pair.error.textContent = repeated.dataset.confirmationMessage;
			describe( repeated, pair.error.id, true );
			repeated.setAttribute( 'aria-invalid', 'true' );
		} else if ( pair.error ) {
			for ( const input of [ primary, repeated ] ) {
				describe( input, pair.error.id, false );
				input.removeAttribute( 'aria-invalid' );
			}
			pair.error.remove();
			pair.error = null;
			if ( repeated.dataset.confirmationServerError ) {
				for ( const anchor of form.querySelectorAll( '.logical-forms-errors a' ) ) {
					if ( anchor.getAttribute( 'href' ) === '#' + primary.id ) {
						anchor.closest( 'li' )?.remove();
					}
				}
				const summary = form.querySelector( '.logical-forms-errors' );
				if ( summary && ! summary.querySelector( 'li' ) ) {
					summary.remove();
				}
				delete repeated.dataset.confirmationServerError;
			}
		}
		return matches;
	}

	for ( const pair of pairs ) {
		for ( const input of [ pair.primary, pair.repeated ] ) {
			input.addEventListener( 'input', () => validate( pair, pair.repeated.value !== '' ) );
			input.addEventListener( 'change', () => validate( pair, pair.repeated.value !== '' ) );
		}
		pair.repeated.addEventListener( 'blur', () => validate( pair, true ) );
		validate( pair );
	}

	form.addEventListener( 'logicalforms:validate', ( event ) => {
		for ( const pair of pairs ) {
			if (
				event.detail.scope.contains( pair.field ) &&
				! validate( pair, true )
			) {
				event.detail.invalid.push( pair.repeated );
			}
		}
	} );
	form.addEventListener(
		'submit',
		( event ) => {
			if ( form.logicalFormsPages ) return;
			let firstInvalid;
			for ( const pair of pairs ) {
				if ( ! validate( pair, true ) && ! firstInvalid ) {
					firstInvalid = pair.repeated;
				}
			}
			if ( firstInvalid ) {
				event.preventDefault();
				firstInvalid.focus();
			}
		},
		true
	);
	form.addEventListener( 'logicalforms:conditions.evaluated', () => {
		for ( const pair of pairs ) {
			validate( pair );
		}
	} );
	form.addEventListener( 'reset', () => {
		queueMicrotask( () => {
			for ( const pair of pairs ) {
				pair.revealed = false;
				validate( pair );
			}
		} );
	} );
}
