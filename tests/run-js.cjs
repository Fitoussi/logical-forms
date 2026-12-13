/** Rebuild assets, generate fresh WordPress fixtures, and run every Node JavaScript suite. */
const { spawnSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const os = require( 'node:os' );
const path = require( 'node:path' );
const { parseArgs } = require( 'node:util' );

const root = path.resolve( __dirname, '..' );
const usage = 'npm run test:js -- --path=/path/to/isolated-wordpress --user=admin';

/**
 * Run one local test command and preserve its diagnostic output.
 * @param {string} command Executable.
 * @param {string[]} args Arguments.
 * @param {NodeJS.ProcessEnv} env Child environment.
 */
function run( command, args, env = process.env ) {
	const result = spawnSync( command, args, { cwd: root, env, stdio: 'inherit' } );

	if ( result.error ) {
		throw result.error;
	}

	if ( result.status !== 0 ) {
		const outcome = result.signal || 'exit ' + result.status;
		throw new Error( command + ' ' + args.join( ' ' ) + ' failed (' + outcome + ').' );
	}
}

/**
 * Generate fixtures with WP-CLI and clean up fixture records even when a test fails.
 */
function main() {
	const { values } = parseArgs( {
		options: {
			path: { type: 'string' },
			user: { type: 'string' },
		},
	} );

	if ( ! values.path || ! values.user ) {
		throw new Error( 'Usage: ' + usage );
	}

	const wordpress = path.resolve( values.path );
	const directory = fs.mkdtempSync( path.join( os.tmpdir(), 'lforms-js-' ) );
	const env = {
		...process.env,
		LFORMS_JS_FIXTURE_ROOT: directory,
		LFORMS_JS_WORDPRESS_PATH: wordpress,
	};
	const wpArgs = [
		'--path=' + wordpress,
		'--user=' + values.user,
		'eval-file',
		'tests/integration/run-js-fixture.php',
	];
	const statefulFixtures = [
		{ name: 'editor-batch', mode: 'LFORMS_EDITOR_QA_MODE' },
		{ name: 'image-choices', mode: 'LFORMS_IMAGE_QA_MODE' },
	];
	const fixtures = [
		'conditions',
		'date-time',
		'date-time-storage',
		'dropdown-default',
		'input-mask',
		'phone-url',
		'password',
		'repeater',
		'settings-help',
		'shared-validation',
		'temporal-styles',
		'upload-size',
	];
	let cleanupFailed = false;

	try {
		run( 'wp', [ ...wpArgs, 'check' ], env );
		run( process.execPath, [ 'build.js' ], env );

		for ( const fixture of fixtures ) {
			run( 'wp', [ ...wpArgs, fixture ], env );
		}

		for ( const { name, mode } of statefulFixtures ) {
			run( 'wp', [ ...wpArgs, name ], { ...env, [ mode ]: 'setup' } );
			run( 'wp', [ ...wpArgs, name ], { ...env, [ mode ]: 'verify' } );
		}

		const suites = fs.readdirSync( path.join( root, 'tests/js' ) )
			.filter( ( file ) => file.endsWith( '.cjs' ) )
			.sort()
			.map( ( file ) => path.join( 'tests/js', file ) );

		run( process.execPath, [ '--test', ...suites ], env );
	} finally {
		for ( const { name, mode } of statefulFixtures ) {
			if ( ! fs.existsSync( path.join( directory, '.cache', name, 'fixture.json' ) ) ) {
				continue;
			}

			try {
				run( 'wp', [ ...wpArgs, name ], { ...env, [ mode ]: 'cleanup' } );
			} catch ( error ) {
				cleanupFailed = true;
				process.exitCode = 1;
				console.error( error.message );
			}
		}

		if ( cleanupFailed ) {
			console.error( 'Fixture ledgers retained in ' + directory );
		} else {
			fs.rmSync( directory, { recursive: true, force: true } );
		}
	}
}

try {
	main();
} catch ( error ) {
	console.error( error.message );
	process.exitCode = 1;
}
