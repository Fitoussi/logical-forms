/**
 * New-form chooser acceptance using tracked disposable forms and native requests.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const ledger = path.join( root, '.cache/entries-admin-fixtures.json' );
const fixture = JSON.parse( fs.readFileSync( ledger ) );
const directory = path.join( root, '.cache/new-form' );
const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-new';
const list = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms';
const checks = [];

/** Record outcomes without exposing session values or nonces. */
function check( condition, label ) {
	assert.ok( condition, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

/** Track only newly created records for the preservation fixture's cleanup. */
function remember( id ) {
	assert.ok( id > 0 && ! fixture.forms.includes( id ) );
	fixture.forms.push( id );
	fs.writeFileSync( ledger, JSON.stringify( fixture ) );
}

/** Await a real native navigation rather than replacing the POST with fetch. */
async function submit( page, selector ) {
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
}

( async () => {
	fs.mkdirSync( directory, { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true, pipe: true, args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const errors = [];
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	try {
		await page.setViewport( { width: 1800, height: 1100 } );
		await page.goto( list, { waitUntil: 'networkidle0' } );
		check( await page.$eval( '.logical-forms-forms-heading a', ( node ) => node.href ) === base, 'Add form uses the dedicated chooser URL' );
		check( ! await page.$( '.logical-forms-forms-create' ), 'Forms listing has no inline creation panel' );
		const menu = await page.$$eval( '#toplevel_page_logical-forms-forms .wp-submenu a', ( nodes ) => nodes.map( ( node ) => [ node.textContent.trim(), node.href ] ) );
		const position = menu.findIndex( ( item ) => item[ 0 ] === 'Forms' );
		check( position >= 0 && menu[ position + 1 ][ 0 ] === 'New form' && menu[ position + 1 ][ 1 ] === base, 'New form submenu follows Forms and uses the same URL' );
		await submit( page, '.logical-forms-forms-heading a' );
		check( await page.$$eval( '[name=template]', ( nodes ) => nodes.length === 16 ), 'PHP renders Blank and fifteen starter cards' );
		check( await page.$eval( '[name=template]:checked', ( node ) => node.value === 'blank' ), 'Blank starts selected' );
		check( await page.$eval( '[name=title]', ( node ) => node.value === 'Untitled form' && ! node.required ), 'JavaScript suggests an optional Untitled form name' );
		await page.click( '[name=template][value=estimate]' );
		check( await page.$eval( '[name=title]', ( node ) => node.value === 'Instant estimate' ), 'The new Instant estimate card suggests its form name' );
		await page.click( '[name=template][value=quote]' );
		check( await page.$eval( '[name=title]', ( node ) => node.value === 'Request a quote' ), 'Selecting a starter updates an untouched suggested name' );
		await page.focus( '[name=title]' );
		await page.keyboard.press( 'Home' );
		await page.type( '[name=title]', 'My ' );
		const name = await page.$eval( '[name=title]', ( node ) => node.value );
		await page.click( '[name=template][value=contact]' );
		check( await page.$eval( '[name=title]', ( node ) => node.value ) === name, 'Changing starter retains a user-edited name' );
		await page.focus( '[name=template][value=contact]' );
		await page.keyboard.press( 'ArrowRight' );
		check( await page.$eval( '[name=template]:checked', ( node ) => node.value === 'quote' ), 'Native radio cards support arrow-key selection' );
		await page.click( '[data-template-category=events]' );
		check( await page.$$eval( '[data-template-card]:not([hidden])', ( nodes ) => nodes.map( ( node ) => node.dataset.templateCard ).join( ',' ) === 'blank,event,rsvp' ), 'Events category shows its starters and keeps Blank available' );
		check( await page.$eval( '[data-template-selection]', ( node ) => node.textContent === 'Request a quote' ) && await page.$eval( '[name=template]:checked', ( node ) => node.value === 'quote' ), 'Filtering retains and identifies a selected starter outside the category' );
		await page.type( '[data-template-search]', 'RsVp' );
		check( await page.$$eval( '[data-template-card]:not([hidden])', ( nodes ) => nodes.length === 2 ), 'Search combines with category and ignores letter case' );
		await page.type( '[data-template-search]', ' unavailable' );
		check( await page.$eval( '[data-template-empty]', ( node ) => ! node.hidden ) && await page.$$eval( '[data-template-card]:not([hidden])', ( nodes ) => nodes.length === 1 ), 'No matches explains the result while keeping Blank available' );
		await page.keyboard.press( 'Enter' );
		check( page.url() === base && ! await page.$( '[data-form-builder]' ), 'Enter in search does not create a form' );
		await page.$eval( '[data-template-search]', ( node ) => { node.value = ''; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } );
		await page.click( '[data-template-category=all]' );
		check( await page.$$eval( '[data-template-card]:not([hidden])', ( nodes ) => nodes.length === 16 ) && await page.$eval( '[name=title]', ( node ) => node.value ) === name, 'Resetting filters restores every card without changing the edited name' );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ), fullPage: true } );
		for ( const width of [ 1200, 768, 390 ] ) {
			await page.setViewport( { width, height: 1000 } );
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Chooser fits ' + width + 'px without overflow' );
		}
		check( await page.$eval( '.logical-forms-form-template-grid', ( node ) => getComputedStyle( node ).gridTemplateColumns.split( ' ' ).length === 1 ), 'Mobile starter cards stack in one column' );
		await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
		await submit( page, '.logical-forms-new-form-actions a' );
		check( page.url() === list && ! await page.$( '[data-form-builder]' ), 'Cancel returns to Forms without opening a saved form' );
		for ( const javascript of [ true, false ] ) {
			await page.setJavaScriptEnabled( javascript );
			await page.setViewport( { width: 1600, height: 1000 } );
			await page.goto( base, { waitUntil: 'networkidle0' } );
			if ( ! javascript ) {
				check( await page.$$eval( '[data-template-card]:not([hidden])', ( nodes ) => nodes.length === 16 ) && await page.$eval( '[data-template-filters]', ( node ) => node.hidden ), 'No-JS renders every starter without nonfunctional filters' );
			}
			const starter = javascript ? 'intake' : 'job';
			await page.click( '[name=template][value=' + starter + ']' );
			await page.$eval( '[name=title]', ( node ) => { node.value = ''; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } );
			await submit( page, '.logical-forms-new-form-actions button' );
			remember( Number( new URL( page.url() ).searchParams.get( 'form_id' ) ) );
			const expected = javascript ? 'Client intake' : 'Job application';
			check( await page.$( '[data-form-builder]' ) && await page.$eval( '[data-builder-title]', ( node ) => node.value ) === expected, ( javascript ? 'JS' : 'No-JS' ) + ': native Create redirects to the named starter builder' );
		}
		await page.goto( base, { waitUntil: 'networkidle0' } );
		await page.click( '[name=template][value=feedback]' );
		await page.$eval( '[name=lforms_create_nonce]', ( node ) => { node.value = 'invalid'; } );
		await page.type( '[name=title]', 'Retained draft' );
		await submit( page, '.logical-forms-new-form-actions button' );
		check( page.url() === base && await page.$( '[role=alert]' ), 'Invalid nonce stays on the chooser with an error' );
		check( await page.$eval( '[name=template]:checked', ( node ) => node.value === 'feedback' ) && await page.$eval( '[name=title]', ( node ) => node.value === 'Retained draft' ), 'Failed native POST retains the name and starter selection' );
		await page.setJavaScriptEnabled( true );
		await page.goto( base, { waitUntil: 'networkidle0' } );
		await page.$eval( '[name=title]', ( node ) => { node.value = 'Custom browser form'; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } );
		await submit( page, '.logical-forms-new-form-actions button' );
		remember( Number( new URL( page.url() ).searchParams.get( 'form_id' ) ) );
		check( await page.$eval( '[data-builder-title]', ( node ) => node.value === 'Custom browser form' ), 'Blank native creation retains a custom name' );

		await page.goto( list + '&form_id=' + fixture.starters.estimate, { waitUntil: 'networkidle0' } );
		await page.click( '[data-drag-key="4"]' );
		await page.click( '[data-calculation-open]' );
		check( await page.$eval( '[data-setting-key="formula"]', ( input ) =>
			input.value === '{field:3} * 25' && ! input.readOnly && ! input.disabled
		), 'The form owner can edit the sample rate in the Estimate calculation' );
		const preview = await page.$eval( '.logical-forms-form-header-preview', ( link ) => link.href );
		await page.goto( preview, { waitUntil: 'networkidle0' } );
		const quantity = '[data-field-id="3"] input[type=number]';
		const estimate = '[data-field-id="4"] input[type=number]';
		check( await page.$eval( estimate, ( input ) => input.readOnly && input.value === '25' ), 'Estimate starts with a live read-only total of 25' );
		await page.$eval( quantity, ( input ) => {
			input.value = '3';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		check( await page.$eval( estimate, ( input ) => input.value === '75' ), 'Changing quantity to three immediately updates the estimate to 75' );
		await page.type( '[data-field-id="1"] [data-name-input=first]', 'Estimate' );
		await page.type( '[data-field-id="1"] [data-name-input=last]', 'Tester' );
		await page.type( '[data-field-id="2"] input[type=email]', 'estimate@example.test' );
		await page.click( 'button[value=submit]' );
		await page.waitForFunction( () => document.body.innerText.includes( 'Your estimated total is 75.' ) );
		check( true, 'Submitting the estimate shows the calculated total in the confirmation' );

		const subscriber = await browser.newPage();
		await subscriber.setCookie( ...fixture.cookies.subscriber );
		const response = await subscriber.goto( base, { waitUntil: 'networkidle0' } );
		check( response.status() === 403 && ! await subscriber.$( '[data-new-form]' ), 'Subscriber cannot access the chooser' );
		check( errors.length === 0, 'No browser JavaScript errors' );
		console.log( checks.length + ' New form browser checks passed.' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } ).catch( () => {} );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
