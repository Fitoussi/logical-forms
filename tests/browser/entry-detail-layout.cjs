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
	page.on( 'pageerror', ( error ) => {
		if ( ! error.message.includes( 'ViewTransition opt-in disabled' ) ) {
			errors.push( error.message );
		}
	} );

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
		check( await page.$$eval( '.logical-forms-entry-command-separator[aria-hidden=true]', ( dots ) => dots.length === 2 && dots.every( ( dot ) => dot.textContent === '·' ) ), 'Two decorative dots separate the three entry actions' );
		check( await page.$$eval( '.logical-forms-entry-management button[name=single]', ( buttons ) => {
			const firstTop = buttons[ 0 ].getBoundingClientRect().top;
			return buttons.length === 3 && buttons.every( ( button ) => Math.abs( button.getBoundingClientRect().top - firstTop ) < 1 );
		} ), 'The three entry actions fit on a single row at desktop width' );
		check( await page.$eval( '#logical-forms-entry-information', ( node ) => ! node.textContent.includes( 'Edit values' ) ), 'Entry details show only available actions' );
		check( await page.evaluate( () => {
			const details = document.querySelector( '#logical-forms-entry-information' );
			const labels = [ ...details.querySelectorAll( '.logical-forms-entry-information dt' ) ].map( ( label ) => label.textContent );
			const status = details.querySelector( '.logical-forms-entry-information dd:nth-of-type(2)' );
			return details.querySelector( '[data-entry-command]' ) && ! labels.includes( 'Form' ) && ! labels.includes( 'Last updated' ) && status.textContent === 'Inbox';
		} ), 'Entry details combine metadata and actions, show Inbox and omit the repeated form name and equal timestamp' );
		check( await page.evaluate( () => {
			const values = document.querySelector( '#logical-forms-entry-field_values' );
			const notifications = document.querySelector( '#logical-forms-entry-notifications' );
			return values.nextElementSibling === notifications && notifications.querySelector( '.logical-forms-entry-run-panel' )
				&& ! document.querySelector( '[name=operation][value=process]' );
		} ), 'Notifications are a separate card below the field values and contain only entry commands' );
		check( await page.$( '.logical-forms-entry-value' ) && ! await page.$( '.logical-forms-entry-value input, .logical-forms-entry-value textarea' ), 'Submitted values remain read-only' );
		check( ! await page.$( 'details.logical-forms-entry-empty-toggle' ) && await page.evaluate( () => {
			const title = document.querySelector( '#logical-forms-entry-field_values .postbox-header' );
			const toggle = document.querySelector( '.logical-forms-entry-empty-toggle' ).getBoundingClientRect();
			const checkbox = document.querySelector( '[data-show-empty]' ).getBoundingClientRect();
			const values = document.querySelector( '.logical-forms-entry-values' ).getBoundingClientRect();
			const firstLabel = document.querySelector( '.logical-forms-entry-value:not([data-empty-value]) > dt' );
			const band = firstLabel.getBoundingClientRect();
			const firstValue = firstLabel.nextElementSibling.getBoundingClientRect();
			return title.querySelector( 'h2' ).textContent === 'Field values' && getComputedStyle( title ).clipPath === 'inset(50%)'
				&& Math.abs( checkbox.top + checkbox.height / 2 - band.top - band.height / 2 ) < 1
				&& toggle.bottom <= firstValue.top && Math.abs( toggle.right - values.right + 12 ) < 1;
		} ), 'The checkbox centers in the first field band and the accessible heading remains' );
		check( await page.$$eval( '.logical-forms-entry-values > .logical-forms-entry-value', ( rows ) => rows.every( ( row ) => {
			const label = getComputedStyle( row.querySelector( ':scope > dt' ) );
			const value = getComputedStyle( row.querySelector( ':scope > dd' ) );
			return label.backgroundColor === 'rgb(247, 245, 240)' && label.fontWeight === '600'
				&& label.paddingInlineStart === value.paddingInlineStart && label.paddingInlineEnd === value.paddingInlineEnd;
		} ) ), 'Top-level fields use warm semibold bands and align their values below' );
		const emptyRowsHidden = () => page.$$eval( '[data-empty-value]', ( nodes ) => nodes.length > 0 && nodes.every( ( node ) => getComputedStyle( node ).display === 'none' ) );
		check( ! await page.$eval( '[data-show-empty]', ( checkbox ) => checkbox.checked ) && await emptyRowsHidden(), 'Empty fields are hidden by default' );
		await page.click( '[data-show-empty]' );
		check( await page.$$eval( '[data-empty-value]', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).display !== 'none' ) ), 'Checking Show empty fields reveals the empty rows' );
		await page.click( '[data-show-empty]' );
		check( await emptyRowsHidden(), 'Unchecking hides the empty rows again' );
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
		const csv = await page.$eval( '.logical-forms-entry-csv', async ( form ) => {
			const endpoint = form.getAttribute( 'action' );
			const data = new URLSearchParams( new FormData( form ) );
			const response = await fetch( endpoint, { method: 'POST', body: data } );
			const body = await response.text();
			data.set( '_wpnonce', 'invalid' );
			const denied = await fetch( endpoint, { method: 'POST', body: data } );
			const emails = body.match( /[a-z]+@example\.test/g ) || [];
			return { firstEntry: body.split( '\n' )[ 1 ]?.split( ',' )[ 0 ], emails, contentType: response.headers.get( 'content-type' ), status: response.status, denied: denied.status };
		} );
		check( csv.status === 200 && csv.contentType?.startsWith( 'text/csv' ) && csv.firstEntry === current.get( 'entry_id' )
			&& csv.emails.length === 1 && csv.denied === 403, 'The detail CSV contains the selected entry and rejects a forged nonce' );
		const detailUrl = page.url();
		const noteText = 'Follow up tomorrow.\n<em>Internal only</em>';
		await page.setJavaScriptEnabled( false );
		await page.setViewport( { width: 390, height: 950 } );
		await go( detailUrl );
		await page.type( '#logical-forms-entry-note', noteText );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-entry-note-form button' ) ] );
		check( await page.$eval( '.logical-forms-entry-note', ( note, expected ) => note.querySelector( '.logical-forms-entry-note-body' ).textContent === expected
			&& ! note.querySelector( 'em' ) && note.querySelector( 'strong' ).textContent && note.querySelector( '.logical-forms-entry-note-header span' ).textContent, noteText ), 'Mobile note submission works without JavaScript and escapes the saved text' );
		check( new URL( page.url() ).searchParams.get( 'search' ) === 'a', 'Adding a note preserves filtered entry navigation' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-entry-print-link' ) ] );
		check( await page.$eval( '.logical-forms-entry-print-sheet', ( sheet ) => ! sheet.textContent.includes( 'Internal only' ) ), 'Print preview omits private notes' );
		await go( detailUrl );
		check( await page.$eval( '.logical-forms-entry-note-delete', ( button ) => {
			const style = getComputedStyle( button );
			const danger = style.getPropertyValue( '--logical-forms-admin-danger' ).trim();
			return ! button.closest( 'details' ) && button.getBoundingClientRect().height > 0 && style.color === style.borderTopColor && danger !== '';
		} ), 'Delete note is a visible outlined button without a disclosure' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-entry-note-delete' ) ] );
		check( ! await page.$( '.logical-forms-entry-note' ), 'The Delete note button removes the selected note without JavaScript' );
		await page.setJavaScriptEnabled( true );
		await page.setViewport( { width: 1800, height: 1050 } );
		check( await page.evaluate( () => {
			const details = document.querySelector( '#logical-forms-entry-information' );
			const actions = document.querySelector( '#logical-forms-entry-actions' );
			const print = actions.querySelector( 'a.button' ).getBoundingClientRect();
			const download = actions.querySelector( 'form button.button' ).getBoundingClientRect();
			return details.nextElementSibling === actions && actions.querySelector( 'h2' ).textContent === 'Actions'
				&& Math.abs( print.top - download.top ) < 1 && print.right < download.left && print.height === download.height;
		} ), 'Print entry and Download CSV sit together as matching buttons in the Actions card' );
		const [ printResponse ] = await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( '.logical-forms-entry-print-link' ),
		] );
		const printUrl = new URL( page.url() );
		const printBack = new URL( await page.$eval( '.logical-forms-entry-print-controls a', ( link ) => link.href ) );
		check( printResponse.ok() && printResponse.headers()[ 'cache-control' ].includes( 'no-store' )
			&& printBack.searchParams.get( 'entry_id' ) === current.get( 'entry_id' ) && printBack.searchParams.get( 'search' ) === 'a'
			&& ! printBack.searchParams.has( 'print_entry' ), 'Private print preview returns to the same filtered entry' );
		check( await page.evaluate( ( entryId ) => document.querySelector( '.logical-forms-entry-print-sheet h1' ).textContent === 'Entries QA Contact'
			&& document.querySelector( '.logical-forms-entry-print-sheet header p' ).textContent === 'Entry #' + entryId
			&& document.querySelectorAll( '.logical-forms-entry-print-sheet header dt' ).length === 1
			&& document.querySelector( '.logical-forms-entry-print-sheet header dt' ).textContent === 'Submitted'
			&& ! document.querySelector( '#adminmenu, #wpadminbar, [data-entry-command], #logical-forms-entry-notifications' ), current.get( 'entry_id' ) ), 'Print preview contains the entry identity and dates without dashboard controls' );
		const emptyRows = () => page.$$eval( '[data-empty-value]', ( rows ) => rows.map( ( row ) => getComputedStyle( row ).display ) );
		check( ( await emptyRows() ).includes( 'none' ), 'Print preview hides empty fields initially' );
		await page.click( '[data-show-empty]' );
		check( ( await emptyRows() ).every( ( display ) => display !== 'none' ), 'Show empty values reveals the fields in print preview' );
		await page.click( '[data-show-empty]' );
		await page.evaluate( () => {
			window.print = () => document.body.setAttribute( 'data-printed', '' );
		} );
		await page.click( '[data-print-entry]' );
		check( await page.$( '[data-printed]' ), 'Print invokes the browser print dialog on demand' );
		await page.screenshot( { path: path.join( directory, 'print-preview.png' ), fullPage: true } );
		await page.emulateMediaType( 'print' );
		check( await page.$eval( '.logical-forms-entry-print-controls', ( node ) => getComputedStyle( node ).display === 'none' ), 'Print styles hide the preview controls' );
		await page.$eval( '.logical-forms-entry-value:nth-child(3) dd', ( node ) => {
			node.textContent = Array.from( { length: 135 }, ( _, index ) => 'Long response line ' + ( index + 1 ) ).join( '\n' );
		} );
		await page.pdf( { path: path.join( directory, 'entry-print.pdf' ), format: 'Letter', preferCSSPageSize: true } );
		await page.emulateMediaType( null );
		await page.setJavaScriptEnabled( false );
		await page.setViewport( { width: 390, height: 950 } );
		await go( printUrl.href );
		await page.click( '[data-show-empty]' );
		check( ( await emptyRows() ).every( ( display ) => display !== 'none' )
			&& await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'The empty-field toggle works without JavaScript on mobile' );
		await page.setJavaScriptEnabled( true );
		await page.setViewport( { width: 1800, height: 1050 } );
		const mismatched = new URL( printUrl );
		mismatched.searchParams.set( 'form_id', fixture.forms[ 1 ] );
		await go( mismatched.href );
		check( ! await page.$( '.logical-forms-entry-print-sheet' ), 'Print preview rejects a mismatched form and entry' );
		const guest = await ( browser.createBrowserContext?.() || browser.createIncognitoBrowserContext() );

		try {
			const restricted = await guest.newPage();
			await restricted.goto( printUrl.href, { waitUntil: 'domcontentloaded' } );
			check( new URL( restricted.url() ).pathname.endsWith( 'wp-login.php' ), 'Print preview requires a login' );
			await restricted.setCookie( ...fixture.cookies.subscriber );
			const denied = await restricted.goto( printUrl.href, { waitUntil: 'domcontentloaded' } );
			check( denied.status() === 403 && ! await restricted.$( '.logical-forms-entry-print-sheet' ), 'Print preview enforces the existing entry permissions' );
		} finally {
			await guest.close();
		}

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
				check( await page.evaluate( () => {
					const band = document.querySelector( '.logical-forms-entry-value:not([data-empty-value]) > dt' ).getBoundingClientRect();
					const checkbox = document.querySelector( '[data-show-empty]' ).getBoundingClientRect();
					return Math.abs( checkbox.top + checkbox.height / 2 - band.top - band.height / 2 ) < 1;
				} ), 'The larger mobile checkbox also centers in the first band' );
				await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
			}
		}
		await page.setJavaScriptEnabled( false );
		await go( url + '&per_page=1&entry_id=' + descending[ 0 ] );
		check( await emptyRowsHidden(), 'Empty fields are hidden by default without JavaScript' );
		await page.click( '[data-show-empty]' );
		check( ! await emptyRowsHidden(), 'Show empty fields also works without JavaScript' );
		await next( 'next' );
		check( await position() === 'Entry 2 of 4', 'Native Next validates navigation without JavaScript' );
		await next( 'previous' );
		check( await position() === 'Entry 1 of 4', 'Native Previous works without JavaScript' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '#logical-forms-entry-information button[value^="read:"]' ) ] );
		check( await page.$eval( '.logical-forms-entry-information', ( node ) => [ ...node.querySelectorAll( 'dt' ) ].some( ( label ) => label.textContent === 'Last updated' && label.nextElementSibling.textContent.trim() !== '' ) ), 'A native read-state change reveals the saved Last updated timestamp' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-entry-print-link' ) ] );
		check( await page.$$eval( '.logical-forms-entry-print-sheet header dt', ( labels ) => labels.some( ( label ) => label.textContent === 'Last updated' ) ), 'Print shows a distinct Last updated timestamp' );
		const maintenance = new URL( '/wp-admin/admin.php?page=logical-forms-tools&lforms_tab=maintenance', url );
		await go( maintenance.href );
		check( await page.$( 'input[name=command][value=process_pending_actions]' ), 'The native site queue command is available in Tools → Maintenance' );
		await page.$eval( 'form:has(input[name=command][value=process_pending_actions]) input[name=nonce]', ( node ) => { node.value = 'invalid'; } );
		const [ rejected ] = await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'form:has(input[name=command][value=process_pending_actions]) button' ),
		] );
		check( rejected.status() === 403, 'The maintenance command rejects a forged nonce before processing the queue' );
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
