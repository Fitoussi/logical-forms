/**
 * Match normalized metadata against a native control's current value.
 * Values are strings; booleans use the explicit checked operator.
 *
 * @param {Object} rule Server-normalized condition.
 * @param {HTMLElement} source Native control in the same form and owner.
 * @return {boolean} Whether the condition matches.
 */
export function conditionMatches( rule, source ) {
	if ( rule.operator === 'checked' ) {
		return source.checked === rule.value;
	}
	let values;
	if ( source.tagName === 'SELECT' && source.multiple ) {
		values = Array.from( source.selectedOptions, ( option ) => option.value );
	} else if ( ( source.type === 'checkbox' || source.type === 'radio' ) && ! source.checked ) {
		values = [];
	} else {
		values = [ source.value ];
	}
	const expected = rule.operator === 'in' ? rule.value : [ rule.value ];
	const matched = values.some( ( value ) => expected.includes( value ) );
	return rule.operator === 'not_equals' ? ! matched : matched;
}

/**
 * Read bounded metadata defensively; invalid declarations leave content visible.
 *
 * @param {string} raw Serialized condition.
 * @return {Object|null} Valid normalized metadata.
 */
function readCondition( raw ) {
	let rule;
	try {
		rule = JSON.parse( raw );
	} catch {
		return null;
	}
	const operators = [ 'checked', 'equals', 'not_equals', 'in' ];
	const keys = [ 'field', 'operator', 'value' ];
	if ( ! rule || Array.isArray( rule ) || typeof rule !== 'object'
		|| Object.keys( rule ).some( ( key ) => ! keys.includes( key ) )
		|| typeof rule.field !== 'string' || ! rule.field || /[\s"'<>]/.test( rule.field )
		|| ! operators.includes( rule.operator ) ) {
		return null;
	}
	if ( rule.operator === 'checked' ) {
		return typeof rule.value === 'boolean' ? rule : null;
	}
	if ( rule.operator === 'in' ) {
		return Array.isArray( rule.value ) && rule.value.length && rule.value.every( ( item ) => typeof item === 'string' ) ? rule : null;
	}
	return typeof rule.value === 'string' ? rule : null;
}

/**
 * Mount presentation-only conditions without disabling controls or clearing values.
 *
 * @param {HTMLElement} root Independent Settings UI owner.
 * @return {void}
 */
export function mountVisibility( root ) {
	const selector = '[data-settings-visible-when]';
	const states = new Map();
	const suspended = new Map();
	const owned = ( element ) => element.closest( '[data-settings-owner]' ) === root;
	const controls = () => Array.from( root.querySelectorAll( 'input, select, textarea' ) ).filter( owned );

	/**
	 * Restore exact required attributes only when every conditional ancestor is shown.
	 * Other browser constraints and server validation stay host-owned.
	 *
	 * @return {void}
	 */
	function syncRequired() {
		for ( const [ control, required ] of suspended ) {
			if ( ! root.contains( control ) || ! owned( control ) || ! control.closest( selector + '[hidden]' ) ) {
				control.setAttribute( 'required', required );
				suspended.delete( control );
			}
		}
		if ( ! root.querySelector( selector + '[hidden]' ) && ! root.closest( selector + '[hidden]' ) ) {
			return;
		}
		controls().forEach( ( control ) => {
			if ( control.required && control.closest( selector + '[hidden]' ) ) {
				suspended.set( control, control.getAttribute( 'required' ) );
				control.required = false;
			}
		} );
	}

	/**
	 * Resolve one source by ID without selectors, names, hidden fallbacks or other owners.
	 *
	 * @param {HTMLElement} target Conditional field or group.
	 * @param {Object|null} rule Parsed condition.
	 * @param {Array<HTMLElement>} inputs Owned native controls.
	 * @return {HTMLElement|null} Unique supported source, or fail-open null.
	 */
	function resolve( target, rule, inputs ) {
		if ( ! rule ) {
			return null;
		}
		const form = target.closest( 'form' );
		const matches = inputs.filter( ( input ) => input.id === rule.field && input.form === form );
		const source = matches.length === 1 ? matches[ 0 ] : null;
		const excluded = [ 'button', 'submit', 'reset', 'image', 'file' ];
		if ( ! source || target.contains( source ) || excluded.includes( source.type )
			|| ( rule.operator === 'checked' && source.type !== 'checkbox' && source.type !== 'radio' ) ) {
			return null;
		}
		return source;
	}

	/**
	 * Evaluate from native values once, then apply inherited visibility and required state.
	 *
	 * @return {void}
	 */
	function refresh() {
		const targets = Array.from( root.querySelectorAll( selector ) ).filter( owned );
		const inputs = targets.length ? controls() : [];
		const active = document.activeElement;
		const focusSources = [];
		const removed = [];
		for ( const [ target, state ] of states ) {
			if ( ! targets.includes( target ) ) {
				target.hidden = state.hidden;
				removed.push( { target, visible: state.visible } );
				states.delete( target );
			}
		}
		targets.forEach( ( target ) => {
			if ( ! states.has( target ) ) {
				states.set( target, { hidden: target.hidden, visible: null } );
			}
			const state = states.get( target );
			const rule = readCondition( target.getAttribute( 'data-settings-visible-when' ) );
			const source = resolve( target, rule, inputs );
			target.hidden = state.hidden || ( source !== null && ! conditionMatches( rule, source ) );
			if ( target.hidden && target.contains( active ) && source ) {
				focusSources.push( source );
			}
		} );
		syncRequired();
		const focusSource = focusSources.find( ( source ) => ! source.disabled && ! source.closest( '[hidden]' ) );
		if ( focusSource ) {
			if ( focusSource.tomselect ) {
				focusSource.tomselect.focus();
			} else {
				focusSource.focus( { preventScroll: true } );
			}
		}
		// Embedded owners must also restore required state when a parent's rule is removed.
		removed.forEach( ( state ) => {
			const visible = ! state.target.closest( '[hidden]' );
			if ( state.visible !== visible ) {
				state.target.dispatchEvent( new CustomEvent( 'settings:visibility', { bubbles: true, detail: { visible } } ) );
			}
		} );
		targets.forEach( ( target ) => {
			const state = states.get( target );
			const visible = ! target.closest( '[hidden]' );
			if ( state.visible !== visible ) {
				state.visible = visible;
				target.dispatchEvent( new CustomEvent( 'settings:visibility', { bubbles: true, detail: { visible } } ) );
			}
		} );
	}

	/**
	 * Ignore nested-owner events; each owner controls its own values and required state.
	 *
	 * @param {Event} event Source input, explicit refresh or reset event.
	 * @return {void}
	 */
	function onChange( event ) {
		if ( event.target.closest?.( '[data-settings-owner]' ) === root ) {
			if ( event.type === 'reset' ) {
				setTimeout( refresh, 0 );
			} else {
				refresh();
			}
		}
	}
	root.addEventListener( 'input', onChange );
	root.addEventListener( 'change', onChange );
	root.addEventListener( 'reset', onChange );
	root.addEventListener( 'settings:refresh', onChange );
	// An outer owner's hidden group can contain an independent embedded owner.
	document.addEventListener( 'settings:visibility', function onAncestorVisibility( event ) {
		if ( event.target.contains( root ) ) {
			refresh();
		} else {
			syncRequired();
		}
	} );
	refresh();
}
