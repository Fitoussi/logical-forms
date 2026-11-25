/** Exercise wait, failure, retry and clearing through the actual uploader listeners. */
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const source = require( 'esbuild' ).buildSync( {
	entryPoints: [ path.resolve( __dirname, '../../assets/js/file-upload.js' ) ],
	bundle: true,
	write: false,
} ).outputFiles[ 0 ].text;
const dom = new JSDOM( `<form class="logical-forms" data-logical-form="1">
	<div data-field-id="2"><div data-upload-field data-limit="2" data-max-bytes="100">
	<div data-upload-dropzone><input type="file" accept=".png" data-upload-input></div>
	<div data-upload-feedback></div><div data-upload-limit-status></div><ul data-upload-list></ul>
	</div></div></form>`, { runScripts: 'outside-only', url: 'https://example.test/' } );
const { window } = dom;
const requests = [];
window.logicalFormsValidation = { defaults: {}, forms: { 1: { 2: {} } } };
window.logicalFormsUploads = {
	url: '/uploads/', full: 'Full', limits: 'Invalid file', remove: 'Remove',
	retry: 'Retry', failed: 'Upload failed', pending: 'Wait or remove failed files',
};
window.XMLHttpRequest = class extends window.EventTarget {
	constructor() {
		super();
		this.upload = new window.EventTarget();
	}
	open() {}
	abort() {}
	send() { requests.push( this ); }
};
window.eval( source );
const form = window.document.querySelector( 'form' );
const zone = form.querySelector( '[data-upload-dropzone]' );
const picker = form.querySelector( '[data-upload-input]' );
const feedback = form.querySelector( '[data-upload-feedback]' );

function drop( name ) {
	const event = new window.Event( 'drop', { cancelable: true } );
	Object.defineProperty( event, 'dataTransfer', {
		value: { types: [ 'Files' ], files: [ new window.File( [ 'x' ], name ) ] },
	} );
	zone.dispatchEvent( event );
}

function validate() {
	const invalid = [];
	form.dispatchEvent( new window.CustomEvent( 'logicalforms:validate', {
		detail: { scope: form, invalid },
	} ) );
	return invalid;
}

drop( 'first.png' );
assert.equal( requests.length, 1 );
assert.deepEqual( validate(), [ picker ] );
assert.equal( feedback.textContent, 'Wait or remove failed files' );
assert.equal( feedback.dataset.uploadState, 'pending' );
const submission = new window.Event( 'submit', { cancelable: true } );
form.dispatchEvent( submission );
assert.equal( submission.defaultPrevented, true );
assert.equal( window.document.activeElement, picker );
requests[ 0 ].dispatchEvent( new window.Event( 'error' ) );
assert.equal( feedback.textContent, 'Upload failed' );
assert.equal( feedback.dataset.uploadState, 'error' );
assert.deepEqual( validate(), [ picker ] );
assert.equal( feedback.textContent, 'Wait or remove failed files' );
assert.equal( feedback.dataset.uploadState, 'error' );
form.querySelector( '.logical-forms-upload-retry' ).click();
assert.equal( requests.length, 2 );
assert.equal( feedback.textContent, '' );
assert.equal( feedback.hasAttribute( 'data-upload-state' ), false );
validate();
assert.equal( feedback.dataset.uploadState, 'pending' );
requests[ 1 ].status = 201;
requests[ 1 ].responseText = JSON.stringify( { id: 7 } );
requests[ 1 ].dispatchEvent( new window.Event( 'load' ) );
assert.deepEqual( validate(), [] );
assert.equal( form.querySelector( '[data-upload-reference]' ).value, '7' );
drop( 'bad.txt' );
assert.equal( feedback.textContent, 'Invalid file' );
assert.equal( feedback.dataset.uploadState, 'error' );
assert.equal( requests.length, 2 );
drop( 'second.png' );
validate();
assert.equal( feedback.dataset.uploadState, 'pending' );
form.querySelectorAll( '.logical-forms-upload-remove' )[ 1 ].click();
assert.equal( feedback.textContent, '' );
assert.equal( feedback.hasAttribute( 'data-upload-state' ), false );
assert.deepEqual( validate(), [] );
dom.window.close();
console.log( 'Upload feedback lifecycle passed: pending, failed, retry, complete, invalid file and removal.' );
