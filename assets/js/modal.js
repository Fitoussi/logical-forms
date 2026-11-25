/**
 * Open registered PHP presentations through triggers or logicalFormsModal.open().
 */
( function ( $ ) {
	const dialog = document.getElementById( 'logical-forms-modal' );

	// Native links remain useful without dialog support or JavaScript.
	if ( ! dialog || typeof dialog.showModal !== 'function' ) {
		return;
	}

	const body = dialog.querySelector( '[data-logical-forms-modal-body]' );
	const closeButton = dialog.querySelector( '[data-logical-forms-modal-close]' );
	const templates = new Map();
	let opener = null;
	let busy = false;

	$( 'template[data-logical-forms-modal-content]' ).each( function () {
		templates.set( this.dataset.logicalFormsModalContent, this );
	} );

	/**
	 * Open registered content; arbitrary HTML is never accepted from JavaScript.
	 *
	 * @param {string} key Registered PHP presentation key.
	 * @param {HTMLElement} [trigger] Control to refocus after closing.
	 * @return {boolean} Whether the dialog opened.
	 */
	function open( key, trigger ) {
		const template = templates.get( key );

		if ( ! template || dialog.open ) {
			return false;
		}

		opener = trigger || document.activeElement;
		body.replaceChildren( template.content.cloneNode( true ) );

		if ( body.querySelector( '#logical-forms-modal-intro' ) ) {
			dialog.setAttribute( 'aria-describedby', 'logical-forms-modal-intro' );
		} else {
			dialog.removeAttribute( 'aria-describedby' );
		}

		dialog.showModal();
		document.body.classList.add( 'logical-forms-modal-open' );
		closeButton.focus();
		return true;
	}

	/**
	 * Close the presentation through the native dialog lifecycle.
	 *
	 * @return {void}
	 */
	function close() {
		if ( dialog.open && ! busy ) {
			dialog.close();
		}
	}

	/**
	 * Keep a pending explicit operation visible until its caller settles it.
	 *
	 * @param {boolean} pending Whether an operation is in flight.
	 * @return {void}
	 */
	function setBusy( pending ) {
		busy = pending === true;
		closeButton.disabled = busy;
		dialog.setAttribute( 'aria-busy', String( busy ) );
	}

	window.logicalFormsModal = Object.freeze( { open, close, setBusy } );
	dialog.addEventListener( 'cancel', function ( event ) {
		if ( busy ) {
			event.preventDefault();
		}
	} );

	// Delegation also covers options inserted after a builder selection.
	$( document ).on( 'click.logicalFormsModal', '[data-logical-forms-modal]', function ( event ) {
		if ( event.isDefaultPrevented() || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey ) {
			return;
		}

		if ( open( this.dataset.logicalFormsModal, this ) ) {
			event.preventDefault();
		}
	} );

	$( closeButton ).on( 'click.logicalFormsModal', close );
	$( dialog ).on( 'click.logicalFormsModal', function ( event ) {
		if ( event.target !== dialog ) {
			return;
		}

		const bounds = dialog.getBoundingClientRect();

		if ( event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom ) {
			close();
		}
	} );

	// A preview never invokes an editor's keyboard Save command.
	dialog.addEventListener( 'keydown', function ( event ) {
		if ( ( event.ctrlKey || event.metaKey ) && event.key.toLowerCase() === 's' ) {
			event.preventDefault();
			event.stopPropagation();
		}
	} );

	$( dialog ).on( 'close.logicalFormsModal', function () {
		setBusy( false );
		document.body.classList.remove( 'logical-forms-modal-open' );

		if ( opener && opener.isConnected ) {
			opener.focus();
		}

		opener = null;
		body.replaceChildren();
	} );
} )( window.jQuery );
