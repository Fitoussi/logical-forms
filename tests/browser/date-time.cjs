/** Real builder, picker, validation, repeated forms and JS/no-JS acceptance. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/date-time' );
const checks = [];
const errors = [];
const renders = [];

/** Record acceptance behavior and stop at the first failed expectation. */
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
	let failure;
	try {
		const admin = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1500, height: 1000 },
		} );
		await admin.addCookies( fixture.cookies );
		const builder = await admin.newPage();
		builder.on( 'pageerror', ( error ) => errors.push( error.message ) );
		builder.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) renders.push( request.url() );
		} );
		await builder.goto(
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.form_id,
			{ waitUntil: 'networkidle' }
		);
		await builder.waitForFunction(
			() => document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder
		);
		await builder
			.locator( '[data-form-builder]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 5 ) );
		assert(
			await builder
				.locator( '[data-setting-key=interval]' )
				.evaluate(
					( input ) =>
						input.type === 'number' &&
						input.min === '1' &&
						input.max === '1440' &&
						input.step === '1'
				),
			'Interval editor is a native numeric control bounded to whole minutes'
		);
		await builder
			.locator( '[data-form-builder]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 4 ) );
		const format = builder.locator( '[data-setting-key=format]' );
		const initialFormat = await format.inputValue();
		const changedFormat = initialFormat === 'd/m/Y' ? 'm/d/Y' : 'd/m/Y';
		await format.selectOption( changedFormat );
		assert(
			( await builder.locator( '[data-drag-key="4"] [data-temporal-type]' ).inputValue() ) ===
				( changedFormat === 'd/m/Y' ? '29/02/2028' : '02/29/2028' ),
			'Date format/default preview updates locally'
		);
		await builder.locator( '[data-setting-group=advanced] > summary' ).click();
		assert(
			( await builder.locator( '[data-setting-key=default]' ).inputValue() ) === '2028-02-29',
			'Changing display format retains canonical default settings'
		);
		await builder.locator( '[data-drag-undo]' ).click();
		assert(
			( await format.inputValue() ) === initialFormat,
			'Undo restores the previous format and preview'
		);
		await format.selectOption( 'd/m/Y' );
		await builder
			.locator( '[data-setting-key=admin_label]' )
			.fill( 'Visit date ' + Date.now() );
		await builder.locator( '[data-builder-save]' ).click();
		await builder.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		assert( renders.length === 0, 'Standard Date settings require no REST render request' );
		await builder.reload( { waitUntil: 'networkidle' } );
		await builder.waitForFunction(
			() => document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder
		);
		await builder
			.locator( '[data-form-builder]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 4 ) );
		assert(
			( await builder.locator( '[data-setting-key=format]' ).inputValue() ) === 'd/m/Y',
			'Versioned Save/reload preserves Date settings'
		);
		await builder.screenshot( { path: path.join( output, 'builder.png' ) } );
		const preview = await admin.newPage();
		await preview.goto(
			await builder.locator( '.logical-forms-form-header-preview' ).getAttribute( 'href' ),
			{ waitUntil: 'networkidle' }
		);
		assert(
			await preview
				.locator( '[data-temporal-type=date]' )
				.first()
				.evaluate( ( input ) => !! input._flatpickr ),
			'Saved Preview uses the real enhanced Date control'
		);
		await preview.close();

		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1400, height: 1000 },
		} );
		const page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = page.locator( 'form.logical-forms' );
		const first = forms.first();
		const second = forms.nth( 1 );
		/** Find a named input in one actual form, independent of duplicate DOM IDs. */
		const input = ( id, form = first ) =>
			form.locator( '[name="logical_forms[fields][' + id + ']"]' );
		const date = input( 4 );
		const time = input( 5 );
		assert( ( await forms.count() ) === 2, 'Repeated forms render independently' );
		assert(
			( await page
				.locator( 'input[data-temporal-type]' )
				.evaluateAll(
					( nodes ) => nodes.filter( ( node ) => node._flatpickr ).length
				) ) === 4,
			'Only visible enhanced Date/Time controls create picker instances'
		);
		assert(
			! ( await input( 9 ).evaluate( ( node ) => !! node._flatpickr ) ),
			'Hidden picker-style controls retain a native text fallback'
		);
		assert(
			( await date.inputValue() ) === '29/02/2028' &&
				( await time.inputValue() ) === '1:45 PM',
			'One named input displays each configured format/default'
		);
		assert(
			( await first.locator( '[data-field-id="7"],[data-field-id="11"]' ).count() ) === 0 &&
				! ( await first.evaluate( ( form ) => form.outerHTML ) ).includes(
					'Private clock'
				),
			'Internal Date/Time controls and labels are omitted'
		);
		assert(
			! ( await input( 6 ).isVisible() ) &&
				( await input( 6 ).inputValue() ) === '2026-11-01' &&
				! ( await input( 6 ).isDisabled() ),
			'Hidden Date retains its canonical default as a successful native control'
		);
		assert(
			( await page.locator( 'script[src*="temporal-picker.min.js"]' ).count() ) === 1,
			'WordPress enqueues one picker bundle for repeated forms'
		);
		await date.click();
		assert(
			( await page.locator( '.flatpickr-calendar.open' ).count() ) === 1,
			'Focusing Date opens its own calendar'
		);
		await page
			.locator( '.flatpickr-calendar.open .flatpickr-day[aria-label="February 28, 2028"]' )
			.click();
		assert(
			( await date.inputValue() ) === '28/02/2028',
			'Real calendar selection updates the named input in its display format'
		);
		assert(
			( await input( 4, second ).inputValue() ) === '29/02/2028',
			'Picker selection never changes another copy of the same form'
		);
		await date.fill( '31/02/2028' );
		await input( 3 ).click();
		assert(
			( await date.inputValue() ) === '31/02/2028' &&
				( await first
					.locator( '[data-field-id="4"] .logical-forms-field-error' )
					.count() ) === 0,
			'Invalid typed dates survive blur without premature feedback before submission: ' +
				JSON.stringify( {
					value: await date.inputValue(),
					errors: await first
						.locator( '[data-field-id="4"] .logical-forms-field-error' )
						.count(),
				} )
		);
		await input( 3 ).fill( 'DateTime browser' );
		let posts = 0;
		page.on( 'request', ( request ) => {
			if ( request.method() === 'POST' && request.isNavigationRequest() ) ++posts;
		} );
		await first.locator( 'button[type=submit]' ).click();
		assert(
			posts === 0,
			'JS rejects an invalid date before submission without disabling the button'
		);
		const rejected = await Promise.all( [
			page.waitForNavigation(),
			first.evaluate( ( form ) => HTMLFormElement.prototype.submit.call( form ) ),
		] );
		assert(
			rejected[ 0 ].status() === 422 && ( await date.inputValue() ) === '31/02/2028',
			'PHP bypass validation rejects invalid dates and picker initialization preserves redisplay'
		);
		await date.fill( '30/10/2026' );
		assert(
			! ( await first.locator( '[data-field-id="8"]' ).isVisible() ),
			'Live Date conditions parse the current display text before blur'
		);
		await date.fill( '29/02/2028' );
		assert(
			( await first.locator( '[data-field-id="8"]' ).isVisible() ) &&
				! ( await second.locator( '[data-field-id="8"]' ).isVisible() ),
			'Temporal condition updates stay scoped to the changed form root'
		);
		await time.fill( '9:30 AM' );
		await input( 3 ).click();
		await first.locator( 'button[type=submit]' ).click();
		assert(
			( await time.inputValue() ) === '9:30 AM' &&
				( await first
					.locator( '[data-field-id="5"] .logical-forms-field-error' )
					.count() ) === 1,
			'Off-step typed time is rejected without rounding or clearing it'
		);
		assert(
			(
				await first
					.locator( '[data-field-id="5"] .logical-forms-field-error' )
					.textContent()
			 ).includes( '30-minute intervals starting at 09:15' ),
			'Submit feedback identifies the actual interval rather than generic limits'
		);
		await first.evaluate( ( form ) => form.reset() );
		assert(
			( await date.inputValue() ) === '29/02/2028' &&
				( await time.inputValue() ) === '1:45 PM',
			'Native reset restores configured defaults and clears invalid feedback'
		);
		await page.setViewportSize( { width: 390, height: 850 } );
		await date.click();
		assert(
			await page
				.locator( '.flatpickr-calendar.open' )
				.evaluate( ( calendar ) => calendar.getBoundingClientRect().width <= innerWidth ),
			'The enhanced calendar fits a narrow viewport'
		);
		await page.screenshot( { path: path.join( output, 'mobile.png' ) } );
		await date.press( 'Escape' );
		await input( 3 ).fill( 'DateTime browser' );
		await date.fill( '30/10/2026' );
		await time.fill( '1:45 PM' );
		await first.evaluate( ( form ) => {
			for ( const id of [ 7, 11 ] ) {
				const forged = document.createElement( 'input' );
				forged.type = 'hidden';
				forged.name = 'logical_forms[fields][' + id + ']';
				forged.value = 'visitor-forgery';
				form.append( forged );
			}
		} );
		await Promise.all( [ page.waitForNavigation(), time.press( 'Enter' ) ] );
		assert(
			( await page.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Enter-before-blur submits current display values with server-owned Internal defaults'
		);

		const native = await browser.newContext( {
			ignoreHTTPSErrors: true,
			javaScriptEnabled: false,
		} );
		const nojs = await native.newPage();
		await nojs.goto( fixture.public_url );
		const nativeForm = nojs.locator( 'form.logical-forms' ).first();
		await nativeForm.locator( '[name="logical_forms[fields][3]"]' ).fill( 'DateTime noJS' );
		await nativeForm.locator( '[name="logical_forms[fields][4]"]' ).fill( '30/10/2026' );
		await nativeForm.locator( '[name="logical_forms[fields][5]"]' ).fill( '9:30 AM' );
		const badTime = await Promise.all( [
			nojs.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			badTime[ 0 ].status() === 422 &&
				( await nativeForm.locator( '[name="logical_forms[fields][5]"]' ).inputValue() ) ===
					'9:30 AM',
			'No-JS off-step input receives PHP validation and exact redisplay'
		);
		await nativeForm.locator( '[name="logical_forms[fields][5]"]' ).fill( '9:45 AM' );
		await Promise.all( [
			nojs.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await nojs.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Corrected no-JS submission accepts the same typed temporal contract'
		);
		assert( errors.length === 0, 'No builder or frontend JavaScript errors occurred' );
	} catch ( error ) {
		failure = error;
		console.error( error.stack );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify(
				{
					passed: checks.length,
					checks,
					errors,
					renders,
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
