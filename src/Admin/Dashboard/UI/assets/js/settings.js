/*!
 * Settings UI select enhancement uses Tom Select 2.6.2 (Apache-2.0).
 * Dependency notices are included in build/licenses/settings.txt.
 */
import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/plugins/remove_button/plugin.js';
import { mountHelp } from './_help.js';
import { mountDisclosures } from './_disclosure.js';
import { mountVisibility } from './_visibility.js';

const scriptOwner = document.currentScript?.getAttribute( 'data-settings-owner' );
TomSelect.define( 'remove_button', removeButton );

/**
 * Mount only eligible owned controls, retaining existing instance guards.
 *
 * @param {HTMLElement|Document} root Owning interface root.
 * @return {void}
 */
function mount( root ) {
	if ( root.dataset.settingsMounted ) {
		return;
	}
	root.dataset.settingsMounted = 'true';
	mountHelp( root );
	mountDisclosures( root );
	const prefix = root.dataset.settingsPrefix;
	const strings = JSON.parse( root.dataset.settingsStrings );

	/**
	 * Find elements whose closest settings owner is this root, excluding nested owners.
	 *
	 * @param {string} selector Selector scoped to the current owner.
	 * @return {Array}
	 */
	const owned = ( selector ) =>
		Array.from( root.querySelectorAll( selector ) ).filter(
			( element ) => element.closest( '[data-settings-owner]' ) === root
		);

	owned( 'select[data-settings-ui-searchable="true"]' ).forEach( ( select ) => {
		if ( select.tomselect ) {
			return;
		}

		/**
		 * Give each removable selection an accessible label based on its displayed value.
		 *
		 * @param {*} value Native value or configuration to process.
		 * @param {HTMLElement} item Rendered selection element.
		 * @return {void}
		 */
		const labelRemoval = ( value, item ) => {
			const button = item.querySelector( '.remove' );
			const label = item.querySelector( '[data-settings-item-label]' );

			if ( button && label ) {
				button.setAttribute(
					'aria-label',
					strings.remove_item.replace( '%s', label.textContent )
				);
			}
		};
		const multiple = select.multiple;
		const control = new TomSelect( select, {
			create: false,
			controlInput: '<input type="search" autocomplete="off" size="1" />',
			maxOptions: null,
			searchField: [ 'text' ],
			sortField: [ { field: '$order' } ],
			closeAfterSelect: ! multiple,
			selectOnTab: false,

			/**
			 * Apply the existing selection-removal policy for this control.
			 *
			 * @return {boolean}
			 */
			onDelete: () => multiple,
			plugins: multiple
				? {
						remove_button: {
							title: strings.remove,

							/**
							 * Create the native non-submitting selection-removal button.
							 *
							 * @param {Object} options Configuration supplied by the caller.
							 * @return {HTMLButtonElement}
							 */
							html: ( options ) => {
								const button = document.createElement( 'button' );
								button.type = 'button';
								button.className = options.className;
								button.title = options.title;
								button.textContent = '×';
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
					'<div><span data-settings-item-label>' + escape( data.text ) + '</span></div>',

				/**
				 * Create accessible plain-text feedback when the enhanced search has no matches.
				 *
				 * @return {HTMLElement}
				 */
				no_results: () => {
					const message = document.createElement( 'div' );
					message.className = 'no-results';
					message.textContent = strings.no_results;
					message.setAttribute( 'role', 'status' );
					return message;
				},
			},
			onItemAdd: labelRemoval,

			/**
			 * Return focus after removing a choice from a multi-select.
			 *
			 * @return {void}
			 */
			onItemRemove() {
				if ( multiple ) {
					this.focus();
				}
			},
		} );
		control.wrapper.classList.add( prefix + '-select' );
		control.control
			.querySelectorAll( '.item' )
			.forEach( ( item ) => labelRemoval( null, item ) );
		select.setAttribute( 'aria-hidden', 'true' );
		control.control_input.setAttribute( 'placeholder', strings.search );
		control.control_input.setAttribute( 'aria-autocomplete', 'list' );
		[ 'aria-describedby', 'aria-invalid', 'aria-required' ].forEach( ( attribute ) => {
			if ( select.hasAttribute( attribute ) ) {
				control.control_input.setAttribute( attribute, select.getAttribute( attribute ) );
			}
		} );
		const help = root.querySelector( '[id="' + CSS.escape( select.id + '-help' ) + '"]' );

		if ( help && select.dataset.settingsUiEnhancedHelp ) {
			help.textContent = select.dataset.settingsUiEnhancedHelp;
		}
	} );

	mountVisibility( root );
	const tracked = [];
	owned( 'form[data-settings-form]' ).forEach( ( form ) => {
		/**
		 * Serialize the current editable values for dirty-state comparison.
		 *
		 * @return {string}
		 */
		const snapshot = () => JSON.stringify( Array.from( new FormData( form ).entries() ) );
		const initial = snapshot();
		const state = { dirty: false, submitting: false };
		tracked.push( state );

		/**
		 * Refresh this surface’s current preview, visibility and edit feedback.
		 *
		 * @return {void}
		 */
		const update = () => {
			state.dirty = initial !== snapshot();
			form.querySelectorAll( '[data-settings-dirty]' ).forEach( ( status ) => {
				if ( status.closest( '[data-settings-owner]' ) === root ) {
					status.hidden = ! state.dirty;
				}
			} );
			owned( '[data-settings-disable-when-dirty]' ).forEach( ( button ) => {
				button.disabled = tracked.some( ( item ) => item.dirty );
			} );
			root.dispatchEvent(
				new CustomEvent( 'settings:dirty', { detail: { form, dirty: state.dirty } } )
			);
		};
		form.addEventListener( 'input', update );
		form.addEventListener( 'change', update );
		form.addEventListener( 'reset', () => {
			setTimeout( () => {
				form.querySelectorAll( 'select' ).forEach( ( select ) => {
					if ( select.tomselect ) {
						select.tomselect.sync();
					}
				} );
				update();
			}, 0 );
		} );
		form.addEventListener(
			'invalid',
			( event ) => {
				const disclosure = event.target.closest( 'details' );

				if ( disclosure ) {
					disclosure.open = true;
				}
			},
			true
		);
		form.addEventListener( 'submit', () => {
			state.submitting = true;
		} );
		update();
	} );
	// Multiple owners can request one native browser unload prompt, without click interception.
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( tracked.some( ( state ) => state.dirty && ! state.submitting ) ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
}

document.querySelectorAll( '[data-settings-owner][data-settings-prefix]' ).forEach( ( root ) => {
	if ( scriptOwner && root.dataset.settingsOwner === scriptOwner ) {
		mount( root );
	}
} );
