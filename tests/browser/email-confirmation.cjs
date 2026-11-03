/** Optional repeat controls, local builder settings and real JS/no-JS submissions. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/email-confirmation' );
const checks = [];
const errors = [];
const renders = [];

/** Record acceptance behavior and stop on the first failed expectation. */
function assert( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Fill primary and repeated visitor controls within one actual form. */
async function fill( form, label, repeat = 'a@example.com' ) {
	await form.locator( '[name="logical_forms[fields][3]"]' ).fill( label );
	await form.locator( '[name="logical_forms[fields][4]"]' ).fill( 'a@example.com' );
	await form.locator( '[name="logical_forms[confirmations][4]"]' ).fill( repeat );
	await form.locator( '[name="logical_forms[fields][5]"]' ).fill( '' );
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
			viewport: { width: 1440, height: 1050 },
		} );
		await admin.addCookies( fixture.cookies );
		const builder = await admin.newPage();
		builder.on( 'pageerror', ( error ) => errors.push( error.message ) );
		builder.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) renders.push( request.url() );
		} );
		await builder.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);
		await builder.waitForFunction(
			() => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder
		);
		await builder
			.locator( '[data-drag-prototype]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 4 ) );
		const card = builder.locator( '[data-drag-key="4"]' );
		assert(
			await builder.locator( '[data-setting-group=general]' ).evaluate( ( group ) => {
				const keys = [ ...group.querySelectorAll( '[data-setting-key]' ) ].map(
					( input ) => input.dataset.settingKey
				);
				const index = keys.indexOf( 'confirmation' );
				return (
					keys[ index + 1 ] === 'confirmation_label' &&
					keys[ index + 2 ] === 'confirmation_placeholder'
				);
			} ),
			'Confirmation label and placeholder follow their enabling toggle in General'
		);
		await builder.locator( '[data-setting-key=confirmation]' ).uncheck();
		assert(
			! ( await card.locator( '.logical-forms-email-confirmation' ).isVisible() ),
			'Builder hides the repeat immediately when confirmation is disabled'
		);
		await builder.locator( '[data-setting-key=confirmation]' ).check();
		assert(
			( await card.evaluate( ( node ) =>
				Math.abs(
					node.querySelector( '[data-email-primary]' ).getBoundingClientRect().top -
						node.querySelector( '[data-email-confirmation]' ).getBoundingClientRect()
							.top
				)
			) ) < 1,
			'Builder shows Email and confirmation side by side by default'
		);
		assert(
			await card.locator( '[data-email-confirmation]' ).isVisible(),
			'Builder restores the repeat locally when confirmation is enabled'
		);
		await builder
			.locator( '[data-setting-key=confirmation_label]' )
			.fill( 'Repeat your email' );
		await builder
			.locator( '[data-setting-key=confirmation_placeholder]' )
			.fill( 'Type it again' );
		assert(
			( await card.locator( '.logical-forms-email-confirmation-label' ).textContent() ) ===
				'Repeat your email' &&
				( await card
					.locator( '[data-email-confirmation]' )
					.getAttribute( 'placeholder' ) ) === 'Type it again',
			'Custom label and placeholder update locally in the inert card'
		);
		await builder.locator( '[data-setting-group=advanced] > summary' ).click();
		await builder.locator( '[data-setting-key=default]' ).fill( 'default@example.com' );
		assert(
			( await card.locator( '[data-email-primary]' ).inputValue() ) ===
				'default@example.com' &&
				( await card.locator( '[data-email-confirmation]' ).inputValue() ) === '',
			'A local primary default never fills the repeat'
		);
		await builder.locator( '[data-setting-key=default]' ).fill( '' );
		await builder.locator( '[data-builder-save]' ).click();
		await builder.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await builder.reload( { waitUntil: 'networkidle' } );
		await builder.waitForFunction(
			() => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder
		);
		assert(
			( await builder
				.locator( '[data-drag-key="4"] .logical-forms-email-confirmation-label' )
				.textContent() ) === 'Repeat your email',
			'Versioned Save and reload preserve Email confirmation settings'
		);
		assert(
			renders.length === 0,
			'Standard Email setting edits issue no REST preview requests'
		);

		const visitor = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
		} );
		const page = await visitor.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		let posts = 0;
		page.on( 'request', ( request ) => {
			if ( request.method() === 'POST' ) posts++;
		} );
		await page.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = page.locator( 'form.logical-forms' );
		const first = forms.first();
		const second = forms.nth( 1 );
		const repeated = first.locator( '[name="logical_forms[confirmations][4]"]' );
		assert(
			( await repeated.evaluate( ( input ) =>
				Math.abs(
					input.getBoundingClientRect().top -
						input
							.closest( '.logical-forms-field' )
							.querySelector( '[data-email-primary]' )
							.getBoundingClientRect().top
				)
			) ) < 1,
			'Desktop Email inputs share the same row'
		);
		await first
			.locator( '[data-field-id="4"]' )
			.screenshot( { path: path.join( output, 'email-desktop.png' ) } );
		assert(
			( await forms.count() ) === 2 &&
				( await first.locator( '[name="logical_forms[fields][5]"]' ).inputValue() ) ===
					'default@example.com' &&
				( await first
					.locator( '[name="logical_forms[confirmations][5]"]' )
					.inputValue() ) === '',
			'Repeated form copies render independently and repeat defaults start blank'
		);
		await fill( first, 'Email browser', 'wrong@example.com' );
		await first.locator( 'button[type=submit]' ).click();
		assert(
			posts === 0 &&
				( await repeated.evaluate( ( input ) => document.activeElement === input ) ) &&
				! ( await first.locator( 'button[type=submit]' ).isDisabled() ),
			'JS mismatch blocks POST, focuses repeat and keeps the submit button usable'
		);
		assert(
			( await first.locator( '.logical-forms-input-error' ).count() ) === 1 &&
				( await second.locator( '.logical-forms-input-error' ).count() ) === 0,
			'Inline error feedback is scoped to the submitted form copy'
		);
		await repeated.fill( 'a@example.com' );
		assert(
			( await first.locator( '.logical-forms-input-error' ).count() ) === 0 &&
				( await repeated.evaluate( ( input ) => input.validationMessage === '' ) ),
			'Correcting the repeat clears custom validity and its error association'
		);
		await first.locator( '[name="logical_forms[fields][1]"]' ).selectOption( 'design' );
		const conditionalPrimary = first.locator( '[name="logical_forms[fields][6]"]' );
		const conditionalRepeat = first.locator( '[name="logical_forms[confirmations][6]"]' );
		await conditionalPrimary.fill( 'hidden@example.com' );
		await conditionalRepeat.fill( 'different@example.com' );
		await first.locator( '[name="logical_forms[fields][1]"]' ).selectOption( 'support' );
		assert(
			( await conditionalRepeat.isDisabled() ) &&
				( await conditionalRepeat.inputValue() ) === '' &&
				( await conditionalRepeat.evaluate( ( input ) => ! input.validity.customError ) ),
			'Hiding a conditional Email clears and disables the repeat and removes mismatch validity'
		);
		await first.locator( '[name="logical_forms[fields][1]"]' ).selectOption( 'design' );
		assert(
			! ( await conditionalRepeat.isDisabled() ) &&
				( await conditionalRepeat.getAttribute( 'required' ) ) !== null,
			'Showing Email restores its original required repeat control'
		);
		await first.locator( '[name="logical_forms[fields][1]"]' ).selectOption( 'support' );
		await first.evaluate( ( form ) => form.reset() );
		assert(
			( await first.locator( '.logical-forms-input-error' ).count() ) === 0 &&
				( await repeated.inputValue() ) === '',
			'Native reset clears revealed errors and restores a blank repeat'
		);
		await fill( first, 'Email browser' );
		await page.setViewportSize( { width: 390, height: 850 } );
		assert(
			await repeated.evaluate(
				( input ) =>
					input.getBoundingClientRect().top >
					input
						.closest( '.logical-forms-field' )
						.querySelector( '[data-email-primary]' )
						.getBoundingClientRect().bottom
			),
			'Email inputs stack on narrow screens'
		);
		assert(
			await repeated.evaluate(
				( input ) => input.getBoundingClientRect().right <= innerWidth
			),
			'The repeat input fits the existing mobile field width'
		);
		await first
			.locator( '[data-field-id="4"]' )
			.screenshot( { path: path.join( output, 'email-mobile.png' ) } );
		await Promise.all( [
			page.waitForNavigation(),
			first.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await page.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Matching browser input submits successfully after earlier mismatch and reset'
		);

		await page.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		await fill( first, 'Email bypass', 'wrong@example.com' );
		const bypassResponse = await Promise.all( [
			page.waitForNavigation(),
			first.evaluate( ( form ) => HTMLFormElement.prototype.submit.call( form ) ),
		] );
		assert(
			bypassResponse[ 0 ].status() === 422 &&
				( await first.locator( '.logical-forms-field-error' ).count() ) > 0 &&
				( await repeated.inputValue() ) === 'wrong@example.com',
			'Bypassing JS still gets a PHP validation error with escaped repeat redisplay'
		);
		await repeated.fill( 'a@example.com' );
		assert(
			( await first.locator( '.logical-forms-field-error' ).count() ) === 0 &&
				( await first.locator( '.logical-forms-errors' ).count() ) === 0,
			'Correcting a server-rejected mismatch clears only its owned error and summary'
		);
		await first.evaluate( ( form ) => form.reset() );
		assert(
			( await repeated.inputValue() ) === '',
			'Reset after a rejected POST does not restore the rejected repeated address'
		);

		const native = await browser.newContext( {
			ignoreHTTPSErrors: true,
			javaScriptEnabled: false,
		} );
		const nativePage = await native.newPage();
		await nativePage.goto( fixture.public_url );
		const nativeForm = nativePage.locator( 'form.logical-forms' ).first();
		await fill( nativeForm, 'Email noJS', 'wrong@example.com' );
		const mismatch = await Promise.all( [
			nativePage.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			mismatch[ 0 ].status() === 422 &&
				( await nativeForm.locator( '.logical-forms-field-error' ).count() ) > 0,
			'No-JavaScript mismatches are rejected by PHP'
		);
		await nativeForm
			.locator( '[name="logical_forms[confirmations][4]"]' )
			.fill( 'a@example.com' );
		await Promise.all( [
			nativePage.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await nativePage.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Matching no-JavaScript retry succeeds while hidden Email validation is skipped'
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
