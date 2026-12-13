/**
 * Mount Turnstile once per actual form root; never share response tokens.
 *
 * The provider script is requested only on protected forms or the admin test.
 * Page navigation keeps real controls mounted and only initializes a challenge
 * when its final page becomes visible.
 */
( function ( $ ) {
	'use strict';

	const strings = window.logicalFormsCaptcha;
	let loading;

	/**
	 * Share a single explicit-render provider script request across form instances.
	 *
	 * @return {Promise<Object>} Ready provider API.
	 */
	function provider() {
		if ( loading ) return loading;
		if ( window.turnstile?.render ) return Promise.resolve( window.turnstile );
		loading = new Promise( ( resolve, reject ) => {
			const script = document.createElement( 'script' );
			const timeout = window.setTimeout( () => {
				loading = undefined;
				script.remove();
				reject( new Error( strings.error ) );
			}, 15000 );
			script.src =
				'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit';
			script.async = true;
			script.onload = () => {
				window.clearTimeout( timeout );
				if ( ! window.turnstile ) return reject( new Error( strings.error ) );
				resolve( window.turnstile );
			};
			script.onerror = () => {
				window.clearTimeout( timeout );
				loading = undefined;
				script.remove();
				reject( new Error( strings.error ) );
			};
			document.head.appendChild( script );
		} );
		return loading;
	}

	/**
	 * Enhance one PHP-rendered widget and retain all state in its own root.
	 *
	 * @param {HTMLElement} root CAPTCHA container, including its separate token.
	 * @return {void}
	 */
	function enhance( root ) {
		if ( root.logicalFormsCaptcha ) return;
		root.logicalFormsCaptcha = true;
		const token = root.querySelector( '[data-captcha-token]' );
		const mount = root.querySelector( '[data-captcha-widget]' );
		const status = root.querySelector( '[data-captcha-status]' );
		const form = root.closest( 'form[data-logical-form]' );
		const options = JSON.parse( root.dataset.captchaOptions );
		let widget;
		let starting = false;
		let completed = 0;
		let uncertain = false;

		/**
		 * Publish a safe lifecycle event without including the verification token.
		 *
		 * @param {string} name Event suffix.
		 * @return {void}
		 */
		function emit( name ) {
			root.dispatchEvent(
				new CustomEvent( 'logicalforms:captcha.' + name, {
					bubbles: true,
				} )
			);
		}

		/**
		 * Clear expired/spent verification and ask the mounted widget to refresh.
		 *
		 * @param {string} message Visible feedback.
		 * @return {void}
		 */
		function reset( message ) {
			token.value = '';
			completed = 0;
			status.textContent = message;
			if ( widget !== undefined && window.turnstile )
				window.turnstile.reset( widget );
			emit( 'reset' );
		}

		/**
		 * Lazily initialize the challenge on the visible final page.
		 *
		 * @return {Promise<void>}
		 */
		async function start() {
			if ( widget !== undefined || starting || root.closest( '[hidden]' ) )
				return;
			starting = true;
			status.textContent = strings.loading;
			try {
				const api = await provider();
				widget = api.render( mount, {
					...options,
					'response-field': false,
					callback: ( response ) => {
						token.value = response;
						completed = Date.now();
						status.textContent = strings.ready;
						emit( 'completed' );
					},
					'expired-callback': () => {
						emit( 'expired' );
						reset( strings.expired );
					},
					'error-callback': () => {
						token.value = '';
						completed = 0;
						status.textContent = strings.error;
						emit( 'error' );
					},
					'timeout-callback': () => reset( strings.expired ),
				} );
				emit( 'mounted' );
			} catch ( error ) {
				status.textContent = strings.error;
				emit( 'error' );
			} finally {
				starting = false;
			}
		}

		if ( form ) {
			// These native event names contain dots, which jQuery treats as namespaces.
			form.addEventListener( 'logicalforms:page.changed', start );
			form.addEventListener( 'logicalforms:pages.ready', start );
			form.addEventListener(
				'logicalforms:submission.beforeRequest',
				function ( event ) {
					if ( event.detail.intent !== 'submit' ) return;
					// PHP can recover an accepted receipt after an uncertain transport.
					// New acceptance still requires authoritative verification.
					if ( uncertain ) return;
					if ( token.value && Date.now() - completed < 290000 ) return;
					event.preventDefault();
					if ( token.value ) reset( strings.expired );
					else status.textContent = strings.error;
					start();
					mount.focus();
				}
			);
			form.addEventListener(
				'logicalforms:submission.response',
				function ( event ) {
					const detail = event.detail;
					if ( detail.intent !== 'submit' ) return;
					uncertain = false;
					if ( detail.response.accepted ) {
						token.value = '';
						if ( widget !== undefined ) window.turnstile.remove( widget );
					} else reset( strings.expired );
				}
			);
			form.addEventListener( 'logicalforms:submission.error', function ( event ) {
				if ( event.detail.intent === 'submit' ) uncertain = true;
			} );
			// A reset after acceptance must never carry a spent token into a new entry.
			$( form ).on( 'reset', () => reset( '' ) );
		}

		$( root ).on( 'click', '[data-captcha-test-button]', async function () {
			if ( ! token.value ) {
				status.textContent = strings.error;
				await start();
				return;
			}
			const button = this;
			button.disabled = true;
			try {
				const result = await $.ajax( {
					url: root.dataset.testUrl,
					method: 'POST',
					headers: { 'X-WP-Nonce': root.dataset.testNonce },
					data: { token: token.value },
					timeout: 15000,
				} );
				reset( result.message );
			} catch ( failure ) {
				reset( failure.responseJSON?.message || strings.error );
			} finally {
				button.disabled = false;
			}
		} );
		start();
	}

	$( function () {
		document.querySelectorAll( '[data-captcha]' ).forEach( enhance );
	} );
} )( window.jQuery );
