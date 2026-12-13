/**
 * Compile Logical Forms JavaScript and SCSS entry points.
 *
 * Preserve source paths under build/js and build/css. Sass partials
 * beginning with an underscore compile through their importing entry.
 */
const fs = require( 'node:fs/promises' );
const path = require( 'node:path' );
const esbuild = require( 'esbuild' );
const sass = require( 'sass' );

const root = __dirname;

/**
 * Find owned entry sources while leaving underscore-prefixed partials for bundling.
 *
 * @param {string} directory Source directory.
 * @param {string} extension Source filename extension.
 * @return {Promise<Array>}
 */
async function findSources( directory, extension ) {
	const entries = await fs.readdir( directory, { withFileTypes: true } );
	const sources = [];

	for ( const entry of entries ) {
		const fullPath = path.join( directory, entry.name );

		if ( entry.isDirectory() ) {
			sources.push( ...( await findSources( fullPath, extension ) ) );
		} else if ( entry.name.endsWith( extension ) && ! entry.name.startsWith( '_' ) ) {
			sources.push( fullPath );
		}
	}

	return sources;
}

/**
 * Compile development sources into the existing minified bundles, styles and license notices.
 *
 * @return {Promise<void>}
 */
async function build() {
	const jsRoot = path.join( root, 'assets/js' );
	const scssRoot = path.join( root, 'assets/scss' );
	const jsSources = await findSources( jsRoot, '.js' );
	const scssSources = await findSources( scssRoot, '.scss' );

	for ( const source of jsSources ) {
		const relative = path.relative( jsRoot, source ).replace( /\.js$/, '.min.js' );

		await esbuild.build( {
			entryPoints: [ source ],
			outfile: path.join( root, 'build/js', relative ),
			bundle: true,
			minify: true,
			sourcemap: true,
			format: 'iife',
			target: [ 'es2017' ],
			absWorkingDir: root,
		} );
	}

	for ( const source of scssSources ) {
		const relative = path.relative( scssRoot, source ).replace( /\.scss$/, '.css' );
		const output = path.join( root, 'build/css', relative );
		const expanded = sass.compile( source, { style: 'expanded' } );
		const compressed = sass.compile( source, { style: 'compressed' } );

		await fs.mkdir( path.dirname( output ), { recursive: true } );
		await fs.writeFile( output, expanded.css + '\n' );
		await fs.writeFile(
			output.replace( /\.css$/, '.min.css' ),
			compressed.css + '\n'
		);
	}

	// One editable SVG map becomes CSS masks; no per-icon runtime requests.
	const iconMap = await fs.readFile( path.join( root, 'assets/icons.svg' ), 'utf8' );
	const icons = [
		...iconMap.matchAll(
			/<symbol id="([a-z0-9-]+)" viewBox="0 0 24 24">([\s\S]*?)<\/symbol>/g
		),
	];

	if ( ! icons.length ) {
		throw new Error( 'The shared SVG map contains no icons.' );
	}

	const selectors = icons.map(
		( icon ) => '.logical-forms-icon-' + icon[ 1 ] + '::before'
	);
	let iconCss =
		'.logical-forms-icon{display:inline-block;width:1em;height:1em;flex-shrink:0;vertical-align:middle}\n';
	iconCss +=
		selectors.join( ',' ) +
		'{content:"";display:block;width:100%;height:100%;background-color:currentColor;-webkit-mask:var(--logical-forms-icon-image) center/contain no-repeat;mask:var(--logical-forms-icon-image) center/contain no-repeat}\n';

	for ( const [ , name, body ] of icons ) {
		const svg =
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="black" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">' +
			body +
			'</svg>';
		iconCss +=
			'.logical-forms-icon-' +
			name +
			'{--logical-forms-icon-image:url("data:image/svg+xml,' +
			encodeURIComponent( svg ) +
			'")}\n';
	}
	await fs.writeFile( path.join( root, 'build/css/icons.css' ), iconCss );
	await esbuild
		.transform( iconCss, { loader: 'css', minify: true } )
		.then( ( result ) =>
			fs.writeFile( path.join( root, 'build/css/icons.min.css' ), result.code )
		);

	await require( './src/Admin/Dashboard/assets/build.cjs' ).build( {
		root,
		output: path.join( root, 'build' ),
	} );

	const dragMetadata = JSON.parse(
		await fs.readFile(
			path.join( root, 'node_modules/sortablejs/package.json' ),
			'utf8'
		)
	);
	const dragLicense = await fs.readFile(
		path.join( root, 'node_modules/sortablejs/LICENSE' ),
		'utf8'
	);
	await fs.writeFile(
		path.join( root, 'build/licenses/sortablejs.txt' ),
		'SortableJS ' +
			dragMetadata.version +
			' (' +
			dragMetadata.license +
			')\n\n' +
			dragLicense
	);

	// The shared builder already preserves Tom Select and its bundled dependencies.
	const pickerLicense = await fs.readFile(
		path.join( root, 'node_modules/flatpickr/LICENSE.md' ),
		'utf8'
	);
	await fs.writeFile(
		path.join( root, 'build/licenses/flatpickr.txt' ),
		'Flatpickr 4.6.13 (MIT)\n\n' + pickerLicense
	);

	await fs.copyFile(
		path.join( root, 'build/licenses/settings.txt' ),
		path.join( root, 'build/licenses/choice-select.txt' )
	);
	const maskLicense = await fs.readFile(
		path.join( root, 'node_modules/imask/LICENSE' ),
		'utf8'
	);
	await fs.writeFile(
		path.join( root, 'build/licenses/imask.txt' ),
		'IMask 7.6.1 (MIT)\n\n' + maskLicense
	);

	console.log(
		'Built ' +
			jsSources.length +
			' JavaScript and ' +
			scssSources.length +
			' SCSS entry points.'
	);
}

build().catch( ( error ) => {
	console.error( error.message );
	process.exitCode = 1;
} );
