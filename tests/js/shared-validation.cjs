/** Verify browser/PHP normalized character counts against the PHP vectors. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { fixturePath } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
const target = fixturePath( '.cache/shared-validation/validation.cjs' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_validation.js' ) ],
	outfile: target,
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { textProblem, validEmail, validPhone, validUrl } = require( target );
const vectors = JSON.parse(
	fs.readFileSync(
		fixturePath( '.cache/shared-validation/vectors.json' )
	)
);
const codes = {
	'': '',
	min: 'logical_forms_min_length',
	max: 'logical_forms_max_length',
	required: 'logical_forms_required',
};
for ( const [ options, raw, expected ] of vectors )
	assert.equal( codes[ textProblem( options, raw ) ], expected );
assert.equal( validEmail( 'a@example.com' ), true );
assert.equal( validEmail( 'a@b' ), false );
assert.equal( validEmail( 'a@exam..com' ), false );
assert.equal( validPhone( '+1 (212) 555-1234 ext. 45', 'us' ), true );
assert.equal( validPhone( '+44 20 1234 5678', 'us' ), false );
assert.equal( validPhone( '+44 20 1234 5678', 'international' ), true );
assert.equal( validUrl( 'example.com/path' ), true );
assert.equal( validUrl( 'https://example.com/path?q=value' ), true );
assert.equal( validUrl( 'javascript:alert(1)' ), false );
assert.equal( validUrl( 'https://example.com/has space' ), false );
assert.equal( validUrl( 'https://éxample.com/' ), false );
console.log(
	vectors.length + 11 + ' shared validation JavaScript checks passed.'
);
