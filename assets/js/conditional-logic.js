import {
	conditionOrder,
	matchConditions,
	normalizeText,
	decimal,
	emptyConditions,
} from './_conditions.js';
import { canonicalTemporal, readTemporal } from './_temporal.js';

/**
 * Attach independent condition state to each rendered form or saved Preview.
 *
 * Native field IDs stay predictable; every query uses this root rather than a
 * global ID selector, so repeated copies never read each other's live values.
 *
 * @return {void}
 */
function initializeConditions() {
	for ( const root of document.querySelectorAll(
		'[data-logical-form][data-conditions]'
	) ) {
		if ( root.logicalFormsConditions ) {
			continue;
		}
		const configuration =
			window.logicalFormsConditions[ root.dataset.conditionKey || root.dataset.logicalForm ];
		const submitLogic = configuration.submit;
		const submitButton = submitLogic && root.querySelector( '.logical-forms-actions button' );
		// Expand omitted defaults into fresh per-instance metadata for hooks/state.
		const fields = JSON.parse( JSON.stringify( configuration.fields ) );
		for ( const [ id, field ] of Object.entries( fields ) ) {
			fields[ id ] = {
				page_id: 0,
				group_id: null,
				visibility: 'visible',
				display_only: false,
				inputs: {},
				logic: emptyConditions(),
				...field,
			};
		}
		const wrappers = {};
		const controls = {};
		const original = new WeakMap();
		const filters = new Map();
		let visibility = {};
		let availableValues = {};
		let applying = false;
		let initial = true;
		const main = { wrappers, controls, visibility };
		const rowScopes = new WeakMap();
		let rowVisibility = {};

		/**
		 * Bind native controls to one ordinary field or one row instance.
		 *
		 * @param {HTMLElement} wrapper Scoped field wrapper.
		 * @param {Object} scope Ordinary or repeated field instance state.
		 * @return {void}
		 */
		function bindField( wrapper, scope ) {
			const id = wrapper.dataset.fieldId;
			const prefix = scope.row
				? 'logical_forms[fields][' + scope.parent + '][' + scope.row.dataset.repeaterRow + '][' + id + ']'
				: 'logical_forms[fields][' + id + ']';
			scope.wrappers[ id ] = wrapper;
			scope.controls[ id ] = [
				...wrapper.querySelectorAll( 'input,select,textarea' ),
			].filter(
				( control ) =>
					control.name.startsWith( prefix ) ||
					control.name.startsWith( 'logical_forms[secrets][' + id + '][' ) ||
					control.name === 'logical_forms[confirmations][' + id + ']' ||
					control.name === 'logical_forms[present][' + id + ']' ||
					( ( control.hasAttribute( 'data-calculation' ) || ( control.type === 'number' && control.readOnly ) ) &&
						control.closest( '[data-field-id]' ) === wrapper )
			);
			for ( const control of scope.controls[ id ] ) {
				if ( ! original.has( control ) ) {
					original.set( control, {
						disabled: control.disabled,
						required: control.required,
					} );
				}
			}
		}

		for ( const wrapper of root.querySelectorAll( '.logical-forms-field[data-field-id]' ) ) {
			const id = wrapper.dataset.fieldId;

			if ( fields[ id ] && ! fields[ id ].repeater_id ) {
				bindField( wrapper, main );
			}
		}

		/**
		 * Publish observational events from this actual form element.
		 *
		 * @param {string} name Event suffix.
		 * @param {Object} [detail] Additional detached event data.
		 * @return {void}
		 */
		function emit( name, detail = {} ) {
			root.dispatchEvent(
				new CustomEvent( 'logicalforms:' + name, {
					bubbles: true,
					detail: {
						form: root,
						formId: Number( root.dataset.logicalForm ),
						initial,
						reason: initial ? 'initial' : 'change',
						...detail,
					},
				} )
			);
		}

		/**
		 * Apply synchronous extension callbacks, keeping the form root in context.
		 *
		 * @param {string} name Filter name.
		 * @param {*} value Current result.
		 * @param {...*} args Rule/source context.
		 * @return {*} Filtered value.
		 */
		function filter( name, value, ...args ) {
			for ( const callback of filters.get( name ) || [] ) {
				value = callback( value, ...args, root );
			}
			return value;
		}

		/**
		 * Read a native string/list/map, excluding enhanced-widget search controls.
		 *
		 * @param {string} id Field identity.
		 * @param {Object} scope Ordinary or row instance state.
		 * @return {*} Current native source value.
		 */
		function readValue( id, scope = main ) {
			const { wrappers, controls } = scope;
			const source = fields[ id ];
			const fixedValue = wrappers[ id ]?.dataset.conditionFixedValue;
			if ( fixedValue !== undefined ) {
				return JSON.parse( fixedValue );
			}
			const nodes = ( controls[ id ] || [] ).filter(
				( node ) =>
					! node.disabled &&
					! node.matches( '[data-password-primary],[data-password-confirmation]' ) &&
					! node.hasAttribute( 'data-entry-edit-presence' ) &&
					! node.hasAttribute( 'data-email-confirmation' )
			);
			const input = source.inputs[ '' ];
			if ( input.type === 'date' || input.type === 'time' ) {
				const temporal = wrappers[ id ]?.querySelector(
					'[data-temporal-type]'
				);
				return temporal
					? canonicalTemporal(
							input.type,
							readTemporal( temporal ),
							input.format
					  )
					: '';
			}
			if ( input.type === 'compound' ) {
				const value = {};
				for ( const [ key, part ] of Object.entries( source.inputs ) ) {
					if ( ! key ) {
						continue;
					}
					const control = nodes.find(
						( node ) =>
							node.name === ( scope.row
								? 'logical_forms[fields][' + scope.parent + '][' + scope.row.dataset.repeaterRow + '][' + id + '][' + key + ']'
								: 'logical_forms[fields][' + id + '][' + key + ']' )
					);
					value[ key ] = normalizeText(
						control?.value || '',
						part.normalization || 'none'
					);
				}
				return value;
			}
			if ( input.type === 'multiple' ) {
				return nodes.flatMap( ( node ) =>
					node.tagName === 'SELECT'
						? [ ...node.selectedOptions ].map(
								( option ) => option.value
						  )
						: node.checked
						? [ node.value ]
						: []
				);
			}
			const node = nodes.find(
				( control ) =>
					( control.type !== 'radio' &&
						control.type !== 'checkbox' ) ||
					control.checked
			);
			if ( input.type === 'number' && node?.validity.badInput ) {
				return null;
			}
			return normalizeText(
				node?.value || '',
				input.normalization || 'none'
			);
		}

		/**
		 * Clear hidden values without changing their stored configuration or defaults.
		 *
		 * @param {HTMLElement} control Native field input.
		 * @return {void}
		 */
		function clearControl( control ) {
			if ( control.hasAttribute( 'data-repeater-identity' ) ) return;
			if ( control.tomselect ) {
				control.tomselect.clear( true );
			}
			if ( control.type === 'checkbox' || control.type === 'radio' ) {
				control.checked = false;
			} else if ( control.type === 'range' ) {
				// A range cannot represent blank; inactive controls are still disabled/omitted.
				control.value = control.defaultValue;
			} else if ( control.tagName === 'SELECT' ) {
				if ( control.multiple ) {
					control.selectedIndex = -1;
				} else {
					control.value = '';
				}
			} else {
				control.value = '';
			}
		}

		/**
		 * Apply one visibility change while preserving independently disabled controls.
		 *
		 * @param {string} id Field identity.
		 * @param {boolean} visible New applicability.
		 * @param {Object} scope Ordinary or row instance state.
		 * @return {void}
		 */
		function display( id, visible, scope = main ) {
			const { wrappers, controls, visibility } = scope;
			const wrapper = wrappers[ id ];
			if ( ! wrapper ) {
				return;
			}
			if ( fields[ id ].repeater ) {
				controls[ id ] = Array.from(
					wrapper.querySelectorAll( 'input,select,textarea' )
				);
				for ( const control of controls[ id ] ) {
					if ( ! original.has( control ) )
						original.set( control, {
							disabled: control.disabled,
							required: control.required,
						} );
				}
			}
			const changed = visibility[ id ] !== visible;
			if ( ! visible && wrapper.contains( document.activeElement ) ) {
				root.setAttribute( 'tabindex', '-1' );
				root.focus( { preventScroll: true } );
			}
			wrapper.classList.toggle(
				'logical-forms-condition-hidden',
				! visible
			);
			wrapper.setAttribute(
				'aria-hidden',
				String( ! visible || fields[ id ].visibility === 'hidden' )
			);
			for ( const control of controls[ id ] ) {
				if ( ! visible && ! root.hasAttribute( 'data-preserve-condition-values' ) ) {
					clearControl( control );
				}
				control.disabled =
					! visible || original.get( control ).disabled;
				control.required =
					visible &&
					original.get( control ).required &&
					! (
						control.type === 'file' &&
						wrapper.querySelector( '[data-upload-reference]' )
					);
				if ( control.tomselect ) {
					if ( control.disabled ) {
						control.tomselect.disable();
					} else {
						control.tomselect.enable();
					}
				}
				if ( ! visible ) {
					control.removeAttribute( 'aria-invalid' );
				}
			}
			if ( ! visible ) {
				const errorIds = new Set();
				for ( const error of wrapper.querySelectorAll(
					'.logical-forms-field-error,.logical-forms-input-error'
				) ) {
					errorIds.add( error.id );
					error.remove();
				}
				for ( const control of controls[ id ] ) {
					const described = (
						control.getAttribute( 'aria-describedby' ) || ''
					)
						.split( ' ' )
						.filter( ( key ) => key && ! errorIds.has( key ) );
					if ( described.length ) {
						control.setAttribute(
							'aria-describedby',
							described.join( ' ' )
						);
					} else {
						control.removeAttribute( 'aria-describedby' );
					}
				}
				const identities = controls[ id ].map(
					( control ) => '#' + control.id
				);
				let removedSummaryItem = false;
				for ( const anchor of root.querySelectorAll(
					'.logical-forms-errors a'
				) ) {
					if (
						identities.includes( anchor.getAttribute( 'href' ) )
					) {
						anchor.closest( 'li' )?.remove();
						removedSummaryItem = true;
					}
				}
				const summary = root.querySelector( '.logical-forms-errors' );
				// Preserve general failures that have no focusable field-error links.
				if (
					removedSummaryItem &&
					summary &&
					! summary.querySelector( 'li' )
				) {
					summary.remove();
				}
			}
			visibility[ id ] = visible;
			if ( changed ) {
				emit( 'field.visibility_changed', {
					fieldId: Number( id ),
					visible,
					...( scope.row ? { repeaterId: Number( scope.parent ), rowId: scope.row.dataset.repeaterRow, rowPath: scope.parent + '/' + scope.row.dataset.repeaterRow } : {} ),
				} );
			}
		}

		/**
		 * Repair grid starts independently for the ordinary layout and each row.
		 *
		 * @param {Object} scope One set of field instances.
		 * @return {void}
		 */
		function repairRows( scope ) {
			for ( const row of configuration.rows ) {
				let first = true;

				for ( const id of row ) {
					const displayed = !! scope.visibility[ id ] && fields[ id ]?.visibility !== 'hidden';
					scope.wrappers[ id ]?.classList.toggle( 'logical-forms-row-start', first && displayed );

					if ( displayed ) {
						first = false;
					}
				}
			}
		}

		/**
		 * Reuse typed conditions for each row without exposing another row's answers.
		 *
		 * @param {Object} ordinary Applicable ordinary form source values.
		 * @param {Array<string>} order Validated field dependency order.
		 * @return {void}
		 */
		function refreshRows( ordinary, order ) {
			rowVisibility = {};

			for ( const row of root.querySelectorAll( '[data-repeater-row]' ) ) {
				const parent = row.parentElement.closest( '[data-field-id]' )?.dataset.fieldId;

				if ( ! fields[ parent ]?.repeater ) {
					continue;
				}

				if ( ! rowScopes.has( row ) ) {
					rowScopes.set( row, { row, parent, wrappers: {}, controls: {}, visibility: {} } );
				}

				const scope = rowScopes.get( row );
				const available = { ...ordinary };

				for ( const wrapper of row.querySelectorAll( '.logical-forms-field[data-field-id]' ) ) {
					if ( String( fields[ wrapper.dataset.fieldId ]?.repeater_id ) === parent ) {
						bindField( wrapper, scope );
					}
				}

				for ( const id of order ) {
					if ( String( fields[ id ].repeater_id ) !== parent ) {
						continue;
					}

					const group = fields[ id ].logic;
					const context = { fieldId: Number( id ), repeaterId: Number( parent ), rowId: row.dataset.repeaterRow, rowPath: parent + '/' + row.dataset.repeaterRow };
					const match = matchConditions( group, available, fields, filter, context );
					const visible = !! visibility[ parent ] && !! filter(
						'field_visibility', ! group.enabled || ( group.action === 'show' ? match : ! match ), fields[ id ],
						context
					);
					display( id, visible, scope );

					if ( visible && ! fields[ id ].display_only && scope.wrappers[ id ] && fields[ id ].inputs[ '' ] ) {
						const value = readValue( id, scope );

						if ( value !== null && ( fields[ id ].inputs[ '' ].type !== 'number' || decimal( value ) !== null ) ) {
							available[ id ] = value;
						}
					}
				}

				repairRows( scope );
				rowVisibility[ parent ] ||= {};
				rowVisibility[ parent ][ row.dataset.repeaterRow ] = { ...scope.visibility };
			}
		}

		/**
		 * Re-evaluate dependencies once, then repair explicit row-start classes.
		 *
		 * @return {void}
		 */
		function refresh() {
			if ( applying ) {
				return;
			}
			applying = true;
			try {
				const available = {};
				const order = conditionOrder( fields );
				for ( const id of order ) {
					if ( fields[ id ].repeater_id ) {
						continue;
					}
					const group = fields[ id ].logic;
					const match =
						! group.enabled ||
						matchConditions( group, available, fields, filter );
					const visible =
						( ! fields[ id ].page_id ||
							!! visibility[ fields[ id ].page_id ] ) &&
						( ! fields[ id ].group_id ||
							!! visibility[ fields[ id ].group_id ] ) &&
						!! filter(
							'field_visibility',
							! group.enabled ||
								( group.action === 'show' ? match : ! match ),
							fields[ id ],
							{ fieldId: Number( id ) }
						);
					display( id, visible );
					if (
						visible &&
						! fields[ id ].display_only &&
						( ! root.hasAttribute( 'data-entry-edit' ) || wrappers[ id ] ) &&
						fields[ id ].inputs[ '' ]
					) {
						const value = readValue( id );
						if (
							value !== null &&
							( fields[ id ].inputs[ '' ].type !== 'number' ||
								decimal( value ) !== null )
						) {
							available[ id ] = value;
						}
					}
				}
				repairRows( main );
				refreshRows( available, order );
				root.classList.add( 'logical-forms-conditions-ready' );
				availableValues = available;
				if ( submitButton ) {
					const match = matchConditions( submitLogic, available, fields, filter );
					submitButton.hidden = submitLogic.action === 'show' ? ! match : match;
				}
				emit( 'conditions.evaluated', {
					visibility: { ...visibility },
					rows: structuredClone( rowVisibility ),
				} );
			} catch ( error ) {
				emit( 'conditions.error', { message: error.message } );
			} finally {
				applying = false;
				initial = false;
			}
		}

		root.logicalFormsConditions = Object.freeze( {
			refresh,
			getVisibility: () => ( { ...visibility } ),

			/**
			 * Match an independent navigation group using the current applicable values.
			 *
			 * @param {Object} group Prepared conditional group.
			 * @return {boolean} Whether All/Any rules match, before Show/Hide.
			 */
			matches: ( group ) =>
				matchConditions( group, availableValues, fields, filter ),

			/**
			 * Register a synchronous filter and return its exact cleanup callback.
			 *
			 * @param {string} name Source/match/visibility filter name.
			 * @param {Function} callback Synchronous adapter.
			 * @return {Function} Unsubscribe callback.
			 */
			addFilter( name, callback ) {
				if ( ! filters.has( name ) ) {
					filters.set( name, new Set() );
				}
				filters.get( name ).add( callback );
				return () => filters.get( name )?.delete( callback );
			},
		} );
		root.addEventListener( 'input', refresh );
		root.addEventListener( 'change', refresh );
		root.addEventListener( 'logicalforms:repeater.row_added', refresh );
		root.addEventListener( 'logicalforms:repeater.row_removed', refresh );
		root.addEventListener( 'reset', () => queueMicrotask( refresh ) );
		window.addEventListener( 'pageshow', refresh );
		refresh();
		emit( 'conditions.ready', {
			conditions: root.logicalFormsConditions,
			initial: true,
			reason: 'initial',
		} );
	}
}

// All ordinary enhancement scripts must finish before initial hiding disables controls.
if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', initializeConditions, {
		once: true,
	} );
} else {
	initializeConditions();
}
