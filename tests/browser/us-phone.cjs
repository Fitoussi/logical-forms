/** Real US typing/editing, local builder changes, scoped enhancement and POSTs. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const ledger = path.join( root, '.cache/choices/fixtures.json' );
const fixture = JSON.parse( fs.readFileSync( ledger ) );
const output = path.join( root, 'artifacts/us-phone' );
const checks = [];
const errors = [];
const renders = [];

/** Fail with the acceptance behavior that did not hold. */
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
		const admin = await browser.newContext( { ignoreHTTPSErrors: true } );
		await admin.addCookies( fixture.cookies );
		page = await admin.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) renders.push( request.url() );
		} );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);
		await page.waitForFunction(
			() => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder
		);

		/** Run a documented builder command and settle its existing request queue. */
		const command = ( name, ...args ) =>
			page.locator( '[data-drag-prototype]' ).evaluate(
				async ( node, call ) => {
					const value = await node.logicalFormsBuilder[ call.name ]( ...call.args );
					await node.logicalFormsBuilder.whenIdle();
					return value;
				},
				{ name, args }
			);
		const inputCard = page.locator( `[data-drag-key="${ fixture.phone_id }"] input` );
		await command( 'selectField', fixture.phone_id );
		await page.locator( '[data-setting-key=format]' ).selectOption( 'us' );
		await page.locator( '[data-setting-group=advanced] > summary' ).click();
		await page.locator( '[data-setting-key=default]' ).fill( '+12025550123 ext. 0042' );
		assert(
			( await inputCard.inputValue() ) === '+1 (202) 555-0123 ext. 0042',
			'Builder defaults preview US formatting with prefix and extension locally'
		);
		await page.locator( '[data-setting-key=format]' ).selectOption( 'international' );
		assert(
			( await inputCard.inputValue() ) === '+12025550123 ext. 0042' &&
				( await inputCard.getAttribute( 'data-phone-format' ) ) === 'international',
			'Switching to international restores the literal draft default'
		);
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			( await inputCard.inputValue() ) === '+1 (202) 555-0123 ext. 0042' &&
				renders.length === 0,
			'Undo restores the local US preview without server rendering'
		);
		await command( 'setConditionalLogic', fixture.contact_target_id, {
			enabled: true,
			action: 'show',
			relation: 'all',
			rules: [
				{ field: fixture.phone_id, input: '', operator: 'is', value: '(202) 555-0123' },
			],
		} );
		if ( ! ( await page.locator( '[data-builder-save]' ).isDisabled() ) ) {
			await page.locator( '[data-builder-save]' ).click();
			await page.waitForFunction(
				() => document.querySelector( '[data-builder-save]' ).disabled
			);
		}

		const visitor = await browser.newContext( { ignoreHTTPSErrors: true } );
		const front = await visitor.newPage();
		front.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = front.locator( 'form.logical-forms' );
		const first = forms.first();
		const second = forms.nth( 1 );
		const phone = first.locator( `[name="logical_forms[fields][${ fixture.phone_id }]"]` );
		const otherPhone = second.locator(
			`[name="logical_forms[fields][${ fixture.phone_id }]"]`
		);
		assert(
			( await phone.inputValue() ) === '+1 (202) 555-0123 ext. 0042' &&
				( await otherPhone.inputValue() ) === '+1 (202) 555-0123 ext. 0042',
			'Initial presentation formats each repeated form without a hidden transport'
		);
		await phone.fill( '' );
		await phone.pressSequentially( '202abc5550123' );
		assert(
			( await phone.inputValue() ) === '(202) 555-0123',
			'Typing rejects letters and inserts US punctuation'
		);
		assert(
			( await first
				.locator( `[data-field-id="${ fixture.contact_target_id }"]` )
				.isVisible() ) &&
				! ( await second
					.locator( `[data-field-id="${ fixture.contact_target_id }"]` )
					.isVisible() ),
			'Conditional logic reads formatted input on the same event and within its own form'
		);
		assert(
			( await otherPhone.inputValue() ) === '+1 (202) 555-0123 ext. 0042',
			'Repeated-form editing remains scoped to the actual input element'
		);
		await phone.evaluate( ( input ) => input.setSelectionRange( 2, 3 ) );
		await phone.press( '1' );
		assert(
			( await phone.inputValue() ) === '(212) 555-0123' &&
				( await phone.evaluate( ( input ) => input.selectionStart ) ) < 8,
			'Middle replacement preserves the number and cursor position'
		);
		await phone.fill( '2025550123' );
		await phone.evaluate( ( input ) => input.setSelectionRange( 10, 10 ) );
		await phone.press( 'Backspace' );
		assert(
			( await phone.inputValue() ).replace( /\D/g, '' ) === '202550123',
			'Backspace across a generated hyphen removes the preceding digit'
		);
		await phone.fill( '2025550123' );
		await phone.evaluate( ( input ) => input.setSelectionRange( 9, 9 ) );
		await phone.press( 'Delete' );
		assert(
			( await phone.inputValue() ).replace( /\D/g, '' ) === '202555123',
			'Delete across a generated hyphen removes the following digit'
		);
		await phone.fill( '2025550123' );
		await phone.evaluate( ( input ) => input.setSelectionRange( 6, 9 ) );
		await phone.pressSequentially( '777' );
		assert(
			( await phone.inputValue() ) === '(202) 777-0123',
			'Replacing a selected digit group remains editable'
		);
		await phone.fill( '' );
		await phone.pressSequentially( '+12025550123 ext. 0042' );
		assert(
			( await phone.inputValue() ) === '+1 (202) 555-0123 ext. 0042',
			'Typing preserves an explicit country prefix and a zero-prefixed extension'
		);
		await phone.fill( '1-202-555-0123 x42' );
		assert(
			( await phone.inputValue() ) === '1 (202) 555-0123 x42',
			'Input replacement preserves a bare country prefix and extension'
		);
		await phone.fill( '20255501234' );
		assert(
			( await phone.inputValue() ) === '20255501234',
			'Overlong pasted-style content is never truncated'
		);
		await phone.fill( '+44 20 7946 0958' );
		assert(
			( await phone.inputValue() ) === '+44 20 7946 0958',
			'An incompatible country prefix stays intact for server validation'
		);

		// The delegated enhancer must also leave dynamic international fields alone.
		await first.evaluate( ( form ) => {
			const input = document.createElement( 'input' );
			input.type = 'tel';
			input.dataset.phoneFormat = 'international';
			input.dataset.qaInternational = 'true';
			form.append( input );
		} );
		const international = first.locator( '[data-qa-international]' );
		await international.fill( '+44 20 7946 0958 ext. 42' );
		await international.press( 'a' );
		assert(
			( await international.inputValue() ) === '+44 20 7946 0958 ext. 42a',
			'International inputs receive neither the US formatter nor typing restriction'
		);
		await international.evaluate( ( input ) => input.remove() );
		await first.evaluate( ( form ) => form.reset() );
		assert(
			( await phone.inputValue() ) === '+1 (202) 555-0123 ext. 0042',
			'Native reset restores formatted presentation of the saved default'
		);
		await front.setViewportSize( { width: 390, height: 850 } );
		assert(
			await phone.evaluate( ( input ) => input.getBoundingClientRect().right <= innerWidth ),
			'US formatting fits the existing mobile field layout'
		);
		await front.screenshot( { path: path.join( output, 'mobile.png' ) } );
		await phone
			.locator( '..' )
			.locator( '..' )
			.screenshot( { path: path.join( output, 'phone.png' ) } );

		await first.locator( '[name="logical_forms[fields][3]"]' ).fill( 'US mask browser' );
		await first
			.locator( `[name="logical_forms[fields][${ fixture.url_id }]"]` )
			.fill( 'example.com' );
		await phone.fill( '202bad5550123' );
		await Promise.all( [
			front.waitForNavigation(),
			first.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await phone.getAttribute( 'aria-invalid' ) ) === 'true' &&
				( await phone.inputValue() ) === '202bad5550123',
			'Malformed nonblank POST content is rejected and redisplayed unchanged'
		);
		await phone.fill( '+12025550123 ext. 0042' );
		await Promise.all( [ front.waitForNavigation(), phone.press( 'Enter' ) ] );
		assert(
			( await front.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Enter submits the latest formatted prefix/extension without blur'
		);

		const native = await browser.newContext( {
			ignoreHTTPSErrors: true,
			javaScriptEnabled: false,
		} );
		const nativePage = await native.newPage();
		await nativePage.goto( fixture.public_url );
		const nativeForm = nativePage.locator( 'form.logical-forms' ).first();
		const nativePhone = nativeForm.locator(
			`[name="logical_forms[fields][${ fixture.phone_id }]"]`
		);
		assert(
			( await nativePhone.inputValue() ) === '+12025550123 ext. 0042',
			'No-JavaScript markup retains the configured literal default'
		);
		await nativeForm.locator( '[name="logical_forms[fields][3]"]' ).fill( 'US mask noJS' );
		await nativePhone.fill( '1-202-555-0123 x0042' );
		await Promise.all( [
			nativePage.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await nativePage.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'No-JavaScript submissions retain existing prefix and extension support'
		);
		assert( errors.length === 0, 'No frontend or builder JavaScript errors occurred' );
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
