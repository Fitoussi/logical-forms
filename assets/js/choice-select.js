/*!
 * Progressive choice select enhancement uses bundled Tom Select (Apache-2.0).
 * Dependency notices are preserved in build/licenses/choice-select.txt.
 */
import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/plugins/remove_button/plugin.js';

TomSelect.define( 'remove_button', removeButton );

/**
 * Keep native controls authoritative, including newly inserted repeated rows.
 *
 * @param {ParentNode} root Form, row or document to enhance.
 * @return {void}
 */
function initializeChoiceSelects( root = document ) {
	for ( const select of root.querySelectorAll(
		'.logical-forms select[data-choice-enhanced="true"]'
	) ) {
		if ( select.tomselect || select.disabled ) {
			continue;
		}

		const field = select.closest( '.logical-forms-field' );
		const label = field?.querySelector(
			'label[for="' + CSS.escape( select.id ) + '"]'
		);
		const multiple = select.multiple;
		const form = select.closest( 'form' );

		/**
		 * Restore the native control state after reset or browser page restoration.
		 *
		 * @return {number}
		 */
		const reset = () => setTimeout( () => select.tomselect?.sync(), 0 );

		/**
		 * Forward native select focus into its enhanced search control.
		 *
		 * @return {void}
		 */
		const redirectFocus = () => select.tomselect?.focus();

		/**
		 * Give each removable selection an accessible label based on its displayed value.
		 *
		 * @param {*} value Native value or configuration to process.
		 * @param {HTMLElement} item Rendered selection element.
		 * @return {void}
		 */
		const labelRemoval = ( value, item ) => {
			const remove = item.querySelector( '.remove' );

			if ( remove ) {
				remove.setAttribute(
					'aria-label',
					select.dataset.choiceRemoveLabel.replace(
						'%s',
						item.querySelector( '[data-choice-item-label]' )
							.textContent
					)
				);
			}
		};
		const control = new TomSelect( select, {
			create: false,
			maxItems: multiple ? null : 1,
			allowEmptyOption: false,
			placeholder: multiple
				? select.dataset.choiceSearch
				: select.querySelector( 'option[value=""]' )?.textContent ||
				  select.dataset.choiceSearch,
			controlInput: '<input type="search" autocomplete="off" size="1" />',
			maxOptions: null,
			refreshThrottle: 0,
			searchField: [ 'text' ],
			sortField: [ { field: '$order' } ],
			closeAfterSelect: ! multiple,
			selectOnTab: false,

			/**
			 * Apply the existing selection-removal policy for this control.
			 *
			 * @return {boolean}
			 */
			onDelete: () => multiple || ! select.required,
			plugins: multiple
				? {
						remove_button: {
							/**
							 * Create the native non-submitting selection-removal button.
							 *
							 * @param {Object} options Configuration supplied by the caller.
							 * @return {HTMLButtonElement}
							 */
							html( options ) {
								const button =
									document.createElement( 'button' );
								button.type = 'button';
								button.className = options.className;
								button.textContent = '×';
								// Focus only for a user removal, since sync also removes items.
								button.addEventListener( 'click', () => {
									if ( ! control.isLocked ) {
										control.focus();
									}
								} );
								return button;
							},
						},
				  }
				: {},
			render: {
				/**
				 * Render a selected label using the select library’s escaping callback.
				 *
				 * @param {Object} data Choice data supplied by Tom Select.
				 * @param {Function} escape Library HTML-escaping callback.
				 * @return {string}
				 */
				item: ( data, escape ) =>
					'<div><span data-choice-item-label>' +
					escape( data.text ) +
					'</span></div>',

				/**
				 * Create accessible plain-text feedback when the enhanced search has no matches.
				 *
				 * @return {HTMLElement}
				 */
				no_results: () => {
					const message = document.createElement( 'div' );
					message.className = 'no-results';
					message.setAttribute( 'role', 'status' );
					message.textContent = select.dataset.choiceNoResults;
					return message;
				},
			},
			onItemAdd: labelRemoval,

			/**
			 * Restore native associations and remove the exact listeners registered for enhancement.
			 *
			 * @return {void}
			 */
			onDestroy() {
				select.removeAttribute( 'aria-hidden' );
				select.removeEventListener( 'focus', redirectFocus );
				form?.removeEventListener( 'reset', reset );

				if ( label ) {
					label.htmlFor = select.id;
				}
			},
		} );
		control.wrapper.classList.add( 'logical-forms-enhanced-select' );
		control.control
			.querySelectorAll( '.item' )
			.forEach( ( item ) => labelRemoval( null, item ) );
		select.setAttribute( 'aria-hidden', 'true' );
		control.control_input.placeholder = control.settings.placeholder;
		control.control_input.setAttribute( 'aria-autocomplete', 'list' );
		control.control_input.setAttribute(
			'aria-required',
			String( select.required )
		);

		for ( const attribute of [ 'aria-describedby', 'aria-invalid' ] ) {
			if ( select.hasAttribute( attribute ) ) {
				control.control_input.setAttribute(
					attribute,
					select.getAttribute( attribute )
				);
			}
		}
		select.addEventListener( 'focus', redirectFocus );
		form?.addEventListener( 'reset', reset );
		control.on( 'destroy', () => {
			form?.removeEventListener( 'reset', reset );
			select.removeEventListener( 'focus', redirectFocus );
		} );
	}
}

initializeChoiceSelects();
document.addEventListener( 'logicalforms:choice-select:initialize', ( event ) =>
	initializeChoiceSelects( event.target )
);

window.addEventListener( 'pageshow', () => {
	for ( const select of document.querySelectorAll(
		'.logical-forms select[data-choice-enhanced="true"]'
	) ) {
		select.tomselect?.sync();
	}
} );
