/**
 * Prepare one private attempt from cache-safe markup, without answers or cookies.
 *
 * A shared promise prevents concurrent uploads from receiving different attempts.
 * Controls are never refreshed after an operation has started or failed.
 *
 * @param {HTMLFormElement} form Actual form instance.
 * @return {Promise<void>} Ready controls, or a failure without replaying a write.
 */
export async function prepareAttempt( form ) {
	if ( ! form.hasAttribute( 'data-attempt-pending' ) ) return;
	if ( form.logicalFormsAttempt ) return form.logicalFormsAttempt;
	const configuration = window.logicalFormsSubmission;
	const version = form.elements.namedItem( 'logical_forms[version]' ).value;
	const pending = ( async () => {
		const controller = new AbortController();
		const timeout = window.setTimeout( () => controller.abort(), 20000 );
		try {
			const response = await fetch(
				configuration.url + Number( form.dataset.logicalForm ) + '/attempts',
				{
					method: 'POST',
					cache: 'no-store',
					credentials: 'same-origin',
					signal: controller.signal,
					headers: {
						'Content-Type': 'application/json',
						...( configuration.nonce ? { 'X-WP-Nonce': configuration.nonce } : {} ),
					},
					body: JSON.stringify( {
						logical_forms: {
							version,
						},
					} ),
				}
			);
			if ( ! response.ok ) throw new Error( configuration.failed );
			const controls = await response.json();
			const names = [ 'form_id', 'version', 'attempt', 'expires', 'token', 'complete' ];
			if (
				controls.form_id !== form.dataset.logicalForm ||
				controls.version !== version ||
				! names.every( ( name ) => typeof controls[ name ] === 'string' && form.elements.namedItem( 'logical_forms[' + name + ']' ) ) ||
				! /^[a-f0-9]{32}$/.test( controls.attempt ) ||
				! /^[a-f0-9]{64}$/.test( controls.token ) ||
				controls.complete !== controls.token
			) throw new Error( configuration.failed );
			for ( const name of names ) {
				form.elements.namedItem( 'logical_forms[' + name + ']' ).value = controls[ name ];
			}
			form.removeAttribute( 'data-attempt-pending' );
		} finally {
			window.clearTimeout( timeout );
		}
	} )();
	form.logicalFormsAttempt = pending;
	try {
		await pending;
	} finally {
		if ( form.logicalFormsAttempt === pending ) delete form.logicalFormsAttempt;
	}
}
