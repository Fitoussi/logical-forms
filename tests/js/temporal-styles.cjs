/** Verify PHP/JS component grammar parity without browser or timezone conversion. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const root = path.resolve( __dirname, '../..' );
const target = path.join( root, '.cache/temporal-styles/model.cjs' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_temporal.js' ) ],
	outfile: target,
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { canonicalTemporal } = require( target );
const vectors = JSON.parse(
	fs.readFileSync( path.join( root, 'artifacts/temporal-styles/vectors.json' ) )
);
for ( const [ type, format, raw, expected ] of vectors )
	assert.equal( canonicalTemporal( type, raw, format ), expected );
console.log( vectors.length + ' component parser parity checks passed.' );
