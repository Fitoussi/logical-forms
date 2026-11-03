/** Real builder and JS/no-JS acceptance for the four simple field providers. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) )
);
const ids = fixture.basic_fields;
const output = path.join( root, 'artifacts/basic-field-batch' );
const checks = [];
const errors = [];
const requests = [];

/** Record an observable acceptance result. */
function assert( valid, label ) {
	if ( ! valid ) throw new Error( label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	let page;
	try {
		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1100 },
		} );
		await context.addCookies( fixture.cookies );
		page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) )
				requests.push( request.url() );
		} );
		const url = `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`;
		await page.goto( url, { waitUntil: 'networkidle' } );

		/** Use the existing builder command interface and await real queued work. */
		async function command( name, ...args ) {
			return page.locator( '[data-drag-prototype]' ).evaluate(
				async ( element, call ) => {
					const result = await element.logicalFormsBuilder[ call.name ](
						...call.args
					);
					await element.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		}

		const panel = page.locator( '[data-builder-options]' );
		const previousSection = await command( 'getField', ids.section );
		const description =
			previousSection.settings.help === 'A useful introduction.'
				? 'A useful introduction. Updated.'
				: 'A useful introduction.';
		await command( 'selectField', ids.section );
		assert(
			await panel.locator( '[data-setting-key=label]' ).isVisible(),
			'Section settings are ordinary PHP controls'
		);
		await panel.locator( '[data-setting-key=label]' ).fill( 'Your details' );
		assert(
			( await page
				.locator(
					`[data-drag-key="${ ids.section }"] .logical-forms-section-heading`
				)
				.textContent() ) === 'Your details',
			'Section heading updates locally'
		);
		await panel.locator( '[data-setting-key=help]' ).fill( description );
		assert(
			( await page
				.locator(
					`[data-drag-key="${ ids.section }"] .logical-forms-section-description`
				)
				.textContent() ) === description,
			'Section description updates locally'
		);
		await panel.locator( '[data-setting-group=appearance] > summary' ).click();
		await panel.locator( '[data-setting-key=divider]' ).uncheck();
		assert(
			await page.locator( `[data-drag-key="${ ids.section }"] hr` ).isHidden(),
			'Section divider has a local appearance toggle'
		);
		await page.locator( '[data-drag-undo]' ).click();
		await command( 'whenIdle' );
		assert(
			await page.locator( `[data-drag-key="${ ids.section }"] hr` ).isVisible(),
			'Undo restores the Section divider'
		);

		await command( 'selectField', ids.consent );
		assert(
			( await panel.locator( '[data-setting-key=default]' ).count() ) === 0 &&
				( await panel.locator( '[data-setting-key=visibility]' ).count() ) === 0,
			'Consent cannot be prechecked or configured as hidden/internal'
		);
		await panel
			.locator( '[data-setting-key=agreement]' )
			.fill(
				'Read <a href="javascript:alert(1)" onclick="bad()">the terms</a><input name="evil">'
			);
		const agreement = page.locator(
			`[data-drag-key="${ ids.consent }"] [data-consent-agreement]`
		);
		assert(
			( await agreement
				.locator( 'input,[onclick],[href^="javascript:"]' )
				.count() ) === 0 &&
				( await agreement.textContent() ).includes( 'the terms' ),
			'Unsaved agreement preview retains safe text and removes unsafe HTML'
		);
		await panel
			.locator( '[data-setting-key=agreement]' )
			.fill( 'I accept <a href="https://example.com/terms">the terms</a>.' );
		await panel.locator( '[data-setting-key=required]' ).uncheck();
		assert(
			! ( await command( 'getField', ids.consent ) ).settings.required,
			'Consent Required can be changed without a request'
		);
		await panel.locator( '[data-setting-key=required]' ).check();

		await command( 'selectField', ids.slider );
		assert(
			( await panel.locator( '[data-setting-key=required]' ).count() ) === 0,
			'Slider has no misleading Required switch'
		);
		await panel.locator( '[data-setting-group=advanced] > summary' ).click();
		await panel.locator( '[data-setting-key=default]' ).fill( '0.5' );
		assert(
			( await page
				.locator( `[data-drag-key="${ ids.slider }"] [data-slider-value]` )
				.textContent() ) === '0.5',
			'Slider initial value and output update locally'
		);

		await command( 'selectField', ids.rating );
		await panel.locator( '[data-setting-key=scale]' ).selectOption( '10' );
		assert(
			( await page
				.locator( `[data-drag-key="${ ids.rating }"] input[type=radio]` )
				.count() ) === 10,
			'Rating scale rebuilds its repeated preview controls locally'
		);
		await page.locator( '[data-drag-undo]' ).click();
		await command( 'whenIdle' );
		assert(
			( await page
				.locator( `[data-drag-key="${ ids.rating }"] input[type=radio]` )
				.count() ) === 5,
			'Undo restores the prior Rating scale'
		);
		assert(
			requests.length === 0,
			'All standard field edits issue zero automatic REST render requests'
		);
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' )?.disabled
		);
		await page.reload( { waitUntil: 'networkidle' } );
		assert(
			( await command( 'getField', ids.section ) ).settings.label ===
				'Your details' &&
				( await command( 'getField', ids.slider ) ).settings.default === '0.5',
			'Versioned Save and reload preserve the new providers settings'
		);
		await command( 'selectField', ids.rating );
		await page
			.locator( `[data-drag-key="${ ids.rating }"]` )
			.scrollIntoViewIfNeeded();
		await page.screenshot( {
			path: path.join( output, 'builder.png' ),
			fullPage: true,
		} );
		await page.setViewportSize( { width: 850, height: 900 } );
		assert(
			await page
				.locator( `[data-drag-key="${ ids.rating }"] .logical-forms-rating` )
				.evaluate( ( node ) => node.scrollWidth <= node.clientWidth + 1 ),
			'Rating controls fit a narrow builder column'
		);

		for ( const javaScriptEnabled of [ true, false ] ) {
			const front = await browser.newContext( {
				ignoreHTTPSErrors: true,
				javaScriptEnabled,
				viewport: { width: 1000, height: 1100 },
			} );
			const visitor = await front.newPage();
			visitor.on( 'pageerror', ( error ) => errors.push( error.message ) );
			await visitor.goto( fixture.public_url, { waitUntil: 'networkidle' } );
			let forms = visitor.locator(
				`form[data-logical-form="${ fixture.form_id }"]`
			);
			let form = forms.first();
			const field = ( id ) =>
				form.locator( `[name="logical_forms[fields][${ id }]"]` );
			assert( ( await forms.count() ) === 2, 'Repeated instances remain allowed' );
			assert(
				! ( await field( ids.consent ).isChecked() ),
				'Consent begins unchecked in every rendering mode'
			);
			assert(
				( await field( ids.section ).count() ) === 0,
				'Section has no submission name'
			);
			await field( 1 ).selectOption( 'design' );
			await field( 3 ).fill( 'show' );

			if ( javaScriptEnabled ) {
				assert(
					await form.locator( `[data-field-id="${ ids.section }"]` ).isHidden(),
					'Unchecked Consent is not incorrectly read as accepted by JS conditions'
				);
				await field( ids.consent ).check();
				assert(
					await form
						.locator( `[data-field-id="${ ids.section }"]` )
						.isVisible(),
					'Accepting Consent shows its Section target locally'
				);
				assert(
					await forms
						.nth( 1 )
						.locator( `[data-field-id="${ ids.section }"]` )
						.isHidden(),
					'Conditional sources are scoped to the submitted form instance'
				);
				await field( ids.slider ).focus();
				await visitor.keyboard.press( 'ArrowRight' );
				assert(
					( await field( ids.slider ).inputValue() ) === '1' &&
						( await form.locator( '[data-slider-value]' ).textContent() ) ===
							'1',
					'Native slider keyboard increment updates the readable value'
				);
				await field( 3 ).fill( 'hide' );
				assert(
					await field( ids.slider ).isDisabled(),
					'Inactive Slider is omitted through disabled native controls'
				);
				await field( 3 ).fill( 'show' );
				assert(
					( await field( ids.slider ).inputValue() ) === '0.5' &&
						( await form.locator( '[data-slider-value]' ).textContent() ) ===
							'0.5',
					'Reactivated Slider restores a consistent initial position and output'
				);
				await field( ids.rating ).nth( 2 ).focus();
				await visitor.keyboard.press( 'Space' );
				await visitor.keyboard.press( 'ArrowRight' );
				assert(
					await field( ids.rating ).nth( 3 ).isChecked(),
					'Rating supports native keyboard selection'
				);
				await form
					.locator( `[data-field-id="${ ids.rating }"] [data-clear-choice]` )
					.click();
				assert(
					( await form
						.locator( '.logical-forms-rating input:checked' )
						.count() ) === 0,
					'Optional Rating can be cleared'
				);
				await form
					.locator( `.logical-forms-rating-choice:has(input[value="4"])` )
					.click();
				await visitor.screenshot( {
					path: path.join( output, 'frontend.png' ),
					fullPage: true,
				} );
			} else {
				assert(
					await form.locator( '[data-slider-value]' ).isHidden(),
					'No-JS Slider omits a readout that could become stale'
				);
				// Bypass native Required only to prove PHP protects the same submission.
				await form.evaluate( ( node ) => {
					node.noValidate = true;
				} );
				await Promise.all( [
					visitor.waitForNavigation(),
					form.locator( '[type=submit]' ).click(),
				] );
				forms = visitor.locator(
					`form[data-logical-form="${ fixture.form_id }"]`
				);
				form = forms.first();
				assert(
					( await form.locator( '.logical-forms-errors' ).count() ) === 1,
					'No-JS PHP submission rejects missing Consent'
				);
				await field( ids.consent ).check();
				await form
					.locator( '.logical-forms-rating-choice:has(input[value="2"])' )
					.click();
				await field( ids.slider ).evaluate( ( input ) => {
					input.value = '1.5';
				} );
			}
			await Promise.all( [
				visitor.waitForNavigation(),
				form.locator( '[type=submit]' ).click(),
			] );
			assert(
				( await visitor.locator( '.logical-forms-confirmation' ).count() ) > 0,
				`${
					javaScriptEnabled ? 'JS' : 'No-JS'
				} native POST accepts all four field types`
			);
			await front.close();
		}
		assert( errors.length === 0, 'No uncaught builder or frontend JS errors' );
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, requests }, null, 2 )
		);
	} catch ( error ) {
		if ( page )
			await page.screenshot( {
				path: path.join( output, 'failure.png' ),
				fullPage: true,
			} );
		throw error;
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
