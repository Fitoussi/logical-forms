/**
 * Create an empty draft with no allocated field or row identities.
 *
 * @return {Object}
 */
export const emptyDocument = () => ( {
	fields: {},
	layout: { rows: [], groups: {} },
} );

/**
 * Copy native draft data without retaining mutable references.
 *
 * @param {*} value Native value or configuration to process.
 * @return {*}
 */
const copy = ( value ) => JSON.parse( JSON.stringify( value ) );

/**
 * Find a per-type limit exceeded by a draft or proposed additions.
 * Zero/omitted limits remain unlimited; pages and Sections share one field map.
 *
 * @param {Object} document Current form draft.
 * @param {Object} types Registered type metadata.
 * @param {string[]} [additions] Type names about to be allocated or copied.
 * @return {Object|null} Exceeded type, maximum and existing field to highlight.
 */
export function instanceLimit( document, types, additions = [] ) {
	const counts = {};
	const existing = Object.entries( document.fields );
	const candidates = [
		...existing.map( ( [ , field ] ) => field.type ),
		...additions,
	];
	for ( const type of candidates ) {
		counts[ type ] = ( counts[ type ] || 0 ) + 1;
		const maximum = types[ type ]?.max_instances || 0;
		if ( maximum && counts[ type ] > maximum ) {
			return {
				type,
				maximum,
				fieldId: existing.find(
					( [ , field ] ) => field.type === type
				)?.[ 0 ],
			};
		}
	}
	return null;
}

/**
 * Collect main and Section child rows for shared layout operations.
 *
 * @param {Object} document Current form draft.
 * @return {Object[]} Layout rows.
 */
export const allRows = ( document ) => [
	...document.layout.rows,
	...Object.values( document.layout.groups || {} ).flatMap(
		( group ) => group.rows
	),
];

/**
 * Read a field's single layout row across main and Section collections.
 *
 * @param {Object} document Form draft.
 * @param {string|number} key Field ID.
 * @return {Object|undefined} Containing row.
 */
export const fieldRow = ( document, key ) =>
	allRows( document ).find(
		( row ) =>
			row.fields.includes( String( key ) ) || row.fields.includes( key )
	);

/**
 * Derive ownership without storing a second parent on each field.
 *
 * @param {Object} document Form draft.
 * @param {string|number} key Field ID.
 * @return {string|null} Section ID or main layout.
 */
export function fieldParent( document, key ) {
	return (
		Object.keys( document.layout.groups || {} ).find( ( id ) =>
			document.layout.groups[ id ].rows.some(
				( row ) =>
					row.fields.includes( String( key ) ) ||
					row.fields.includes( key )
			)
		) || null
	);
}

/**
 * Resolve a collection, retaining its live row reference within the given draft.
 *
 * @param {Object} document Form draft.
 * @param {string|number|null} group Section ID or null.
 * @return {Object[]} Rows.
 */
export const groupRows = ( document, group = null ) =>
	group === null
		? document.layout.rows
		: document.layout.groups?.[ group ]?.rows;

/**
 * Flatten visual order, expanding each Section exactly once.
 *
 * @param {Object} document Form draft.
 * @param {string|number|null} group Optional Section.
 * @return {string[]} Ordered IDs.
 */
export function fieldOrder( document, group = null ) {
	return ( groupRows( document, group ) || [] ).flatMap( ( row ) =>
		row.fields.flatMap( ( id ) =>
			group === null && document.layout.groups?.[ id ]
				? [ id, ...fieldOrder( document, id ) ]
				: [ id ]
		)
	);
}

/**
 * Plan a valid row or beside-field placement without mutating the input draft.
 *
 * @param {Object} document Current form draft.
 * @param {Object|string} source Operation source or drag source.
 * @param {Object} target Requested placement or destination.
 * @param {Object} types Registered field-type definitions.
 * @param {Function} identify Identity allocation callback.
 * @return {Object}
 */
