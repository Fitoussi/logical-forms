/** Keep concurrent paired-input feedback together without replacing its owners. */
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const { wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
const output = require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_field-layout.js' ) ],
	platform: 'node', format: 'cjs', bundle: true, write: false,
} );
const compiled = { exports: {} };
new Function( 'module', 'exports', output.outputFiles[ 0 ].text )( compiled, compiled.exports );
const { placeFieldError } = compiled.exports;
let cases = 0;

for ( const kind of [ 'email', 'password', 'text' ] ) {
	for ( const position of [ 'above', 'below' ] ) {
		const confirmation = kind === 'text' ? '' : `<div class="logical-forms-${kind}-confirmation"><input id="repeat" aria-describedby="mismatch"></div>`;
		const dom = new JSDOM( `<div class="logical-forms-field logical-forms-validation-${position}"><div class="logical-forms-field-error" id="server" role="alert">Server feedback</div><div class="logical-forms-control"><input id="primary" aria-describedby="server">${confirmation}</div></div>`, { runScripts: 'outside-only' } );
		global.window = dom.window;
		global.document = dom.window.document;
		window.eval( wordpressJQuery() );
		const field = document.querySelector( '.logical-forms-field' );
		const control = field.querySelector( '.logical-forms-control' );
		const server = field.querySelector( '#server' );
		const error = document.createElement( 'div' );
		error.className = 'logical-forms-input-error';
		error.id = 'mismatch';
		error.setAttribute( 'role', 'alert' );
		error.textContent = 'Confirmation mismatch';
		placeFieldError( field, error );
		placeFieldError( field, error );
		const group = field.querySelector( '.logical-forms-field-errors' );

		if ( kind === 'text' ) {
			assert.equal( group, null );
			assert.equal( error.parentElement, field );
		} else {
			assert.deepEqual( [ ...group.children ], [ server, error ] );
			assert.equal( field.querySelectorAll( '.logical-forms-field-errors' ).length, 1 );
			assert.equal( position === 'above' ? group.nextElementSibling : group.previousElementSibling, control );
			assert.equal( field.querySelector( '#primary' ).getAttribute( 'aria-describedby' ), 'server' );
			assert.equal( field.querySelector( '#repeat' ).getAttribute( 'aria-describedby' ), 'mismatch' );
			error.remove();
			assert.equal( group.firstElementChild, server );
			server.remove();
			assert.ok( group.matches( ':empty' ) );
			placeFieldError( field, error );
			assert.deepEqual( [ ...group.children ], [ error ] );
		}

		assert.equal( error.getAttribute( 'role' ), 'alert' );
		dom.window.close();
		cases++;
	}
}

delete global.window;
delete global.document;
console.log( `${cases} field-error layout lifecycle cases passed.` );
