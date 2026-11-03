/** Verify initial population, local settings and all three JS/no-JS workflows. */
const fs = require( 'node:fs' );
const { execFileSync } = require( 'node:child_process' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/prefill/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];
const browserErrors = [];

/** Record observable acceptance evidence without printing private user values. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Modify/export only recorded disposable fixtures through protected PHP APIs. */
function command( mode ) {
	execFileSync( 'bash', [
		'tools/wp-local', '--skip-plugins', '--skip-themes', '--user=1', 'eval',
		'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; try { require LFORMS_PATH . "tests/integration/prefill-fixtures.php"; } catch (Throwable $error) { echo $error->getMessage(); exit(1); }',
	], { env: { ...process.env, LFORMS_PREFILL_QA: mode }, stdio: 'pipe' } );
}

/** Address a field inside its own root, including repeated form copies. */
function field( id, part = '' ) {
	return '[name="logical_forms[fields][' + id + ']' + ( part ? '[' + part + ']' : '' ) + '"]';
}

/** Edit a native input while preserving the same input/change hooks as typing. */
async function edit( page, selector, value ) {
	await page.$eval( selector, ( input, next ) => {
		input.value = next;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}, value );
}

/** Read the server-rendered display number after either AJAX or native navigation. */
async function current( page ) {
	return page.$eval( 'form.logical-forms [name="logical_forms[page]"]', ( input ) => Number( input.value ) );
}

/** Click the current page's native navigation control and await its transport. */
async function turn( page, next, mode, javascript ) {
	const selector = 'section[data-logical-page]:not([hidden]) [data-page-' + ( next ? 'next' : 'previous' ) + ']';
	if ( ! javascript || mode === 'reload' ) {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	} else if ( mode === 'ajax' && next ) {
		await Promise.all( [
			page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ),
			page.click( selector ),
		] );
		await page.waitForFunction( () => ! document.querySelector( 'form.logical-forms' )?.hasAttribute( 'aria-busy' ) );
	} else {
		await page.click( selector );
	}
}

