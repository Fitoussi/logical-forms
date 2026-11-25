/** Verify explicit activation, editor guards, busy lifecycle and current-URL reload. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM, VirtualConsole } = require( 'jsdom' );
const { wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const consoleCapture = new VirtualConsole();
let reloads = 0;
consoleCapture.on( 'jsdomError', error => {
	if ( error.message.includes( 'navigation' ) ) {
		reloads++;
	} else {
		throw error;
	}
} );
const currentUrl = 'https://example.invalid/wp-admin/admin.php?page=logical-forms-forms&form_id=24&view=settings&section=general';
const dom = new JSDOM( `<button id="open" data-logical-forms-modal="activate">Open</button>
<dialog id="logical-forms-modal"><button data-logical-forms-modal-close>Close</button><div data-logical-forms-modal-body></div></dialog>
<template data-logical-forms-modal-content="activate"><h2 id="logical-forms-modal-title">Installed but inactive</h2>
<form method="post" action="https://example.invalid/wp-admin/admin-ajax.php"><input name="action" value="lforms_activate_preview"><input name="lforms_addon" value="logical-forms-pro"><input name="lforms_addon_nonce" value="bound-nonce"><input name="lforms_addon_action" value="activate"><button type="submit">Activate add-on</button><p data-logical-forms-modal-status tabindex="-1" hidden></p></form></template>`, { url: currentUrl, runScripts: 'outside-only', virtualConsole: consoleCapture } );
const { window } = dom;
const document = window.document;
const dialog = document.querySelector( 'dialog' );
dialog.showModal = function () { this.open = true; };
dialog.close = function () { this.open = false; this.dispatchEvent( new window.Event( 'close' ) ); };
window.eval( wordpressJQuery() );
window.logicalFormsPreviewActivation = { save_first: 'Save your changes first.', busy: 'Activating…', failed: 'Activation failed.' };
window.eval( fs.readFileSync( path.resolve( __dirname, '../../assets/js/modal.js' ), 'utf8' ) );
window.eval( fs.readFileSync( path.resolve( __dirname, '../../assets/js/preview-activation.js' ), 'utf8' ) );
document.querySelector( '#open' ).click();
const form = dialog.querySelector( 'form' );
// Native browsers expose a named action input ahead of the form.action property.
Object.defineProperty( form, 'action', { value: form.querySelector( '[name="action"]' ) } );
const button = form.querySelector( 'button' );
const status = form.querySelector( '[data-logical-forms-modal-status]' );
const submit = () => form.dispatchEvent( new window.Event( 'submit', { bubbles: true, cancelable: true } ) );
const flush = () => new Promise( resolve => setImmediate( resolve ) );
let calls = 0;
let complete;
window.fetch = async ( url, options ) => {
	calls++;
	assert.equal( url, 'https://example.invalid/wp-admin/admin-ajax.php' );
	assert.equal( options.method, 'POST' );
	assert.equal( options.credentials, 'same-origin' );
	assert.equal( options.body.get( 'lforms_addon' ), 'logical-forms-pro' );
	assert.equal( options.body.get( 'lforms_addon_nonce' ), 'bound-nonce' );
	return new Promise( resolve => { complete = resolve; } );
};

( async () => {
	for ( const attributes of [
		{ 'data-builder-save-state': '', 'data-save-state': 'unsaved' },
		{ 'data-form-builder': '', 'data-builder-busy': 'true' },
		{ 'data-general-save-state': '', 'data-state': 'dirty' },
		{ 'data-general-save-state': '', 'data-state': 'saving' },
	] ) {
		const marker = document.createElement( 'span' );
		for ( const [ key, value ] of Object.entries( attributes ) ) { marker.setAttribute( key, value ); }
		document.body.append( marker );
		submit();
		assert.equal( calls, 0, 'Dirty or busy editors block activation before any write' );
		assert.equal( status.textContent, 'Save your changes first.' );
		assert.equal( document.activeElement, status );
		marker.remove();
	}

	submit();
	submit();
	assert.equal( calls, 1, 'Pending activation cannot be submitted twice' );
	assert.equal( button.disabled, true );
	assert.equal( dialog.getAttribute( 'aria-busy' ), 'true' );
	window.logicalFormsModal.close();
	assert.equal( dialog.open, true );
	complete( { ok: false, json: async () => ( { success: false, data: { message: '<strong>Missing dependency</strong>' } } ) } );
	await flush();
	assert.equal( button.disabled, false );
	assert.equal( status.textContent, '<strong>Missing dependency</strong>' );
	assert.equal( status.querySelector( 'strong' ), null, 'Server errors are text, never executable HTML' );
	assert.equal( reloads, 0 );
	assert.equal( window.location.href, currentUrl );

	window.fetch = async () => { throw new Error( 'Network unavailable' ); };
	submit();
	await flush();
	assert.equal( button.disabled, false, 'Network failure permits a deliberate retry' );
	assert.equal( status.textContent, 'Activation failed.', 'Transport errors use readable recovery guidance' );
	assert.equal( dialog.getAttribute( 'aria-busy' ), 'false' );
	window.fetch = async () => ( { ok: true, json: async () => ( { success: true, data: { redirect: 'https://untrusted.invalid/' } } ) } );
	submit();
	await flush();
	assert.equal( reloads, 1, 'Success reloads the current editor rather than a supplied redirect' );
	assert.equal( window.location.href, currentUrl );
	dom.window.close();
	console.log( 'Activation request, dirty/busy guards, errors, duplicate clicks and same-page reload checks passed.' );
} )().catch( error => { console.error( error ); process.exitCode = 1; } );
