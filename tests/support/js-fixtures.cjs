/** File access for tests that consume WordPress-generated fixtures. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const root = path.resolve( __dirname, '../..' );

/**
 * Resolve a test file in the private run directory or the individual suite's checkout.
 * @param {string} relative Repository-relative path.
 * @return {string} Absolute path.
 */
function fixturePath( relative ) {
	return path.resolve( process.env.LFORMS_JS_FIXTURE_ROOT || root, relative );
}

/**
 * Save a test result in the same location as the run's fixtures.
 * @param {string} relative Repository-relative result path.
 * @param {string} contents File contents.
 */
function writeTestResult( relative, contents ) {
	const output = fixturePath( relative );
	fs.mkdirSync( path.dirname( output ), { recursive: true } );
	fs.writeFileSync( output, contents );
}

/**
 * Read the same jQuery version supplied by the WordPress site generating the markup.
 * @return {string} jQuery source.
 */
function wordpressJQuery() {
	const wordpress = process.env.LFORMS_JS_WORDPRESS_PATH || path.resolve( root, '../../..' );

	return fs.readFileSync( path.join( wordpress, 'wp-includes/js/jquery/jquery.js' ), 'utf8' );
}

module.exports = { fixturePath, wordpressJQuery, writeTestResult };
