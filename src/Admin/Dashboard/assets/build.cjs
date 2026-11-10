/**
 * Build the Dashboard and Settings UI assets into the host's normal build directory.
 */
const fs = require( 'node:fs/promises' );
const path = require( 'node:path' );
const esbuild = require( 'esbuild' );
const sass = require( 'sass' );

/**
 * Compile development sources into the existing minified bundles, styles and license notices.
 *
 * @param {Object} options Configuration supplied by the caller.
 * @param {string} options.root Plugin source root containing the build dependencies.
 * @param {string} options.output Destination for generated production assets.
 * @return {Promise<void>}
 */
exports.build = async function ( { root, output } ) {
	const js = path.join( output, 'js/settings.min.js' );
	await fs.mkdir( path.join( output, 'css' ), { recursive: true } );
	await esbuild.build( {
		entryPoints: [ path.join( __dirname, '../UI/assets/js/settings.js' ) ],
		outfile: js,
		bundle: true,
		minify: true,
		sourcemap: true,
		format: 'iife',
		target: [ 'es2017' ],
		absWorkingDir: root,
	} );

	for ( const [ name, source ] of [
		[ 'settings', 'scss/settings.scss' ],
		[ 'settings-ui', '../UI/assets/scss/settings-ui.scss' ],
	] ) {
		for ( const [ style, suffix ] of [ [ 'expanded', '.css' ], [ 'compressed', '.min.css' ] ] ) {
			const result = sass.compile( path.join( __dirname, source ), { style } );
			await fs.writeFile( path.join( output, 'css', name + suffix ), result.css + '\n' );
		}
	}
	await fs.mkdir( path.join( output, 'images' ), { recursive: true } );
	await fs.copyFile(
		path.join( __dirname, 'images/symbol.svg' ),
		path.join( output, 'images/settings-symbol.svg' )
	);

	const notices = [];

	for ( const name of [ 'tom-select', '@orchidjs/sifter', '@orchidjs/unicode-variants' ] ) {
		const directory = path.join( root, 'node_modules', name );
		const metadata = JSON.parse(
			await fs.readFile( path.join( directory, 'package.json' ), 'utf8' )
		);
		const notice =
			name === '@orchidjs/sifter'
				? (
						await fs.readFile( path.join( directory, 'dist/esm/sifter.js' ), 'utf8' )
				   ).match( /^\/\*\*[\s\S]*?\*\// )[ 0 ]
				: await fs.readFile( path.join( directory, 'LICENSE' ), 'utf8' );
		notices.push( name + ' ' + metadata.version + ' (' + metadata.license + ')\n\n' + notice );
	}
	await fs.mkdir( path.join( output, 'licenses' ), { recursive: true } );
	await fs.writeFile( path.join( output, 'licenses/settings.txt' ), notices.join( '\n\n' ) );
	console.log( 'Built isolated Settings assets.' );
};
