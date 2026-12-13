/** Keep native add-on forms and SDK licensing together without page navigation. */
( function ( $ ) {
	const root = document.querySelector( '[data-logical-forms-addons]' );
	const settings = window.logicalFormsAddons;

	if ( ! root || ! settings ) {
		return;
	}

	const cards = root.querySelector( '[data-logical-forms-addons-cards]' );
	const feedback = root.querySelector( '[data-logical-forms-addons-feedback]' );
	let pending = false;
	let refreshQueued = false;

	/**
	 * Announce bounded plain text without rendering a remote error payload.
	 * @param {string} message Localized operation feedback.
	 * @param {boolean} error Whether the operation failed.
	 * @return {void}
	 */
	function announce( message, error ) {
		feedback.querySelector( 'p' ).textContent = message;
		feedback.classList.toggle( 'notice-error', error );
		feedback.classList.toggle( 'notice-success', ! error );
		feedback.hidden = false;

		if ( error ) {
			feedback.focus();
		}
	}

	/**
	 * Serialize this page's actions and preserve initially disabled controls.
	 * @return {Function} Restore only the captured control states.
	 */
	function lock() {
		pending = true;
		root.setAttribute( 'aria-busy', 'true' );
		const controls = Array.from( root.querySelectorAll( 'input, select, textarea, button' ) );
		const disabled = controls.map( control => control.disabled );
		controls.forEach( control => { control.disabled = true; } );
		return function unlock() {
			controls.forEach( ( control, index ) => { control.disabled = disabled[ index ]; } );
			root.removeAttribute( 'aria-busy' );
			pending = false;
		};
	}

	/**
	 * Request a fixed native endpoint; failed writes are never retried.
	 * @param {FormData} body Guarded operation or presentation-refresh fields.
	 * @return {Promise<Object>} Fresh PHP-rendered cards and optional plain feedback.
	 */
	async function request( body ) {
		let response;
		let result;

		try {
			response = await window.fetch( settings.url, {
				method: 'POST',
				credentials: 'same-origin',
				body,
			} );
			result = await response.json();
		} catch {
			throw new Error( settings.failed );
		}

		if ( ! response.ok || result?.success !== true || ( typeof result?.data?.html !== 'string' && ! result?.data?.handoff ) ) {
			throw new Error( typeof result?.data?.message === 'string' ? result.data.message : settings.failed );
		}

		return result.data;
	}

	/**
	 * Navigate the current tab using POST; proofs never enter a URL or iframe.
	 *
	 * @param {Object} handoff Server-validated store destination and browser proof.
	 * @return {void}
	 */
	function handoff( handoff ) {
		const form = document.createElement( 'form' );
		form.method = 'post';
		form.action = handoff.url;
		form.autocomplete = 'off';

		for ( const name of [ 'request_id', 'browser_token' ] ) {
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = handoff.fields[ name ];
			form.append( input );
		}

		document.body.append( form );
		HTMLFormElement.prototype.submit.call( form );
	}

	/**
	 * Refresh only card presentation after an SDK license update.
	 * @return {Promise<void>} No credential changes or plugin operation.
	 */
	async function refresh() {
		if ( pending ) {
			refreshQueued = true;
			return;
		}

		const body = new FormData();
		body.set( 'action', 'lforms_refresh_addons' );
		body.set( 'nonce', settings.nonce );
		const unlock = lock();

		try {
			const result = await request( body );
			cards.innerHTML = result.html;
		} catch ( error ) {
			announce( error.message || settings.failed, true );
		} finally {
			unlock();
			flushRefresh();
		}
	}

	/**
	 * Drain a coalesced read refresh, never a plugin mutation.
	 * @return {void}
	 */
	function flushRefresh() {
		if ( refreshQueued ) {
			refreshQueued = false;
			refresh();
		}
	}

	// SDK refresh uses a link, so disabled form controls alone cannot serialize it.
	root.addEventListener( 'click', function ( event ) {
		if ( pending && event.target.closest( '.wpgeofw-license-action' ) ) {
			event.preventDefault();
			event.stopImmediatePropagation();
		}
	}, true );

	$( root ).on( 'submit.logicalFormsAddons', '.logical-forms-catalog-preference', async function ( event ) {
		event.preventDefault();

		if ( pending ) {
			return;
		}

		const preference = this.elements.lforms_online_catalog;
		const enable = preference.value === '1';
		const toggle = this.querySelector( '[role="switch"]' );
		const body = new FormData( this );
		const unlock = lock();
		feedback.hidden = true;

		try {
			const result = await request( body );
			cards.innerHTML = result.html;
			toggle.setAttribute( 'aria-checked', String( enable ) );
			preference.value = enable ? '0' : '1';
		} catch ( error ) {
			announce( error.message || settings.failed, true );
			return;
		} finally {
			unlock();
			flushRefresh();
		}

		toggle.focus();
	} );

	$( root ).on( 'submit.logicalFormsAddons', '[data-logical-forms-addon-form]', async function ( event ) {
		event.preventDefault();

		if ( pending ) {
			return;
		}

		if ( root.querySelector( '#wpgeofw-license-block[aria-busy="true"]' ) ) {
			announce( settings.license_busy, true );
			return;
		}

		const body = new FormData( this );
		body.set( 'action', 'lforms_manage_addon' );
		const slug = body.get( 'lforms_addon' );
		const busyLabel = settings.busy_labels?.[ body.get( 'lforms_addon_action' ) ];
		const button = this.querySelector( 'button[type="submit"]' );
		const label = button.textContent;
		const unlock = lock();
		button.textContent = typeof busyLabel === 'string' ? busyLabel : settings.busy;
		feedback.hidden = true;

		try {
			const result = await request( body );

			if ( result.handoff ) {
				handoff( result.handoff );
				return;
			}

			cards.innerHTML = result.html;
			announce( result.message || '', false );
			const next = Array.from( cards.querySelectorAll( '[name="lforms_addon"]' ) ).find( input => input.value === slug );
			const card = next?.closest( '.logical-forms-addon-card' );
			const action = card?.querySelector( 'button:not(:disabled), a.button' );
			( action || card )?.focus();
		} catch ( error ) {
			announce( error.message || settings.failed, true );
		} finally {
			button.textContent = label;
			unlock();
			flushRefresh();
		}
	} );

	const returnUrl = new URL( window.location.href );

	if ( returnUrl.searchParams.get( 'ollicense_installation_result' ) === 'cancelled' ) {
		returnUrl.searchParams.delete( 'ollicense_installation_result' );
		returnUrl.searchParams.delete( 'ollicense_installation' );
		window.history.replaceState( null, '', returnUrl.href );
	}

	const nativeHandoff = root.querySelector( '[data-logical-forms-installation-handoff]' );

	if ( nativeHandoff ) {
		HTMLFormElement.prototype.submit.call( nativeHandoff );
	}

	$( document ).on( 'license:updated.logicalFormsAddons', function ( event, block ) {
		if ( block?.[ 0 ] && root.contains( block[ 0 ] ) ) {
			refresh();
		}
	} );
} )( window.jQuery );
