/**
 * Enhance PHP help disclosures without owning setting values or generated markup.
 * Native summary click/keyboard behavior remains available when JavaScript is absent.
 *
 * @param {HTMLElement} root Independent Settings UI owner, including inserted panels.
 * @return {void}
 */
export function mountHelp( root ) {
	let active = null;
	const states = new WeakMap();

	/**
	 * Find owned help without entering a nested Settings instance.
	 *
	 * @param {Element} target Event target inside a control or its text.
	 * @return {HTMLDetailsElement|null} Matching owned disclosure.
	 */
	function disclosure( target ) {
		const help = target.closest?.( '[data-settings-tooltip]' );
		return help?.closest( '[data-settings-owner]' ) === root ? help : null;
	}

	/**
	 * Retain transient hover/focus separately from explicit click activation.
	 *
	 * @param {HTMLDetailsElement} help PHP-rendered help disclosure.
	 * @return {Object} State local to this disclosure's lifetime.
	 */
	function stateFor( help ) {
		if ( ! states.has( help ) ) {
			states.set( help, { pinned: false, hovered: false, dismissed: false } );
		}
		return states.get( help );
	}

	/**
	 * Close help without altering focus, draft values or the surrounding group.
	 *
	 * @param {HTMLDetailsElement} help Disclosure to dismiss.
	 * @return {void}
	 */
	function close( help ) {
		const state = stateFor( help );
		state.pinned = false;
		state.dismissed = true;
		help.open = false;
		if ( active === help ) {
			active = null;
		}
	}

	/**
	 * Show at most one help panel within this owner.
	 *
	 * @param {HTMLDetailsElement} help Disclosure to reveal.
	 * @return {void}
	 */
	function show( help ) {
		if ( active && active !== help ) {
			close( active );
		}
		help.open = true;
		active = help;
	}

	/**
	 * Keep content available while crossing into its text or using its trigger.
	 *
	 * @param {HTMLDetailsElement} help Disclosure whose hover/focus changed.
	 * @return {void}
	 */
	function release( help ) {
		const state = stateFor( help );
		if ( ! state.hovered && ! help.contains( document.activeElement ) && ! state.pinned ) {
			help.open = false;
			state.dismissed = false;
			if ( active === help ) {
				active = null;
			}
		}
	}

	root.addEventListener( 'mouseover', function hoverHelp( event ) {
		const help = disclosure( event.target );
		if ( ! help || help.contains( event.relatedTarget ) ) {
			return;
		}
		const state = stateFor( help );
		state.hovered = true;
		if ( ! state.dismissed ) {
			show( help );
		}
	} );
	root.addEventListener( 'mouseout', function leaveHelp( event ) {
		const help = disclosure( event.target );
		if ( help && ! help.contains( event.relatedTarget ) ) {
			stateFor( help ).hovered = false;
			release( help );
		}
	} );
	root.addEventListener( 'focusin', function focusHelp( event ) {
		const help = disclosure( event.target );
		if ( help && ! help.contains( event.relatedTarget ) ) {
			// Returning with the keyboard is a new request, even if the pointer stayed put.
			stateFor( help ).dismissed = false;
			show( help );
		}
	} );
	root.addEventListener( 'focusout', function blurHelp( event ) {
		const help = disclosure( event.target );
		if ( help ) {
			// Focusout precedes the browser updating activeElement.
			queueMicrotask( () => release( help ) );
		}
	} );
	root.addEventListener( 'click', function pinHelp( event ) {
		const help = disclosure( event.target );
		if ( ! help || ! event.target.closest( 'summary' ) ) {
			return;
		}
		event.preventDefault();
		const state = stateFor( help );
		if ( state.pinned ) {
			close( help );
		} else {
			state.pinned = true;
			state.dismissed = false;
			show( help );
		}
	} );
	root.addEventListener( 'keydown', function dismissHelp( event ) {
		if ( event.key === 'Escape' && active ) {
			event.preventDefault();
			event.stopPropagation();
			close( active );
		}
	} );
	document.addEventListener( 'pointerdown', function outsideHelp( event ) {
		if ( active && ! active.contains( event.target ) ) {
			close( active );
		}
	} );
}
