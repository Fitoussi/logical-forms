/** Shared feed mapping presentation; native forms/providers own saving and policy. */
const mounted = new WeakSet();

/**
 * Mount PHP-owned mapping rows once, including toggles and merge-tag lifecycle.
 *
 * @param {HTMLElement|Document} root Setting surface.
 * @param {Object} api Shared searchable settings controls.
 * @return {void}
 */
export function mountMetaMappings( root, api ) {
	/** Fill identities owned by our row and merge-tag HTML templates. */
	function instantiate( template, token, value ) {
		const fragment = template.content.cloneNode( true );
		const attributes = [ 'name', 'id', 'for', 'data-editor-id', 'aria-controls' ];

		for ( const control of fragment.querySelectorAll( attributes.map( ( attribute ) => '[' + attribute + ']' ).join( ',' ) ) ) {
			for ( const attribute of attributes ) {
				const original = control.getAttribute( attribute );
				if ( original?.includes( token ) ) control.setAttribute( attribute, original.replace( token, value ) );
			}
		}

		return fragment;
	}

	for ( const group of root.querySelectorAll( '[data-meta-mappings]' ) ) {
		if ( mounted.has( group ) ) continue;
		mounted.add( group );
		const rows = group.querySelector( '[data-mapping-rows]' );
		const template = group.querySelector( '[data-mapping-template]' );
		const picker = group.querySelector( '[data-mapping-tags]' );
		const add = group.querySelector( '[data-mapping-add]' );
		const selectOptions = {
			create: false,
			maxOptions: null,
			allowEmptyOption: true,
			render: {
				no_results() {
					const message = document.createElement( 'div' );
					message.className = 'no-results';
					message.setAttribute( 'role', 'status' );
					message.textContent = group.dataset.mappingNoResults;
					return message;
				},
			},
		};
		let index = rows.children.length;

		/** Protect the row limit and keep an add button available for an empty list. */
		function updateActions() {
			const full = rows.children.length >= Number( group.dataset.mappingLimit );
			add.hidden = rows.children.length > 0;
			add.disabled = full;

			for ( const button of rows.querySelectorAll( '[data-mapping-insert]' ) ) {
				button.disabled = full;
			}
		}

		/** Focus the destination field when a row is inserted or removed. */
		function focusRow( row ) {
			const field = row.querySelector( 'select' );
			if ( field.tomselect ) {
				field.tomselect.focus();
			} else {
				field.focus();
			}
		}

		/** Swap the active input while retaining both drafts for this editing session. */
		function switchMode( button ) {
			const column = button.closest( '[data-mapping-column]' );
			const choice = column.querySelector( '[data-mapping-choice]' );
			const manual = column.querySelector( '[data-mapping-manual]' );
			const select = choice.querySelector( 'select' );
			const input = manual.querySelector( 'input' );
			const useManual = button.dataset.mappingMode === 'manual';
			choice.hidden = useManual;
			manual.hidden = ! useManual;
			input.disabled = ! useManual;

			if ( useManual ) {
				select.tomselect.disable();
				input.focus();
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			} else {
				select.tomselect.enable();
				// Restore focus without opening a dropdown over the adjacent mode button.
				const openOnFocus = select.tomselect.settings.openOnFocus;
				select.tomselect.settings.openOnFocus = false;
				select.tomselect.control_input.focus();
				select.tomselect.settings.openOnFocus = openOnFocus;
				select.tomselect.close();
				select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}
		}

		/** Attach widgets when a row becomes a live part of the form. */
		function mountRow( row ) {
			const value = row.querySelector( '[data-mapping-value]' );
			const field = value.closest( '[data-action-merge-field]' );
			const key = row.querySelector( '[data-mapping-key]' );
			api.searchableSelect( key, { ...selectOptions, sortField: [ { field: '$order' } ] } );
			api.searchableSelect( row.querySelector( '[data-mapping-source]' ), selectOptions );
			field.append( instantiate( picker, '__value_id__', value.id ) );
			field.dispatchEvent( new CustomEvent( 'logicalforms:action-merge-tags.mount', { bubbles: true } ) );

			for ( const button of row.querySelectorAll( '[data-mapping-mode], [data-mapping-insert]' ) ) {
				button.hidden = false;
			}

			row.querySelector( '[data-mapping-remove]' ).hidden = false;
		}

		for ( const row of rows.children ) mountRow( row );
		updateActions();

		/** Insert a blank row and move keyboard focus into it. */
		function addRow( after ) {
			const fragment = instantiate( template, '__index__', index );
			const row = fragment.firstElementChild;
			index += 1;

			if ( after ) {
				after.after( fragment );
			} else {
				rows.append( fragment );
			}

			mountRow( row );
			updateActions();
			focusRow( row );
		}

		add.addEventListener( 'click', () => addRow() );

		rows.addEventListener( 'click', ( event ) => {
			const mode = event.target.closest( '[data-mapping-mode]' );
			if ( mode ) {
				switchMode( mode );
				return;
			}

			const button = event.target.closest( '[data-mapping-insert], [data-mapping-remove]' );
			if ( ! button || button.disabled ) return;
			const row = button.closest( '[data-mapping-row]' );

			if ( button.hasAttribute( 'data-mapping-insert' ) ) {
				addRow( row );
				return;
			}

			const adjacent = row.nextElementSibling || row.previousElementSibling;
			const field = row.querySelector( '[data-action-merge-field]' );
			field?.dispatchEvent( new CustomEvent( 'logicalforms:action-merge-tags.unmount', { bubbles: true } ) );

			for ( const select of row.querySelectorAll( 'select' ) ) select.tomselect?.destroy();

			row.remove();
			updateActions();

			if ( adjacent ) {
				adjacent.querySelector( '[data-mapping-remove]' ).focus();
			} else {
				add.focus();
			}
		} );
	}

}
