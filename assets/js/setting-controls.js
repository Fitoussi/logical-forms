/*! Tom Select uses Apache-2.0; bundled dependency notices: build/licenses/settings.txt. */
import { mountMetaMappings } from './_meta-mappings.js';
import { mountNameInputs } from './_name-inputs.js';
import { mountCompoundInputs } from './_compound-inputs.js';
import { mountContentEditor } from './_content-editor.js';
import TomSelect from 'tom-select/base';
import removeButton from 'tom-select/plugins/remove_button/plugin.js';

TomSelect.define( 'remove_button', removeButton );

/**
 * Shared browser adapters for declared setting controls.
 * Custom markup retains one bound input/root and emits bubbling input/change.
 */
( () => {
	const $ = window.jQuery;
	const adapters = new Map();
	const mounted = new WeakMap();

	/**
	 * Hide dormant character limits without deleting their saved/draft values.
	 *
	 * @param {HTMLInputElement} control Bound input-mask expression.
	 * @return {void}
	 */
	function updateMaskLimits( control ) {
		const group = control.closest( '[data-setting-group]' );
		for ( const row of group?.querySelectorAll( '[data-mask-limits]' ) || [] ) {
			row.hidden = control.value !== '';
		}
	}

	const api = {
		/**
		 * Enhance a settings select with the shared searchable control.
		 *
		 * @param {HTMLSelectElement} control Native setting control.
		 * @param {Object} options Tom Select configuration.
		 * @return {TomSelect} Mounted control.
		 */
		searchableSelect( control, options ) {
			const select = new TomSelect( control, options );
			select.wrapper.classList.add( 'logical-forms-select' );
			return select;
		},

		/**
		 * Register one settings-control adapter and mount eligible existing controls.
		 *
		 * @param {string} type Registered field or control type.
		 * @param {Object} adapter Registered control adapter.
		 * @return {void}
		 */
		register( type, adapter ) {
			if (
				! /^[a-z][a-z0-9_]{0,63}$/.test( type ) ||
				adapters.has( type ) ||
				typeof adapter?.read !== 'function'
			) {
				throw new TypeError( 'Invalid settings control adapter.' );
			}
			adapters.set( type, adapter );
			api.mount( document );
		},

		/**
		 * Read a native setting value through its registered adapter or standard type.
		 *
		 * @param {HTMLElement} control Native setting control.
		 * @return {*}
		 */
		read( control ) {
			const adapter = adapters.get( control.dataset.settingControl );

			if ( adapter ) {
				try {
					return adapter.read( control );
				} catch {
					return control.value;
				}
			}

			if ( control.type === 'checkbox' ) {
				return control.checked;
			}

			if ( control.dataset.settingControl === 'checkboxes' ) {
				return Array.from(
					control.querySelectorAll( 'input[type="checkbox"]:checked' ),
					( input ) => input.value
				);
			}

			if ( control.dataset.settingControl === 'multiselect' ) {
				return Array.from( control.selectedOptions, ( option ) => option.value );
			}

			const type = control.dataset.valueType;
			const value = control.dataset.settingControl === 'radio'
				? control.querySelector( 'input[type="radio"]:checked' )?.value ?? ''
				: control.value;

			if ( [ 'integer', 'number' ].includes( type ) ) {
				const number = Number( value );
				return value.trim() !== '' &&
					Number.isFinite( number ) &&
					( type !== 'integer' || Number.isSafeInteger( number ) )
					? number
					: value;
			}

			if ( [ 'object', 'array', 'string_list', 'choices' ].includes( type ) ) {
				try {
					return JSON.parse( control.value );
				} catch {
					return control.value;
				}
			}

			return value;
		},

		/**
		 * Populate a setting control before its adapter mounts.
		 *
		 * @param {HTMLElement} control Native setting control.
		 * @param {*} value Native value or configuration to process.
		 * @return {void}
		 */
		write( control, value ) {
			const adapter = adapters.get( control.dataset.settingControl );

			if ( control.type === 'checkbox' ) {
				control.checked = value === true;
			} else if ( control.dataset.settingControl === 'radio' ) {
				for ( const input of control.querySelectorAll( 'input[type="radio"]' ) ) {
					input.checked = input.value === String( value ?? '' );
				}
			} else if ( control.dataset.settingControl === 'checkboxes' ) {
				for ( const input of control.querySelectorAll( 'input[type="checkbox"]' ) ) {
					input.checked = Array.isArray( value ) && value.includes( input.value );
				}
			} else if ( control.dataset.settingControl === 'multiselect' ) {
				for ( const option of control.options ) {
					option.selected = Array.isArray( value ) && value.includes( option.value );
				}
			} else {
				control.value =
					value !== null && typeof value === 'object'
						? JSON.stringify( value )
						: value ?? '';
			}
			adapter?.write?.( control, value );
			if ( control.dataset.settingKey === 'multiple' ) updateUploadCount( control );
			if ( control.dataset.settingKey === 'unique' ) {
				updateDuplicateMessage( control );
			}
			if ( control.dataset.settingKey === 'input_mask' ) {
				const root = control.closest( '[data-mask-settings]' );
				const select = root?.querySelector( '[data-mask-preset]' );
				if ( select ) {
					select.value = Array.from( select.options ).some(
						( option ) => option.value === control.value
					)
						? control.value
						: '__custom';
					root.querySelector( '[data-mask-custom]' ).hidden =
						select.value !== '__custom';
				}
				updateMaskLimits( control );
			}
		},

		/**
		 * Mount only eligible owned controls, retaining existing instance guards.
		 *
		 * @param {HTMLElement|Document} root Owning interface root.
		 * @return {void}
		 */
		mount( root ) {
			$( root ).find( '[data-setting-key="multiple"]' ).each( function () { updateUploadCount( this ); } );
			$( root )
				.find( '[data-setting-key="unique"]' )
				.each( function () {
					updateDuplicateMessage( this );
				} );
			for ( const control of $( root ).find( '[data-setting-control]' ) ) {
				if ( control.dataset.settingSearchable === 'true' && ! mounted.has( control ) ) {
					const select = api.searchableSelect( control, {
						create: false,
						allowEmptyOption: true,
						maxOptions: null,
						searchField: [ 'text' ],
						sortField: [ { field: '$order' } ],
					} );
					mounted.set( control, () => select.destroy() );
				}
				const adapter = adapters.get( control.dataset.settingControl );

				if ( ! adapter || mounted.has( control ) ) {
					continue;
				}
				mounted.set( control, adapter.mount?.( control ) );
			}
			mountMetaMappings( root, api );
			root.dispatchEvent(
				new CustomEvent( 'logicalforms:settings:ready', {
					bubbles: true,
					detail: { root },
				} )
			);
		},

		/**
		 * Run each mounted control’s cleanup before discarding its mounted record.
		 *
		 * @param {HTMLElement|Document} root Owning interface root.
		 * @return {void}
		 */
		unmount( root ) {
			for ( const control of $( root ).find( '[data-setting-control]' ) ) {
				const cleanup = mounted.get( control );

				if ( typeof cleanup === 'function' ) {
					cleanup();
				}
				mounted.delete( control );
			}
		},
	};
	window.logicalFormsSettingControls = Object.freeze( api );

	/** Show the PHP count control only while its upload field permits multiple files. */
	function updateUploadCount( control ) {
		const group = control.closest( '[data-setting-group]' );
		const row = group?.querySelector( '[data-upload-count-setting]' );
		if ( row ) row.hidden = ! control.checked;
	}
	$( document ).on( 'change.logicalFormsUpload', '[data-setting-key="multiple"]', function () { updateUploadCount( this ); } );

	/**
	 * Reveal the existing PHP message control without rebuilding settings or AJAX.
	 *
	 * @param {HTMLInputElement} control No duplicates checkbox.
	 * @return {void}
	 */
	function updateDuplicateMessage( control ) {
		const panel =
			control.closest( '[data-settings-panel]' ) ||
			control.closest( '.logical-forms-builder-options' ) ||
			control.closest( 'form' );
		const message = panel?.querySelector( '[data-duplicate-message]' );
		if ( message ) message.hidden = ! control.checked;
	}
	$( document ).on(
		'change.logicalFormsUnique',
		'[data-setting-key="unique"]',
		function () {
			updateDuplicateMessage( this );
		}
	);

	// PHP owns the fixed preset select. It only fills the existing draft setting.
	$( document ).on( 'change.logicalFormsMask', '[data-mask-preset]', function () {
		const root = this.closest( '[data-mask-settings]' );
		const control = root.querySelector( '[data-setting-key="input_mask"]' );
		root.querySelector( '[data-mask-custom]' ).hidden = this.value !== '__custom';
		if ( this.value === '__custom' ) {
			control.focus();
			return;
		}
		control.value = this.value;
		control.dispatchEvent(
			new CustomEvent( 'input', { bubbles: true, detail: { record: true } } )
		);
	} );
	$( document ).on(
		'input.logicalFormsMask',
		'[data-setting-key="input_mask"]',
		function () {
			updateMaskLimits( this );
			const select =
				this.closest( '[data-mask-settings]' )?.querySelector(
					'[data-mask-preset]'
				);
			if ( select && select.value !== '__custom' ) select.value = this.value;
		}
	);
	api.register( 'editor', {
		/** Read the current Code textarea or mounted visual editor. */
		read( control ) {
			const editor = window.tinymce?.get( control.id );
			return editor && ! editor.isHidden() ? editor.getContent() : control.value;
		},
		mount: mountContentEditor,
	} );
	api.register( 'name_inputs', {
		/**
		 * Read a native setting value through its registered adapter or standard type.
		 *
		 * @param {HTMLElement} control Native setting control.
		 * @return {*}
		 */
		read: ( control ) => JSON.parse( control.value ),
		mount: mountNameInputs,
	} );
	api.register( 'address_inputs', {
		/**
		 * Read the complete fixed-order Address settings list.
		 *
		 * @param {HTMLInputElement} control Bound JSON control.
		 * @return {Array} Native input settings.
		 */
		read( control ) {
			return JSON.parse( control.value );
		},
		/**
		 * Mount input settings without drag handles or Sortable.
		 *
		 * @param {HTMLInputElement} control Bound JSON control.
		 * @return {Function} Cleanup callback.
		 */
		mount( control ) {
			return mountCompoundInputs( control, 'address', false );
		},
	} );
	const multipleSelectAdapter = {
		/**
		 * Read the selected values, including an empty list.
		 *
		 * @param {HTMLSelectElement} control Native multiple select.
		 * @return {Array<string>} Selected values.
		 */
		read( control ) {
			return Array.from( control.selectedOptions, ( option ) => option.value );
		},
		/**
		 * Restore selection from the draft before mounting.
		 *
		 * @param {HTMLSelectElement} control Native multiple select.
		 * @param {Array<string>} value Selected values.
		 * @return {void}
		 */
		write( control, value ) {
			if ( control.tomselect ) {
				control.tomselect.setValue( value, true );
			} else {
				$( control ).val( value );
			}
		},
		/**
		 * Enhance the native list for this settings panel.
		 *
		 * @param {HTMLSelectElement} control Native selected codes and PHP options.
		 * @return {Function} Destroy the widget before the panel is replaced.
		 */
		mount( control ) {
			const label = control.labels[ 0 ];
			const search = control.dataset.settingSearch || control.dataset.countrySearch;
			const remove = control.dataset.settingRemove || control.dataset.countryRemove;
			const noResults = control.dataset.settingNoResults || control.dataset.countryNoResults;

			/**
			 * Record each selection/removal separately rather than grouping it like typing.
			 *
			 * @param {Event} event Native select notification from Tom Select.
			 * @return {void}
			 */
			function recordSelection( event ) {
				if ( event.detail?.record === true ) {
					return;
				}

				event.stopImmediatePropagation();
				control.dispatchEvent(
					new CustomEvent( 'input', {
						bubbles: true,
						detail: { record: true },
					} )
				);
			}

			control.addEventListener( 'input', recordSelection );

			/**
			 * Label removal controls for both new and initially selected chips.
			 *
			 * @param {string} value Selected value supplied by Tom Select.
			 * @param {HTMLElement} item Selected chip with a remove button.
			 * @return {void}
			 */
			function labelRemoval( value, item ) {
				item.querySelector( '.remove' ).setAttribute(
					'aria-label',
					remove.replace(
						'%s',
						this.options[ value ].text
					)
				);
			}

			const select = api.searchableSelect( control, {
				create: false,
				maxItems: null,
				maxOptions: null,
				searchField: [ 'text' ],
				sortField: [ { field: '$order' } ],
				closeAfterSelect: false,
				placeholder: search,
				plugins: {
					remove_button: {
						/** Return a keyboard-accessible, non-submitting remove control. */
						html( options ) {
							const button = document.createElement( 'button' );
							button.type = 'button';
							button.className = options.className;
							button.textContent = '×';
							return button;
						},
					},
				},
				render: {
					/** Render translated empty-search feedback without interpreting HTML. */
					no_results() {
						const message = document.createElement( 'div' );
						message.className = 'no-results';
						message.textContent = noResults;
						message.setAttribute( 'role', 'status' );
						return message;
					},
				},
				onItemAdd: labelRemoval,
			} );
			select.control.querySelectorAll( '.item' ).forEach( ( item ) => {
				labelRemoval.call( select, item.dataset.value, item );
			} );
			select.control_input.setAttribute(
				'aria-label',
				label?.textContent || search
			);

			for ( const attribute of [ 'aria-describedby', 'aria-invalid' ] ) {
				if ( control.hasAttribute( attribute ) ) {
					select.control_input.setAttribute(
						attribute,
						control.getAttribute( attribute )
					);
				}
			}

			return function cleanup() {
				control.removeEventListener( 'input', recordSelection );
				select.destroy();

				if ( label ) {
					label.htmlFor = control.id;
				}
			};
		},
	};
	api.register( 'address_countries', multipleSelectAdapter );
	api.register( 'upload_types', multipleSelectAdapter );
	api.register( 'review_excluded_fields', multipleSelectAdapter );
	api.register( 'choice_term_exclusions', multipleSelectAdapter );
	api.register( 'searchable_multiselect', multipleSelectAdapter );
	document.addEventListener( 'logicalforms:options.unmount', ( event ) =>
		api.unmount( event.detail.element )
	);

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', () => api.mount( document ), {
			once: true,
		} );
	} else {
		api.mount( document );
	}
} )();
