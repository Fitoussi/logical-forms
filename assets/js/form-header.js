/**
 * Enhance the native form switcher without intercepting navigation or dirty prompts.
 */
( function ( $ ) {
	/**
	 * Close an open switcher when focus moves outside, the user clicks away or presses Escape.
	 * Native details and ordinary links remain usable without this script.
	 *
	 * @param {Event} event Pointer, focus or keyboard event.
	 * @return {void}
	 */
	function closeSwitcher( event ) {
		if ( event.type === 'keydown' && event.key !== 'Escape' ) {
			return;
		}

		$( '.logical-forms-form-switcher[open]' ).each( function () {
			if ( event.type === 'keydown' ) {
				this.open = false;
				this.querySelector( 'summary' ).focus();
			} else if ( ! this.contains( event.target ) ) {
				this.open = false;
			}
		} );
	}

	$( document ).on( 'click focusin keydown', closeSwitcher );
} )( window.jQuery );
