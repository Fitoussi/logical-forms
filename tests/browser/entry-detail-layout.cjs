/**
 * Verify entry detail presentation and native navigation using disposable fixtures.
 * Run entries-admin-fixtures setup/cookies first and cleanup after acceptance.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const directory = path.join( root, '.cache/entry-detail-surface' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const checks = [];
const errors = [];

/** Record observable acceptance without logging saved field values or credentials. */
function check( condition, message ) {
	assert.ok( condition, message );
	checks.push( message );
	console.log( 'PASS ' + message );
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
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1800, height: 1050 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	/** Load a native route and dismiss only the unrelated WordPress onboarding overlay. */
	async function go( target ) {
		await page.goto( target, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Read the prepared list order used to check detail navigation independently. */
	async function ids( target ) {
		await go( target );
		return page.$$eval( 'tbody tr[data-entry-id]', ( nodes ) => nodes.map( ( node ) => Number( node.dataset.entryId ) ) );
	}

	/** Follow the native detail link, including when JavaScript is disabled. */
	async function next( direction ) {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-entry-step.is-' + direction + '[href]' ) ] );
	}

	/** Return the localized fixture's entry position text. */
	async function position() {
		return page.$eval( '.logical-forms-entry-position', ( node ) => node.textContent );
	}

	try {
		const descending = await ids( url );
		check( descending.length === 4, 'Fixture list supplies four entries in its existing order' );
		await go( url + '&entry_id=' + descending[ 0 ] );
		check( await page.$( 'body.logical-forms-entries-detail-screen .logical-forms-entry-detail' ), 'Details opt into their own presentation scope' );
		check( await page.$eval( '.logical-forms-entry-content', ( node ) => Math.round( node.getBoundingClientRect().width ) === 1110 ), 'Details match the Forms and Entries 1110px width' );
		check( await page.evaluate( () => Math.abs( document.querySelector( '.logical-forms-form-header-brand' ).getBoundingClientRect().left - document.querySelector( '.logical-forms-entry-back' ).getBoundingClientRect().left ) < 1 ), 'Detail content aligns with the shared form header' );
		check( await page.evaluate( () => {
			const title = document.querySelector( '.logical-forms-entry-title-row h2' ).getBoundingClientRect();
			const navigation = document.querySelector( '.logical-forms-entry-pagination' ).getBoundingClientRect();
			const row = document.querySelector( '.logical-forms-entry-title-row' ).getBoundingClientRect();
			return title.right < navigation.left && Math.abs( title.top + title.height / 2 - navigation.top - navigation.height / 2 ) < 1 && Math.abs( navigation.right - row.right ) < 1;
		} ), 'Entry navigation aligns with the title at the far right' );
		check( await page.evaluate( () => getComputedStyle( document.body ).backgroundColor === 'rgb(247, 247, 244)' && [ ...document.querySelectorAll( '.postbox' ) ].every( ( node ) => {
			const style = getComputedStyle( node );
			return style.backgroundColor === 'rgb(255, 255, 255)' && style.borderTopColor === 'rgb(222, 219, 211)' && style.borderRadius === '4px';
		} ) ), 'Details use the approved pale canvas, white panels and warm 4px borders' );
		check( await page.$$eval( '.logical-forms-entry-detail button.button', ( nodes ) => nodes.filter( ( node ) => node.getBoundingClientRect().height > 0 ).every( ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ) ), 'Visible standard buttons use the matching 38px and 4px controls' );
		check( await page.$$eval( '.postbox .hndle', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).marginBlockStart === '0px' && getComputedStyle( node ).marginBlockEnd === '0px' ) ), 'Panel titles have no inherited heading margins' );
		check( await page.$eval( '.logical-forms-entry-detail [data-entry-command]', ( node ) => getComputedStyle( node ).display === 'flex' && node.querySelectorAll( 'button[name=single]' ).length === 3 ), 'Management keeps the existing protected direct actions in a compact row' );
		check( await page.$( '.logical-forms-entry-value' ) && ! await page.$( '.logical-forms-entry-value input, .logical-forms-entry-value textarea' ), 'Submitted values remain read-only' );
		check( ! await page.$( 'details.logical-forms-entry-empty-toggle' ) && await page.evaluate( () => {
			const title = document.querySelector( '#logical-forms-entry-field_values .postbox-header' ).getBoundingClientRect();
			const toggle = document.querySelector( '.logical-forms-entry-empty-toggle' ).getBoundingClientRect();
			const values = document.querySelector( '.logical-forms-entry-values' ).getBoundingClientRect();
			return title.right < toggle.left && Math.abs( title.top + title.height / 2 - toggle.top - toggle.height / 2 ) < 1 && Math.abs( toggle.right - values.right ) < 1;
		} ), 'Hide empty values sits beside the panel title at the far right without a disclosure' );
		await page.click( '[data-hide-empty]' );
		check( await page.$$eval( '[data-empty-value]', ( nodes ) => nodes.length > 0 && nodes.every( ( node ) => node.hidden ) ), 'Title-row checkbox hides empty values using the existing local handler' );
		await page.click( '[data-hide-empty]' );
		check( await page.$$eval( '[data-empty-value]', ( nodes ) => nodes.every( ( node ) => ! node.hidden ) ), 'Unchecking restores empty values without changing saved content' );
		check( await position() === 'Entry 1 of 4' && await page.$( '.is-previous[aria-disabled=true]' ) && await page.$( 'a.is-next[aria-label="Next entry"]' ), 'First entry reports its position and disables only Previous' );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ), fullPage: true } );
		await next( 'next' );
		check( new URL( page.url() ).searchParams.get( 'entry_id' ) === String( descending[ 1 ] ) && await position() === 'Entry 2 of 4', 'Next follows the current list order' );
		check( await page.$( 'a.is-previous[aria-label="Previous entry"]' ) && await page.$( 'a.is-next' ), 'Middle entries provide both named navigation links' );
		await page.focus( 'a.is-previous' );
		check( await page.$eval( 'a.is-previous', ( node ) => document.activeElement === node && getComputedStyle( node ).outlineStyle === 'solid' ), 'Navigation exposes a visible keyboard focus indicator' );
		await go( url + '&entry_id=' + descending[ 3 ] );
		check( await position() === 'Entry 4 of 4' && await page.$( '.is-next[aria-disabled=true]' ) && ! await page.$( 'a.is-next' ), 'Last entry reports its position and disables Next' );

		await go( url + '&per_page=1&entry_id=' + descending[ 0 ] );
		await next( 'next' );
		check( new URL( page.url() ).searchParams.get( 'paged' ) === '2' && await position() === 'Entry 2 of 4', 'Next crosses a list-page boundary with the correct position' );
		await next( 'previous' );
		check( new URL( page.url() ).searchParams.get( 'paged' ) === '1' && await position() === 'Entry 1 of 4', 'Previous crosses back without losing pagination' );
		await go( url + '&per_page=1&paged=4&entry_id=' + descending[ 3 ] );
		await next( 'previous' );
		check( new URL( page.url() ).searchParams.get( 'paged' ) === '3' && await position() === 'Entry 3 of 4', 'Previous from the final list page chooses its last neighbor' );

		const ascending = await ids( url + '&orderby=id&order=ASC' );
		await go( url + '&orderby=id&order=ASC&entry_id=' + ascending[ 0 ] );
		await next( 'next' );
		check( new URL( page.url() ).searchParams.get( 'entry_id' ) === String( ascending[ 1 ] ) && new URL( page.url() ).searchParams.get( 'order' ) === 'ASC', 'Navigation preserves ascending sort order' );
		const filteredUrl = url + '&context=form&field=1&compare=contains&search=a';
		const filtered = await ids( filteredUrl );
		check( filtered.length > 1 && filtered.length < 4, 'Filtered fixture gives a smaller independent navigation set' );
		await go( filteredUrl + '&entry_id=' + filtered[ 0 ] );
		await next( 'next' );
		const current = new URL( page.url() ).searchParams;
		check( current.get( 'entry_id' ) === String( filtered[ 1 ] ) && current.get( 'context' ) === 'form' && current.get( 'field' ) === '1' && current.get( 'search' ) === 'a' && current.get( 'compare' ) === 'contains', 'Navigation keeps form, context and field filters together' );
		check( await position() === 'Entry 2 of ' + filtered.length, 'Position counts only the filtered results' );
		const back = new URL( await page.$eval( '.logical-forms-entry-back', ( node ) => node.href ) );
		check( back.searchParams.get( 'search' ) === 'a' && ! back.searchParams.has( 'entry_id' ), 'Back to entries returns to the same filtered list' );
		const single = await ids( url + '&field=1&search=Grace' );
		await go( url + '&field=1&search=Grace&entry_id=' + single[ 0 ] );
		check( await position() === 'Entry 1 of 1' && await page.$$eval( '.logical-forms-entry-step[aria-disabled=true]', ( nodes ) => nodes.length === 2 ), 'A single matching entry has no active neighbor links' );
		await go( url + '&field=1&search=Grace&entry_id=' + descending.find( ( id ) => id !== single[ 0 ] ) );
		check( ! await page.$( '.logical-forms-entry-pagination' ), 'An entry outside the filtered result has no misleading position or neighbor' );

		for ( const width of [ 1280, 1024, 768, 390 ] ) {
			await page.setViewport( { width, height: 950 } );
			await go( url + '&entry_id=' + descending[ 0 ] );
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth && document.querySelectorAll( '[data-form-header]' ).length === 1 ), 'Details and shared header fit ' + width + 'px' );
			if ( width === 390 ) {
				await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
			}
		}
		await page.setJavaScriptEnabled( false );
		await go( url + '&per_page=1&entry_id=' + descending[ 0 ] );
		await next( 'next' );
		check( await position() === 'Entry 2 of 4', 'Native Next validates navigation without JavaScript' );
		await next( 'previous' );
		check( await position() === 'Entry 1 of 4', 'Native Previous works without JavaScript' );
		check( errors.length === 0, 'No product JavaScript errors during detail acceptance' );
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
