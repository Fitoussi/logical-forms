import caseFold from '../data/condition-case-fold.json';
import { normalizeUrl } from './_url.js';
import { canonicalTemporal } from './_temporal.js';
import { richTextPlain } from './_rich-text.js';

/**
 * Return an independent disabled group for a new field.
 *
 * @return {Object} Detached disabled Show/All group.
 */
export function emptyConditions() {
	return { enabled: false, action: 'show', relation: 'all', rules: [] };
}

/**
 * Match PHP trim rather than JavaScript's broader Unicode whitespace removal.
 *
 * @param {*} value Candidate scalar.
 * @return {string} Text with PHP-compatible surrounding whitespace removed.
 */
export function trimValue( value ) {
	return String( value ).replace( /^[\x00\x09-\x0d ]+|[\x00\x09-\x0d ]+$/g, '' );
}

/**
 * Use the same fixed Unicode case folding in both runtimes, without locale rules.
 *
 * @param {string} value UTF-8 text.
 * @return {string} Folded comparison value.
 */
function fold( value ) {
	return Array.from(
		trimValue( value ),
		( character ) => caseFold[ character ] || character
	).join( '' );
}

/**
 * Normalize ordinary decimals without converting significant digits to Number.
 *
 * @param {*} raw Candidate value.
 * @return {string|null} Canonical decimal, blank, or invalid.
 */
export function decimal( raw ) {
	if ( typeof raw !== 'string' ) {
		return null;
	}
	const value = trimValue( raw );
	if ( ! value ) {
		return '';
	}
	if ( ! /^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)$/.test( value ) ) {
		return null;
	}
	const negative = value.startsWith( '-' );
	const parts = value.replace( /^[+-]/, '' ).split( '.' );
	const integer = parts[ 0 ].replace( /^0+/, '' ) || '0';
	const fraction = ( parts[ 1 ] || '' ).replace( /0+$/, '' );
	if ( integer.length > 35 || fraction.length > 30 ) {
		return null;
	}
	return (
		( negative && ( integer !== '0' || fraction ) ? '-' : '' ) +
		integer +
		( fraction ? '.' + fraction : '' )
	);
}

/**
 * Compare two canonical decimals by sign, integer length and padded digits.
 *
 * @param {string} left First canonical decimal.
 * @param {string} right Second canonical decimal.
 * @return {number} Negative, zero or positive ordering.
 */
function compareDecimal( left, right ) {
	const negative = left.startsWith( '-' );
	if ( negative !== right.startsWith( '-' ) ) {
		return negative ? -1 : 1;
	}
	const a = left.replace( /^-/, '' ).split( '.' );
	const b = right.replace( /^-/, '' ).split( '.' );
	let result = Math.sign( a[ 0 ].length - b[ 0 ].length );
	if ( ! result ) {
		const x = a[ 0 ] + ( a[ 1 ] || '' ).padEnd( 30, '0' );
		const y = b[ 0 ] + ( b[ 1 ] || '' ).padEnd( 30, '0' );
		result = x === y ? 0 : x > y ? 1 : -1;
	}
	return negative ? -result : result;
}

/**
 * Apply WordPress's core plain-text comparison normalization to live inputs.
 *
 * Remove tags/script/style contents and percent octets; multiline text retains
 * its newlines. Extension normalizers use the paired source_value filters.
 *
 * @param {*} value Current native value.
 * @param {string} mode Provider-declared normalization mode.
 * @return {*} Normalized comparison source.
 */
