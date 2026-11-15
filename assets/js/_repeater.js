/**
 * Enhance PHP-rendered row collections without changing numeric field IDs.
 * Templates are inert until a row is added; names and DOM references receive
 * that row's stable local identity before any widget sees the new controls.
 *
 * @param {HTMLFormElement} form Owning public form.
 * @param {Function} enhance Initialize ordinary field behavior on a new row.
 * @return {void}
 */
export function enhanceRepeaters( form, enhance ) {
	for ( const repeater of form.querySelectorAll( '[data-repeater]' ) ) {
		if ( repeater.logicalFormsRepeater ) continue;
		repeater.logicalFormsRepeater = true;
		const body = repeater.querySelector( '[data-repeater-rows]' );
		const template = repeater.querySelector(
			'template[data-repeater-template]'
		);
		const status = repeater.querySelector( '[data-repeater-status]' );
		const empty = repeater.querySelector( '[data-repeater-empty]' );
		const minimum = Number( repeater.dataset.minRows );
		const maximum = Number( repeater.dataset.maxRows );
		let nextId = 1;

		/** Return only actual rows, excluding the inert template. */
		function rows() {
			return Array.from( body.children );
		}

		for ( const row of rows() ) {
			nextId = Math.max( nextId, Number( row.dataset.repeaterRow ) + 1 );
		}

		/** Keep controls and accessible counts consistent with configured bounds. */
		function refresh() {
			const count = rows().length;
			if ( empty ) empty.hidden = count !== 0;
			for ( const row of rows() ) {
				const add = row.querySelector( '[data-repeater-add]' );
				const remove = row.querySelector( '[data-repeater-remove]' );
				add.hidden = false;
				add.disabled = count >= maximum;
				remove.hidden = false;
				remove.disabled = count <= minimum;
			}
			status.textContent = String( count );
		}

		/**
		 * Publish a row lifecycle event from its actual form, with numeric identity.
		 *
		 * @param {string} name Lifecycle suffix.
		 * @param {HTMLElement} row Affected row, still available to integrations.
		 * @param {boolean} cancelable Whether an integration may prevent removal.
		 * @return {boolean} Whether the event was accepted.
		 */
		function emit( name, row, cancelable = false ) {
			return form.dispatchEvent(
				new CustomEvent( 'logicalforms:repeater.' + name, {
					bubbles: true,
					cancelable,
					detail: {
						form,
						repeaterId: Number( repeater.dataset.repeaterId ),
						rowId: row.dataset.repeaterRow,
						rowPath:
							repeater.dataset.repeaterId +
							'/' +
							row.dataset.repeaterRow,
						row,
					},
				} )
			);
		}

		/** Insert after the requested row without renaming any retained controls. */
		function addRow( previous ) {
			if ( rows().length >= maximum ) return;
			const row = template.content.firstElementChild.cloneNode( true );
			const identity = String( nextId++ );
			// Change references, never arbitrary text or author-supplied content.
			const attributes = [
				'id',
				'name',
				'for',
				'aria-describedby',
				'aria-labelledby',
				'data-repeater-row',
			];
			for ( const node of [ row, ...row.querySelectorAll( '*' ) ] ) {
				for ( const attribute of attributes ) {
					if ( node.hasAttribute( attribute ) ) {
						node.setAttribute(
							attribute,
							node
								.getAttribute( attribute )
								.replaceAll( 'rowtemplate', identity )
						);
					}
				}
			}
			row.querySelector( '[data-repeater-identity]' ).value = identity;
			if ( previous ) {
				previous.after( row );
			} else {
				body.append( row );
			}
			enhance( row );
			refresh();
			emit( 'row_added', row );
			row.querySelector(
				'input:not([type=hidden]),select,textarea'
			)?.focus();
		}

		repeater.addEventListener( 'click', function ( event ) {
			const add = event.target.closest( '[data-repeater-add]' );
			if ( add ) {
				addRow( add.closest( '[data-repeater-row]' ) );
				return;
			}
			const remove = event.target.closest( '[data-repeater-remove]' );
			if ( ! remove || rows().length <= minimum ) return;
			const row = remove.closest( '[data-repeater-row]' );
			if ( ! emit( 'row_removing', row, true ) ) return;
			const neighbor =
				row.previousElementSibling || row.nextElementSibling;
			// Release enhancement-owned document/form listeners before discarding DOM.
			for ( const input of row.querySelectorAll(
				'input,select,textarea,[data-temporal-type],.logical-forms-rating'
			) ) {
				input.tomselect?.destroy();
				input._flatpickr?.destroy();
				input.logicalFormsTemporal?.destroy();
				input.logicalFormsRating?.destroy();
				input.dispatchEvent(
					new CustomEvent( 'logicalforms:input-mask:destroy' )
				);
			}
			row.remove();
			refresh();
			emit( 'row_removed', row );
			neighbor.querySelector( '[data-repeater-add]' ).focus();
		} );
		refresh();
	}
}
