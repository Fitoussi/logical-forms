/** Compare PHP Website normalization with its browser and condition adapters. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const esbuild = require( 'esbuild' );
const { fixturePath } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
esbuild.buildSync( {
	stdin: {
		contents:
			"export { normalizeUrl } from './assets/js/_url.js'; export { normalizeText } from './assets/js/_conditions.js';",
		resolveDir: root,
	},
	platform: 'node',
	format: 'cjs',
	bundle: true,
	outfile: fixturePath( '.cache/phone-url/model.cjs' ),
} );
const model = require( fixturePath( '.cache/phone-url/model.cjs' ) );
const vectors = JSON.parse(
	fs.readFileSync( fixturePath( 'artifacts/phone-url/url-vectors.json' ) )
);
const checks = [];
for ( const vector of vectors ) {
	if (
		model.normalizeUrl( vector.raw ) !== vector.expected ||
		model.normalizeText( vector.raw, 'url' ) !== vector.expected
	) {
		throw new Error( 'URL normalizer parity failed: ' + JSON.stringify( vector ) );
	}
	checks.push( vector );
}
fs.writeFileSync(
	fixturePath( 'artifacts/phone-url/javascript.json' ),
	JSON.stringify( checks, null, 2 )
);
console.log( checks.length + ' URL normalization/condition parity cases passed.' );
