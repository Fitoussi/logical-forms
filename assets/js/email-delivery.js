/**
 * Retain sending-preference lifecycle hooks on the global Email settings form.
 * The native PHP command remains responsible for permissions, versions and Save.
 */
for ( const form of document.querySelectorAll( '[data-email-delivery]' ) ) {
	/**
	 * Dispatch the existing native extension event and retain cancellation semantics.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @param {boolean} [cancelable] Whether subscribers may veto the native event.
	 * @return {boolean}
	 */
	const emit = ( name, cancelable = false ) =>
		form.dispatchEvent(
			new CustomEvent( 'logicalforms:settings.' + name, {
				bubbles: true,
				cancelable,
				detail: { area: 'email-delivery', element: form },
			} )
		);
	form.addEventListener( 'change', () => emit( 'change' ) );
	form.addEventListener( 'submit', ( event ) => {
		if ( ! emit( 'save.before', true ) ) {
			event.preventDefault();
		}
	} );
	emit( 'ready' );

	if ( form.dataset.saved === 'true' ) {
		emit( 'saved' );
	}

	if ( form.dataset.hasError === 'true' ) {
		emit( 'save.failed' );
	}
}
