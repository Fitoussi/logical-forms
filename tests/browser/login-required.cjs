/** Exercise real WordPress cookies across all navigation modes and no-JS POST. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/login-required/fixture.json' ) );
const checks = [];
const errors = [];
const directory = 'artifacts/login-required';
fs.mkdirSync( directory, { recursive: true } );
const file = directory + '/test.png';
fs.writeFileSync( file, Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aBZkAAAAASUVORK5CYII=', 'base64' ) );

/** Record observable outcomes without storing visitor credentials. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Match the configured AJAX, native or local page transition. */
async function next( page, mode, javascript ) {
	const selector = '[data-logical-page]:not([hidden]) [data-page-next]';
	if ( ! javascript || mode === 'reload' ) {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	} else if ( mode === 'ajax' ) {
		await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ), page.click( selector ) ] );
		await page.waitForFunction( () => ! document.querySelector( 'form.logical-forms' ).hasAttribute( 'aria-busy' ) );
	} else {
		await page.click( selector );
	}
}

/** Submit only through the visible final button. */
async function submit( page, mode, javascript ) {
	const selector = '.logical-forms-actions button[type=submit]';
	if ( javascript && mode === 'ajax' ) {
		await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ), page.click( selector ) ] );
	} else {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	}
}

/** A subscriber needs no administrative capability to fill and submit a form. */
async function authenticated( browser, mode, javascript ) {
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.setJavaScriptEnabled( javascript );
	await page.setCookie( ...fixture.cookies.subscriber );
	await page.goto( fixture.urls[ mode ], { waitUntil: 'networkidle0' } );
	const label = mode + '/' + ( javascript ? 'JS' : 'no-JS' );
	check( !! await page.$( 'form.logical-forms' ), label + ': subscriber sees controls' );
	await page.type( '[name="logical_forms[fields][1]"]', label );
	const chooser = await page.$( '[data-upload-input]' );
	await chooser.uploadFile( file );
	if ( javascript ) {
		await page.waitForSelector( '[name="logical_forms[uploads][2][]"]' );
		check( !! await page.$( '[name="logical_forms[uploads][2][]"]' ), label + ': authenticated REST upload staged' );
	}
	await next( page, mode, javascript );
	check( await page.$eval( '[name="logical_forms[page]"]', ( input ) => input.value ) === '2', label + ': Next reaches second page' );
	check( !! await page.$( '[name="logical_forms[uploads][2][]"]' ), label + ': staged upload survives Next' );
	await page.type( '[name="logical_forms[fields][3]"]', 'Finished' );
	await submit( page, mode, javascript );
	await page.waitForSelector( '.logical-forms-confirmation' );
	check( !! await page.$( '.logical-forms-confirmation' ), label + ': authenticated final submission accepted' );
	await context.close();
}

/** Removing only this test browser's auth cookies simulates session loss. */
async function expired( browser, mode, javascript ) {
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	await page.setJavaScriptEnabled( javascript );
	await page.setCookie( ...fixture.cookies.subscriber );
	await page.goto( fixture.urls[ mode ], { waitUntil: 'networkidle0' } );
	await page.type( '[name="logical_forms[fields][1]"]', 'expired' );
	await page.deleteCookie( ...fixture.cookies.subscriber.map( ( cookie ) => ( { name: cookie.name, domain: cookie.domain, path: cookie.path } ) ) );
	const label = mode + '/' + ( javascript ? 'JS' : 'no-JS' );
	if ( javascript && mode === 'ajax' ) {
		const response = page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' );
		await page.click( '[data-logical-page]:not([hidden]) [data-page-next]' );
		check( ( await response ).status() === 403, label + ': expired session cannot pass server Next' );
		const upload = await page.$( '[data-upload-input]' );
		const denied = page.waitForResponse( ( response ) => response.url().includes( '/uploads' ) && response.request().method() === 'POST' );
		await upload.uploadFile( file );
		check( ( await denied ).status() === 403, label + ': expired session cannot upload' );
	} else if ( javascript && mode === 'js' ) {
		await next( page, mode, javascript );
		check( await page.$eval( '[name="logical_forms[page]"]', ( input ) => input.value ) === '2', label + ': local navigation stays local' );
		await submit( page, mode, javascript );
		check( !! await page.$( '.logical-forms-login-required' ), label + ': final PHP submission requires login' );
	} else {
		await next( page, mode, javascript );
		check( !! await page.$( '.logical-forms-login-required' ) && ! await page.$( 'form.logical-forms' ), label + ': native Next replaces expired form with login notice' );
	}
	await page.goto( fixture.urls[ mode ], { waitUntil: 'networkidle0' } );
	check( !! await page.$( '.logical-forms-login-required a' ), label + ': fresh visit offers login' );
	await context.close();
}