export function place( document, source, target, types, identify ) {
	/**
	 * Describe a rejected placement while retaining the original draft.
	 *
	 * @param {string|null} error Existing operation error code.
	 * @return {Object}
	 */
	const fail = ( error ) => ( { document, changed: false, error } );
	const parent =
		target?.kind === 'beside'
			? fieldParent( document, target.field )
			: target?.group == null
			? null
			: String( target.group );
	const rows = groupRows( document, parent );
	const moving = source.field ? document.fields[ source.field ] : null;

	if (
		! target ||
		! rows ||
		( ! moving && ( ! source.type || ! types[ source.type ] ) )
	) {
		return fail( 'outside' );
	}

	const fullRow = types[ moving?.type || source.type ]?.full_row;
	if (
		parent !== null &&
		document.fields[ parent ]?.type === 'repeater' &&
		! types[ moving?.type || source.type ]?.repeater_child
	) {
		return fail( 'repeaterChild' );
	}
	if (
		( fullRow && ( parent !== null || target.kind === 'beside' ) ) ||
		( target.kind === 'beside' &&
			types[ document.fields[ target.field ]?.type ]?.full_row ) ||
		( target.group != null &&
			target.kind === 'beside' &&
			String( target.group ) !== parent )
	) {
		return fail( 'outside' );
	}
	const originalRow = moving ? fieldRow( document, source.field ) : null;
	let targetRow;
	let beforeIndex;

	if ( target.kind === 'beside' ) {
		targetRow = fieldRow( document, target.field );

		if ( ! targetRow || ! [ 'left', 'right' ].includes( target.side ) ) {
			return fail( 'outside' );
		}

		if ( source.field === target.field ) {
			return fail( null );
		}

		if (
			targetRow.fields.length - ( targetRow === originalRow ? 1 : 0 ) >=
			4
		) {
			return fail( 'full' );
		}
	} else if ( target.kind === 'row' ) {
		beforeIndex =
			target.before === null
				? rows.length
				: rows.findIndex( ( row ) => row.id === target.before );

		if ( beforeIndex < 0 ) {
			return fail( 'outside' );
		}

		const oldIndex = rows.indexOf( originalRow );

		if (
			fieldParent( document, source.field ) === parent &&
			originalRow?.fields.length === 1 &&
			[ oldIndex, oldIndex + 1 ].includes( beforeIndex )
		) {
			return fail( null );
		}
	} else {
		return fail( 'outside' );
	}

	const next = copy( document );

	if ( moving ) {
		for ( const row of allRows( next ) ) {
			row.fields = row.fields.filter( ( key ) => key !== source.field );
		}
		for ( const collection of [
			next.layout,
			...Object.values( next.layout.groups || {} ),
		] ) {
			collection.rows = collection.rows.filter(
				( row ) => row.fields.length
			);
		}
	}

	const key = moving ? source.field : identify( 'f' );

	if ( ! moving ) {
		next.fields[ key ] = {
			type: source.type,
			settings: copy( types[ source.type ].settings ),
			conditional_logic: {
				enabled: false,
				action: 'show',
				relation: 'all',
				rules: [],
			},
		};
	}

	if ( types[ moving?.type || source.type ]?.supports_children ) {
		next.layout.groups ||= {};
		next.layout.groups[ key ] ||= { rows: [] };
	}
	const nextRows = groupRows( next, parent );
	if ( target.kind === 'beside' ) {
		const row = nextRows.find( ( item ) => item.id === targetRow.id );
		row.fields.splice(
			row.fields.indexOf( target.field ) +
				( target.side === 'right' ? 1 : 0 ),
			0,
			key
		);
	} else {
		const preceding = new Set(
			rows.slice( 0, beforeIndex ).map( ( row ) => row.id )
		);
		const position = nextRows.filter( ( row ) =>
			preceding.has( row.id )
		).length;
		nextRows.splice( position, 0, {
			id:
				originalRow?.fields.length === 1
					? originalRow.id
					: identify( 'r' ),
			fields: [ key ],
		} );
	}
	// Keep row identities and avoid history entries for an unchanged same-row move.
	if ( JSON.stringify( next ) === JSON.stringify( document ) ) {
		return fail( null );
	}

	return { document: next, changed: true, error: null, key };
}

/**
 * Remove one field and empty rows from an independent draft.
 *
 * @param {Object} document Current form draft.
 * @param {string|number} key Field or setting identity.
 * @return {Object}
 */
export function removeField( document, key ) {
	if ( ! document.fields[ key ] ) {
		return document;
	}

	const next = copy( document );
	const removed = new Set( [ key, ...fieldOrder( next, key ) ] );
	for ( const id of removed ) {
		delete next.fields[ id ];
	}
	delete next.layout.groups?.[ key ];
	for ( const collection of [
		next.layout,
		...Object.values( next.layout.groups || {} ),
	] ) {
		for ( const row of collection.rows ) {
			row.fields = row.fields.filter(
				( field ) => ! removed.has( field )
			);
			if ( row.spans ) {
				for ( const id of removed ) delete row.spans[ id ];
			}
		}
		collection.rows = collection.rows.filter(
			( row ) => row.fields.length
		);
	}
	return next;
}

/**
 * Copy a field into valid placement under newly allocated identities.
 *
 * @param {Object} document Current form draft.
 * @param {string|number} key Field or setting identity.
 * @param {Object} types Registered field-type definitions.
 * @param {Function} identify Identity allocation callback.
 * @return {Object}
 */
export function duplicateField( document, key, types, identify ) {
	const field = document.fields[ key ];
	const row = fieldRow( document, key );

	if ( ! field || ! row || ! types[ field.type ] ) {
		return { document, changed: false, error: 'outside' };
	}

	const parent = fieldParent( document, key );
	const rows = groupRows( document, parent );
	const rowIndex = rows.indexOf( row );
	const target = {
		kind: 'row',
		before: rows[ rowIndex + 1 ]?.id || null,
		group: parent,
	};
	const result = place(
		document,
		{ type: field.type },
		target,
		types,
		identify
	);

	if ( result.changed ) {
		result.document.fields[ result.key ] = copy( field );
	}

	return result;
}
