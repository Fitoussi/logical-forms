/** Pure US presentation cases, including lossless prefixes/extensions and bad pastes. */
const assert = require( 'node:assert/strict' );
const { fixturePath, writeTestResult } = require( '../support/js-fixtures.cjs' );
const path = require( 'node:path' );
const root = path.resolve( __dirname, '../..' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_phone.js' ) ],
	outfile: fixturePath( '.cache/us-phone/model.cjs' ),
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { formatUsPhone } = require( fixturePath( '.cache/us-phone/model.cjs' ) );
const cases = [
	[ '', '' ],
	[ '2', '(2' ],
	[ '202', '(202)' ],
	[ '2025', '(202) 5' ],
	[ '202555', '(202) 555' ],
	[ '2025550', '(202) 555-0' ],
	[ '2025550123', '(202) 555-0123' ],
	[ '(202) 555-0123', '(202) 555-0123' ],
	[ '+', '+' ],
	[ '+1', '+1' ],
	[ '+1 ', '+1 ' ],
	[ '+12025550123', '+1 (202) 555-0123' ],
	[ '12025550123', '1 (202) 555-0123' ],
	[ '1-202-555-0123', '1 (202) 555-0123' ],
	[ '1202555012', '(120) 255-5012' ],
	[ '2025550123x42', '(202) 555-0123 x42' ],
	[ '+1 202 555 0123 ext. 0042', '+1 (202) 555-0123 ext. 0042' ],
	[ '1-202-555-0123 EXT 42', '1 (202) 555-0123 EXT 42' ],
	[ '2025550123 ', '(202) 555-0123 ' ],
	[ '2025550123 e', '(202) 555-0123 e' ],
	[ '2025550123 ex', '(202) 555-0123 ex' ],
	[ '2025550123 ext.', '(202) 555-0123 ext.' ],
	[ '+44 20 7946 0958', '+44 20 7946 0958' ],
	[ '+2025550123', '+2025550123' ],
	[ '20255501234', '20255501234' ],
	[ 'abc2025550123', 'abc2025550123' ],
	[ '2025550123 ext. nope', '2025550123 ext. nope' ],
	[ '202\n5550123', '202\n5550123' ],
	[ '<b>2025550123</b>', '<b>2025550123</b>' ],
	[ '0202555012', '(020) 255-5012' ],
];
for ( const [ raw, expected ] of cases ) {
	assert.equal( formatUsPhone( raw ), expected, raw );
	assert.equal( formatUsPhone( expected ), expected, 'Idempotent: ' + raw );
}
writeTestResult(
	'artifacts/us-phone/model.json',
	JSON.stringify( { passed: cases.length * 2, cases }, null, 2 )
);
console.log( cases.length * 2 + ' US phone formatting assertions passed.' );