export function normalizeText( value, mode ) {
	if ( typeof value !== 'string' ) {
		return value;
	}
	if ( mode === 'url' ) {
		return normalizeUrl( value );
	}
	if ( mode === 'rich_text' ) return richTextPlain( value );
	if ( mode === 'text' || mode === 'textarea' ) {
		// WordPress escapes incomplete less-than fragments before removing HTML tags.
		value = value.replace( /<[^>]*?((?=<)|>|$)/g, ( fragment ) =>
			fragment.includes( '>' )
				? fragment
				: fragment
						.replace( /&(?!#\d+;|#x[a-f0-9]+;|[a-z]+;)/gi, '&amp;' )
						.replace( /</g, '&lt;' )
						.replace( />/g, '&gt;' )
						.replace( /"/g, '&quot;' )
						.replace( /'/g, '&#039;' )
		);
		value = value
			.replace( /<(script|style)\b[^>]*>[\s\S]*?<\/\1\s*>/gi, '' )
			.replace( /<!--[\s\S]*?(?:-->|$)/g, '' )
			.replace( /<\?[\s\S]*?\?>/g, '' )
			.replace( /<(?:"[^"]*"|'[^']*'|[^'">])*>/g, '' );
		if ( mode === 'text' ) {
			value = value.replace( /[\r\n\t ]+/g, ' ' );
		}
		if ( /%[a-f0-9]{2}/i.test( value ) ) {
			while ( /%[a-f0-9]{2}/i.test( value ) ) {
				value = value.replace( /%[a-f0-9]{2}/gi, '' );
			}
			value = value.replace( / +/g, ' ' );
		}
	}
	return mode === 'none' ? value : trimValue( value );
}

/**
 * Match native values using source metadata; choice identities remain exact.
 *
 * @param {*} value Available normalized source value.
 * @param {Object} rule Prepared rule.
 * @param {Object} input Source metadata.
 * @return {boolean} Core comparison result before extension filters.
 */
export function compareCondition( value, rule, input ) {
	const operator = rule.operator;
	const target = rule.value;
	const values = Array.isArray( value )
		? value
		: value && typeof value === 'object'
		? Object.values( value )
		: [ value ];
	const empty = ! values.some(
		( part ) => typeof part === 'string' && trimValue( part ) !== ''
	);
	if ( operator === 'is_empty' || operator === 'is_not_empty' ) {
		return operator === 'is_empty' ? empty : ! empty;
	}
	if ( input.type === 'choice' || input.type === 'multiple' ) {
		if ( ! ( input.choices || [] ).some( ( choice ) => choice.value === target ) ) {
			return false;
		}
		const match = values.includes( target );
		return operator === 'is' ? match : operator === 'is_not' && ! match;
	}
	if ( input.type === 'number' || input.type === 'date' || input.type === 'time' ) {
		const temporal = input.type !== 'number';
		const left = temporal ? canonicalTemporal( input.type, value ) : decimal( value );
		const right = temporal
			? canonicalTemporal( input.type, target )
			: decimal( target );
		if ( left === null || left === '' || right === null || right === '' ) {
			return false;
		}
		const comparison = temporal
			? left === right
				? 0
				: left > right
				? 1
				: -1
			: compareDecimal( left, right );
		if ( operator === 'is' ) {
			return comparison === 0;
		}
		if ( operator === 'is_not' ) {
			return comparison !== 0;
		}
		if ( operator === 'greater' ) {
			return comparison > 0;
		}
		if ( operator === 'greater_or_equal' ) {
			return comparison >= 0;
		}
		if ( operator === 'less' ) {
			return comparison < 0;
		}
		if ( operator === 'less_or_equal' ) {
			return comparison <= 0;
		}
		return false;
	}
	if ( input.type !== 'text' || typeof value !== 'string' ) {
		return false;
	}
	const left = fold( value );
	const right = fold( target );
	if ( operator === 'is' ) {
		return left === right;
	}
	if ( operator === 'is_not' ) {
		return left !== right;
	}
	if ( operator === 'contains' ) {
		return left.includes( right );
	}
	if ( operator === 'not_contains' ) {
		return ! left.includes( right );
	}
	if ( operator === 'starts_with' ) {
		return left.startsWith( right );
	}
	if ( operator === 'ends_with' ) {
		return left.endsWith( right );
	}
	return false;
}

/**
 * Collect the existing fields whose applicability a field depends on.
 *
 * @param {Object} fields ID-keyed field manifest.
 * @param {string} id Field identity.
 * @return {string[]} Parent, page and enabled rule source identities.
 */
function conditionDependencies( fields, id ) {
	const field = fields[ id ];
	const dependencies = [ field.group_id, field.page_id ];
	if ( field.logic.enabled ) {
		for ( const rule of field.logic.rules ) {
			dependencies.push( rule.field );
		}
	}
	return dependencies.filter( ( source ) => source && fields[ source ] ).map( String );
}

/**
 * Find fields whose applicability already depends on the target.
 *
 * @param {Object} fields ID-keyed field manifest.
 * @param {string} target Field identity.
 * @return {Set<string>} Direct and indirect dependents.
 */
export function conditionDependents( fields, target ) {
	const bySource = new Map();
	for ( const id of Object.keys( fields ) ) {
		for ( const source of conditionDependencies( fields, id ) ) {
			if ( ! bySource.has( source ) ) {
				bySource.set( source, [] );
			}
			bySource.get( source ).push( id );
		}
	}

	// Set iteration visits each newly discovered dependent once.
	const visited = new Set( [ target ] );
	for ( const id of visited ) {
		for ( const dependent of bySource.get( id ) || [] ) {
			visited.add( dependent );
		}
	}
	visited.delete( target );
	return visited;
}

/**
 * Sort dependencies with a three-state walk, detecting self references/cycles.
 *
 * @param {Object} fields ID-keyed field manifest.
 * @return {Array<string>} Sources before their targets.
 */
export function conditionOrder( fields ) {
	const states = {};
	const order = [];

	/**
	 * Finish one dependency before recording the current field.
	 *
	 * @param {string} id Field identity.
	 * @return {void}
	 */
	function visit( id ) {
		if ( states[ id ] === 2 ) {
			return;
		}
		if ( states[ id ] === 1 ) {
			throw new Error( 'Circular conditional dependency #' + id );
		}
		states[ id ] = 1;
		for ( const source of conditionDependencies( fields, id ) ) {
			visit( source );
		}
		states[ id ] = 2;
		order.push( id );
	}

	for ( const id of Object.keys( fields ) ) {
		visit( id );
	}
	return order;
}

/**
 * Match one group against available values only; hidden sources never match.
 *
 * @param {Object} group Rule group.
 * @param {Object} values Active sources keyed by ID.
 * @param {Object} fields Source metadata.
 * @param {Function} filter Synchronous per-form extension filters.
 * @param {Object} context Optional row identity for extension filters.
 * @return {boolean} Whether the group matches.
 */
export function matchConditions(
	group,
	values,
	fields,
	filter = ( name, value ) => value,
	context = {}
) {
	if ( ! group.enabled ) {
		return true;
	}
	for ( const rule of group.rules ) {
		const source = fields[ rule.field ];
		const input = source?.inputs[ rule.input ];
		let result = false;
		if ( input && Object.hasOwn( values, rule.field ) ) {
			let value = values[ rule.field ];
			if ( rule.input ) {
				value = value?.[ rule.input ] ?? '';
			}
			value = filter( 'source_value', value, rule, source, { ...context, input } );
			result = !! filter(
				'match',
				compareCondition( value, rule, input ),
				rule,
				value,
				source,
				{ ...context, input }
			);
		}
		if ( group.relation === 'any' && result ) {
			return true;
		}
		if ( group.relation === 'all' && ! result ) {
			return false;
		}
	}
	return group.relation === 'all' && group.rules.length > 0;
}
