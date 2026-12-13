import { createSaveFeedback } from './_settings-feedback.js';

/**
 * Page-owned native save feedback and documented bubbling settings events.
 */
for ( const form of document.querySelectorAll( '[data-general-settings]' ) ) {
	const $ = window.jQuery;
	const strings = JSON.parse( form.dataset.strings );
	const feedback = createSaveFeedback( form, strings );

	/**
	 * Serialize the current editable values for dirty-state comparison.
	 *
	 * @return {string}
	 */
	const snapshot = () => JSON.stringify( Array.from( new FormData( form ).entries() ) );
	const initial = snapshot();
	let submitting = false;

	/**
	 * Compare the current draft against the last saved state.
	 *
	 * @return {boolean}
	 */
	const dirty = () => form.dataset.hasError === 'true' || snapshot() !== initial;

	/**
	 * Dispatch the existing native extension event and retain cancellation semantics.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @param {Object} [detail] Event payload.
	 * @param {boolean} [cancelable] Whether subscribers may veto the native event.
	 * @return {boolean}
	 */
	const emit = ( name, detail = {}, cancelable = false ) =>
		form.dispatchEvent(
			new CustomEvent( 'logicalforms:settings.' + name, {
				bubbles: true,
				cancelable,
				detail: {
					formId: Number( form.dataset.formId ),
					section: form.dataset.settingsSection || 'general',
					element: form,
					...detail,
				},
			} )
		);

	/**
	 * Refresh this surface’s current preview, visibility and edit feedback.
	 *
	 * @return {void}
	 */
	const update = () => {
		feedback.update( dirty() );
		const select = form.querySelector( '[name="status"]' );
		if ( select ) {
			form.querySelector( '#' + CSS.escape( select.id + '-help' ) ).textContent = strings[ select.value ] || '';
		}
	};

	for ( const name of [ 'input', 'change' ] ) {
		$( form ).on( name, ( event ) => {
			update();
			emit( 'change', { name: event.target.name, dirty: dirty() } );
		} );
	}
	// Keep native validation reachable when an invalid draft was hidden by a toggle.
	form.addEventListener( 'invalid', ( event ) => {
		const field = event.target.closest( '[data-settings-visible-when][hidden]' );

		if ( field ) {
			field.removeAttribute( 'data-settings-visible-when' );
			field.hidden = false;
		}
	}, true );
	// Retain the native event for submitter/defaultPrevented and later vetoes.
	form.addEventListener( 'submit', ( event ) => {
		if ( submitting || ! emit( 'save.before', {}, true ) ) {
			event.preventDefault();
			return;
		}
		queueMicrotask( () => {
			if ( event.defaultPrevented ) {
				return;
			}
			submitting = true;
			feedback.start( event, () => { submitting = false; } );
		} );
	} );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( dirty() && ! submitting ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
	window.addEventListener( 'pageshow', () => {
		submitting = false;
		feedback.reset();
		update();
	} );
	update();
	emit( 'ready' );

	if ( form.dataset.saved === 'true' ) {
		emit( 'saved', { version: Number( form.querySelector( '[name="version"]' ).value ) } );
	}

	if ( form.dataset.hasError === 'true' ) {
		emit( 'save.failed' );
	}
}
