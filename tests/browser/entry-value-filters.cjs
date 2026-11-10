/** Field-aware native Entries filtering with disposable entries-admin fixtures. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const directory = path.join( root, '.cache/entry-value-filters' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const checks = [];
const errors = [];

/** Record observable acceptance without printing fixture session credentials. */
function check( value, message ) {
	assert.ok( value, message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Submit native GET forms and wait for the rendered results. */
async function submit( page, selector ) {
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const base = fixture.url.replace( /^http:/, 'https:' ).split( '&form_id=' )[ 0 ];
	const url = base + '&form_id=' + fixture.value_filter_form;
	let failure;
	let requests = 0;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1440, height: 1000 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'request', ( request ) => {
		if ( request.url().includes( 'logical-forms' ) && [ 'fetch', 'xhr', 'document' ].includes( request.resourceType() ) ) {
			requests++;
		}
	} );

	/** Reload the disposable form and suppress only unrelated WordPress onboarding. */
	async function go( suffix = '' ) {
		await page.goto( url + suffix, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Count actual entry rows, excluding the native empty-results row. */
	async function count() {
		return ( await page.$$( 'tbody tr[data-entry-id]' ) ).length;
	}

	try {
		await go();
		check( await count() === 3, 'Disposable choice form has three entries' );
		check( ! await page.$( '.logical-forms-entry-search' ), 'Search exists exclusively inside Filters' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		check( await page.$eval( '#entry-search', ( node ) => node.form.id === 'logical-forms-entry-filter-form' ), 'Value input belongs directly to the native filter form' );
		const before = requests;
		await page.select( '#entry-field', '1' );
		await page.select( '#entry-compare', '=' );
		check( requests === before, 'Field and match changes update locally without REST or page navigation' );
		check( await page.$eval( '#entry-choice', ( node ) => ! node.disabled && node.options[ 1 ].textContent === 'Blue & Gold' && node.options[ 1 ].value === 'value:blue-code' ), 'Equals offers current labels with their stored values' );
		check( await page.$eval( '[data-entry-text-control]', ( node ) => node.hidden ), 'Manual text is hidden for a normal choice selection' );
		await page.select( '#entry-choice', 'value:blue-code' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1 && new URL( page.url() ).searchParams.get( 'search' ) === 'blue-code', 'Selected label filters by its saved identity' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		check( await page.$eval( '#entry-choice', ( node ) => node.value === 'value:blue-code' ), 'Current choice remains selected after PHP rendering and JS initialization' );
		await page.select( '#entry-choice', 'value:0' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'The zero-valued choice applies an actual filter' );
		const exportUrl = new URL( await page.$eval( '.logical-forms-entry-navigation-tools > a', ( node ) => node.href ) );
		check( exportUrl.searchParams.get( 'search' ) === '0' && ! exportUrl.searchParams.has( 'search_choice' ), 'Export keeps the canonical zero filter without UI-only parameters' );
		await go( '&field=1&compare=%3D&search=retired-code' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		check( await page.$eval( '#entry-choice', ( node ) => node.value === 'custom' ), 'Removed historical values reopen as Custom value' );
		check( await page.$eval( '#entry-search', ( node ) => node.value === 'retired-code' ) && await count() === 1, 'Historical values remain editable and searchable' );
		await page.$eval( '#entry-search', ( node ) => { node.value = 'blue'; } );
		await page.select( '#entry-compare', 'starts_with' );
		check( await page.$eval( '#entry-choice', ( node ) => node.disabled ) && await page.$eval( '[data-entry-text-control]', ( node ) => ! node.hidden ), 'Starts with uses text and disables the choice adapter' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'Starts with searches saved values through the existing API' );
		await go();
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.select( '#entry-field', '6' );
		await page.select( '#entry-compare', '=' );
		check( await page.$eval( '#entry-choice', ( node ) => node.disabled ), 'Text fields keep the manual value control for Equals' );
		await page.$eval( '#entry-search', ( node ) => { node.value = 'Blue text'; } );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'Text-field Equals retains native query semantics' );

		for ( const [ field, value, expected ] of [ [ '2', 'blue-code', 2 ], [ '3', 'blue-code', 2 ], [ '4', 'blue-code', 2 ], [ '5', 'custom', 1 ] ] ) {
			await go();
			await page.click( '.logical-forms-entry-filter-more > summary' );
			await page.select( '#entry-field', field );
			await page.select( '#entry-compare', '=' );
			await page.select( '#entry-choice', 'value:' + value );
			await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
			check( await count() === expected, 'Selection provider ' + field + ' matches one selected stored value' );
		}

		await go();
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.select( '#entry-field', '1' );
		await page.select( '#entry-compare', '=' );
		await page.select( '#entry-choice', 'custom' );
		await page.type( '#entry-search', 'retired-code' );
		await page.screenshot( { path: path.join( directory, 'custom-desktop.png' ) } );
		await page.setViewport( { width: 390, height: 844 } );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Choice and custom controls fit a narrow viewport' );
		await page.screenshot( { path: path.join( directory, 'custom-mobile.png' ), fullPage: true } );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'Custom values submit from the narrow layout' );

		await page.setJavaScriptEnabled( false );
		await page.setViewport( { width: 1440, height: 1050 } );
		await go();
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.select( '#entry-field', '1' );
		await page.select( '#entry-compare', '=' );
		await submit( page, '[name=refresh_filters]' );
		check( await page.$eval( '.logical-forms-entry-filter-more', ( node ) => node.open ), 'No-JS Update controls returns with the filter panel open' );
		check( await page.$eval( '#entry-choice', ( node ) => ! node.disabled && node.options.length === 7 ), 'PHP supplies current choice options without JavaScript' );
		await page.select( '#entry-choice', 'value:0' );
		await page.type( '#entry-search', 'ignored custom text' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'No-JS selected choice overrides stale custom text and supports zero' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.select( '#entry-choice', 'custom' );
		await page.$eval( '#entry-search', ( node ) => { node.value = 'retired-code'; } );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'No-JS Custom value searches removed historical choices' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.select( '#entry-field', '3' );
		await submit( page, '[name=refresh_filters]' );
		check( await page.$eval( '[name=choice_field]', ( node ) => node.value === '3' ), 'No-JS field changes refresh the owning choice field' );
		await page.select( '#entry-choice', 'value:blue-code' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 2, 'No-JS checkbox Equals matches membership within multiple selections' );
		await go( '&field=6&compare=contains' );
		await page.click( '.logical-forms-entry-filter-more > summary' );
		await page.type( '#entry-search', 'Blue' );
		await submit( page, '#logical-forms-entry-filter-form button:not([name])' );
		check( await count() === 1, 'No-JS plain text filtering remains supported' );
		check( errors.length === 0, 'No product JavaScript errors during field-aware filtering' );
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
