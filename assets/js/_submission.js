import { placeFieldError } from './_field-layout.js';

/**
 * Send one form instance through REST or native POST using the same envelope.
 *
 * Page validation never replaces controls. PHP owns error-summary markup and
 * authoritative validation; a failed/uncertain request retains the attempt key.
 *
 * @param {HTMLFormElement} form Actual submitted form, never a global ID lookup.
 * @return {void}
 */
export function enhanceSubmission( form ) {
	const $ = window.jQuery;
	const configuration = window.logicalFormsSubmission;
	if ( ! configuration || form.logicalFormsSubmission ) return;
	let busy = false;

	/**
	 * Apply safe PHP feedback without replacing mounted field widgets.
	 *
	 * @param {Object} result Transport-independent server feedback.
	 * @return {void}
	 */
	function feedback( result ) {
		$( form )
			.find( '[data-submission-feedback]' )
			.html( result.error_html || '' );
		if ( ! result.error_html && result.message ) {
			$( '<div>', {
				class: 'logical-forms-errors',
				role: 'alert',
				text: result.message,
			} ).appendTo( $( form ).find( '[data-submission-feedback]' ) );
		}
		const oldIds = new Set(
			Array.from(
				form.querySelectorAll(
					'.logical-forms-field-error,.logical-forms-input-error'
				),
				( error ) => error.id
			).filter( Boolean )
		);
		for ( const control of form.querySelectorAll( '[aria-describedby]' ) ) {
			const ids = control.getAttribute( 'aria-describedby' ).split( ' ' );
			if ( ! ids.some( ( id ) => oldIds.has( id ) ) ) continue;
			const retained = ids.filter( ( id ) => ! oldIds.has( id ) );
			if ( retained.length )
				control.setAttribute(
					'aria-describedby',
					retained.join( ' ' )
				);
			else control.removeAttribute( 'aria-describedby' );
			control.setAttribute( 'aria-invalid', 'false' );
		}
		$( form )
			.find( '.logical-forms-field-error,.logical-forms-input-error' )
			.remove();
		for ( const [ id, error ] of Object.entries( result.errors || {} ) ) {
			const field = form.querySelector(
				'[data-field-id="' + Number( id ) + '"]'
			);
			if ( ! field ) continue;
			const message = document.createElement( 'div' );
			message.className = 'logical-forms-field-error';
			message.dataset.serverError = '';
			message.id =
				'logical-forms-' +
				form.dataset.logicalForm +
				'-' +
				id +
				'-server-error';
			message.textContent = error.message;
			placeFieldError( field, message );
			for ( const [ rowId, rowErrors ] of Object.entries(
				error.rows || {}
			) ) {
				for ( const [ childId, childError ] of Object.entries(
					rowErrors
				) ) {
					const row = field.querySelector(
						'[data-repeater-row="' + CSS.escape( rowId ) + '"]'
					);
					const child = row?.querySelector(
						'[data-field-id="' + Number( childId ) + '"]'
					);
					if ( ! child ) continue;
					const detail = document.createElement( 'div' );
					detail.className = 'logical-forms-field-error';
					detail.dataset.serverError = '';
					detail.id = child.id + '-server-error';
					detail.textContent = childError.message;
					placeFieldError( child, detail );
					for ( const input of child.querySelectorAll(
						'input:not([type=hidden]),select,textarea'
					) ) {
						input.setAttribute( 'aria-invalid', 'true' );
						const ids = new Set(
							( input.getAttribute( 'aria-describedby' ) || '' )
								.split( ' ' )
								.filter( Boolean )
						);
						ids.add( detail.id );
						input.setAttribute(
							'aria-describedby',
							[ ...ids ].join( ' ' )
						);
					}
				}
			}
			if ( error.rows ) continue;
			for ( const control of field.querySelectorAll(
				'input:not([type=hidden]),select,textarea'
			) ) {
				control.setAttribute( 'aria-invalid', 'true' );
				const ids = new Set(
					( control.getAttribute( 'aria-describedby' ) || '' )
						.split( ' ' )
						.filter( Boolean )
				);
				ids.add( message.id );
				control.setAttribute(
					'aria-describedby',
					[ ...ids ].join( ' ' )
				);
			}
		}
		if ( result.eligible_pages?.length )
			form.logicalFormsPages?.applyResponse(
				result.page,
				result.eligible_pages,
				result.navigated ? 'next' : 'error'
			);
		if ( result.error_html && ! result.navigated )
			form.querySelector( '.logical-forms-errors' )?.focus();
	}

	/**
	 * Submit already locally checked values, retaining every page in FormData.
	 *
	 * Native navigation uses the same mounted values and browser credential marker.
	 * Only a confirmed accepted response may display confirmation or redirect.
	 *
	 * @param {string} intent next, previous or submit.
	 * @param {number|null} target Optional backward destination for the page API.
	 * @return {Promise<boolean>} Whether an AJAX transition completed.
	 */
	async function request( intent, target = null ) {
		if ( busy ) return false;
		const event = new CustomEvent(
			'logicalforms:submission.beforeRequest',
			{
				bubbles: true,
				cancelable: true,
				detail: { intent, form },
			}
		);
		if ( ! form.dispatchEvent( event ) ) return false;
		// Rich-text widgets synchronize on this event before values are serialized.
		form.dispatchEvent(
			new CustomEvent( 'logicalforms:values.sync', { bubbles: true } )
		);
		const body = new FormData( form );
		body.set( 'logical_forms[intent]', intent );
		if ( target !== null )
			body.set( 'logical_forms[target_page]', String( target ) );
		// JS navigation shares native final submission with the page-reload mode.
		if (
			form.dataset.submissionMethod === 'reload' ||
			form.dataset.submissionMethod === 'js'
		) {
			let control = form.querySelector( '[data-request-intent]' );
			if ( ! control ) {
				control = document.createElement( 'input' );
				control.type = 'hidden';
				control.name = 'logical_forms[intent]';
				control.dataset.requestIntent = '';
				form.append( control );
			}
			control.value = intent;
			if ( target !== null ) {
				$( '<input>', {
					type: 'hidden',
					name: 'logical_forms[target_page]',
					value: target,
				} ).appendTo( form );
			}
			busy = true;
			form.setAttribute( 'aria-busy', 'true' );
			HTMLFormElement.prototype.submit.call( form );
			return false;
		}
		busy = true;
		const buttons = Array.from(
			form.querySelectorAll( 'button[type="submit"]' )
		);
		const disabled = buttons.map( ( button ) => button.disabled );
		const active = buttons.find(
			( button ) =>
				button.value === intent && ! button.closest( '[hidden]' )
		);
		const text = active?.textContent;
		form.setAttribute( 'aria-busy', 'true' );
		buttons.forEach( ( button ) => {
			button.disabled = true;
		} );
		if ( active ) active.textContent = form.dataset.processingLabel;
		try {
			let response;
			try {
				response = await $.ajax( {
					url:
						configuration.url +
						Number( form.dataset.logicalForm ) +
						'/submissions',
					method: 'POST',
					data: body,
					processData: false,
					contentType: false,
					headers: configuration.nonce
						? { 'X-WP-Nonce': configuration.nonce }
						: {},
					timeout: 60000,
				} );
			} catch ( failure ) {
				if (
					! failure.responseJSON ||
					! Object.hasOwn( failure.responseJSON, 'accepted' )
				)
					throw failure;
				response = failure.responseJSON;
			}
			form.dispatchEvent(
				new CustomEvent( 'logicalforms:submission.response', {
					bubbles: true,
					detail: { intent, response, form },
				} )
			);
			if ( response.accepted ) {
				if ( response.confirmation?.type === 'redirect' )
					window.location.assign( response.confirmation.url );
				else $( form ).replaceWith( response.confirmation_html );
				return true;
			}
			feedback( response );
			return !! response.navigated;
		} catch ( failure ) {
			const message = document.createElement( 'div' );
			message.className = 'logical-forms-errors';
			message.setAttribute( 'role', 'alert' );
			message.textContent = configuration.failed;
			$( form )
				.find( '[data-submission-feedback]' )
				.empty()
				.append( message );
			form.dispatchEvent(
				new CustomEvent( 'logicalforms:submission.error', {
					bubbles: true,
					detail: { intent, form },
				} )
			);
			return false;
		} finally {
			busy = false;
			form.removeAttribute( 'aria-busy' );
			buttons.forEach( ( button, index ) => {
				button.disabled = disabled[ index ];
			} );
			if ( active ) active.textContent = text;
		}
	}

	form.logicalFormsSubmission = { request };
	$( form ).on( 'click', '[data-error-target]', function ( event ) {
		if ( form.logicalFormsPages ) return;
		event.preventDefault();
		const exact = Array.from( form.querySelectorAll( '[id]' ) ).find(
			( item ) => item.id === this.dataset.errorTarget
		);
		const field = form.querySelector(
			'[data-field-id="' + Number( this.dataset.errorField ) + '"]'
		);
		const target =
			exact ||
			field?.querySelector(
				'input:not([type=hidden]):not(:disabled),select:not(:disabled),textarea:not(:disabled)'
			);
		if ( target?.tomselect ) target.tomselect.focus();
		else if ( target && window.tinymce?.get( target.id ) )
			window.tinymce.get( target.id ).focus();
		else target?.focus();
	} );
	$( form ).on( 'submit', function ( event ) {
		if (
			event.isDefaultPrevented() ||
			event.originalEvent?.defaultPrevented
		)
			return;
		event.preventDefault();
		request( 'submit' );
	} );
	$( window ).on( 'pageshow', () => {
		busy = false;
		form.removeAttribute( 'aria-busy' );
	} );
}
