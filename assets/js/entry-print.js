/** Open the native browser print dialog from the entry preview. */
( () => {
	const button = document.querySelector( '[data-print-entry]' );

	if ( button ) {
		button.addEventListener( 'click', () => window.print() );
		button.hidden = false;
	}
} )();
