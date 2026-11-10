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
		check( await page.$( '.wp-list-table.logical-forms-forms-table' ), 'Forms renders the native list table' );
		check( await count() === 20, 'Only twenty matching forms render on the first page' );
		check( await page.$$eval( '.tablenav', ( nodes ) => nodes.length === 2 ), 'Bulk controls and pagination repeat above and below the table' );
		check( await page.$$eval( '.logical-forms-header .button', ( nodes ) => nodes.length === 0 ), 'Minimal header contains branding without the Add form action' );
		check( await page.$eval( '.logical-forms-forms-heading', ( node ) => node.querySelector( 'h1' ).textContent === 'Forms' && node.querySelector( 'a' ).textContent === '+ Add form' ), 'Add form sits beside the visible Forms title' );
			check( await page.$$eval( '.logical-forms-forms-heading .logical-forms-button, .logical-forms-forms-search input[type=search], .tablenav.top select, .tablenav.top button', ( nodes ) => nodes.every( ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ) ), 'Forms buttons, search and bulk selector share the approved 38px height and 4px radius' );
		check( await page.$$eval( '.logical-forms-forms-views span', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).backgroundColor === 'rgba(0, 0, 0, 0)' ) ), 'Filter counts have no background badges' );
		check( await page.$eval( '.logical-forms-forms-table thead th.column-title', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(247, 245, 240)' ), 'Table heading uses the subtle cream surface' );
		check( await page.$eval( rowSelector + ' .column-title', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(255, 255, 255)' ), 'Resting rows remain white' );
		await page.hover( rowSelector );
		check( await page.$eval( rowSelector + ' .column-title', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(250, 248, 243)' ), 'Hover warms slightly toward cream' );
		await page.mouse.move( 0, 0 );
		await page.focus( rowSelector + ' .logical-forms-form-title' );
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
		check( await count() === 6 && ( await page.$eval( '.logical-forms-forms-feedback', ( node ) => node.textContent ) ).includes( '20 forms moved to trash' ), 'Bulk trash reports success and leaves other pages untouched' );

		await go( filtered + '&lf_view=trash' );
		await page.click( '#cb-select-all-1' );
		await page.select( '#forms-command2', 'restore' );
		await submit( page, '.tablenav.bottom button[name="bulk_position"]' );
		check( ( await page.$eval( '.logical-forms-forms-feedback', ( node ) => node.textContent ) ).includes( '20 forms restored as inactive' ), 'Bottom bulk Restore reports inactive restoration' );
		check( await count() === 2, 'Only the unselected trash forms remain' );
		await page.select( '#forms-command', 'restore' );
		await submit( page, '.tablenav.top button[name="bulk_position"]' );
		check( ( await page.$eval( '.logical-forms-forms-feedback', ( node ) => node.textContent ) ).includes( 'Select at least one form' ), 'Empty selection returns a list notice' );

		await go();
		const badStatus = await page.evaluate( async () => {
			const form = document.querySelector( '.logical-forms-forms-bulk' );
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
		check( ( await page.$eval( '.logical-forms-forms-feedback', ( node ) => node.textContent ) ).includes( 'Form moved to trash' ), 'Single-row Trash still works without JavaScript' );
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
		await submit( page, '.logical-forms-forms-heading a' );
		check( await page.$( '#logical-forms-new-form-title' ), 'Add form opens the dedicated native creation screen' );
		await page.$eval( '#logical-forms-new-form-title', ( node ) => { node.value = ''; } );
		await page.type( '#logical-forms-new-form-title', fixture.prefix + ' browser-created' );
		await submit( page, '.logical-forms-forms-create button[type="submit"]' );
		remember( Number( new URL( page.url() ).searchParams.get( 'form_id' ) ) );
		check( await page.$( '[data-form-builder]' ), 'Explicit creation still opens the saved builder' );
		await go( filtered + '&lf_search=' + encodeURIComponent( fixture.prefix + ' absent' ) );
		check( await page.$eval( '.no-items', ( node ) => node.textContent.includes( 'No forms found' ) ), 'Empty search renders the native empty-state row' );
		await go();
		await page.$eval( '#logical-forms-form-search', ( node ) => { node.value = 'definitely-no-form-' + Date.now(); } );
		await submit( page, '.logical-forms-forms-search button' );
		check( await count() === 0 && new URL( page.url() ).searchParams.get( 'lf_search' ).startsWith( 'definitely-no-form-' ), 'Native GET search retains its validated term' );
		await go();
		const statusId = Number( await page.$eval( rowSelector, ( row ) => row.dataset.formId ) );
		assert.ok( fixture.forms.includes( statusId ) );
		const statusRow = rowSelector + '[data-form-id="' + statusId + '"]';
		const statusSwitch = statusRow + ' [role="switch"]';
		const oldStatus = await page.$eval( statusSwitch, ( node ) => node.getAttribute( 'aria-checked' ) );
		await page.setJavaScriptEnabled( false );
		await page.focus( statusSwitch );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.keyboard.press( 'Space' ) ] );
		check( oldStatus !== await page.$eval( statusSwitch, ( node ) => node.getAttribute( 'aria-checked' ) ), 'The status switch works by keyboard without JavaScript' );

		await page.click( statusRow + ' input[name="selected[]"]' );
		await page.select( '#forms-command', 'activate' );
		await submit( page, '.tablenav.top button[name="bulk_position"]' );
		check( await page.$eval( statusSwitch, ( node ) => node.getAttribute( 'aria-checked' ) === 'true' ), 'Top bulk Activate updates the selected switch' );
		await page.click( statusRow + ' input[name="selected[]"]' );
		await page.select( '#forms-command2', 'deactivate' );
		await submit( page, '.tablenav.bottom button[name="bulk_position"]' );
		check( await page.$eval( statusSwitch, ( node ) => node.getAttribute( 'aria-checked' ) === 'false' ), 'Bottom bulk Deactivate updates the selected switch' );

		const disposable = rowSelector + '[data-form-id="' + copyId + '"]';
		await page.hover( disposable );
		await submit( page, disposable + ' button[form$="-trash"]' );
		await go( filtered + '&lf_view=trash' );
		check( ! await page.$( disposable + ' [role="switch"]' ), 'Trash rows have no status switch' );
		await page.setJavaScriptEnabled( true );
		await go( filtered + '&lf_view=trash' );
		await page.hover( disposable );
		await page.evaluate( () => { window.formsDeleteTest = true; } );
		await page.click( disposable + ' button[form$="-delete"]' );
		await page.waitForSelector( '#logical-forms-forms-delete:modal' );
		check( await page.evaluate( () => window.formsDeleteTest === true ), 'Single delete opens over the current list without reloading' );
		check( await page.evaluate( () => document.activeElement.id === 'logical-forms-delete-cancel' ), 'Cancel receives focus when the dialog opens' );
		await page.screenshot( { path: path.join( directory, 'delete-dialog.png' ) } );
		await page.keyboard.press( 'Escape' );
		await page.waitForSelector( '#logical-forms-forms-delete', { hidden: true } );
		check( await page.$( disposable ) && await page.evaluate( () => window.formsDeleteTest === true && document.activeElement.matches( 'button[form$="-delete"]' ) ), 'Escape cancels in place and returns focus to the row action' );
		await page.setJavaScriptEnabled( false );

		await page.hover( disposable );
		await submit( page, disposable + ' button[form$="-delete"]' );
		check( await page.$eval( '.logical-forms-forms .ul-disc', ( node ) => node.textContent.includes( '(copy)' ) && node.textContent.includes( '(0 entries)' ) ), 'Single delete confirmation names the form and shows its entry count' );
		check( ! await page.$( '#logical-forms-forms-delete:modal' ) && ! await page.$( '#logical-forms-forms-list' ), 'The confirmation page is usable without JavaScript' );
		await submit( page, '#logical-forms-delete-cancel' );
		check( await page.$( disposable ), 'Cancel leaves the form in Trash' );
		await page.hover( disposable );
		await submit( page, disposable + ' button[form$="-delete"]' );
		fixture.deletion_attempts = [ copyId ];
		fs.writeFileSync( ledger, JSON.stringify( fixture ) );
		await submit( page, '.logical-forms-delete-button' );
		check( ! await page.$( disposable ) && ( await page.$eval( '.logical-forms-forms-feedback', ( node ) => node.textContent ) ).includes( '1 form permanently deleted' ), 'Single delete completes and returns to Trash without JavaScript' );
		fixture.deleted = [ copyId ];
		fs.writeFileSync( ledger, JSON.stringify( fixture ) );

		await go();
		const selected = await page.$$eval( rowSelector, ( rows ) => rows.slice( 0, 2 ).map( ( row ) => Number( row.dataset.formId ) ) );
		assert.equal( selected.length, 2 );
		assert.ok( selected.every( ( id ) => fixture.forms.includes( id ) ) );
		for ( const id of selected ) {
			await page.click( rowSelector + '[data-form-id="' + id + '"] input[name="selected[]"]' );
		}
		await page.select( '#forms-command', 'trash' );
		await submit( page, '.tablenav.top button[name="bulk_position"]' );
		await page.setJavaScriptEnabled( true );
		await go( filtered + '&lf_view=trash' );
		for ( const id of selected ) {
			await page.click( rowSelector + '[data-form-id="' + id + '"] input[name="selected[]"]' );
		}
		await page.select( '#forms-command2', 'delete' );
		const bulkApply = '.tablenav.bottom button[name="bulk_position"]';
		await page.evaluate( () => { window.formsDeleteTest = true; } );
		await page.click( bulkApply );
		await page.waitForSelector( '#logical-forms-forms-delete:modal' );
		check( await page.evaluate( () => window.formsDeleteTest === true ) && await page.$$eval( '#logical-forms-forms-delete .ul-disc li', ( rows ) => rows.length === 2 ) && await page.$eval( '#logical-forms-forms-delete', ( node ) => node.textContent.includes( 'entries in total' ) ), 'Bulk delete opens one dialog with both forms and an entry total without reloading' );
		await page.click( '#logical-forms-delete-cancel' );
		await page.waitForSelector( '#logical-forms-forms-delete', { hidden: true } );
		check( await page.$$eval( 'tbody input[name="selected[]"]:checked', ( nodes ) => nodes.length === 2 ) && await page.$eval( '#forms-command2', ( node ) => node.value === 'delete' ), 'Cancel keeps the bulk selection and action' );
		await page.click( bulkApply );
		await page.waitForSelector( '#logical-forms-forms-delete:modal' );
		fixture.deletion_attempts.push( ...selected );
		fs.writeFileSync( ledger, JSON.stringify( fixture ) );
		await submit( page, '.logical-forms-delete-button' );
		const deleted = await page.$$eval( rowSelector, ( rows ) => rows.map( ( row ) => Number( row.dataset.formId ) ) );
		check( selected.every( ( id ) => ! deleted.includes( id ) ) && ( await page.$eval( '.logical-forms-forms-feedback', ( node ) => node.textContent ) ).includes( '2 forms permanently deleted' ), 'Confirming the bulk dialog deletes both selected forms' );
		fixture.deleted.push( ...selected );
		fs.writeFileSync( ledger, JSON.stringify( fixture ) );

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