/** Exercise one complete browser flow and verify its stored values through PHP. */
async function flow( browser, mode, javascript ) {
	command( mode );
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	page.on( 'pageerror', ( error ) => browserErrors.push( error.message ) );
	await page.setJavaScriptEnabled( javascript );
	const url = new URL( fixture.urls.paged );
	for ( const [ key, value ] of Object.entries( {
		lf_topic: 'yes', lf_optional: 'from-url', lf_email: 'person@example.test',
		lf_date: '2028-02-29', lf_time: '13:30', lf_number: '3', lf_hidden: 'tracking',
	} ) ) url.searchParams.set( key, value );
	await page.goto( url.href, { waitUntil: 'networkidle0' } );
	const label = mode + '/' + ( javascript ? 'JS' : 'no-JS' );
	check( await page.$eval( field( 1 ), ( input ) => input.value ) === 'yes', label + ': initial URL population' );
	check( await page.$eval( field( 3 ), ( input ) => input.value ) === 'person@example.test', label + ': later-page Email is already mounted and populated' );
	check( await page.$eval( '[data-email-confirmation]', ( input ) => input.value ) === '', label + ': confirmation is not prefilled' );
	check( await current( page ) === 1, label + ': initial eligible page' );
	await edit( page, field( 2 ), '' );

	if ( mode === 'ajax' || mode === 'reload' || ! javascript ) {
		await edit( page, field( 1 ), 'already-used' );
		await turn( page, true, mode, javascript );
		check( await current( page ) === 1 && !! await page.$( '.logical-forms-field-error' ), label + ': PHP uniqueness runs before Next' );
		check( await page.$eval( field( 1 ), ( input ) => input.value ) === 'already-used', label + ': failed Next does not restore the original URL value' );
		await edit( page, field( 1 ), 'yes' );
		if ( javascript ) {
			check( await page.$eval( field( 3 ), ( input ) => input.value ) === '', label + ': revealing a conditionally cleared field does not reapply prefill' );
		}
		// A fresh GET is a new initial render; use it for the complete flow below.
		await page.goto( url.href, { waitUntil: 'networkidle0' } );
		await edit( page, field( 2 ), '' );
	}

	await turn( page, true, mode, javascript );
	check( await current( page ) === 2, label + ': prefilled gate permits the middle page' );
	check( await page.$eval( field( 2 ), ( input ) => input.value ) === '', label + ': Next preserves an intentionally cleared value' );
	const parts = await page.evaluate( () => ( {
		day: document.querySelector( '[data-temporal-part="day"]' ).value,
		month: document.querySelector( '[data-temporal-part="month"]' ).value,
		year: document.querySelector( '[data-temporal-part="year"]' ).value,
		hour: document.querySelector( '[data-temporal-part="hour"]' ).value,
		minute: document.querySelector( '[data-temporal-part="minute"]' ).value,
		period: document.querySelector( '[data-temporal-part="period"]' ).value,
	} ) );
	check( parts.day === '29' && parts.month === '2' && parts.year === '2028' && parts.hour === '1' && parts.minute === '30' && parts.period === 'PM', label + ': canonical values populate date parts and 12-hour time' );
	await edit( page, '[data-email-confirmation]', 'person@example.test' );
	await turn( page, true, mode, javascript );
	check( await current( page ) === 3, label + ': validated values reach the final page' );
	await turn( page, false, mode, javascript );
	check( await current( page ) === 2 && await page.$eval( field( 2 ), ( input ) => input.value ) === '', label + ': Previous retains cleared values' );
	await turn( page, true, mode, javascript );

	if ( ! javascript ) {
		await edit( page, field( 3 ), 'invalid' );
		await edit( page, field( 7 ), 'completed' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-actions button[type="submit"]' ) ] );
		check( await current( page ) === 2 && !! await page.$( '[data-error-page]' ), label + ': final PHP validation exposes an earlier-page error' );
		check( await page.$eval( field( 3 ), ( input ) => input.value ) === 'invalid' && await page.$eval( field( 2 ), ( input ) => input.value ) === '', label + ': cross-page error preserves raw invalid and blank values' );
		await edit( page, field( 3 ), 'person@example.test' );
		await turn( page, true, mode, javascript );
	}

	await edit( page, field( 7 ), 'completed' );
	const submit = '.logical-forms-actions button[type="submit"]';
	if ( javascript && mode === 'ajax' ) {
		await page.click( submit );
	} else {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( submit ) ] );
	}
	await page.waitForSelector( '.logical-forms-confirmation' );
	command( 'entries' );
	const entries = JSON.parse( fs.readFileSync( directory + 'entries.json' ) ).paged;
	const saved = entries[ entries.length - 1 ];
	check( saved[ '1' ] === 'yes' && saved[ '2' ] === '' && saved[ '3' ] === 'person@example.test' && saved[ '4' ] === '2028-02-29' && saved[ '5' ] === '13:30' && saved[ '6' ] === '3' && saved[ '8' ] === 'tracking', label + ': entry stores submitted canonical values, including blank and Hidden' );
	command( 'clear_submissions' );
	await context.close();
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		command( 'api' );
		check( true, 'Protected API validation, version checks and PHP render argument' );
		const context = await browser.createIncognitoBrowserContext();
		const page = await context.newPage();
		page.on( 'pageerror', ( error ) => browserErrors.push( error.message ) );
		await page.goto( fixture.urls.repeated + '?lf_repeat=url-attempt', { waitUntil: 'networkidle0' } );
		await page.waitForSelector( '.ts-wrapper' );
		const copies = await page.$$eval( 'form.logical-forms', ( roots ) => roots.map( ( root ) => ( {
			text: root.querySelector( '[name="logical_forms[fields][1]"]' ).value,
			choice: root.querySelector( '[name="logical_forms[fields][2]"]' ).value,
			multi: root.querySelector( 'select[multiple]' ).tomselect.getValue(),
			name: root.querySelector( '[data-name-input="first"]' ).value,
			number: root.querySelector( '[type="number"]' ).value,
		} ) ) );
		check( copies.length === 2 && copies[0].text === 'first' && copies[1].text === 'second', 'Repeated shortcodes retain independent embed values over URL values' );
		check( copies[0].choice === 'second' && copies[1].choice === 'third' && copies[0].multi.join( ',' ) === 'first,third', 'Encoded shortcode array keys populate enhanced choices' );
		check( copies[0].name === 'Ada' && copies[1].name === 'Grace', 'Encoded shortcode maps populate independent Name inputs' );
		const reset = await page.evaluate( async () => {
			const root = document.querySelector( 'form.logical-forms' );
			const number = root.querySelector( 'input[type="number"]' );
			number.value = '4';
			const mismatch = number.validity.stepMismatch;
			number.value = '7';
			root.reset();
			await new Promise( ( resolve ) => setTimeout( resolve, 30 ) );
			const time = root.querySelector( '[data-temporal-type="time"]' );
			const clock = time.value ?? [ time.querySelector( '[data-temporal-part="hour"]' ).value, time.querySelector( '[data-temporal-part="minute"]' ).value ].join( ':' );
			return { mismatch, value: number.value, date: root.querySelector( '[data-temporal-type="date"]' ).value, time: clock };
		} );
		check( reset.mismatch && reset.value === '3' && reset.date === '2028-02-29' && reset.time === '13:30', 'Reset restores this render’s prefill while preserving Number step base' );
		await page.goto( fixture.urls.user + '?lf_private=untrusted', { waitUntil: 'networkidle0' } );
		check( await page.$eval( field( 1 ), ( input ) => input.value ) === '' && ! await page.$( field( 3 ) ), 'Logged-out user source falls back and Internal field stays omitted' );
		await page.setCookie( ...fixture.cookies );
		await page.goto( fixture.urls.user.replace( 'http:', 'https:' ), { waitUntil: 'networkidle0' } );
		check( await page.$eval( field( 1 ), ( input ) => input.value ) === fixture.user_email, 'Authenticated current-user source uses the viewing visitor' );

		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms.paged, { waitUntil: 'networkidle0' } );
		await page.click( '[data-drag-key="1"]' );
		await page.$eval( '[data-setting-group="advanced"]', ( group ) => group.open = true );
		let refreshes = 0;
		page.on( 'request', ( request ) => { if ( request.url().includes( '/wp-json/logical-forms/' ) ) refreshes++; } );
		await page.select( '[data-setting-key="prefill_source"]', 'current_user' );
		check( await page.$eval( '[data-prefill-setting="prefill_parameter"]', ( node ) => node.hidden ) && ! await page.$eval( '[data-prefill-setting="prefill_user_property"]', ( node ) => node.hidden ), 'Builder switches PHP-rendered source controls locally' );
		await page.select( '[data-setting-key="prefill_source"]', 'parameter' );
		check( ! await page.$eval( '[data-prefill-setting="prefill_parameter"]', ( node ) => node.hidden ) && refreshes === 0, 'Dormant binding survives local source changes without REST refreshes' );
		await page.setViewport( { width: 1400, height: 1000 } );
		fs.mkdirSync( 'artifacts/prefill', { recursive: true } );
		await page.screenshot( { path: 'artifacts/prefill/builder.png', fullPage: true } );
		await context.close();

		for ( const mode of [ 'ajax', 'reload', 'js' ] ) {
			await flow( browser, mode, true );
			await flow( browser, mode, false );
		}
		check( browserErrors.length === 0, 'No JavaScript runtime errors in the acceptance flows' );
		fs.writeFileSync( 'artifacts/prefill/browser.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
