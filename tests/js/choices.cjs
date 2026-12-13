/** Verify bulk label/value syntax and the existing insertion/default contract. */
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { fixturePath } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
const target = fixturePath( '.cache/choices-modal/model.cjs' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_builder-choices.js' ) ],
	outfile: target,
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { parseBulkChoices, appendChoices, choiceShape } = require( target );
const vectors = [
	[ '', [] ],
	[
		' First \n\nSecond\r\n',
		[
			{ label: 'First', value: 'First' },
			{ label: 'Second', value: 'Second' },
		],
	],
	[ ' Canada || ca ', [ { label: 'Canada', value: 'ca' } ] ],
	[ 'Zero || 0', [ { label: 'Zero', value: '0' } ] ],
	[ 'Label || ', [ { label: 'Label', value: 'Label' } ] ],
	[ ' || ignored', [] ],
	[ 'Unicode café || Été & +#?=%', [ { label: 'Unicode café', value: 'Été & +#?=%' } ] ],
	[ 'More || a||b', [ { label: 'More', value: 'a||b' } ] ],
	[
		'URL || https://example.test/a::b',
		[ { label: 'URL', value: 'https://example.test/a::b' } ],
	],
];
for ( const [ input, expected ] of vectors )
	assert.deepEqual( parseBulkChoices( input ), expected );
const existing = [ { label: 'Original', value: '0' } ];
const result = appendChoices(
	existing,
	parseBulkChoices( 'Duplicate || 0\nNew || new\nNew again || new' )
);
assert.deepEqual( result.choices, [ ...existing, { label: 'New', value: 'new' } ] );
assert.equal( result.skipped.length, 2 );
assert.deepEqual( existing, [ { label: 'Original', value: '0' } ] );
assert.ok( choiceShape( result.choices, [ '0' ] ) );
assert.ok( choiceShape( result.choices, [ '0', 'new' ], true ) );
assert.equal( choiceShape( result.choices, [ '0', 'new' ] ), false );
console.log( vectors.length + 6 + ' choice parsing/insertion/default checks passed.' );
