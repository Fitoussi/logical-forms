/** Run paired PHP/JS grammar vectors and chronological condition comparisons. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { fixturePath } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_temporal.js' ) ],
	outfile: fixturePath( '.cache/date-time/model.cjs' ),
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { canonicalTemporal, validTemporal, formatTemporal } = require( fixturePath( '.cache/date-time/model.cjs' ) );
const vectors = JSON.parse(
	fs.readFileSync( fixturePath( 'artifacts/date-time/parser-vectors.json' ) )
);
for ( const [ type, format, raw, expected ] of vectors ) {
	assert.equal( canonicalTemporal( type, raw, format ), expected );
}
const settings = { type: 'time', format: 'g:i A', min: '09:15', max: '17:00', interval: '30' };
assert.equal( validTemporal( settings, '9:45 am' ), true );
assert.equal( validTemporal( settings, '9:30 AM' ), false );
assert.equal( validTemporal( settings, '5:15 PM' ), false );
assert.equal( validTemporal( settings, '' ), true );
assert.equal( validTemporal( { ...settings, required: true }, '' ), false );
assert.equal( formatTemporal( 'date', '0001-01-01', 'd/m/Y' ), '01/01/0001' );
assert.equal( formatTemporal( 'time', '00:00', 'g:i A' ), '12:00 AM' );
assert.equal( formatTemporal( 'time', '12:00', 'g:i A' ), '12:00 PM' );
assert.equal( formatTemporal( 'date', 'bad', 'd/m/Y' ), 'bad' );
console.log( vectors.length + 9 + ' Date/Time JavaScript checks passed.' );

const conditionPath = fixturePath( 'artifacts/date-time/condition-vectors.json' );
if ( process.env.LFORMS_JS_FIXTURE_ROOT || fs.existsSync( conditionPath ) ) {
	require( 'esbuild' ).buildSync( {
		entryPoints: [ path.join( root, 'assets/js/_conditions.js' ) ],
		outfile: fixturePath( '.cache/date-time/conditions.cjs' ),
		platform: 'node',
		format: 'cjs',
		bundle: true,
	} );
	const { compareCondition } = require( fixturePath( '.cache/date-time/conditions.cjs' ) );
	const comparisons = JSON.parse( fs.readFileSync( conditionPath ) );
	for ( const { value, rule, input, expected } of comparisons ) {
		assert.equal( compareCondition( value, rule, input ), expected );
	}
	console.log( comparisons.length + ' Date/Time condition parity checks passed.' );
}
