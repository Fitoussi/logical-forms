/**
 * Exercise the native Forms list with tracked disposable data and real Chrome.
 *
 * Run the matching PHP setup first; it owns cookies and the cleanup ledger.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const directory = path.join( root, '.cache/forms-list' );
const ledger = path.join( directory, 'fixture.json' );
const fixture = JSON.parse( fs.readFileSync( ledger ) );
const checks = [];
const errors = [];

/** Record observable outcomes without printing session credentials. */
function check( condition, message ) {
	assert.ok( condition, message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Track only newly created test forms so cleanup can identify them safely. */
function remember( id ) {
	assert.ok( Number.isInteger( id ) && id > 0 );
	fixture.forms.push( id );
	fs.writeFileSync( ledger, JSON.stringify( fixture ) );
}

/** Submit a native button and wait for the redirect/render to complete. */
async function submit( page, selector ) {
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const site = fixture.url.replace( /^http:/, 'https:' );
	const base = site + '/wp-admin/admin.php?page=logical-forms-forms';
	const filtered = base + '&lf_search=' + encodeURIComponent( fixture.prefix );
	const rowSelector = 'tbody tr[data-form-id]';
	const go = async ( url = filtered ) => page.goto( url, { waitUntil: 'networkidle0' } );
	const count = async () => ( await page.$$( rowSelector ) ).length;
	let failure;
	await page.setCookie( ...fixture.cookies.map( ( cookie ) => ( { ...cookie, url: site } ) ) );
	await page.setViewport( { width: 1600, height: 1000 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	try {
		await go();
		check( await page.$( '.wp-list-table.lforms-forms-table' ), 'Forms renders the native list table' );
		check( await count() === 20, 'Only twenty matching forms render on the first page' );
		check( await page.$$eval( '.tablenav', ( nodes ) => nodes.length === 2 ), 'Bulk controls and pagination repeat above and below the table' );
		check( await page.$$eval( '.lforms-header .button', ( nodes ) => nodes.length === 0 ), 'Minimal header contains branding without the Add form action' );
		check( await page.$eval( '.lforms-forms-heading', ( node ) => node.querySelector( 'h1' ).textContent === 'Forms' && node.querySelector( 'a' ).textContent === '+ Add form' ), 'Add form sits beside the visible Forms title' );
			check( await page.$$eval( '.lforms-forms-heading .lforms-button, .lforms-forms-search input[type=search], .tablenav.top select, .tablenav.top button', ( nodes ) => nodes.every( ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ) ), 'Forms buttons, search and bulk selector share the approved 38px height and 4px radius' );
		check( await page.$$eval( '.lforms-forms-views span', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).backgroundColor === 'rgba(0, 0, 0, 0)' ) ), 'Filter counts have no background badges' );
		check( await page.$eval( '.lforms-forms-table thead th.column-title', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(247, 245, 240)' ), 'Table heading uses the subtle cream surface' );
		check( await page.$eval( rowSelector + ' .column-title', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(255, 255, 255)' ), 'Resting rows remain white' );
		await page.hover( rowSelector );
		check( await page.$eval( rowSelector + ' .column-title', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(250, 248, 243)' ), 'Hover warms slightly toward cream' );
		await page.mouse.move( 0, 0 );
		await page.focus( rowSelector + ' .lforms-form-title' );
		check( await page.$eval( rowSelector + ' .row-actions', ( node ) => getComputedStyle( node ).position === 'static' ), 'Keyboard focus exposes native row actions' );
		check( await page.$$eval( 'form form', ( nodes ) => nodes.length === 0 ), 'Bulk and individual commands do not create nested forms' );
		check( await page.$eval( rowSelector + ' button[form]', ( button ) => button.form && button.form !== button.closest( 'form' ) ), 'Row commands are bound to their own native POST forms' );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ), fullPage: true } );

			await submit( page, '.tablenav.top .next-page' );
		check( await count() === 6, 'Next page shows the remaining six matching forms' );
		check( await page.$eval( '.tablenav.top .paging-input', ( node ) => node.textContent === '2 of 2' ), 'Current page and total page count are accurate' );
		await submit( page, '.tablenav.top .first-page' );
		await page.click( '#cb-select-all-1' );
		check( await page.$$eval( 'tbody input[name="selected[]"]:checked', ( nodes ) => nodes.length === 20 ), 'Native select-all checks only this page' );
		await page.select( '#forms-command', 'trash' );
		await submit( page, '.tablenav.top button[name="bulk_position"]' );
		check( await count() === 6 && ( await page.$eval( '.lforms-forms-feedback', ( node ) => node.textContent ) ).includes( '20 forms moved to trash' ), 'Bulk trash reports success and leaves other pages untouched' );

		await go( filtered + '&lf_view=trash' );
		await page.click( '#cb-select-all-1' );
		await page.select( '#forms-command2', 'restore' );
		await submit( page, '.tablenav.bottom button[name="bulk_position"]' );
		check( ( await page.$eval( '.lforms-forms-feedback', ( node ) => node.textContent ) ).includes( '20 forms restored as inactive' ), 'Bottom bulk Restore reports inactive restoration' );
		check( await count() === 2, 'Only the unselected trash forms remain' );
		await page.select( '#forms-command', 'restore' );
		await submit( page, '.tablenav.top button[name="bulk_position"]' );
		check( ( await page.$eval( '.lforms-forms-feedback', ( node ) => node.textContent ) ).includes( 'Select at least one form' ), 'Empty selection returns a list notice' );

		await go();
		const badStatus = await page.evaluate( async () => {
			const form = document.querySelector( '.lforms-forms-bulk' );
			const body = new FormData( form );
			body.set( '_wpnonce', 'invalid' );
			body.set( 'command', 'trash' );
			body.set( 'bulk_position', 'top' );
			body.append( 'selected[]', form.querySelector( '[name="selected[]"]' ).value );
				return ( await fetch( form.getAttribute( 'action' ), { method: 'POST', body } ) ).status;
		} );
		check( badStatus === 400, 'Native endpoint refuses a bad bulk nonce' );
		check( ( await page.evaluate( async ( url ) => ( await fetch( url ) ).status, site + '/wp-admin/admin-post.php?action=lforms_bulk_forms' ) ) === 405, 'GET cannot run bulk mutations' );

		await go( filtered + '&lf_view=trash' );
		await page.setJavaScriptEnabled( false );
		await page.setViewport( { width: 390, height: 950 } );
		await go( filtered + '&lf_view=trash' );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth + 1 ), 'Mobile native list fits the viewport without horizontal overflow' );
		for ( const checkbox of await page.$$( 'tbody input[name="selected[]"]' ) ) {
			await checkbox.click();
		}
		await page.select( '#forms-command', 'restore' );
		await submit( page, '.tablenav.top button[name="bulk_position"]' );
		check( await count() === 0, 'Bulk Restore works with JavaScript disabled' );
		await go();
		const button = rowSelector + ' button[form$="-trash"]';
		await submit( page, button );
		check( ( await page.$eval( '.lforms-forms-feedback', ( node ) => node.textContent ) ).includes( 'Form moved to trash' ), 'Single-row Trash still works without JavaScript' );
		await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
		await page.setJavaScriptEnabled( true );
		await page.setViewport( { width: 1600, height: 1000 } );
		await go( filtered + '&lf_view=trash' );
			await page.hover( rowSelector );
		await submit( page, rowSelector + ' button[form$="-restore"]' );
		await go();
		await page.hover( rowSelector );
		await submit( page, rowSelector + ' button[form$="-duplicate"]' );
		const copyId = Number( new URL( page.url() ).searchParams.get( 'form_id' ) );
		remember( copyId );
		check( await page.$eval( '[data-builder-title]', ( node ) => node.value.endsWith( '(copy)' ) ), 'Row Duplicate still creates an inactive copy and opens its builder' );
		await go();
		await submit( page, '.lforms-forms-heading a' );
		check( await page.$( '#lforms-new-form-title' ), 'Add form opens the dedicated native creation screen' );
		await page.$eval( '#lforms-new-form-title', ( node ) => { node.value = ''; } );
		await page.type( '#lforms-new-form-title', fixture.prefix + ' browser-created' );
		await submit( page, '.lforms-forms-create button[type="submit"]' );
		remember( Number( new URL( page.url() ).searchParams.get( 'form_id' ) ) );
		check( await page.$( '[data-form-builder]' ), 'Explicit creation still opens the saved builder' );
		await go( filtered + '&lf_search=' + encodeURIComponent( fixture.prefix + ' absent' ) );
		check( await page.$eval( '.no-items', ( node ) => node.textContent.includes( 'No forms found' ) ), 'Empty search renders the native empty-state row' );
		await go();
		await page.$eval( '#lforms-form-search', ( node ) => { node.value = 'definitely-no-form-' + Date.now(); } );
		await submit( page, '.lforms-forms-search button' );
		check( await count() === 0 && new URL( page.url() ).searchParams.get( 'lf_search' ).startsWith( 'definitely-no-form-' ), 'Native GET search retains its validated term' );
		check( errors.length === 0, 'No browser JavaScript errors' );
		console.log( checks.length + ' Forms page browser checks passed.' );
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
