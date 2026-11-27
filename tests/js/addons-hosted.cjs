/** Hosted handoff and one-shot browser-return regressions, with no external I/O. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const { wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const source = fs.readFileSync( path.resolve( __dirname, '../../assets/js/addons.js' ), 'utf8' );
const flush = () => new Promise( resolve => setImmediate( resolve ) );
const form = ( resume = false ) => `<article class="logical-forms-addon-card"><form action="https://client.example.test/wp-admin/admin.php?page=logical-forms-addons" data-logical-forms-addon-form ${resume ? 'data-logical-forms-installation-resume' : ''}><input name="lforms_addon" value="logical-forms-help-scout"><input name="lforms_addon_action" value="${resume ? 'complete_install' : 'install'}"><input name="lforms_addon_nonce" value="nonce"><input name="lforms_installation_intent" value="held-intent"><button type="submit">Install</button></form></article>`;

/** Create a page whose only transport is an explicit synthetic response. */
function page( resume, result, cancelled = false ) {
	const query = cancelled ? '&ollicense_installation_result=cancelled&ollicense_installation=stale-intent' : resume ? '&ollicense_installation=held-intent' : '';
	const url = 'https://client.example.test/wp-admin/admin.php?page=logical-forms-addons' + query;
	const dom = new JSDOM( `<section data-logical-forms-addons><div data-logical-forms-addons-feedback hidden tabindex="-1"><p></p></div><div data-logical-forms-addons-cards>${form( resume )}</div></section>`, { url, runScripts: 'outside-only' } );
	const { window } = dom;
	const calls = [];
	const navigations = [];
	window.eval( wordpressJQuery() );
	window.logicalFormsAddons = { url: '/wp-admin/admin-ajax.php', failed: 'Check Add-ons before retrying.', busy: 'Please wait…', reload: 'Reload Add-ons' };
	window.logicalFormsAddons.busy_labels = { install: 'Installing…', complete_install: 'Installing…', activate: 'Activating…', deactivate: 'Deactivating…' };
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

	for ( const success of [ true, false ] ) {
		const resumed = page( true, { ok: success, json: async () => ( { success, data: success ? { html: form(), message: 'Installed' } : { message: 'Cancelled or expired' } } ) } );
		assert.equal( resumed.window.document.querySelector( '[data-logical-forms-installation-resume] button' ).textContent, 'Installing…' );
		assert.equal( resumed.window.document.querySelectorAll( '.logical-forms-addon-card button' ).length, 1, 'Progress belongs to the one requested card action' );
		await flush();
		assert.equal( resumed.calls.length, 1, 'Return submits one local completion POST' );
		assert.equal( resumed.calls[ 0 ].get( 'lforms_addon_action' ), 'complete_install' );
		assert.equal( resumed.window.document.querySelector( '[data-logical-forms-installation-resume]' ), null );
		assert.equal( new URL( resumed.window.location.href ).searchParams.has( 'ollicense_installation' ), false );
		assert.match( resumed.window.document.querySelector( '[data-logical-forms-addons-feedback]' ).textContent, success ? /Installed/ : /Cancelled/ );
		if ( ! success ) {
			const reload = resumed.window.document.querySelector( '.logical-forms-addon-card a.button' );
			assert.equal( reload.textContent, 'Reload Add-ons' );
			assert.equal( reload.href, 'https://client.example.test/wp-admin/admin.php?page=logical-forms-addons' );
			assert.equal( resumed.window.document.querySelector( 'form' ), null, 'Failed completion cannot resubmit its consumed intent' );
		}
		await flush();
		assert.equal( resumed.calls.length, 1, 'Failure never retries completion' );
		resumed.dom.window.close();
	}
	console.log( 'Same-tab POST handoff, proof isolation, one-shot return, cancellation and failure recovery passed.' );
} )().catch( error => { console.error( error ); process.exitCode = 1; } );
