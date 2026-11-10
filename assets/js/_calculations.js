import { decimal } from './_conditions.js';

/**
 * Check draft formula syntax and return its field references.
 *
 * @param {string} formula Draft expression.
 * @return {Array<number>|null} Field IDs, or null for invalid syntax.
 */
export function formulaSources( formula ) {
	const pattern = /[ \t\r\n]+|\{field:[1-9][0-9]{0,15}\}|[0-9]+(?:\.[0-9]*)?|\.[0-9]+|./gs;
	const tokens = ( formula.match( pattern ) || [] ).filter(
		( token ) => ! /^[ \t\r\n]+$/.test( token )
	);
	if ( formula.length > 512 || tokens.length > 100 ) {
		return null;
	}

	const precedence = { '+': 1, '-': 1, '*': 2, '/': 2 };
	const sources = [];
	let position = 0;

	/**
	 * Read a primary operand and operators at or above the current precedence.
	 *
	 * @param {number} minimum Minimum binary precedence.
	 * @return {boolean} Whether the expression is well formed.
	 */
	function expression( minimum ) {
		const token = tokens[ position++ ] || '';
		if ( token === '(' ) {
			if ( ! expression( 0 ) || tokens[ position++ ] !== ')' ) {
				return false;
			}
		} else if ( token === '-' ) {
			if ( ! expression( 3 ) ) {
				return false;
			}
		} else if ( token.startsWith( '{field:' ) ) {
			const id = Number( token.slice( 7, -1 ) );
			if ( ! Number.isSafeInteger( id ) || id >= Number.MAX_SAFE_INTEGER ) {
				return false;
			}
			sources.push( id );
		} else if ( token === '' || decimal( token ) === null ) {
			return false;
		}

		if ( token !== '-' && tokens[ position ] === '%' ) {
			position++;
		}

		while ( precedence[ tokens[ position ] ] >= minimum ) {
			const level = precedence[ tokens[ position++ ] ];
			if ( ! expression( level + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	return expression( 0 ) && position === tokens.length ? sources : null;
}

/**
 * Convert a canonical decimal to the signed intermediate integer scale.
 *
 * @param {string} value Canonical decimal.
 * @return {bigint} Scaled integer.
 */
function scaled( value ) {
	const [ integer, fraction = '' ] = value.split( '.' );
	return BigInt( integer + fraction.padEnd( 31, '0' ) );
}

/**
 * Evaluate a PHP-compiled expression with the same 31-place intermediate scale.
 *
 * @param {Array<string|number>} program Postfix decimal, reference and operator tokens.
 * @param {Function} read Resolve an applicable field to a canonical decimal or blank.
 * @param {number} places Final decimal places.
 * @return {string} Canonical result or blank if unavailable.
 */
export function calculate( program, read, places ) {
	const zero = BigInt( 0 );
	const scale = BigInt( '1' + '0'.repeat( 31 ) );
	const limit = BigInt( '1' + '0'.repeat( 66 ) );
	const stack = [];

	for ( const token of program ) {
		if ( typeof token === 'number' ) {
			const value = read( token );
			if ( ! value ) {
				return '';
			}
			stack.push( scaled( value ) );
		} else if ( token === 'neg' ) {
			stack.push( -stack.pop() );
		} else if ( [ '+', '-', '*', '/' ].includes( token ) ) {
			const right = stack.pop();
			const left = stack.pop();
			let result;
			if ( token === '+' ) {
				result = left + right;
			} else if ( token === '-' ) {
				result = left - right;
			} else if ( token === '*' ) {
				result = ( left * right ) / scale;
			} else if ( right === zero ) {
				return '';
			} else {
				result = ( left * scale ) / right;
			}

			if ( result >= limit || result <= -limit ) {
				return '';
			}
			stack.push( result );
		} else {
			stack.push( scaled( token ) );
		}
	}

	const result = stack[ 0 ];
	const negative = result < zero;
	const absolute = negative ? -result : result;
	const divisor = BigInt( '1' + '0'.repeat( 31 - places ) );
	const rounded = ( absolute + divisor / BigInt( 2 ) ) / divisor;
	const digits = String( rounded ).padStart( places + 1, '0' );
	const split = digits.length - places;
	const fraction = digits.slice( split ).replace( /0+$/, '' );
	const sign = negative && rounded !== zero ? '-' : '';
	return decimal( sign + digits.slice( 0, split ) + ( fraction ? '.' + fraction : '' ) ) || '';
}

/**
 * Check a browser Number against the same exact range and step as PHP.
 *
 * @param {HTMLInputElement} input Number control.
 * @return {string} Applicable decimal or blank.
 */
function sourceValue( input ) {
	const value = decimal( input.value );
	if ( ! value || input.validity.badInput ) {
		return '';
	}

	const number = scaled( value );
	const minimum = decimal( input.min );
	const maximum = decimal( input.max );
	const step = decimal( input.step );
	if ( ( minimum && number < scaled( minimum ) ) || ( maximum && number > scaled( maximum ) ) ) {
		return '';
	}

	if ( step && step !== '0' ) {
		const base = minimum || decimal( input.dataset.numberDefault ) || '0';
		if ( ( number - scaled( base ) ) % scaled( step ) !== BigInt( 0 ) ) {
			return '';
		}
	}

	return value;
}

/**
 * Keep each instance's calculated inputs in sync with applicable Number values.
 *
 * @param {HTMLFormElement} form Current form instance.
 * @return {void}
 */
export function enhanceCalculations( form ) {
	const outputs = form.querySelectorAll( 'input[data-calculation]' );
	if ( ! outputs.length || typeof BigInt !== 'function' ) {
		return;
	}

	const fields = new Map();
	const programs = new Map();

	for ( const input of form.querySelectorAll( 'input[type="number"]' ) ) {
		const wrapper = input.closest( '[data-field-id]' );
		if ( wrapper && ! wrapper.closest( '[data-repeater-row]' ) ) {
			fields.set( Number( wrapper.dataset.fieldId ), input );
		}
	}

	for ( const input of outputs ) {
		const id = Number( input.closest( '[data-field-id]' ).dataset.fieldId );
		programs.set( id, JSON.parse( input.dataset.calculation ) );
	}

	/**
	 * Recompute outputs once each in dependency order for the current inputs.
	 *
	 * @return {void}
	 */
	function update() {
		const values = new Map();

		/**
		 * Resolve an ordinary source or its upstream calculation.
		 *
		 * @param {number} id Field identity.
		 * @return {string} Available decimal or blank.
		 */
		function read( id ) {
			if ( values.has( id ) ) {
				return values.get( id );
			}

			const input = fields.get( id );
			const program = programs.get( id );
			let value = '';

			if ( input && ! input.disabled ) {
				if ( program ) {
					input.value = calculate(
						program,
						read,
						Number( input.dataset.calculationPlaces )
					);
				}
				value = sourceValue( input );
			}

			values.set( id, value );
			return value;
		}

		for ( const id of programs.keys() ) {
			read( id );
		}
	}

	form.addEventListener( 'input', update );
	form.addEventListener( 'change', update );
	form.addEventListener( 'logicalforms:conditions.evaluated', update );
	form.addEventListener( 'reset', () => queueMicrotask( update ) );
	update();
}
