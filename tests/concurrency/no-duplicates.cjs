/** Verify independent PHP/MySQL writers contend on the existing form lock. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFile } = require( 'node:child_process' );
const root = path.resolve( __dirname, '../..' );
const token = Date.now().toString();

/** Run a separate WordPress process with its own database connection. */
function run() {
	return new Promise( ( resolve, reject ) => {
		execFile(
			'bash',
			[
				'tools/wp-local',
				'--skip-plugins',
				'--skip-themes',
				'--user=1',
				'eval',
				'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/no-duplicates.php";',
			],
			{
				cwd: root,
				env: {
					...process.env,
					LFORMS_UNIQUE_QA_MODE: 'worker',
					LFORMS_UNIQUE_QA_TOKEN: token,
				},
				timeout: 30000,
			},
			( error, output, stderr ) => {
				if ( error ) return reject( new Error( stderr || error.message ) );
				try {
					resolve( JSON.parse( output.trim() ) );
				} catch ( failure ) {
					reject( failure );
				}
			}
		);
	} );
}

Promise.all( Array.from( { length: 4 }, run ) )
	.then( ( results ) => {
		if (
			results.filter( ( result ) => result.id ).length !== 1 ||
			results.filter(
				( result ) => result.error === 'logical_forms_duplicate_value'
			).length !== 3
		) {
			throw new Error( JSON.stringify( results ) );
		}
		fs.writeFileSync(
			path.join( root, '.cache/no-duplicates/concurrency.json' ),
			JSON.stringify( results, null, 2 )
		);
		console.log( 'Four simultaneous writers: one accepted, three duplicate errors.' );
	} )
	.catch( ( error ) => {
		console.error( error.message );
		process.exitCode = 1;
	} );
