/** Exercise the shared group model without browser or storage side effects. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );

( async () => {
	const source = ( file ) =>
		'data:text/javascript;base64,' +
		Buffer.from(
			fs.readFileSync( path.join( __dirname, '../../assets/js', file ), 'utf8' )
		).toString( 'base64' );
	const model = await import( source( '_builder-state.js' ) );
	const esbuild = require( 'esbuild' );
	const bundled = esbuild.buildSync( {
		entryPoints: [ path.join( __dirname, '../../assets/js/_conditions.js' ) ],
		platform: 'node',
		format: 'cjs',
		bundle: true,
		write: false,
	} );
	const conditionModule = new ( require( 'module' ) )( __filename );
	conditionModule._compile( bundled.outputFiles[ 0 ].text, __filename );
	const conditions = conditionModule.exports;
	const gridSource = fs
		.readFileSync(
			path.join( __dirname, '../../assets/js/_builder-grid.js' ),
			'utf8'
		)
		.replace(
			"'./_builder-state.js'",
			JSON.stringify( source( '_builder-state.js' ) )
		);
	const grid = await import(
		'data:text/javascript;base64,' + Buffer.from( gridSource ).toString( 'base64' )
	);
	const types = {
		text: { settings: { label: 'Text' } },
		section: {
			settings: { label: 'Section' },
			full_row: true,
			supports_children: true,
		},
	};
	let sequence = 10;
	const identify = ( prefix ) => prefix + ++sequence;
	const initial = {
		fields: {
			1: { type: 'section' },
			2: { type: 'text' },
			3: { type: 'text' },
			4: { type: 'section' },
		},
		layout: {
			rows: [
				{ id: 'group', fields: [ '1' ], spans: { 1: 12 } },
				{ id: 'outside', fields: [ '3' ], spans: { 3: 5 } },
				{ id: 'other', fields: [ '4' ], spans: { 4: 12 } },
			],
			groups: {
				1: { rows: [ { id: 'child', fields: [ '2' ], spans: { 2: 6 } } ] },
				4: { rows: [] },
			},
		},
	};
	let passed = 0;
	const check = ( valid, label ) => {
		assert.ok( valid, label );
		passed++;
	};
	check(
		model.fieldParent( initial, '2' ) === '1',
		'Child parent is derived from layout'
	);
	check(
		model.fieldOrder( initial ).join() === '1,2,3,4',
		'Visual order expands groups'
	);
	check(
		! grid.placeGrid(
			initial,
			{ field: '1' },
			{ kind: 'beside', field: '3', side: 'left' },
			types,
			identify
		).changed,
		'A Section cannot share a row'
	);
	check(
		! grid.placeGrid(
			initial,
			{ field: '1' },
			{ kind: 'row', before: null, group: '4' },
			types,
			identify
		).changed,
		'A Section cannot nest inside another'
	);
	const moved = grid.placeGrid(
		initial,
		{ field: '3' },
		{ kind: 'beside', field: '2', side: 'right' },
		types,
		identify
	);
	check(
		moved.changed && model.fieldParent( moved.document, '3' ) === '1',
		'Ordinary fields move into groups'
	);
	check(
		model.fieldRow( moved.document, '3' ).spans[ 3 ] === 5,
		'Moving children retains their partial width'
	);
	const out = grid.placeGrid(
		moved.document,
		{ field: '2' },
		{ kind: 'row', before: null },
		types,
		identify
	);
	check(
		out.changed && model.fieldParent( out.document, '2' ) === null,
		'Children move back to the main layout'
	);
	const across = grid.placeGrid(
		initial,
		{ field: '2' },
		{ kind: 'row', before: null, group: '4' },
		types,
		identify
	);
	check(
		across.changed && model.fieldParent( across.document, '2' ) === '4',
		'Children move between Sections'
	);
	const groupMove = grid.placeGrid(
		initial,
		{ field: '1' },
		{ kind: 'row', before: null },
		types,
		identify
	);
	check(
		groupMove.changed && model.fieldOrder( groupMove.document ).join() === '3,4,1,2',
		'Moving a group carries all children'
	);
	check(
		JSON.stringify( groupMove.document.layout.groups[ 1 ] ) ===
			JSON.stringify( initial.layout.groups[ 1 ] ),
		'Group moves leave child widths and row IDs intact'
	);
	check( grid.resizeBounds( initial, '1' ) === null, 'Sections have no resize bounds' );
	const removed = grid.removeGridField( initial, '1' );
	check(
		! removed.fields[ 1 ] &&
			! removed.fields[ 2 ] &&
			removed.fields[ 3 ] &&
			! removed.layout.groups[ 1 ],
		'Section removal cascades only through its own children'
	);
	check(
		initial.fields[ 1 ] && initial.fields[ 2 ],
		'The previous snapshot can restore the entire group with Undo'
	);
	const added = grid.placeGrid(
		initial,
		{ type: 'section' },
		{ kind: 'row', before: null },
		types,
		identify
	);
	check(
		added.changed &&
			added.document.layout.groups[ added.key ].rows.length === 0 &&
			model.fieldRow( added.document, added.key ).spans[ added.key ] === 12,
		'A newly added Section is an empty full-row group'
	);
	const graph = {
		1: { logic: { enabled: true, rules: [ { field: 2 } ] } },
		2: { group_id: 1, logic: { enabled: false } },
	};
	assert.throws( () => conditions.conditionOrder( graph ), /Circular/ );
	passed++;
	check(
		conditions
			.conditionOrder( {
				1: { logic: { enabled: false } },
				2: { group_id: 1, logic: { enabled: false } },
			} )
			.join() === '1,2',
		'Parent conditions resolve before child conditions'
	);
	const disabled = { enabled: false, rules: [ { field: 5 } ] };
	const dependents = conditions.conditionDependents(
		{
			2: { logic: { enabled: true, rules: [ { field: 5 } ] } },
			4: { logic: disabled },
			5: { logic: { enabled: true, rules: [ { field: 4 } ] } },
			6: { group_id: 2, logic: disabled },
			7: { page_id: 6, logic: disabled },
			8: { logic: { enabled: true, rules: [ { field: 99 } ] } },
		},
		'5'
	);
	assert.deepEqual( [ ...dependents ].sort(), [ '2', '6', '7' ] );
	passed++;
	console.log( JSON.stringify( { passed } ) );
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
