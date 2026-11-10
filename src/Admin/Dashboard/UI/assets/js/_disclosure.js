/**
 * Keep a native disclosure's summary in sync with its caller-owned radio choices.
 *
 * @param {HTMLElement} root Independent Settings UI owner.
 * @return {void}
 */
export function mountDisclosures( root ) {
	const selector = '[data-settings-disclosure]';
	const owned = ( element ) => element.closest( '[data-settings-owner]' ) === root;

	/**
	 * Update the summary from the checked choice in this disclosure.
	 *
	 * @param {HTMLElement} disclosure Disclosure containing the radio choices.
	 * @return {void}
	 */
	function refresh( disclosure ) {
		if ( ! owned( disclosure ) ) {
			return;
		}

		const selected = Array.from( disclosure.querySelectorAll( 'input[type="radio"]:checked' ) )
			.filter( ( input ) => owned( input ) && input.closest( selector ) === disclosure )
			.pop();

		if ( ! selected ) {
			return;
		}

		const label = selected.closest( 'label' );
		const text = disclosure.querySelector( '[data-settings-disclosure-preview]' );
		const image = disclosure.querySelector( '[data-settings-disclosure-image]' );
		const imageSource = label?.querySelector( 'img' )?.getAttribute( 'src' );

		if ( text ) {
			text.textContent = label?.textContent.trim() || selected.value;
		}

		if ( image ) {
			if ( imageSource ) {
				image.src = imageSource;
				image.hidden = false;
			} else {
				image.removeAttribute( 'src' );
				image.hidden = true;
			}
		}
	}

	/** Refresh all owned summaries after mount, reset or a host refresh. */
	function refreshAll() {
		root.querySelectorAll( selector ).forEach( refresh );
	}

	root.addEventListener( 'change', ( event ) => {
		const disclosure = event.target.closest( selector );

		if ( disclosure && owned( event.target ) ) {
			refresh( disclosure );
		}
	} );
	root.addEventListener( 'reset', () => setTimeout( refreshAll, 0 ) );
	root.addEventListener( 'settings:refresh', refreshAll );
	root.addEventListener( 'invalid', ( event ) => {
		if ( ! owned( event.target ) ) {
			return;
		}

		// Expose the invalid control before the browser tries to focus it.
		let disclosure = event.target.closest( selector );

		while ( disclosure && owned( disclosure ) ) {
			disclosure.open = true;
			disclosure = disclosure.parentElement.closest( selector );
		}
	}, true );
	refreshAll();
}
