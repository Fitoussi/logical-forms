/** Exercise official dummy widgets, all three submission modes and fail-closed fallbacks. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/captcha/fixture.json' ) );
let checks = 0;

/** Fail on an observable acceptance mismatch. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks++;
	console.log( 'PASS ' + message );
}

/** Use the actual Next button and wait for the selected transport. */
async function next( page, mode ) {
	const click = () => page.click( '[data-logical-page]:not([hidden]) [data-page-next]' );
	if ( mode === 'reload' ) {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), click() ] );
	} else if ( mode === 'ajax' ) {
		await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ), click() ] );
		await page.waitForFunction( () => ! document.querySelector( 'form.logical-forms' ).hasAttribute( 'aria-busy' ) );
	} else {
		await click();
	}
	await page.waitForFunction( () => document.querySelector( '[name="logical_forms[page]"]' ).value === '2' );
}

/** Submit through the visible public form, not a test-only bypass. */
async function submit( page, mode ) {
	const click = () => page.click( '.logical-forms-actions button[type=submit]' );
	if ( mode === 'ajax' ) {
		await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ), click() ] );
	} else {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), click() ] );
	}
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		ignoreHTTPSErrors: true,
		args: [ '--no-sandbox' ],
	} );
	fs.mkdirSync( 'artifacts/captcha', { recursive: true } );
	try {
		for ( const mode of [ 'ajax', 'reload', 'js' ] ) {
			const context = await browser.createIncognitoBrowserContext();
			const page = await context.newPage();
			const errors = [];
			let submissions = 0;
			let providerLoads = 0;
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );
			page.on( 'request', ( request ) => {
				if ( request.url().includes( '/submissions' ) && request.method() === 'POST' ) submissions++;
				if ( request.url().includes( '/turnstile/v0/api.js' ) ) providerLoads++;
			} );
			await page.setViewport( { width: 1365, height: 1000 } );
			await page.goto( fixture.urls[ mode ], { waitUntil: 'networkidle0' } );
			check( ! await page.$( '[data-captcha-widget] iframe' ), mode + ': final-page widget waits until page is visible' );
			await page.type( '[name="logical_forms[fields][1]"]', 'CAPTCHA browser ' + mode );
			await next( page, mode );
			await page.waitForFunction( () => !! document.querySelector( '[data-captcha-token]' ).value, { timeout: 30000 } );
			check( await page.$eval( '[data-captcha-token]', ( input ) => input.value ) === 'XXXX.DUMMY.TOKEN.XXXX', mode + ': real Cloudflare dummy widget completed' );
			check( providerLoads === 1, mode + ': provider script loaded once' );
			if ( mode === 'js' ) check( submissions === 0, 'JS navigation stays local until final Submit' );
			await page.screenshot( { path: 'artifacts/captcha/' + mode + '.png', fullPage: true } );
			await submit( page, mode );
			await page.waitForSelector( '.logical-forms-confirmation' );
			check( !! await page.$( '.logical-forms-confirmation' ), mode + ': verified final submission accepted' );
			check( errors.length === 0, mode + ': no plugin JavaScript errors' );
			await context.close();
		}

		// Expired local readiness must stop Submit; failed final responses reset the widget.
		const retries = await browser.createIncognitoBrowserContext();
		const retryPage = await retries.newPage();
		let finalRequests = 0;
		await retryPage.setRequestInterception( true );
		retryPage.on( 'request', ( request ) => {
			if ( request.url().includes( '/submissions' ) && request.method() === 'POST' && request.postData()?.includes( 'name="logical_forms[intent]"\r\n\r\nsubmit' ) ) {
				finalRequests++;
				if ( finalRequests === 1 ) {
					return request.respond( {
						status: 422,
						contentType: 'application/json',
						body: JSON.stringify( {
							accepted: false, page: 2, eligible_pages: [ 1, 2 ],
							message: 'Please retry verification.',
							errors: { 2: { code: 'logical_forms_captcha_invalid', message: 'Please retry verification.' } },
						} ),
					} );
				}
			}
			request.continue();
		} );
		await retryPage.goto( fixture.urls.ajax, { waitUntil: 'networkidle0' } );
		await retryPage.type( '[name="logical_forms[fields][1]"]', 'expiry and retry' );
		await next( retryPage, 'ajax' );
		await retryPage.waitForFunction( () => !! document.querySelector( '[data-captcha-token]' ).value );
		const expired = await retryPage.evaluate( async () => {
			const form = document.querySelector( 'form.logical-forms' );
			let resets = 0;
			form.addEventListener( 'logicalforms:captcha.reset', () => resets++ );
			const now = Date.now;
			Date.now = () => now() + 301000;
			const result = await form.logicalFormsSubmission.request( 'submit' );
			Date.now = now;
			return result === false && resets === 1;
		} );
		check( expired && finalRequests === 0, 'Expired local token resets before sending final request' );
		await retryPage.waitForFunction( () => !! document.querySelector( '[data-captcha-token]' ).value );
		await submit( retryPage, 'ajax' );
		check( !! await retryPage.$( '.logical-forms-field-captcha .logical-forms-field-error' ), 'Rejected final response places CAPTCHA field feedback' );
		await retryPage.waitForFunction( () => !! document.querySelector( '[data-captcha-token]' ).value );
		await submit( retryPage, 'ajax' );
		await retryPage.waitForSelector( '.logical-forms-confirmation' );
		check( finalRequests === 2, 'Fresh widget permits retry after explicit rejection' );
		await retries.close();

		// Lose the response after the server commits, then recover the same attempt.
		const uncertain = await browser.createIncognitoBrowserContext();
		const uncertainPage = await uncertain.newPage();
		await uncertainPage.goto( fixture.urls.ajax, { waitUntil: 'networkidle0' } );
		await uncertainPage.type( '[name="logical_forms[fields][1]"]', 'uncertain acceptance' );
		await next( uncertainPage, 'ajax' );
		await uncertainPage.waitForFunction( () => !! document.querySelector( '[data-captcha-token]' ).value );
		await uncertainPage.evaluate( async () => {
			const ajax = jQuery.ajax;
			jQuery.ajax = async ( options ) => {
				await ajax( options );
				throw new Error( 'Test lost response after server acceptance' );
			};
			await document.querySelector( 'form.logical-forms' ).logicalFormsSubmission.request( 'submit' );
			jQuery.ajax = ajax;
			const now = Date.now;
			Date.now = () => now() + 301000;
		} );
		check( !! await uncertainPage.$( 'form.logical-forms' ), 'Uncertain transport retains the submitted form/attempt' );
		await submit( uncertainPage, 'ajax' );
		await uncertainPage.waitForSelector( '.logical-forms-confirmation' );
		check( true, 'Accepted receipt recovers even after local challenge readiness expires' );
		await uncertain.close();

		// With JavaScript disabled, PHP can navigate, but cannot accept an unverified final POST.
		const nojs = await browser.createIncognitoBrowserContext();
		const page = await nojs.newPage();
		await page.setJavaScriptEnabled( false );
		await page.goto( fixture.urls.ajax, { waitUntil: 'networkidle0' } );
		await page.type( '[name="logical_forms[fields][1]"]', 'nojs verification' );
		await next( page, 'reload' );
		check( ( await page.content() ).includes( 'JavaScript is required to complete verification' ), 'No-JS visitor sees explicit requirement' );
		await submit( page, 'reload' );
		check( !! await page.$( '.logical-forms-field-captcha .logical-forms-field-error' ) && ! await page.$( '.logical-forms-confirmation' ), 'No-JS final POST fails closed with field feedback' );
		check( await page.$eval( '[name="logical_forms[fields][1]"]', ( input ) => input.value ) === 'nojs verification', 'No-JS failed submission preserves ordinary values' );
		await nojs.close();

		const blocked = await browser.createIncognitoBrowserContext();
		const blockedPage = await blocked.newPage();
		await blockedPage.setRequestInterception( true );
		blockedPage.on( 'request', ( request ) => request.url().includes( '/turnstile/v0/api.js' ) ? request.abort() : request.continue() );
		await blockedPage.goto( fixture.urls.js, { waitUntil: 'networkidle0' } );
		await blockedPage.type( '[name="logical_forms[fields][1]"]', 'blocked script' );
		await next( blockedPage, 'js' );
		await blockedPage.waitForFunction( () => document.querySelector( '[data-captcha-status]' ).textContent.includes( 'could not' ) );
		await blockedPage.click( '.logical-forms-actions button[type=submit]' );
		check( ! await blockedPage.$( '.logical-forms-confirmation' ) && ! await blockedPage.$( 'form[aria-busy=true]' ), 'Blocked provider has visible error and no hanging submission' );
		await blocked.close();

		const plain = await browser.createIncognitoBrowserContext();
		const plainPage = await plain.newPage();
		let loads = 0;
		plainPage.on( 'request', ( request ) => { if ( request.url().includes( 'challenges.cloudflare.com' ) ) loads++; } );
		await plainPage.goto( fixture.urls.plain, { waitUntil: 'networkidle0' } );
		check( ! await plainPage.$( 'script[src*="captcha.min"]' ) && loads === 0, 'Unprotected forms load no CAPTCHA script or provider' );
		await plain.close();

		const admin = await browser.createIncognitoBrowserContext();
		const adminPage = await admin.newPage();
		await adminPage.setCookie( ...fixture.cookies );
		await adminPage.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=captcha', { waitUntil: 'networkidle0' } );
		await adminPage.waitForFunction( () => !! document.querySelector( '[data-captcha-token]' )?.value, { timeout: 30000 } );
		check( await adminPage.$eval( '[name="captcha_settings[secret_key]"]', ( input ) => input.value ) === '', 'Saved secret is never echoed into admin password field' );
		await Promise.all( [
			adminPage.waitForResponse( ( response ) => response.url().includes( '/captcha/test' ) && response.request().method() === 'POST' ),
			adminPage.click( '[data-captcha-test-button]' ),
		] );
		await adminPage.waitForFunction( () => document.querySelector( '[data-captcha-status]' ).textContent.includes( 'successfully' ) );
		check( true, 'Protected admin configuration test succeeds with real dummy widget' );
		await adminPage.screenshot( { path: 'artifacts/captcha/settings.png', fullPage: true } );
		await adminPage.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms.ajax, { waitUntil: 'networkidle0' } );
		await adminPage.waitForFunction( () => !! document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder );
		const builder = await adminPage.evaluate( async () => {
			const root = document.querySelector( '[data-drag-prototype]' );
			const api = root.logicalFormsBuilder;
			const before = JSON.stringify( api.getForm() );
			await api.duplicateField( 2 ).catch( () => false );
			await api.addField( 'captcha' ).catch( () => false );
			const rows = api.getForm().definition.layout.rows;
			const moved = api.moveField( 2, { kind: 'row', before: rows[0].id } );
			const resized = api.resizeField( 2, 6 );
			api.selectField( 2 );
			return {
				unchanged: before === JSON.stringify( api.getForm() ),
				moved, resized,
				widgets: root.querySelectorAll( '[data-captcha-widget]' ).length,
			};
		} );
		check( builder.unchanged && ! builder.moved && ! builder.resized, 'Builder refuses duplicates, non-final placement and partial CAPTCHA width' );
		check( builder.widgets === 0, 'Builder preview never mounts a live challenge' );
		await adminPage.screenshot( { path: 'artifacts/captcha/builder.png', fullPage: true } );
		await admin.close();
		console.log( checks + ' CAPTCHA browser checks passed.' );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