/** Check session loss after Next, immediately before final acceptance. */
async function expiredFinal( browser, mode, javascript ) {
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	await page.setJavaScriptEnabled( javascript );
	await page.setCookie( ...fixture.cookies.subscriber );
	await page.goto( fixture.urls[ mode ], { waitUntil: 'networkidle0' } );
	await next( page, mode, javascript );
	await page.type( '[name="logical_forms[fields][3]"]', 'Expired before final submission' );
	await page.deleteCookie( ...fixture.cookies.subscriber.map( ( cookie ) => ( { name: cookie.name, domain: cookie.domain, path: cookie.path } ) ) );
	const label = mode + '/' + ( javascript ? 'JS' : 'no-JS' );
	if ( javascript && mode === 'ajax' ) {
		const response = page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' );
		await page.click( '.logical-forms-actions button[type=submit]' );
		check( ( await response ).status() === 403, label + ': expired final request denied' );
		check( ! await page.$( '.logical-forms-confirmation' ), label + ': expired final request has no success response' );
	} else {
		await submit( page, mode, javascript );
		check( !! await page.$( '.logical-forms-login-required' ) && ! await page.$( '.logical-forms-confirmation' ), label + ': expired final POST requires login' );
	}
	await context.close();
}

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, ignoreHTTPSErrors: true } );
	try {
		if ( process.argv.includes( '--final-only' ) ) {
			for ( const mode of [ 'ajax', 'reload', 'js' ] ) {
				for ( const javascript of [ true, false ] ) await expiredFinal( browser, mode, javascript );
			}
			fs.writeFileSync( directory + '/final-expiry.json', JSON.stringify( checks, null, 2 ) );
			return;
		}

		const guest = await browser.createIncognitoBrowserContext();
		const page = await guest.newPage();
		for ( const javascript of [ true, false ] ) {
			await page.setJavaScriptEnabled( javascript );
			for ( const mode of [ 'ajax', 'reload', 'js' ] ) {
				const response = await page.goto( fixture.urls[ mode ] + '?campaign=login', { waitUntil: 'networkidle0' } );
				check( !! await page.$( '.logical-forms-login-required' ) && ! await page.$( 'form.logical-forms' ), mode + '/' + javascript + ': guest receives no form or credentials' );
				check( /no-cache|no-store/.test( response.headers()['cache-control'] || '' ), mode + '/' + javascript + ': restricted notice is not cacheable' );
				check( await page.$eval( '.logical-forms-login-required a', ( a ) => new URL( a.href ).searchParams.get( 'redirect_to' ).includes( '?campaign=login' ) ), mode + '/' + javascript + ': login preserves local page query' );
			}
		}
		await page.screenshot( { path: directory + '/logged-out.png', fullPage: true } );
		await page.setJavaScriptEnabled( true );
		await page.goto( fixture.urls.public, { waitUntil: 'networkidle0' } );
		check( !! await page.$( 'form.logical-forms' ), 'Unrestricted form remains public' );
		await guest.close();
		for ( const mode of [ 'ajax', 'reload', 'js' ] ) {
			for ( const javascript of [ true, false ] ) {
				await authenticated( browser, mode, javascript );
				await expired( browser, mode, javascript );
				await expiredFinal( browser, mode, javascript );
			}
		}
		const admin = await browser.newPage();
		admin.on( 'dialog', ( dialog ) => dialog.accept() );
		await admin.setViewport( { width: 1440, height: 1100 } );
		await admin.setCookie( ...fixture.cookies.admin );
		const url = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms.public + '&view=settings';
		await admin.goto( url, { waitUntil: 'networkidle0' } );
		await admin.click( '[name="settings[require_login]"][type=checkbox]' );
		await admin.$eval( '[name="settings[login_message]"]', ( input ) => { input.value = 'Sign in to continue.'; input.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } );
		await Promise.all( [ admin.waitForNavigation( { waitUntil: 'networkidle0' } ), admin.click( '[data-general-settings] button[type=submit]' ) ] );
		check( await admin.$eval( '[name="settings[require_login]"][type=checkbox]', ( input ) => input.checked ), 'Native General Settings save persists Require login' );
		check( await admin.$eval( '[name="settings[login_message]"]', ( input ) => input.value ) === 'Sign in to continue.', 'Native General Settings save persists message' );
		await admin.$eval( '[name="settings[require_login]"][type=checkbox]', ( input ) => input.scrollIntoView( { block: 'center' } ) );
		await admin.screenshot( { path: directory + '/settings.png', fullPage: true } );
		await admin.close();
		const finalGuest = await browser.createIncognitoBrowserContext();
		const finalPage = await finalGuest.newPage();
		await finalPage.goto( fixture.urls.public, { waitUntil: 'networkidle0' } );
		check( await finalPage.$eval( '.logical-forms-login-required', ( notice ) => notice.textContent.includes( 'Sign in to continue.' ) ), 'Saved access setting applies to the actual frontend' );
		await finalGuest.close();
		check( errors.length === 0, 'No browser runtime exceptions' );
		fs.writeFileSync( directory + '/checks.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => { console.error( error.stack ); process.exitCode = 1; } );
