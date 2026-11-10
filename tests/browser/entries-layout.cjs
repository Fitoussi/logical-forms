/**
 * Verify the compact Entries list against disposable entries-admin fixtures.
 * Run that helper's setup/cookies modes first and its cleanup mode afterward.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const directory = path.join( root, '.cache/entries-surface' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const checks = [];
const errors = [];

/** Record observable acceptance results without exposing fixture credentials. */
function check( condition, message ) {
	assert.ok( condition, message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Wait for native GET/POST navigation after clicking a control. */
async function submit( page, selector ) {
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
}

( async () => {
	fs.mkdirSync( directory, { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const url = fixture.url.replace( /^http:/, 'https:' );
	const globalUrl = url.split( '&form_id=' )[ 0 ];
	const rows = 'tbody tr[data-entry-id]';
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1800, height: 1050 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	/** Load the fixture list and dismiss only WordPress's unrelated onboarding overlay. */
	async function go( target = url ) {
		await page.goto( target, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Read list rows after a server round trip. */
	async function count() {
		return ( await page.$$( rows ) ).length;
	}

	try {
		await go();
		// Reset only this disposable user's fixture columns so a partial run is repeatable.
		await page.click( '.logical-forms-entry-columns > summary' );
		await page.$$eval( '[name="columns[]"]', ( nodes ) => nodes.forEach( ( node ) => { node.checked = [ '1', '2', '3' ].includes( node.value ); } ) );
		await submit( page, '.logical-forms-entry-columns button' );
		check( await count() === 4, 'Selected form retains its four fixture entries' );
		check( await page.$( 'body.logical-forms-entries-list-screen .logical-forms-form-header' ), 'Selected form uses the shared form header and isolated list body scope' );
		check( await page.$eval( '.logical-forms-entry-content', ( node ) => Math.round( node.getBoundingClientRect().width ) === 1110 ), 'List matches the Forms 1110px outer width' );
		check( await page.evaluate( () => Math.abs( document.querySelector( '.logical-forms-form-header-brand' ).getBoundingClientRect().left - document.querySelector( '.logical-forms-entry-list-title' ).getBoundingClientRect().left ) ) < 1, 'Form header branding aligns with list content' );
		check( await page.$eval( '.logical-forms-app > .logical-forms-header', ( node ) => getComputedStyle( node ).display === 'none' ), 'Selected form suppresses the generic header without a second visible header' );
		const selectedNavigation = await page.$$eval( '.logical-forms-form-header-tabs a', ( nodes ) => nodes.map( ( node ) => ( { text: node.textContent, href: node.href, current: node.getAttribute( 'aria-current' ) } ) ) );
		check( selectedNavigation.map( ( item ) => item.text ).join( '/' ) === 'Build/Settings/Entries' && selectedNavigation[ 2 ].current === 'page', 'Direct form selection exposes Build, Settings and active Entries' );
		check( await page.evaluate( () => {
			const header = document.querySelector( '.logical-forms-form-header' ).getBoundingClientRect();
			const picker = document.querySelector( '.logical-forms-form-switcher' ).getBoundingClientRect();
			return picker.top >= header.top && picker.bottom <= header.bottom && ! document.querySelector( '.logical-forms-entry-form-picker' );
		} ), 'Selected-form chooser lives only in the shared header' );
		check( await page.evaluate( () => {
			const views = document.querySelector( '.logical-forms-entry-views' ).getBoundingClientRect();
			const tools = document.querySelector( '.logical-forms-entry-navigation-tools' ).getBoundingClientRect();
			return views.right < tools.left && Math.abs( views.top + views.height / 2 - tools.top - tools.height / 2 ) < 1;
		} ), 'Filters and Export share the navigation row at its far right' );
		check( await page.evaluate( () => {
			const columns = document.querySelector( '.logical-forms-entry-columns' );
			const input = columns.querySelector( '[name="columns[]"]' );
			const bulk = document.querySelector( '[data-entry-command]' );
			return columns.closest( '.tablenav.top' ) && input.form.id === 'logical-forms-entry-columns-form' && ! new FormData( bulk ).has( 'columns[]' ) && ! document.querySelector( '[data-entries-root] form form' );
		} ), 'Columns sits in the table toolbar while its POST remains independent of bulk actions' );
		check( await page.$eval( '.logical-forms-entry-views span', ( node ) => getComputedStyle( node ).backgroundColor === 'rgba(0, 0, 0, 0)' ), 'Status counts have no background badges' );
		check( await page.$$eval( '.logical-forms-entry-tool[open]', ( nodes ) => nodes.length === 0 ), 'Filter and column panels start collapsed' );
		check( await page.$$eval( '.pagination-links', ( nodes ) => nodes.length === 0 ), 'Single-page lists retain counts without disabled pagination' );
		check( await page.evaluate( () => Math.abs( document.querySelector( '.tablenav.top .logical-forms-entry-table-tools' ).getBoundingClientRect().right - document.querySelector( '.wp-list-table' ).getBoundingClientRect().right ) ) < 1, 'Count, pagination and Columns group aligns with the table right edge' );
		check( await page.$$eval( '#entry-form, .logical-forms-entry-navigation-tools .button, .tablenav.top select, .tablenav.top button', ( nodes ) => nodes.filter( ( node ) => node.getBoundingClientRect().height > 0 ).every( ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ) ), 'Visible controls share the approved 38px height and 4px radius' );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ) } );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		check( await page.$eval( '.logical-forms-entry-filter-more', ( node ) => node.open ), 'Filters opens its PHP-rendered controls' );
		await page.screenshot( { path: path.join( directory, 'filters.png' ) } );
		await page.click( '.logical-forms-entry-columns > summary' );
		check( await page.$$eval( '.logical-forms-entry-tool[open]', ( nodes ) => nodes.length === 1 && nodes[ 0 ].classList.contains( 'logical-forms-entry-columns' ) ), 'Opening Columns closes Filters' );
		check( await page.$$eval( '.logical-forms-entry-column-id', ( nodes ) => nodes.length === 4 ), 'Column choices include field IDs to distinguish repeated labels' );
		await page.screenshot( { path: path.join( directory, 'columns.png' ) } );
		await page.keyboard.press( 'Escape' );
		check( await page.$eval( '.logical-forms-entry-columns', ( node ) => ! node.open && node.querySelector( 'summary' ) === document.activeElement ), 'Escape closes the panel and restores trigger focus' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.click( '.logical-forms-entry-list-title' );
		check( await page.$eval( '.logical-forms-entry-filter-more', ( node ) => ! node.open ), 'Clicking outside closes an open tool panel' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.type( '#entry-search', 'Ada' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1 && await page.$eval( rows, ( node ) => node.textContent.includes( 'Ada' ) ), 'Text values submit directly from Filters' );
		await go();
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.type( '#entry-search', 'grace@example.test' );
		await page.select( '#entry-field', '2' );
		await page.select( '#entry-compare', '=' );
		await submit( page, '#logical-forms-entry-filter-form button' );
		check( await count() === 1 && await page.$eval( rows, ( node ) => node.textContent.includes( 'Grace' ) ), 'Field-specific exact matching uses the same server query' );
		check( await page.$eval( '.logical-forms-entry-filter-count', ( node ) => node.textContent === '3' ), 'Closed Filters shows the number of active settings' );
		const exportUrl = new URL( await page.$eval( '.logical-forms-entry-navigation-tools > a', ( node ) => node.href ) );
		check( exportUrl.searchParams.get( 'form_id' ) === String( fixture.forms[ 0 ] ) && exportUrl.searchParams.get( 'search' ) === 'grace@example.test', 'Export shortcut carries the selected form and current search' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await submit( page, '.logical-forms-entry-reset' );
		check( await count() === 4, 'Reset returns to the selected form inbox' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.$eval( '#entry-size', ( node ) => { node.value = '2'; } );
		await submit( page, '#logical-forms-entry-filter-form button' );
		check( await count() === 2 && ( await page.$$( '.pagination-links' ) ).length === 2, 'Per-page setting enables matching top and bottom pagination' );
		await submit( page, '.tablenav.top .next-page' );
		check( new URL( page.url() ).searchParams.get( 'paged' ) === '2' && await count() === 2, 'Next page retains the selected form and page size' );
		check( await page.$eval( '.tablenav.top .paging-input', ( node ) => node.textContent === '2 of 2' ), 'Last page displays the current and total page numbers' );
		await submit( page, '.tablenav.bottom .first-page' );
		check( new URL( page.url() ).searchParams.get( 'paged' ) === '1', 'Bottom First page link returns to page one' );
		await go();
		await page.click( '.logical-forms-entry-columns > summary' );
		await page.$$eval( '[name="columns[]"]', ( nodes ) => nodes.forEach( ( node ) => { node.checked = [ '2', '4' ].includes( node.value ); } ) );
		await submit( page, '.logical-forms-entry-columns button' );
		check( await page.$( 'thead .column-field_4' ) && ! await page.$( 'thead .column-field_1' ), 'Save columns changes only this fixture user’s summary preferences' );
		await page.select( '.tablenav.top select', 'read' );
		await page.click( rows + ' [name="selected[]"]' );
		await submit( page, '.tablenav.top button' );
		check( await page.$( 'tbody tr.is-read' ), 'Top bulk Mark read still uses the protected native POST' );
		await page.select( '.tablenav.bottom select', 'unread' );
		await page.click( 'tbody tr.is-read [name="selected[]"]' );
		await submit( page, '.tablenav.bottom button' );
		check( ! await page.$( 'tbody tr.is-read' ), 'Bottom bulk Mark unread still uses the protected native POST' );
		await go( url + '&context=form' );
		check( await page.$( '.logical-forms-form-header' ) && await page.$( '.logical-forms-form-switcher' ), 'Form-context list retains the shared header form switcher' );
		check( await page.$eval( '.logical-forms-app > .logical-forms-header', ( node ) => getComputedStyle( node ).display === 'none' ), 'Form-context list also hides the generic header' );
		const contextualNavigation = await page.$$eval( '.logical-forms-form-header-tabs a', ( nodes ) => nodes.map( ( node ) => ( { text: node.textContent, href: node.href, current: node.getAttribute( 'aria-current' ) } ) ) );
		check( JSON.stringify( selectedNavigation ) === JSON.stringify( contextualNavigation ) && await page.$$eval( '[data-form-header]', ( nodes ) => nodes.length === 1 ), 'Both entry routes render the same links and exactly one shared form header' );
		check( await page.$eval( '.logical-forms-entry-content', ( node ) => Math.round( node.getBoundingClientRect().width ) === 1110 ), 'Contextual list uses the same centered width' );
		await go( url + '&entry_id=' + fixture.entries[ 0 ] );
		check( ! await page.$( 'body.logical-forms-entries-list-screen' ) && await page.$( '.logical-forms-entry-detail' ), 'Entry details retain their existing presentation scope' );
		await go( globalUrl );
		check( await page.$( 'thead .column-form' ) && ! await page.$( '.logical-forms-entry-columns' ), 'All-forms list keeps metadata columns and no field-specific tools' );
		check( ! await page.$( '[data-form-header]' ) && await page.$eval( '.logical-forms-app > .logical-forms-header', ( node ) => getComputedStyle( node ).display !== 'none' ), 'All forms retains only its generic product header' );
		check( ! await page.$( '.logical-forms-entry-form-picker button' ), 'Choose form is excluded from the active DOM when JavaScript is enabled' );
		await go( url + '&field=2&search=Ada&compare=contains&paged=2&per_page=1' );
		await page.click( '.logical-forms-form-switcher > summary' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ fixture.forms[ 1 ] }"]` ) ] );
		check( new URL( page.url() ).searchParams.size === 3 && new URL( page.url() ).searchParams.get( 'form_id' ) === String( fixture.forms[ 1 ] ), 'Header switch navigates immediately and clears prior field filters and pagination' );
		await go( globalUrl );
		check( await page.$( '#entry-form' ), 'All forms retains its global picker' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.select( '#entry-form', String( fixture.forms[ 0 ] ) ) ] );
		check( await count() === 4, 'Form chooser reloads the selected form list without a button' );
		await page.setViewport( { width: 390, height: 844 } );
		await go();
		check( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ), 'Narrow list has no horizontal page overflow' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		check( await page.$eval( '.logical-forms-entry-filter-more form', ( node ) => { const r = node.getBoundingClientRect(); return r.left >= 0 && r.right <= innerWidth; } ), 'Narrow Filters panel stays inside the viewport' );
		await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
		await page.setViewport( { width: 1440, height: 1000 } );
		await page.setJavaScriptEnabled( false );
		await go( globalUrl );
		check( await page.$eval( '.logical-forms-entry-form-picker button', ( node ) => node.getBoundingClientRect().height > 0 ), 'Choose form remains visible without JavaScript' );
		const previousUrl = page.url();
		await page.select( '#entry-form', String( fixture.forms[ 1 ] ) );
		check( page.url() === previousUrl, 'No-JS form selection waits for explicit submission' );
		await submit( page, '.logical-forms-entry-form-picker button' );
		check( new URL( page.url() ).searchParams.get( 'form_id' ) === String( fixture.forms[ 1 ] ), 'Choose form submits the selected form without JavaScript' );
		await go();
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.type( '#entry-search', 'grace@example.test' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'The Filters text input and GET controls work without JavaScript' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await submit( page, '.logical-forms-entry-reset' );
		check( await count() === 4, 'Native Filters and Reset work without JavaScript' );
		await page.click( '.logical-forms-entry-columns > summary' );
		await page.click( '[name="columns[]"][value="4"]' );
		await submit( page, '.logical-forms-entry-columns button' );
		check( ! await page.$( 'thead .column-field_4' ), 'Column preferences save without JavaScript' );
		check( errors.length === 0, 'No frontend script errors during list acceptance' );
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
