/**
 * Keep Forms welcome and server-verified deletion dialogs over the list.
 */
const list = document.getElementById( 'logical-forms-forms-list' );
const supportsDialog = typeof document.createElement( 'dialog' ).showModal === 'function';
const welcome = document.querySelector( '[data-welcome-dialog]' );

if ( list && welcome && supportsDialog ) {
	const opener = list.querySelector( '[data-welcome-open]' );

	opener.addEventListener( 'click', ( event ) => {
		if ( event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		event.preventDefault();
		welcome.showModal();
	} );

	welcome.querySelectorAll( '[data-welcome-close]' ).forEach( ( link ) => {
		link.addEventListener( 'click', ( event ) => {
			event.preventDefault();
			welcome.close();
		} );
	} );
	welcome.addEventListener( 'close', () => opener.focus() );

	if ( welcome.open ) {
		welcome.removeAttribute( 'open' );
		welcome.showModal();
	}
}

if ( list && supportsDialog && typeof HTMLFormElement.prototype.requestSubmit === 'function' ) {
	let pending = false;
	let fallback = false;

	list.addEventListener( 'submit', async ( event ) => {
		if ( fallback || event.defaultPrevented ) {
			return;
		}

		const form = event.target;
		const submitter = event.submitter;
		const fields = new FormData( form );
		const action = fields.get( 'action' );

		if ( submitter?.name ) {
			fields.append( submitter.name, submitter.value );
		}

		const command = fields.get( fields.get( 'bulk_position' ) === 'bottom' ? 'command2' : 'command' );
		const bulk = action === 'lforms_bulk_forms' && fields.has( 'selected[]' );

		if ( command !== 'delete' || ( action !== 'lforms_manage_form' && ! bulk ) ) {
			return;
		}

		event.preventDefault();

		if ( pending ) {
			return;
		}

		pending = true;

		try {
			const response = await fetch( form.getAttribute( 'action' ), {
				method: 'POST',
				body: fields,
				headers: { Accept: 'application/json' },
				redirect: 'error',
			} );
			const result = await response.json();

			if ( ! response.ok || ! result.success || typeof result.data !== 'string' ) {
				throw new Error( 'Deletion confirmation unavailable.' );
			}

			const template = document.createElement( 'template' );
			template.innerHTML = result.data;
			const dialog = template.content.firstElementChild;
			dialog.removeAttribute( 'open' );
			list.after( dialog );

			const cancel = dialog.querySelector( '#logical-forms-delete-cancel' );
			cancel.addEventListener( 'click', ( click ) => {
				click.preventDefault();
				dialog.close();
			} );
			dialog.addEventListener( 'close', () => {
				dialog.remove();
				submitter?.focus();
			}, { once: true } );
			dialog.showModal();
		} catch {
			// Retry through the normal confirmation page if the enhanced request fails.
			fallback = true;
			form.requestSubmit( submitter || undefined );
			fallback = false;
		} finally {
			pending = false;
		}
	} );
}
