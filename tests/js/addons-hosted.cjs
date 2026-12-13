/** Hosted handoff and one-shot browser-return regressions, with no external I/O. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const { wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const source = fs.readFileSync( path.resolve( __dirname, '../../assets/js/addons.js' ), 'utf8' );
const flush = () => new Promise( resolve => setImmediate( resolve ) );
const form = '<article class="logical-forms-addon-card"><form data-logical-forms-addon-form><input name="lforms_addon" value="logical-forms-help-scout"><input name="lforms_addon_action" value="install"><input name="lforms_addon_nonce" value="nonce"><button type="submit">Install</button></form></article>';

/** Create a page whose only transport is an explicit synthetic response. */
function page( resume, result, cancelled = false ) {
	const query = cancelled ? '&ollicense_installation_result=cancelled&ollicense_installation=stale-intent' : resume ? '&ollicense_installation=held-intent' : '';
	const url = 'https://client.example.test/wp-admin/admin.php?page=logical-forms-addons' + query;
	const dom = new JSDOM( `<section data-logical-forms-addons><div data-logical-forms-addons-feedback hidden tabindex="-1"><p></p></div><div data-logical-forms-addons-cards>${form}</div></section>`, { url, runScripts: 'outside-only' } );
	const { window } = dom;
	const calls = [];
	const navigations = [];
	window.eval( wordpressJQuery() );
	window.logicalFormsAddons = { url: '/wp-admin/admin-ajax.php', failed: 'Check Add-ons before retrying.', busy: 'Please wait…', reload: 'Reload Add-ons' };
	window.logicalFormsAddons.busy_labels = { install: 'Installing…', activate: 'Activating…', deactivate: 'Deactivating…' };
	window.fetch = async ( url, options ) => {
		calls.push( options.body );
		return result;
	};
	window.HTMLFormElement.prototype.submit = function () {
		navigations.push( { action: this.action, target: this.target, method: this.method, fields: Array.from( this.elements ).map( input => [ input.name, input.value ] ) } );
	};
	window.eval( source );
	return { dom, window, calls, navigations };
}

( async () => {
	const handoff = { url: 'https://geomywp.com/?wpgeo_install_approval=1', fields: { request_id: 'locator', browser_token: 'browser-proof' } };
	const first = page( false, { ok: true, json: async () => ( { success: true, data: { handoff } } ) } );
	first.window.jQuery( 'form' ).trigger( 'submit' );
	assert.equal( first.window.document.querySelector( 'button' ).textContent, 'Installing…' );
	await flush();
	assert.equal( first.calls.length, 1 );
	assert.deepEqual( first.navigations[ 0 ], { action: handoff.url, target: '', method: 'post', fields: [ [ 'request_id', 'locator' ], [ 'browser_token', 'browser-proof' ] ] } );
	assert.equal( first.window.document.querySelector( 'iframe' ), null );
	assert.equal( first.calls[ 0 ].has( 'license_key' ), false );
	first.dom.window.close();

	const cancelled = page( false, null, true );
	await flush();
	assert.equal( cancelled.calls.length, 0, 'Cancellation never posts completion or installation' );
	assert.equal( cancelled.navigations.length, 0 );
	assert.equal( new URL( cancelled.window.location.href ).searchParams.has( 'ollicense_installation_result' ), false );
	assert.equal( new URL( cancelled.window.location.href ).searchParams.has( 'ollicense_installation' ), false );
	assert.equal( new URL( cancelled.window.location.href ).searchParams.get( 'page' ), 'logical-forms-addons' );
	cancelled.dom.window.close();

	const returned = page( true, null );
	await flush();
	assert.equal( returned.calls.length, 0, 'A stale return URL cannot start installation' );
	assert.equal( returned.navigations.length, 0 );
	returned.dom.window.close();
	console.log( 'Same-tab approval, cancellation and read-only return passed.' );
} )().catch( error => { console.error( error ); process.exitCode = 1; } );
