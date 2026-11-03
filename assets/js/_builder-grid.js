import { place, removeField, fieldRow, allRows } from './_drag-prototype-state.js';

/**
 * Copy native draft data without retaining mutable references.
 *
 * @param {*} value Native value or configuration to process.
 * @return {*}
 */
const copy = ( value ) => JSON.parse( JSON.stringify( value ) );

/**
 * Read explicit widths or derive the existing equal-width row fallback.
 *
 * @param {Object} row Current row configuration.
 * @return {Object}
 */
export const rowSpans = ( row ) =>
	row.spans ||
	Object.fromEntries( row.fields.map( ( id ) => [ id, 12 / row.fields.length ] ) );

/**
 * Preserve widths during placement, consuming spare space before shrinking neighbors.
 *
 * @param {Object} document Current form draft.
 * @param {Object|string} source Operation source or drag source.
 * @param {Object} target Requested placement or destination.
 * @param {Object} types Registered field-type definitions.
 * @param {Function} identify Identity allocation callback.
 * @return {Object}
 */
export function placeGrid( document, source, target, types, identify ) {
	const result = place( document, source, target, types, identify );

	if ( ! result.changed ) {
		return result;
	}

	const widths = Object.assign(
		{},
		...allRows( document ).map( ( row ) => rowSpans( row ) )
	);
	const destination = fieldRow( result.document, result.key );
	const previous = source.field ? fieldRow( document, source.field ) : null;

	for ( const row of allRows( result.document ) ) {
		row.spans = Object.fromEntries(
			row.fields.map( ( id ) => [ id, widths[ id ] || 3 ] )
		);
	}

	if ( previous?.id === destination.id ) {
		return result;
	}

	const others = destination.fields.filter( ( id ) => id !== result.key );
	const desired = types[ result.document.fields[ result.key ].type ]?.full_row
		? 12
		: source.field
		? widths[ source.field ]
		: source.span || ( target.kind === 'row' ? 12 : 3 );
	destination.spans[ result.key ] = Math.min( desired, 12 - 3 * others.length );
	let need = Math.max(
		0,
		Object.values( destination.spans ).reduce( ( a, b ) => a + b, 0 ) - 12
	);
	const position = destination.fields.indexOf( result.key );
	const neighbors = [
		...destination.fields.slice( position + 1 ),
		...destination.fields.slice( 0, position ).reverse(),
	];

	for ( const id of neighbors ) {
		const take = Math.min( need, destination.spans[ id ] - 3 );
		destination.spans[ id ] -= take;
		need -= take;
	}

	return result;
}

/**
 * Remove a field while retaining the remaining fields’ saved widths.
 *
 * @param {Object} document Current form draft.
 * @param {string|number} id Field identity.
 * @return {Object}
 */
export function removeGridField( document, id ) {
	const next = removeField( document, id );

	if ( next === document ) {
		return next;
	}

	for ( const row of allRows( next ) ) {
		const previous = rowSpans( fieldRow( document, row.fields[ 0 ] ) );
		row.spans = Object.fromEntries(
			row.fields.map( ( key ) => [ key, previous[ key ] ] )
		);
	}

	return next;
}

/**
 * Calculate the width range allowed by the next neighbor or trailing space.
 *
 * @param {Object} document Current form draft.
 * @param {string|number} id Field identity.
 * @return {Object|null}
 */
export function resizeBounds( document, id ) {
	const row = fieldRow( document, id );

	if ( ! row || document.layout.groups?.[ id ] ) {
		return null;
	}

	const spans = rowSpans( row );
	const index = row.fields.indexOf( id );
	const neighbor = row.fields[ index + 1 ];
	const maximum = neighbor
		? spans[ id ] + spans[ neighbor ] - 3
		: 12 -
		  Object.entries( spans ).reduce(
				( sum, [ key, span ] ) => sum + ( key === id ? 0 : span ),
				0
		  );
	return { minimum: 3, maximum, current: spans[ id ], neighbor };
}

/**
 * Clamp a requested width and trade space with the next neighbor in a copied draft.
 *
 * @param {Object} document Current form draft.
 * @param {string|number} id Field identity.
 * @param {number} requested Requested grid width.
 * @return {Object}
 */
export function resizeField( document, id, requested ) {
	const bounds = resizeBounds( document, id );

	if ( ! bounds || ! Number.isInteger( requested ) ) {
		return document;
	}

	const width = Math.max( bounds.minimum, Math.min( bounds.maximum, requested ) );

	if ( width === bounds.current ) {
		return document;
	}

	const next = copy( document );
	const row = fieldRow( next, id );
	row.spans = { ...rowSpans( row ), [ id ]: width };

	if ( bounds.neighbor ) {
		row.spans[ bounds.neighbor ] += bounds.current - width;
	}

	return next;
}
