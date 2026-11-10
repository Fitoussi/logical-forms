/** Local mode editing and real repeated-form, JS and no-JS visibility behavior. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/field-visibility' );
const checks = [];
const errors = [];
const requests = [];

/** Record meaningful acceptance behavior and fail immediately on a regression. */
function assert( value, message ) {
	if ( ! value ) throw new Error( message );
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
		const page = await admin.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) requests.push( request.url() );
		} );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);
		await page.waitForFunction(
			() => document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder
		);

		/** Select a configured card through the documented builder command. */
		async function select( id ) {
			await page
				.locator( '[data-form-builder]' )
				.evaluate( ( node, key ) => node.logicalFormsBuilder.selectField( key ), id );
		}

		await select( 5 );
		assert(
			( await page.locator( '[data-drag-key="5"]' ).isVisible() ) &&
				( await page
					.locator( '[data-drag-key="5"] .logical-forms-visibility-badge' )
					.textContent() ) === 'Internal',
			'Internal cards remain visible with a quiet mode badge in Build'
		);
		assert(
			! ( await page.locator( '[data-conditions-editor]' ).isVisible() ),
			'Internal fields do not expose active field-rule controls'
		);
		await page.locator( '[data-setting-group=advanced] > summary' ).click();
		const visibility = page.locator( '[data-setting-key=visibility]' );
		assert(
			( await visibility.locator( 'option' ).allTextContents() ).join( ',' ) ===
				'Visible,Hidden,Internal',
			'Advanced offers the three approved names'
		);
		await visibility.selectOption( 'hidden' );
		assert(
			( await page
				.locator( '[data-drag-key="5"] .logical-forms-visibility-badge' )
				.textContent() ) === 'Hidden' &&
				( await page.locator( '[data-conditions-editor]' ).isVisible() ),
			'Changing Internal to Hidden updates the badge and rule editor locally'
		);
		await visibility.selectOption( 'visible' );
		assert(
			( await page.locator( '[data-drag-key="5"] .logical-forms-visibility-badge' ).count() ) === 0,
			'Visible mode removes the badge without replacing the field'
		);
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			( await visibility.inputValue() ) === 'internal',
			'Undo restores the mode before the continuous setting edit'
		);
		await visibility.selectOption( 'internal' );
		await page
			.locator( '[data-setting-key=admin_label]' )
			.fill( 'Internal status ' + Date.now() );
		await select( 7 );
		assert(
			( await page
				.locator( '[data-conditions-editor] select option[value="5"]' )
				.count() ) === 0,
			'Internal fields are absent from local condition source options'
		);
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await page.waitForFunction(
			() => document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder
		);
		assert(
			( await page
				.locator( '[data-drag-key="5"] .logical-forms-visibility-badge' )
				.textContent() ) === 'Internal',
			'Versioned Save/reload keeps the mode and field identity'
		);
		assert( requests.length === 0, 'Mode changes and Undo require no REST preview calls' );
		await select( 5 );
		await page.screenshot( { path: path.join( output, 'builder.png' ) } );
		const preview = await admin.newPage();
		await preview.goto(
			await page.locator( '.logical-forms-form-header-preview' ).getAttribute( 'href' ),
			{ waitUntil: 'networkidle' }
		);
		assert(
			( await preview.locator( '[data-field-id="5"]' ).count() ) === 0 &&
				! ( await preview.locator( '[data-field-id="4"]' ).isVisible() ),
			'Saved Preview follows public visibility even for a logged-in administrator'
		);
		await preview.close();

		const visitor = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1400, height: 1000 },
		} );
		const front = await visitor.newPage();
		front.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = front.locator( 'form.logical-forms' );
		const first = forms.first();
		const second = forms.nth( 1 );
		assert( ( await forms.count() ) === 2, 'Repeated copies still render independently' );
		for ( const id of [ 5, 6, 12 ] ) {
			assert(
				( await first.locator( `[data-field-id="${ id }"]` ).count() ) === 0,
				'Internal field #' + id + ' has no public wrapper or controls'
			);
		}
		const markup = await first.evaluate( ( form ) => form.outerHTML );
		assert(
			! markup.includes( 'private-default-token' ) &&
				! markup.includes( 'private-comparison-marker' ) &&
				! markup.includes( 'Private workflow' ),
			'Private defaults, labels and reference operands are absent from public HTML'
		);
		const campaign = first.locator( '[name="logical_forms[fields][4]"]' );
		assert(
			( await campaign.inputValue() ) === 'campaign' &&
				! ( await campaign.isVisible() ) &&
				! ( await campaign.isDisabled() ),
			'Hidden controls retain their defaults and remain successful controls'
		);
		assert(
			( await first.locator( '[data-field-id="4"]' ).getAttribute( 'aria-hidden' ) ) ===
				'true',
			'Condition initialization does not expose a statically Hidden field'
		);
		assert(
			( await first.locator( '[data-field-id="7"]' ).isVisible() ) &&
				! ( await first.locator( '[data-field-id="8"]' ).isVisible() ),
			'Hidden sources work while Internal source references cannot match'
		);
		assert(
			( await first.locator( '[data-field-id="7"]' ).getAttribute( 'class' ) ).includes(
				'logical-forms-row-start'
			),
			'First displayed field starts its saved row after Hidden and Internal siblings'
		);
		assert(
			( await first.locator( '[name="logical_forms[confirmations][9]"]' ).count() ) === 0 &&
				( await first
					.locator( '[name="logical_forms[fields][10][first]"]' )
					.inputValue() ) === 'Ada' &&
				( await first
					.locator( '[name="logical_forms[fields][11][]"]:checked' )
					.count() ) === 2,
			'Hidden Email skips repeat controls; Compound and choices retain native defaults'
		);
		await first
			.locator( '[name="logical_forms[fields][7]"]' )
			.fill( 'discard this when inactive' );
		await campaign.evaluate( ( input ) => {
			input.value = 'other';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		assert(
			! ( await first.locator( '[data-field-id="7"]' ).isVisible() ) &&
				( await first.locator( '[name="logical_forms[fields][7]"]' ).inputValue() ) ===
					'' &&
				( await second.locator( '[data-field-id="7"]' ).isVisible() ),
			'Conditional inactivity clears targets without crossing repeated form roots'
		);
		await campaign.evaluate( ( input ) => {
			input.value = 'campaign';
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		assert(
			! ( await campaign.isVisible() ) &&
				( await campaign.inputValue() ) === 'campaign' &&
				( await first.locator( '[data-field-id="7"]' ).isVisible() ),
			'Dynamic Hidden values remain available without becoming visually exposed'
		);
		await front.setViewportSize( { width: 390, height: 850 } );
		assert(
			! ( await campaign.isVisible() ) &&
				( await first.locator( '[data-field-id="7"]' ).isVisible() ),
			'Narrow layouts preserve static hiding and displayed row content'
		);
		await front.screenshot( { path: path.join( output, 'mobile.png' ) } );
		await first.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Visibility browser' );
		await first.evaluate( ( form ) => {
			for ( const id of [ 5, 6, 12 ] ) {
				const forged = document.createElement( 'input' );
				forged.type = 'hidden';
				forged.name = `logical_forms[fields][${ id }]`;
				forged.value = 'public-forgery';
				form.append( forged );
			}
			form.querySelector( '[name="logical_forms[fields][9]"]' ).value = 'invalid';
		} );
		const rejected = await Promise.all( [
			front.waitForNavigation(),
			first.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			rejected[ 0 ].status() === 422 &&
				( await first.locator( '.logical-forms-errors' ).textContent() ).includes(
					'site administrator'
				) &&
				( await first.locator( '.logical-forms-errors a' ).count() ) === 0,
			'Invisible value errors give general PHP feedback without an unusable focus link'
		);
		assert(
			! ( await first.evaluate( ( form ) => form.outerHTML ) ).includes( 'public-forgery' ),
			'Forged Internal values are not redisplayed after a rejected POST'
		);
		await first.evaluate( ( form ) => {
			form.querySelector( '[name="logical_forms[fields][9]"]' ).value = 'hidden@example.com';
		} );
		await Promise.all( [
			front.waitForNavigation(),
			first.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await front.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'Corrected JS submission succeeds with Internal defaults and Hidden typed values'
		);

		const native = await browser.newContext( {
			ignoreHTTPSErrors: true,
			javaScriptEnabled: false,
		} );
		const nativePage = await native.newPage();
		await nativePage.goto( fixture.public_url );
		const nativeForm = nativePage.locator( 'form.logical-forms' ).first();
		assert(
			! ( await nativeForm.locator( '[data-field-id="4"]' ).isVisible() ) &&
				( await nativeForm.locator( '[data-field-id="5"]' ).count() ) === 0,
			'No-JavaScript markup hides Hidden fields and omits Internal fields'
		);
		await nativeForm.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Visibility noJS' );
		await Promise.all( [
			nativePage.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await nativePage.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'No-JavaScript submissions apply the same Internal/default/conditional policy'
		);
		await nativePage.goto( fixture.public_url );
		await nativeForm.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Rejected noJS' );
		await nativeForm.locator( '[name="logical_forms[fields][9]"]' ).evaluate( ( input ) => {
			input.value = 'invalid';
		} );
		const nativeRejected = await Promise.all( [
			nativePage.waitForNavigation(),
			nativeForm.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			nativeRejected[ 0 ].status() === 422 &&
				( await nativeForm.locator( '.logical-forms-errors' ).textContent() ).includes(
					'site administrator'
				),
			'No-JavaScript Hidden validation errors retain the same general feedback'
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
					requests,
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
