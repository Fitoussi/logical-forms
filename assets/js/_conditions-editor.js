import { emptyConditions } from './_conditions.js';
import { fieldParent } from './_builder-state.js';
import { effectiveChoiceSettings } from './_choice-source.js';

/**
 * Derive live source labels/choices from the draft, retaining custom PHP metadata.
 *
 * @param {Object} draft Current builder document.
 * @param {Object} types Registered type declarations.
 * @param {Map} cache Explicit PHP render results.
 * @param {Object} catalog Choices keyed by WordPress taxonomy.
 * @param {string|null} target Selected row target, or null for ordinary/action sources.
 * @return {Object} ID-keyed source manifest.
 */
export function builderConditionSources( draft, types, cache, catalog = {}, target = null ) {
	const sources = {};
	const targetParent = target === null ? null : fieldParent( draft, target );
	const targetRepeater = draft.fields[ targetParent ]?.type === 'repeater' ? targetParent : null;
	for ( const [ id, field ] of Object.entries( draft.fields ) ) {
		const definition = types[ field.type ];
		const parent = fieldParent( draft, id );
		if (
			! definition ||
			definition.display_only ||
			definition.sensitive ||
			field.type === 'repeater' ||
			( field.type === 'number' && field.settings.calculation_enabled ) ||
			( parent && draft.fields[ parent ]?.type === 'repeater' && parent !== targetRepeater ) ||
			field.settings.visibility === 'internal'
		) {
			continue;
		}
		const metadata = cache.get( id )?.conditionInputs;
		const inputs = metadata
			? structuredClone( metadata )
			: { '': { type: 'text' } };
		if ( ! Object.keys( inputs ).length ) {
			continue;
		}
		const label =
			field.settings.admin_label?.trim() ||
			field.settings.label?.trim() ||
			definition.label;
		inputs[ '' ].label = label;
		if ( field.settings.choices ) {
			inputs[ '' ].choices = effectiveChoiceSettings( field.settings, catalog ).choices;
			inputs[ '' ].type =
				definition.value_type === 'string_list' ? 'multiple' : 'choice';
		} else if ( definition.value_kind === 'number' ) {
			inputs[ '' ].type = 'number';
		}
		if ( field.type === 'date' || field.type === 'time' ) {
			inputs[ '' ].type = field.type;
			inputs[ '' ].format = field.settings.format;
		}
		if ( Array.isArray( field.settings.inputs ) ) {
			// Core Compound inputs can change locally without requesting new PHP markup.
			for ( const key of Object.keys( inputs ) ) {
				if (
					key &&
					! field.settings.inputs.some(
						( input ) => input.key === key && input.enabled
					)
				) {
					delete inputs[ key ];
				}
			}
			for ( const input of field.settings.inputs ) {
				if ( ! input.enabled ) {
					continue;
				}
				inputs[ input.key ] = {
					...inputs[ input.key ],
					label: input.label,
					type: 'text',
				};
				if ( field.type === 'address' && input.key === 'country' ) {
					const template = document.createElement( 'template' );
					template.innerHTML = cache.get( id )?.preview || '';
					const countries = JSON.parse(
						template.content.querySelector(
							'[data-address-countries]'
						)?.dataset.addressCountries || '{}'
					);
					const allowed = field.settings.allowed_countries || [];
					inputs.country.type = 'choice';
					inputs.country.choices = Object.entries( countries )
						.filter(
							( [ code ] ) =>
								! allowed.length || allowed.includes( code )
						)
						.map( ( [ value, label ] ) => ( { value, label } ) );
				}
			}
		}
		sources[ id ] = {
			label,
			inputs,
			logic: field.conditional_logic || emptyConditions(),
		};
	}
	return sources;
}

/**
 * Mount an accessible rule editor; every edit uses the builder's existing draft.
 *
 * @param {HTMLElement} host Editor shell.
 * @param {Object} options Builder-owned getters, change command and translations.
 * @return {Function} Remove delegated listeners on unmount.
 */
