/** Contact field editing, independent conditions, native POST and no-JS behavior. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/phone-url' );
const checks = [];
const errors = [];
const renderRequests = [];

/** Stop immediately on a failed acceptance check. */
function assert( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	let page;
	let failure;
	try {
		const admin = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
		} );
		await admin.addCookies( fixture.cookies );
		page = await admin.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) renderRequests.push( request.url() );
		} );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);
		await page.waitForFunction(
			() => document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder
		);

		/** Use the public builder facade and wait only for its current work. */
		const command = ( name, ...args ) =>
			page.locator( '[data-form-builder]' ).evaluate(
				async ( element, call ) => {
					const result = await element.logicalFormsBuilder[ call.name ]( ...call.args );
					await element.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		const setting = ( key ) => page.locator( `[data-setting-key="${ key }"]` );
		const card = ( id ) => page.locator( `[data-drag-key="${ id }"]` );
		assert(
			( await page
				.locator(
					'[data-field-category=personal] [data-drag-type=phone] .logical-forms-icon-phone'
				)
				.count() ) === 1 &&
				( await page
					.locator(
						'[data-field-category=personal] [data-drag-type=url] .logical-forms-icon-website'
					)
					.count() ) === 1,
			'Personal palette includes both providers with existing shared icons'
		);
		await command( 'selectField', fixture.phone_id );
		assert(
			( await setting( 'format' ).inputValue() ) === 'international' &&
				( await card( fixture.phone_id ).locator( 'input' ).getAttribute( 'type' ) ) ===
					'tel',
			'Phone starts with the unformatted international setting and native tel input'
		);
		await setting( 'format' ).selectOption( 'us' );
		await setting( 'placeholder' ).fill( '(808) 555-0123' );
		await setting( 'required' ).check();
		await page.locator( '[data-setting-group=advanced] > summary' ).click();
		await setting( 'default' ).fill( '(808) 555-0123 x42' );
		assert(
			( await card( fixture.phone_id ).locator( 'input' ).inputValue() ) ===
				'(808) 555-0123 x42' &&
				( await setting( 'default' ).evaluate(
					( node ) => node === document.activeElement
				) ),
			'Phone default previews locally without losing focus'
		);
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			( await setting( 'default' ).inputValue() ) === '' &&
				( await page
					.locator( '[data-setting-group=advanced]' )
					.evaluate( ( node ) => node.open ) ),
			'Phone Undo retains the open Advanced group'
		);
		await setting( 'default' ).fill( '(808) 555-0123 x42' );
		await command( 'selectField', fixture.url_id );
		await setting( 'default' ).fill( 'example.com/a%20b?x=1&y=2' );
		assert(
			( await card( fixture.url_id ).locator( 'input' ).inputValue() ) ===
				'https://example.com/a%20b?x=1&y=2',
			'Website default preview adds HTTPS without losing percent escapes'
		);
		await setting( 'required' ).check();
		assert(
			renderRequests.length === 0,
			'Standard contact settings send no REST render requests'
		);
		await setting( 'default' ).fill( 'javascript:alert(1)' );
		// An authoritative Save error must expose the default control in Advanced.
		await page.locator( '[data-setting-group=advanced] > summary' ).click();
		const rejected = page.waitForResponse(
			( response ) =>
				response.request().method() === 'PUT' &&
				response.url().includes( '/logical-forms/v1/forms/' )
		);
		await page.locator( '[data-builder-save]' ).click();
		assert( ! ( await rejected ).ok(), 'Save rejects an invalid configured Website default' );
		await page.waitForFunction(
			() => ! document.querySelector( '.logical-forms-drag-workspace' ).inert
		);
		assert(
			( await page
				.locator( '[data-setting-group=advanced]' )
				.evaluate( ( node ) => node.open ) ) &&
				( await setting( 'default' ).getAttribute( 'aria-invalid' ) ) === 'true',
			'Server errors reopen Advanced and identify the invalid default'
		);
		await setting( 'default' ).fill( 'example.com' );
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', fixture.url_id );
		await page.locator( '[data-setting-group=advanced] > summary' ).click();
		assert(
			( await setting( 'default' ).inputValue() ) === 'https://example.com' &&
				( await page.locator( '[data-builder-save]' ).isDisabled() ),
			'Save/reload retains canonical Website settings with a clean draft'
		);
		await command( 'selectField', fixture.phone_id );
		assert(
			( await setting( 'format' ).inputValue() ) === 'us' &&
				( await setting( 'default' ).inputValue() ) === '(808) 555-0123 x42',
			'Phone format and readable default survive Save/reload'
		);
		await page.screenshot( { path: path.join( output, 'builder.png' ), fullPage: true } );
		const duplicate = await command( 'duplicateField', fixture.url_id );
		assert(
			Number.isSafeInteger( duplicate ) &&
				( await command( 'getField', duplicate ) ).settings.default ===
					'https://example.com',
			'REST duplication creates an independent configured URL field'
		);
		// The duplicate stays an unsaved draft and is removed with fixture allocations.

		const visitor = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1280, height: 1000 },
		} );
		const front = await visitor.newPage();
		front.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = front.locator( 'form.logical-forms' );
		const first = forms.first();
		const second = forms.nth( 1 );
		const urlInput = ( form ) =>
			form.locator( `[name="logical_forms[fields][${ fixture.url_id }]"]` );
		const phoneInput = ( form ) =>
			form.locator( `[name="logical_forms[fields][${ fixture.phone_id }]"]` );
		const target = ( form ) =>
			form.locator( `[data-field-id="${ fixture.contact_target_id }"]` );
		assert(
			( await forms.count() ) === 2 &&
				( await urlInput( first ).inputValue() ) === 'https://example.com' &&
				( await phoneInput( first ).getAttribute( 'autocomplete' ) ) === 'tel',
			'Repeated forms render their own native contact controls and defaults'
		);
		await urlInput( first ).fill( 'different.example' );
		assert(
			! ( await target( first ).isVisible() ) && ( await target( second ).isVisible() ),
			'URL conditions normalize live shorthand independently for repeated forms'
		);
		await urlInput( first ).fill( 'example.com' );
		assert(
			await target( first ).isVisible(),
			'Canonical URL equality already agrees with PHP before blur'
		);
		await urlInput( first ).blur();
		assert(
			( await urlInput( first ).inputValue() ) === 'https://example.com',
			'Website change feedback shows the normalized scheme'
		);
		await urlInput( first ).fill( 'example.com:8443/a%20b?x=1&y=2' );
		await urlInput( first ).blur();
		assert(
			( await urlInput( first ).inputValue() ) === 'https://example.com:8443/a%20b?x=1&y=2',
			'Host:port, percent-encoded path and query survive browser normalization'
		);
		await first.evaluate( ( form ) => form.reset() );
		assert(
			( await urlInput( first ).inputValue() ) === 'https://example.com' &&
				( await phoneInput( first ).inputValue() ) === '(808) 555-0123 x42',
			'Native reset restores the configured contact defaults'
		);
		await first.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Contact browser' );
		await phoneInput( first ).fill( '123' );
		await urlInput( first ).fill( 'javascript:alert(1)' );
		await Promise.all( [
			front.waitForNavigation( { waitUntil: 'networkidle' } ),
			first.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await phoneInput( first ).getAttribute( 'aria-invalid' ) ) === 'true' &&
				( await phoneInput( first ).inputValue() ) === '(123)' &&
				( await urlInput( first ).getAttribute( 'aria-invalid' ) ) === 'true' &&
				( await urlInput( first ).inputValue() ) === 'javascript:alert(1)',
			'PHP rejects malformed contacts and redisplays both original candidates'
		);
		await phoneInput( first ).fill( '+1 808 555 0123 ext. 42' );
		await urlInput( first ).fill( 'example.com/contact?x=1&y=2' );
		await Promise.all( [
			front.waitForNavigation( { waitUntil: 'networkidle' } ),
			urlInput( first ).press( 'Enter' ),
		] );
		assert(
			( await front.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Enter submits the latest native values without relying on a hidden phone control'
		);

		const native = await browser.newContext( {
			ignoreHTTPSErrors: true,
			javaScriptEnabled: false,
		} );
		const nativePage = await native.newPage();
		await nativePage.goto( fixture.public_url );
		const nativeForm = nativePage.locator( 'form.logical-forms' ).first();
		await nativeForm.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Contact no-JS' );
		await phoneInput( nativeForm ).fill( '1-808-555-0123' );
		await urlInput( nativeForm ).fill( 'example.com/no-js' );
		await nativeForm
			.locator( `[name="logical_forms[fields][${ fixture.contact_target_id }]"]` )
			.fill( 'Forged hidden detail' );
		await Promise.all( [
			nativePage.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await nativePage.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'No-JavaScript POST accepts shorthand Website and valid Phone through PHP'
		);
		await front.goto( fixture.public_url );
		await front.setViewportSize( { width: 390, height: 900 } );
		assert(
			( await urlInput( first ).evaluate(
				( input ) => input.getBoundingClientRect().right <= window.innerWidth
			) ) &&
				( await phoneInput( first ).evaluate(
					( input ) => input.getBoundingClientRect().right <= window.innerWidth
				) ),
			'Both native controls fit a mobile form'
		);
		await front.screenshot( { path: path.join( output, 'mobile.png' ), fullPage: true } );
		const detail = await admin.newPage();
		await detail.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-entries&form_id=${ fixture.form_id }&entry_id=${ fixture.contact_entry_id }&context=form`,
			{ waitUntil: 'networkidle' }
		);
		assert(
			( await detail.locator( 'a[href="https://example.com/a%20b?q=1&x=2"]' ).count() ) > 0,
			'Read-only entry detail renders a safely escaped clickable Website URL'
		);
		assert( errors.length === 0, 'No builder or frontend JavaScript errors occurred' );
	} catch ( error ) {
		failure = error;
		console.error( error.stack );
		if ( page )
			await page
				.screenshot( { path: path.join( output, 'failure.png' ), fullPage: true } )
				.catch( () => {} );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify(
				{
					passed: checks.length,
					checks,
					errors,
					renderRequests,
					failure: failure?.message || null,
				},
				null,
				2
			)
		);
		await browser.close();
	}
	if ( failure ) process.exitCode = 1;
} )();
