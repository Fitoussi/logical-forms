/** Exercise private initialization independently of cached HTML and write retries. */
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { test } = require( 'node:test' );
const { JSDOM } = require( 'jsdom' );
const source = require( 'esbuild' ).buildSync( {
	stdin: {
		contents: "import { prepareAttempt } from './_attempt.js'; window.prepareAttempt = prepareAttempt;",
		resolveDir: path.resolve( __dirname, '../../assets/js' ),
	},
	bundle: true,
	write: false,
} ).outputFiles[0].text;

function fixture() {
	const controls = [ 'form_id', 'version', 'attempt', 'expires', 'token', 'complete' ];
	const dom = new JSDOM( '<form data-logical-form="12" data-attempt-pending>' +
		controls.map( ( name ) => '<input name="logical_forms[' + name + ']" value="' + ( name === 'form_id' ? '12' : name === 'version' ? '3' : '' ) + '">' ).join( '' ) +
		'<input name="logical_forms[secrets][3]" value="Never send this during initialization"></form>',
		{ runScripts: 'outside-only', url: 'https://example.test/' } );
	dom.window.logicalFormsSubmission = { url: '/forms/', failed: 'Try again.' };
	dom.window.eval( source );
	return { dom, window: dom.window, form: dom.window.document.querySelector( 'form' ) };
}

function response( attempt = 'a' ) {
	return {
		form_id: '12', version: '3', attempt: attempt.repeat( 32 ), expires: '2000000000',
		token: 'b'.repeat( 64 ), complete: 'b'.repeat( 64 ),
	};
}

test( 'Concurrent first operations share one answer-free initialization; ready attempts never refresh', async () => {
	const { dom, window, form } = fixture();
	const calls = [];
	let complete;
	window.fetch = ( url, options ) => {
		calls.push( { url, options } );
		return new Promise( ( resolve ) => { complete = resolve; } );
	};
	const first = window.prepareAttempt( form );
	const second = window.prepareAttempt( form );
	assert.equal( calls.length, 1 );
	assert.deepEqual( JSON.parse( calls[0].options.body ), { logical_forms: { version: '3' } } );
	assert.equal( calls[0].options.cache, 'no-store' );
	complete( { ok: true, json: async () => response() } );
	await Promise.all( [ first, second ] );
	assert.equal( form.hasAttribute( 'data-attempt-pending' ), false );
	await window.prepareAttempt( form );
	assert.equal( calls.length, 1 );
	assert.equal( form.elements.namedItem( 'logical_forms[attempt]' ).value, 'a'.repeat( 32 ) );
	dom.window.close();
} );

test( 'Initialization failure leaves answers and controls intact and permits an explicit fresh read', async () => {
	const { dom, window, form } = fixture();
	let count = 0;
	window.fetch = async () => { count++; throw new Error( 'Offline' ); };
	await assert.rejects( window.prepareAttempt( form ) );
	assert.equal( count, 1 );
	assert.equal( form.hasAttribute( 'data-attempt-pending' ), true );
	assert.equal( form.elements.namedItem( 'logical_forms[secrets][3]' ).value, 'Never send this during initialization' );
	window.fetch = async () => { count++; return { ok: true, json: async () => response( 'c' ) }; };
	await window.prepareAttempt( form );
	assert.equal( count, 2 );
	dom.window.close();
} );

test( 'Two copies of cached markup receive independent attempts; mismatched responses change no controls', async () => {
	const first = fixture();
	const second = fixture();
	first.window.fetch = async () => ( { ok: true, json: async () => response() } );
	second.window.fetch = async () => ( { ok: true, json: async () => ( { ...response(), form_id: '99' } ) } );
	await first.window.prepareAttempt( first.form );
	await assert.rejects( second.window.prepareAttempt( second.form ) );
	assert.equal( second.form.elements.namedItem( 'logical_forms[attempt]' ).value, '' );
	second.window.fetch = async () => ( { ok: true, json: async () => response( 'c' ) } );
	await second.window.prepareAttempt( second.form );
	assert.notEqual( first.form.elements.namedItem( 'logical_forms[attempt]' ).value, second.form.elements.namedItem( 'logical_forms[attempt]' ).value );
	first.dom.window.close();
	second.dom.window.close();
} );

test( 'Synchronous transport failures do not retain a rejected promise, and changed versions never rewrite cached controls', async () => {
	const { dom, window, form } = fixture();
	window.fetch = () => { throw new Error( 'Cannot start transport' ); };
	await assert.rejects( window.prepareAttempt( form ) );
	assert.equal( form.logicalFormsAttempt, undefined );
	window.fetch = async () => ( { ok: true, json: async () => ( { ...response(), version: '4' } ) } );
	await assert.rejects( window.prepareAttempt( form ) );
	assert.equal( form.elements.namedItem( 'logical_forms[version]' ).value, '3' );
	assert.equal( form.elements.namedItem( 'logical_forms[attempt]' ).value, '' );
	dom.window.close();
} );
