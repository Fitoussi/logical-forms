/** PHP-parity comparison cases without a browser or form submission. */
const assert = require( 'node:assert/strict' );
const { fixturePath, writeTestResult } = require( '../support/js-fixtures.cjs' );
const path = require( 'node:path' );
const root = path.resolve( __dirname, '../..' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_email-confirmation.js' ) ],
	outfile: fixturePath( '.cache/email-confirmation/model.cjs' ),
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { emailConfirmationMatches } = require( fixturePath( '.cache/email-confirmation/model.cjs' ) );
const pairs = [
	[ '', '', true ],
	[ 'a@example.com', ' a@example.com ', true ],
	[ 'A@example.com', 'A@example.com', true ],
	[ 'A@example.com', 'a@example.com', false ],
	[ 'a@example.com', '', false ],
	[ '', 'a@example.com', false ],
	[ '\t\n a@example.com\r\0', 'a@example.com\x0B', true ],
	[ '\u00a0a@example.com', 'a@example.com', false ],
	[ 'a+b@example.com', 'a+b@example.com', true ],
];
for ( const [ primary, repeat, expected ] of pairs ) {
	assert.equal( emailConfirmationMatches( primary, repeat ), expected );
}
writeTestResult(
	'artifacts/email-confirmation/javascript.json',
	JSON.stringify( { passed: pairs.length } )
);
console.log( pairs.length + ' Email comparison checks passed.' );
