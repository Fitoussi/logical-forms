/**
 * Mount a searchable tag picker while preserving the destination selection.
 *
 * @param {HTMLElement|Document} root Owning interface root.
 * @param {Object} options Configuration supplied by the caller.
 * @param {Function} options.capture Capture the destination selection before focus moves.
 * @param {Function} options.insert Insert a selected tag using that captured selection.
 * @param {AbortSignal} [options.signal] Remove the document listener when the picker is unmounted.
 * @param {HTMLTextAreaElement} [options.editorField] Message editor whose media row can host the picker.
 * @return {Object}
 */
export function mountMergeTags( root, { capture, insert, signal, editorField } ) {
	const $ = window.jQuery;
	const toggle = root.querySelector( '[data-merge-open]' );
	const panel = root.querySelector( '[data-merge-panel]' );
	const search = root.querySelector( '[data-merge-search]' );
	const tags = [ ...root.querySelectorAll( '[data-merge-value]' ) ];
	let selection;

	/**
	 * Close the picker and optionally restore its opening control’s focus.
	 *
	 * @param {boolean} [restore] Whether to restore the opening control’s focus.
	 * @return {void}
	 */
	const close = ( restore = true ) => {
		panel.hidden = true;
		$( toggle ).attr( 'aria-expanded', 'false' );

		if ( restore ) {
			toggle.focus();
		}
	};

	/**
	 * Filter tags and groups by the current case-insensitive search text.
	 *
	 * @return {void}
	 */
	const filter = () => {
		const query = search.value.trim().toLocaleLowerCase();

		for ( const tag of tags ) {
			tag.hidden = ! tag.textContent.toLocaleLowerCase().includes( query );
		}

		for ( const group of root.querySelectorAll( '[data-merge-group]' ) ) {
			group.hidden = ! group.querySelector( '[data-merge-value]:not([hidden])' );
		}
		root.querySelector( '[data-merge-empty]' ).hidden = tags.some( ( tag ) => ! tag.hidden );
	};
	const mediaRow = editorField?.closest( '.wp-editor-wrap' )?.querySelector( '.wp-editor-tools > .wp-media-buttons' );
	mediaRow?.append( root );
	toggle.hidden = false;
	$( toggle ).on( 'pointerdown', () => {
		if ( panel.hidden ) {
			selection = capture();
		}
	} );
	$( toggle ).on( 'click', () => {
		if ( ! panel.hidden ) {
			close();
			selection = null;
			return;
		}

		if ( ! selection ) {
			selection = capture();
		}
		search.value = '';
		filter();
		panel.hidden = false;
		toggle.setAttribute( 'aria-expanded', 'true' );
		search.focus();
	} );
	$( root )
		.find( '[data-merge-close]' )
		.on( 'click', () => {
			close();
			selection = null;
		} );
	$( search ).on( 'input', filter );
	// Safari can blur the search to the modal before dispatching a button click.
	root.addEventListener( 'mousedown', ( event ) => {
		if ( event.button === 0 && ! panel.hidden &&
			event.target.closest( '[data-merge-open], [data-merge-value], [data-merge-close]' ) ) {
			event.preventDefault();
		}
	} );
	$( panel ).on( 'click', ( event ) => {
		const tag = event.target.closest( '[data-merge-value]' );

		if ( ! tag ) {
			return;
		}
		close( false );
		insert( tag.dataset.mergeValue, selection );
		selection = null;
	} );
	root.addEventListener( 'keydown', ( event ) => {
		if ( panel.hidden ) {
			return;
		}

		if ( event.key === 'Escape' ) {
			event.preventDefault();
			event.stopPropagation();
			close();
			selection = null;
			return;
		}

		const visible = tags.filter( ( tag ) => ! tag.hidden );

		if ( [ 'ArrowDown', 'ArrowUp' ].includes( event.key ) ) {
			event.preventDefault();
			const index = visible.indexOf( document.activeElement );
			const next =
				event.key === 'ArrowDown'
					? Math.min( index + 1, visible.length - 1 )
					: Math.max( index - 1, 0 );
			visible[ next ]?.focus();
		}
	} );
	document.addEventListener( 'pointerdown', ( event ) => {
		if ( ! panel.hidden && ! root.contains( event.target ) ) {
			close( false );
			selection = null;
		}
	}, { signal } );
	root.addEventListener( 'focusout', ( event ) => {
		if ( event.relatedTarget && ! root.contains( event.relatedTarget ) ) {
			close( false );
			selection = null;
		}
	} );
	return {
		/**
		 * Close the picker and optionally restore its opening control’s focus.
		 *
		 * @return {void}
		 */
		close: () => {
			close( false );
			selection = null;
		},
	};
}
