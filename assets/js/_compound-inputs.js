import Sortable from 'sortablejs';

/**
 * Bind PHP-rendered input settings to the current unsaved field configuration.
 *
 * PHP owns the controls and row markup. Hydration changes only draft values and
 * row order, preserving filtered attributes, descriptions and extra markup.
 *
 * @param {HTMLInputElement} control Bound JSON settings control.
 * @param {string} kind Name or Address attribute namespace.
 * @param {boolean} reorder Whether input ordering is editable.
 * @return {Function} Cleanup callback used when the settings panel unmounts.
 */
export function mountCompoundInputs( control, kind, reorder ) {
	const $ = window.jQuery;
	const attributes = {
		editor: `data-${ kind }-inputs-editor`,
		rows: `data-${ kind }-input-rows`,
		row: `data-${ kind }-input-row`,
		handle: `data-${ kind }-input-handle`,
		enabled: `data-${ kind }-input-enabled`,
		setting: `data-${ kind }-input-setting`,
		title: `data-${ kind }-input-title`,
	};
	const selectors = {};

	for ( const key of Object.keys( attributes ) ) {
		selectors[ key ] = '[' + attributes[ key ] + ']';
	}
	const $host = $( control ).closest( selectors.editor );
	const $rows = $host.find( selectors.rows );
	let inputs = JSON.parse( control.value );
	let activeControl = null;

	/**
	 * Publish a native draft change, grouping consecutive edits in one control.
	 *
	 * @param {HTMLElement|null} element Control responsible for this change.
	 * @return {void}
	 */
	function commit( element = null ) {
		control.value = JSON.stringify( inputs );
		control.dispatchEvent(
			new CustomEvent( 'input', {
				bubbles: true,
				detail: { record: element === null || activeControl !== element },
			} )
		);
		activeControl = element;
	}

	/**
	 * Populate existing server controls and move their rows into draft order.
	 *
	 * @return {void}
	 */
	function hydrateRows() {
		for ( const input of inputs ) {
			const $row = $rows.children( selectors.row ).filter( function () {
				return this.getAttribute( attributes.row ) === input.key;
			} );
			$row.find( selectors.title ).text( input.label );
			$row.find( selectors.enabled ).prop( 'checked', input.enabled );

			for ( const editor of $row.find( selectors.setting ) ) {
				const value = input[ editor.getAttribute( attributes.setting ) ];
				window.logicalFormsSettingControls.write( editor, value );
			}

			$rows.append( $row );
		}
	}

	// Row chrome stays interactive without toggling its enclosing disclosure.
	$rows.on( 'click.compoundInputs', selectors.handle, function ( event ) {
		event.preventDefault();
	} );
	$rows.on( 'click.compoundInputs', selectors.enabled, function ( event ) {
		event.stopPropagation();
	} );
	$rows.on( 'change.compoundInputs', selectors.enabled, function () {
		const key = $( this ).closest( selectors.row ).attr( attributes.row );
		const input = inputs.find( ( item ) => item.key === key );
		input.enabled = this.checked;
		commit();
	} );

	/** Update the draft and title without replacing any filtered PHP markup. */
	$rows.on( 'input.compoundInputs change.compoundInputs', selectors.setting, function ( event ) {
		const changeOnly = this.type === 'checkbox' || this.tagName === 'SELECT';

		if ( event.type !== ( changeOnly ? 'change' : 'input' ) ) {
			return;
		}

		const $row = $( this ).closest( selectors.row );
		const input = inputs.find( ( item ) => item.key === $row.attr( attributes.row ) );
		const key = this.getAttribute( attributes.setting );
		input[ key ] = window.logicalFormsSettingControls.read( this );

		if ( key === 'label' ) {
			$row.find( selectors.title ).text( input.label );
		}

		commit( this );
	} );

	/** Move existing Name rows with Alt+Up/Down, retaining disclosure state. */
	$rows.on( 'keydown.compoundInputs', selectors.handle, function ( event ) {
		if ( ! event.altKey || ( event.key !== 'ArrowUp' && event.key !== 'ArrowDown' ) ) {
			return;
		}

		event.preventDefault();
		const key = $( this ).closest( selectors.row ).attr( attributes.row );
		const index = inputs.findIndex( ( input ) => input.key === key );
		const next = index + ( event.key === 'ArrowUp' ? -1 : 1 );

		if ( next < 0 || next >= inputs.length ) {
			return;
		}

		const adjacent = inputs[ next ];
		inputs[ next ] = inputs[ index ];
		inputs[ index ] = adjacent;
		commit();
		hydrateRows();
		this.focus();
	} );

	/** Copy Sortable's existing DOM order back to the native settings list. */
	function finishDrag() {
		inputs = Array.from( $rows.children( selectors.row ) ).map( function ( row ) {
			return inputs.find( ( input ) => input.key === row.getAttribute( attributes.row ) );
		} );
		commit();
	}

	hydrateRows();
	const sortable = reorder
		? new Sortable( $rows[ 0 ], {
				ghostClass: 'logical-forms-compound-drop-placeholder',
				handle: '[data-name-input-handle]',
				draggable: '[data-name-input-row]',
				forceFallback: true,
				supportPointer: false,
				fallbackTolerance: 5,
				animation: 120,
				onEnd: finishDrag,
		  } )
		: null;

	/** Release delegated handlers and Sortable when the settings panel unmounts. */
	return function cleanup() {
		$rows.off( '.compoundInputs' );
		sortable?.destroy();
	};
}
