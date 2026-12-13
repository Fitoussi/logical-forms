/** Check source files for internal records before sharing a repository. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { parseArgs } = require( 'node:util' );

const { values } = parseArgs( {
	options: {
		root: { type: 'string' },
		staged: { type: 'boolean', default: false },
	},
} );
const root = path.resolve( values.root || path.join( __dirname, '..' ) );
const git = ( args ) => execFileSync( 'git', args, { cwd: root, maxBuffer: 32 * 1024 * 1024 } );
const names = git( values.staged
	? [ 'ls-files', '-z' ]
	: [ 'ls-files', '-c', '-o', '--exclude-standard', '-z' ] )
	.toString().split( '\0' ).filter( Boolean );
const blockedPaths = /^(?:AGENTS\.md$|(?:docs\/(?:internal|planning|reports)|internal|planning|private-records|reports|artifacts)\/)/;
const contentRules = [
	[ 'personal absolute path', new RegExp( '/' + '(?:Users|home)/[^/\\s]+/' ) ],
	[ 'private workspace reference', /\b[A-Z]{3,} Development\b|Documents\/ChatGPT|[\w-]+-workspace-records|[\w-]+-planning\b/ ],
	[ 'internal task authorization', /\b(?:owner|user)\s+(?:authorized|approved|requested|asked)\b/i ],
	[ 'private key', /-----BEGIN (?:RSA |EC |OPENSSH )?PRIVATE KEY-----/ ],
	[ 'GitHub credential', /\b(?:gh[pousr]_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{50,})/ ],
];
let checked = 0;
let failures = 0;

for ( const name of new Set( names ) ) {
	const file = path.join( root, name );

	if ( ! values.staged && ( ! fs.existsSync( file ) || ! fs.lstatSync( file ).isFile() ) ) continue;
	if ( blockedPaths.test( name ) ) {
		console.error( name + ': internal-only path' );
		failures++;
		continue;
	}

	const bytes = values.staged ? git( [ 'show', ':' + name ] ) : fs.readFileSync( file );
	if ( bytes.subarray( 0, 8192 ).includes( 0 ) ) continue;
	checked++;
	// The scanner's rule definitions are policy, rather than disclosure findings.
	if ( name === 'tools/check-public-files.cjs' ) continue;
	const lines = bytes.toString( 'utf8' ).split( '\n' );
	for ( let index = 0; index < lines.length; index++ ) {
		for ( const [ label, pattern ] of contentRules ) {
			if ( pattern.test( lines[ index ] ) ) {
				// Report location/category only; never print a matched credential value.
				console.error( name + ':' + ( index + 1 ) + ': ' + label );
				failures++;
			}
		}
	}
}

console.log( JSON.stringify( { scope: values.staged ? 'index' : 'working tree', checked, findings: failures } ) );
process.exitCode = failures ? 1 : 0;
