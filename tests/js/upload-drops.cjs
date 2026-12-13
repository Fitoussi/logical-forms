/** Exercise real upload listeners with controlled transport, including saved edit rows. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const { fixturePath, writeTestResult } = require( '../support/js-fixtures.cjs' );
const output = fixturePath( '.cache/upload-drops/model.js' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.resolve( __dirname, '../../assets/js/file-upload.js' ) ],
	outfile: output,
	bundle: true,
} );
const source = fs.readFileSync( output, 'utf8' );
let cases = 0;

for ( const mode of [ 'submission', 'owner', 'prefilled' ] ) {
	const saved = mode !== 'submission';
	const dom = new JSDOM( `<form class="logical-forms" data-logical-form="1" ${ mode === 'owner' ? 'data-entry-edit' : '' }>
		<input name="lforms_edit_nonce" value="test">
		<div data-field-id="2"><div data-upload-field data-limit="1" data-max-bytes="100" data-upload-owner-url="/uploads">
		<div data-upload-dropzone><input type="file" accept=".png" data-upload-input></div>
		<div data-upload-feedback></div><div data-upload-limit-status></div>
		<ul data-upload-list>${ saved ? '<li data-upload-id="7" data-upload-saved><span class="logical-forms-upload-name">saved.png</span><input type="hidden" name="logical_forms[' + ( mode === 'owner' ? 'edit_files' : 'uploads' ) + '][2][]" value="7"><button data-upload-remove-native>Remove</button></li>' : '' }</ul>
		</div></div></form>`, { runScripts: 'outside-only', url: 'https://example.test/' } );
	const { window } = dom;
	let requests = 0;
	window.logicalFormsValidation = { defaults: {}, forms: { 1: { 2: {} } } };
	window.logicalFormsUploads = {
		url: '/uploads/', full: 'File limit reached.', limits: 'Invalid file.',
		remove: 'Remove', retry: 'Retry', failed: 'Failed', pending: 'Pending',
	};
	window.XMLHttpRequest = class extends window.EventTarget {
		constructor() {
			super();
			this.upload = new window.EventTarget();
		}
		open() {}
		abort() {}
		send() {
			requests++;
			this.status = 201;
			this.responseText = JSON.stringify( { id: 100 + requests } );
			this.dispatchEvent( new window.Event( 'load' ) );
		}
	};
	window.eval( source );
	const picker = window.document.querySelector( '[data-upload-input]' );
	const zone = window.document.querySelector( '[data-upload-dropzone]' );
	const list = window.document.querySelector( '[data-upload-list]' );
	const feedback = window.document.querySelector( '[data-upload-feedback]' );
	const status = window.document.querySelector( '[data-upload-limit-status]' );
	const file = ( name, size = 1 ) => new window.File( [ 'x'.repeat( size ) ], name );
	const drop = ( files ) => {
		const event = new window.Event( 'drop', { cancelable: true } );
		Object.defineProperty( event, 'dataTransfer', { value: { types: [ 'Files' ], files } } );
		zone.dispatchEvent( event );
		assert.equal( event.defaultPrevented, true );
	};

	if ( ! saved ) {
		for ( const invalid of [ file( 'bad.txt' ), file( 'big.png', 101 ) ] ) {
			drop( [ invalid ] );
			assert.equal( feedback.textContent, 'Invalid file.' );
			assert.equal( requests, 0 );
		}
		drop( [ file( 'first.png' ) ] );
	}
	assert.equal( picker.getAttribute( 'aria-disabled' ), 'true' );
	assert.equal( status.textContent, 'File limit reached.' );
	assert.equal( zone.hidden, false );
	const original = list.querySelector( 'input[type="hidden"]' ).value;
	const count = requests;
	drop( [ file( 'extra.png' ), file( 'bad.txt' ) ] );
	assert.equal( requests, count );
	assert.equal( list.children.length, 1 );
	assert.equal( list.querySelector( 'input[type="hidden"]' ).value, original );
	assert.equal( feedback.textContent, '' );

	if ( saved ) {
		list.querySelector( '.logical-forms-upload-remove' ).click();
		assert.equal( picker.getAttribute( 'aria-disabled' ), 'false' );
		assert.equal( status.textContent, '' );
		drop( [ file( 'replacement.png' ) ] );
		assert.equal( requests, 1 );
		assert.equal( list.children.length, 1 );
		assert.notEqual( list.querySelector( 'input[type="hidden"]' ).value, original );
	}
	dom.window.close();
	cases++;
}

writeTestResult( 'artifacts/upload-drops/javascript.json', JSON.stringify( { passed: cases } ) );
console.log( cases + ' upload drop journeys passed (submission, owner and prefilled rows).' );
