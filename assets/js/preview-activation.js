/**
 * Activate an installed add-on explicitly, then reload the current editor URL.
 */
( function ( $ ) {
	const dialog = document.getElementById( 'logical-forms-modal' );
	const strings = window.logicalFormsPreviewActivation;
	let pending = false;

	if ( ! dialog || ! strings || ! window.logicalFormsModal ) {
		return;
	}

	/**
	 * Honor the same dirty/busy indicators as the existing Embed flow.
	 *
	 * @return {boolean} Whether refreshing could interrupt current work.
	 */
	function needsSave() {
		return Boolean( document.querySelector(
			'[data-builder-save-state][data-save-state="unsaved"], ' +
			'[data-form-builder][data-builder-busy="true"], ' +
			'[data-general-save-state][data-state="dirty"], ' +
			'[data-general-save-state][data-state="saving"]'
		) );
	}

	/**
	 * Show a plain-text response without inserting server HTML.
	 *
	 * @param {HTMLFormElement} form Current modal action form.
	 * @param {string} message Localized validation or operation result.
	 * @return {void}
	 */
	function showError( form, message ) {
		const status = form.querySelector( '[data-logical-forms-modal-status]' );
		status.textContent = message;
		status.hidden = false;
		status.focus();
	}

	$( dialog ).on( 'submit.logicalFormsPreviewActivation', 'form', async function ( event ) {
		if ( this.elements.namedItem( 'action' )?.value !== 'lforms_activate_preview' ) {
			return;
		}

		event.preventDefault();

		if ( pending ) {
			return;
		}

		if ( needsSave() ) {
			showError( this, strings.save_first );
			return;
		}

		const form = this;
		const button = form.querySelector( 'button[type="submit"]' );
		const label = button.textContent;
		pending = true;
		button.disabled = true;
		button.textContent = strings.busy;
		form.querySelector( '[data-logical-forms-modal-status]' ).hidden = true;
		window.logicalFormsModal.setBusy( true );
		let errorMessage = strings.failed;

		try {
			// The WordPress "action" input shadows form.action in native browsers.
			const response = await window.fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				credentials: 'same-origin',
				body: new FormData( form ),
			} );
			const result = await response.json();

			if ( ! response.ok || result?.success !== true ) {
				errorMessage = typeof result?.data?.message === 'string' ? result.data.message : strings.failed;
				throw new Error( errorMessage );
			}

			// Plugins register their providers on the next request. Never accept a server return URL.
			window.location.reload();
		} catch {
			pending = false;
			button.disabled = false;
			button.textContent = label;
			window.logicalFormsModal.setBusy( false );
			showError( form, errorMessage );
		}
	} );
} )( window.jQuery );