export function mountConditions( host, options ) {
	const $ = window.jQuery;
	const $host = $( host );
	const $rows = $host.find( '[data-condition-rows]' );
	const $settings = $host.find( '[data-condition-settings]' );
	const $enable = $host.find( '[data-condition-key=enabled]' );
	const $error = $host.find( '[data-condition-error]' );
	const dialog = $host.find( '[data-condition-dialog]' )[ 0 ];
	const trigger = $host.find( '[data-condition-manage]' )[ 0 ];
	const text = options.text;
	const context = options.context || {
		target: host.dataset.conditionTarget || 'field',
		fieldId: options.fieldId,
	};
	let group = structuredClone( options.getGroup() );

	// Bind the PHP shell without replacing fixed controls or extension markup.
	$( trigger ).on( 'click.conditions', function () {
		if ( options.targetLabel ) {
			const title = text.titleFor.replace( '%s', () => options.targetLabel() );
			$host.find( '[data-condition-title]' ).text( title );
			dialog.setAttribute( 'aria-label', title );
		}
		dialog.showModal();
		host.dispatchEvent(
			new CustomEvent( 'logicalforms:conditions.open', {
				bubbles: true,
				detail: { ...context, element: host },
			} )
		);
	} );
	$host.on(
		'click.conditions',
		'[data-condition-close],[data-condition-done]',
		function () {
			dialog.close();
		}
	);
	$( dialog ).on( 'close.conditions', function () {
		showError( '' );
		trigger.focus();
		host.dispatchEvent(
			new CustomEvent( 'logicalforms:conditions.close', {
				bubbles: true,
				detail: { ...context, element: host },
			} )
		);
	} );

	if ( options.section ) {
		element( 'p', text.childHint )
			.addClass( 'logical-forms-condition-intro' )
			.insertBefore( $settings.find( '.logical-forms-condition-columns' ) );
	}

	/**
	 * Hydrate the fixed controls and compact summary from the accepted draft.
	 *
	 * @return {void}
	 */
	function updateControls() {
		const count = group.rules.length;
		const summary = group.enabled
			? text.enabled +
			  ' · ' +
			  ( count === 1 ? text.ruleOne : text.ruleMany ).replace(
					'%s',
					count
			  )
			: text.disabled;
		$host.find( '[data-condition-status]' )
			.text( summary )
			.attr( 'data-enabled', String( group.enabled ) );
		$enable.prop( 'checked', group.enabled );
		$settings.prop( 'hidden', ! group.enabled );
		$host.find( '[data-condition-key=action]' ).val( group.action );
		$host.find( '[data-condition-key=relation]' ).val( group.relation );
	}

	/**
	 * Create an element using text APIs rather than interpreting field labels as HTML.
	 *
	 * @param {string} tag Trusted element name.
	 * @param {string} [content] Plain text.
	 * @return {jQuery} New editor element.
	 */
	function element( tag, content ) {
		const node = $( document.createElement( tag ) );
		if ( content !== undefined ) {
			node.text( content );
		}
		return node;
	}

	/**
	 * Show a rejected draft edit inside the open dialog.
	 * @param {string} message Localized reason or an empty string to clear it.
	 * @return {void}
	 */
	function showError( message ) {
		$error.toggleClass( 'logical-forms-notice logical-forms-notice--error', !! message );
		$error.text( message );
		if ( message ) {
			$error[ 0 ]?.scrollIntoView( { block: 'nearest' } );
		}
	}

	/**
	 * Build one labeled native selector from option values and labels.
	 *
	 * @param {string} label Accessible control name.
	 * @param {Array<Array>} values Option tuples with an optional disabled flag.
	 * @param {string} value Current selection.
	 * @param {string} key Editor binding.
	 * @return {jQuery} Bound select control.
	 */
	function select( label, values, value, key ) {
		const control = element( 'select' ).attr( {
			'aria-label': label,
			'data-condition-key': key,
		} );
		for ( const [ identity, title, disabled = false ] of values ) {
			const option = element( 'option', title ).val( identity ).prop( 'disabled', disabled );
			control.append( option );
		}
		control.val( value );
		return control;
	}

	/**
	 * Start a rule without adding a dependency until the user chooses a source.
	 *
	 * @return {Object} Draft rule; PHP validates completeness on Save.
	 */
	function newRule() {
		return {
			field: 0,
			input: '',
			operator: 'is',
			value: '',
		};
	}

	/**
	 * Commit a detached group; canceled commands restore the existing draft.
	 *
	 * @param {boolean} [redraw] Rebuild selectors while retaining text-input carets.
	 * @return {void}
	 */
	function commit( redraw = true ) {
		let error = '';
		const accepted = options.change( structuredClone( group ), ( message ) => {
			error = message;
		} );
		if ( ! accepted ) {
			group = structuredClone( options.getGroup() );
		}
		updateControls();

		if ( redraw ) {
			render();
		}
		showError( error );
	}

	/**
	 * Render controls from the current group and live source catalog.
	 *
	 * @return {void}
	 */
	function render() {
		updateControls();
		$rows.empty();

		if ( ! group.enabled ) {
			return;
		}
		const sources = options.sources();
		for ( const [ index, rule ] of group.rules.entries() ) {
			const row = element( 'div' )
				.addClass( 'logical-forms-condition-row' )
				.attr( 'data-condition-row', index );
			const sourceOptions = [ [ '', text.field ] ];
			for ( const [ id, source ] of Object.entries( sources ) ) {
				if ( Number( id ) === options.fieldId ) {
					continue;
				}
				for ( const [ key, input ] of Object.entries(
					source.inputs
				) ) {
					const label = source.label + ' (#' + id + ')' + ( key ? ' → ' + input.label : '' );
					sourceOptions.push( [
						JSON.stringify( [ Number( id ), key ] ),
						source.disabledReason ? label + ' — ' + source.disabledReason : label,
						!! source.disabledReason,
					] );
				}
			}
			const input = sources[ rule.field ]?.inputs[ rule.input ];
			const identity = rule.field
				? JSON.stringify( [ rule.field, rule.input ] )
				: '';
			if ( rule.field && ! input ) {
				sourceOptions.push( [
					identity,
					'#' +
						rule.field +
						( rule.input ? '.' + rule.input : '' ) +
						' — ' +
						text.missing,
				] );
			}
			row.append(
				select(
					text.field,
					sourceOptions,
					identity,
					'source'
				).addClass( 'logical-forms-condition-source' )
			);
			const operators = Object.entries( options.operators ).filter(
				( [ , item ] ) => ! input || item.types.includes( input.type )
			);
			row.append(
				select(
					text.comparison,
					operators.map( ( [ key, item ] ) => [
						key,
						item[ input?.type + '_label' ] || item.label,
					] ),
					rule.operator,
					'operator'
				).prop( 'disabled', ! rule.field )
			);
			if ( rule.field && options.operators[ rule.operator ]?.value ) {
				if ( input?.type === 'choice' || input?.type === 'multiple' ) {
					const choices = ( input.choices || [] ).map( ( choice ) => [
						choice.value,
						choice.label,
					] );
					if (
						! choices.some(
							( choice ) => choice[ 0 ] === rule.value
						)
					) {
						choices.unshift( [ rule.value, rule.value || '—' ] );
					}
					row.append(
						select( text.value, choices, rule.value, 'value' )
					);
				} else {
					row.append(
						element( 'input' )
							.attr( {
								type: 'text',
								'aria-label': text.value,
								'data-condition-key': 'value',
								placeholder:
									input?.type === 'date'
										? 'YYYY-MM-DD'
										: input?.type === 'time'
										? 'HH:MM'
										: '',
							} )
							.val( rule.value )
					);
				}
			}
			const actions = element( 'span' ).addClass(
				'logical-forms-condition-buttons'
			);
			for ( const [ action, label, glyph ] of [
				[ 'add', text.add, '+' ],
				[ 'remove', text.remove, '−' ],
			] ) {
				actions.append(
					element( 'button', glyph ).attr( {
						type: 'button',
						'aria-label': label,
						'data-condition-action': action,
					} )
				);
			}
			row.append( actions );
			if (
				rule.field &&
				( ! input ||
					( [ 'choice', 'multiple' ].includes( input.type ) &&
						options.operators[ rule.operator ]?.value &&
						! input.choices.some(
							( choice ) => choice.value === rule.value
						) ) )
			) {
				row.append(
					element( 'p', text.missing ).addClass(
						'logical-forms-condition-warning'
					)
				);
			}
			$rows.append( row );
		}
	}

	$host.on(
		'input.conditions change.conditions',
		'[data-condition-key]',
		function ( event ) {
			const key = this.dataset.conditionKey;
			const index = Number(
				$( this )
					.closest( '[data-condition-row]' )
					.attr( 'data-condition-row' )
			);
			// Text inputs publish on input; selectors and checkboxes publish once on change.
			if (
				event.type !==
				( this.tagName === 'INPUT' && this.type === 'text'
					? 'input'
					: 'change' )
			) {
				return;
			}
			if ( key === 'enabled' ) {
				group.enabled = this.checked;
				if ( ! group.enabled ) {
					group.rules = group.rules.filter( ( rule ) => rule.field );
				} else if ( ! group.rules.length ) {
					group.rules.push( newRule() );
				}
			} else if ( key === 'action' || key === 'relation' ) {
				group[ key ] = this.value;
			} else if ( key === 'source' ) {
				const [ field, input ] = this.value
					? JSON.parse( this.value )
					: [ 0, '' ];
				const source = options.sources()[ field ]?.inputs[ input ];
				const operator =
					Object.keys( options.operators ).find(
						( name ) =>
							source &&
							options.operators[ name ].types.includes(
								source.type
							)
					) || 'is';
				group.rules[ index ] = {
					field,
					input,
					operator,
					value: source?.choices?.[ 0 ]?.value || '',
				};
			} else {
				group.rules[ index ][ key ] = this.value;
				if (
					key === 'operator' &&
					! options.operators[ this.value ].value
				) {
					group.rules[ index ].value = '';
				}
			}
			commit( key !== 'value' );
		}
	);
	$host.on( 'click.conditions', '[data-condition-action]', function () {
		const index = Number(
			$( this )
				.closest( '[data-condition-row]' )
				.attr( 'data-condition-row' )
		);
		if ( this.dataset.conditionAction === 'add' ) {
			group.rules.splice( index + 1, 0, newRule() );
		} else {
			group.rules.splice( index, 1 );
		}
		if ( ! group.rules.length ) {
			group.enabled = false;
		}
		commit();
	} );
	render();
	showError( options.error || '' );

	/**
	 * Release owned handlers and close the top-layer dialog before panel removal.
	 *
	 * @return {void}
	 */
	return function cleanup() {
		$host.off( '.conditions' );
		$( trigger ).off( '.conditions' );
		$( dialog ).off( '.conditions' );

		if ( dialog.open ) {
			dialog.close();
		}
	};
}
