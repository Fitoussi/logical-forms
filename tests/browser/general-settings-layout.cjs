/**
 * General Settings presentation and native Save acceptance on disposable forms.
 * Run entries-admin-fixtures setup/cookies first and cleanup after this suite.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/general-surface' );
const checks = [];
const errors = [];

/** Record only acceptance labels, never session cookies or owner values. */
function check( condition, label ) {
	assert.ok( condition, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	fs.mkdirSync( directory, { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		pipe: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const url = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms[ 0 ] + '&view=settings';
	const draftDescription = 'General surface browser fixture ' + Date.now();
	let failure;
	let heldRequest;
	await page.setCookie( ...fixture.cookies.administrator );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'dialog', ( dialog ) => dialog.accept() );
	await page.setViewport( { width: 1800, height: 1050 } );

	/** Load an explicit fixture route and remove only WordPress onboarding overlays. */
	async function go( target = url ) {
		await page.goto( target, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Read the existing native form payload; snapshots remain in memory. */
	async function values() {
		return page.$eval( '[data-general-settings]', ( node ) => Array.from( new FormData( node ).entries() ) );
	}

	/** Change one native control and dispatch the same local input event. */
	async function edit( selector, value ) {
		await page.$eval( selector, ( node, text ) => { node.value = text; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); }, value );
	}

	/** Submit through the existing page-owned native POST and redirect. */
	async function save() {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-general-save' ) ] );
	}

	try {
		await go();
		const baseline = await values();
		const names = Array.from( new Set( baseline.map( ( [ name ] ) => name ) ) ).sort();
		const expected = [ 'section', 'form_id', 'version', 'nonce', 'title', 'status', 'complete', 'settings[description]', 'settings[show_title]', 'settings[show_description]', 'settings[honeypot]', 'settings[require_login]', 'settings[login_message]', 'settings[submission_method]', 'settings[description_position]', 'settings[validation_position]', 'settings[sub_label_position]', 'settings[form_class]' ].sort();
		check( JSON.stringify( names ) === JSON.stringify( expected ), 'General retains its exact native control names and completion sentinel' );
		check( await page.$( 'body.logical-forms-form-general-screen [data-settings-section=general]' ), 'General has a dedicated presentation scope' );
		check( await page.$eval( '.logical-forms-general-layout', ( node ) => Math.round( node.getBoundingClientRect().width ) === 1110 ), 'General keeps the approved 1110px layout and existing sidebar' );
		check( await page.$eval( '.logical-forms-general-main', ( node ) => { const style = getComputedStyle( node ); return style.borderTopColor === 'rgb(222, 219, 211)' && style.borderRadius === '4px' && style.backgroundColor === 'rgb(255, 255, 255)'; } ), 'General panel matches the warm borders, white surface and 4px corners' );
		check( await page.$$eval( '.logical-forms-settings-field > input:not([type=hidden]):not([type=checkbox]), .logical-forms-settings-field > select, .logical-forms-general-save', ( nodes ) => nodes.every( ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ) ), 'Inputs, dropdowns and Save use matching 38px controls with 4px corners' );
		check( await page.$$eval( '.logical-forms-settings-field > label:not(.logical-forms-config-check), .logical-forms-settings-label-row > label', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).fontWeight === '500' ) ), 'Ordinary control labels use consistent 500 weight' );
		check( ! await page.$( '.logical-forms-general-advanced' ) && await page.$eval( '[name="settings[form_class]"]', ( node ) => node.getBoundingClientRect().height > 0 && node.closest( 'section' ).querySelector( 'h2' ).textContent === 'CSS classes' ), 'Form CSS classes is visible in the normal page flow without Advanced' );
		check( await page.$eval( '[data-general-save-state]', ( node ) => node.textContent === '' ) && await page.$eval( '.logical-forms-general-save', ( node ) => ! node.disabled ), 'Clean General settings has a quiet status and enabled Save button' );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ), fullPage: true } );

		await edit( '[name="settings[description]"]', draftDescription );
		check( await page.$eval( '[data-general-save-state]', ( node ) => node.textContent === 'Unsaved changes' && node.dataset.state === 'dirty' && getComputedStyle( node ).borderRadius === '4px' ), 'Edits show the highlighted unsaved status' );
		await edit( '[name="settings[description]"]', baseline.find( ( [ name ] ) => name === 'settings[description]' )[ 1 ] );
		check( await page.$eval( '[data-general-save-state]', ( node ) => node.textContent === '' ), 'Reverting a draft returns to the quiet clean state' );
		await page.select( '[name=status]', 'inactive' );
		check( await page.$eval( '[name=status]', ( node ) => document.querySelector( '#' + CSS.escape( node.id + '-help' ) ).textContent.includes( 'do not accept' ) ), 'Status support text still updates locally' );
		await page.select( '[name=status]', 'active' );
		await edit( '[name="settings[description]"]', draftDescription );
		await edit( '[name="settings[form_class]"]', 'qa-general-surface' );
		await page.$eval( '[data-general-settings]', ( node ) => node.addEventListener( 'logicalforms:settings.save.before', ( event ) => event.preventDefault(), { once: true } ) );
		await page.click( '.logical-forms-general-save' );
		check( await page.$eval( '[data-general-settings]', ( node ) => ! node.hasAttribute( 'aria-busy' ) && ! node.querySelector( '.logical-forms-general-save' ).disabled ), 'Existing save.before cancellation leaves controls ready' );

		await page.setRequestInterception( true );
		const intercept = ( request ) => {
			if ( request.method() === 'POST' && request.url().includes( '/admin.php' ) ) {
				heldRequest = request;
			} else {
				request.continue();
			}
		};
		page.on( 'request', intercept );
		const navigation = page.waitForNavigation( { waitUntil: 'networkidle0' } );
		const request = page.waitForRequest( ( candidate ) => candidate.method() === 'POST' && candidate.url().includes( '/admin.php' ) );
		await page.click( '.logical-forms-general-save' );
		await page.waitForFunction( () => document.querySelector( '[data-general-settings]' )?.getAttribute( 'aria-busy' ) === 'true' );
		check( await page.$eval( '.logical-forms-general-save', ( node ) => node.disabled && node.textContent === 'Saving…' && getComputedStyle( node.querySelector( '.logical-forms-general-save-spinner' ) ).display !== 'none' ), 'Native Save shows the spinner, Saving label and busy state' );
		await request;
		const post = new URLSearchParams( heldRequest.postData() );
		check( post.get( 'complete' ) === '1' && post.get( 'section' ) === 'general' && post.get( 'settings[form_class]' ) === 'qa-general-surface' && post.get( 'nonce' ), 'Saving retains the existing complete native POST and scoped nonce' );
		await heldRequest.continue();
		heldRequest = null;
		await navigation;
		await page.setRequestInterception( false );
		page.off( 'request', intercept );
		check( await page.$eval( '[data-general-settings]', ( node ) => node.dataset.saved === 'true' && node.querySelector( '[data-general-save-state]' ).textContent === 'Changes saved' ), 'Successful native Save shows receipt-verified feedback' );
		check( await page.$eval( '[name="settings[description]"]', ( node, value ) => node.value === value, draftDescription ) && await page.$eval( '[name="settings[form_class]"]', ( node ) => node.value === 'qa-general-surface' ), 'Visible General controls save and reload their values' );
		const retained = ( entries ) => entries.filter( ( [ name ] ) => ! [ 'version', 'nonce', 'settings[description]', 'settings[form_class]' ].includes( name ) );
		check( JSON.stringify( retained( await values() ) ) === JSON.stringify( retained( baseline ) ), 'Saving preserves every unedited native control value' );
		await page.waitForFunction( () => document.querySelector( '[data-general-save-state]' ).textContent === '' );
		check( await page.$eval( '.logical-forms-general-save', ( node ) => ! node.disabled && node.textContent === 'Save changes' ), 'Success feedback clears and Save remains available' );

		await edit( '[name="settings[form_class]"]', 'invalid<class>' );
		const heldVersion = await page.$eval( '[name=version]', ( node ) => node.value );
		await save();
		check( await page.$eval( '[data-general-settings]', ( node ) => node.dataset.hasError === 'true' ) && await page.$eval( '[name=version]', ( node, version ) => node.value === version, heldVersion ), 'Server validation retains the original held version' );
		check( await page.$eval( '[name="settings[form_class]"]', ( node ) => node.value === 'invalid<class>' && node.getAttribute( 'aria-invalid' ) === 'true' && getComputedStyle( node ).borderTopColor === 'rgb(179, 45, 46)' && node.getBoundingClientRect().height > 0 ), 'CSS class errors remain visible with an error border beside the retained draft' );
		check( await page.$eval( '[data-general-save-state]', ( node ) => node.textContent === 'Unsaved changes' ) && await page.$eval( '.logical-forms-general-save', ( node ) => ! node.disabled && node.textContent === 'Save changes' ), 'Failed Save returns to unsaved feedback with usable controls' );
		await go();
		check( await page.$eval( '[name="settings[form_class]"]', ( node ) => node.value === 'qa-general-surface' ), 'Rejected CSS draft does not replace the saved value' );

		for ( const width of [ 1280, 1024, 768, 390 ] ) {
			await page.setViewport( { width, height: 950 } );
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth && document.querySelector( '[name="settings[form_class]"]' ).getBoundingClientRect().width > 0 ), 'General and visible CSS classes fit ' + width + 'px' );
		}
		await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
		await page.setViewport( { width: 1800, height: 1050 } );
		await go( url + '&section=appearance' );
		check( ! await page.$( 'body.logical-forms-form-general-screen' ) && await page.$eval( '.logical-forms-general-main', ( node ) => getComputedStyle( node ).borderRadius === '4px' ) && await page.$eval( '[data-general-save-state]', ( node ) => node.textContent === '' ), 'Appearance shares the General panel and quiet Save feedback' );
		await page.setJavaScriptEnabled( false );
		await go();
		check( ! await page.$( '.logical-forms-general-advanced' ) && await page.$eval( '[name="settings[form_class]"]', ( node ) => node.getBoundingClientRect().height > 0 ), 'CSS settings are directly available without JavaScript' );
		await edit( '[name="settings[description]"]', 'General no-JS browser fixture' );
		await save();
		check( await page.$eval( '[data-general-settings]', ( node ) => node.dataset.saved === 'true' ) && await page.$eval( '[name="settings[description]"]', ( node ) => node.value === 'General no-JS browser fixture' ), 'No-JS General Save completes through the original POST/receipt flow' );
		check( errors.length === 0, 'No product JavaScript errors during General acceptance' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}

	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
