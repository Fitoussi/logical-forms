/** Exercise local style editing and real JS/no-JS component submissions. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/temporal-styles' );
const checks = [];
const errors = [];

/** Stop on failed acceptance and retain a readable evidence log. */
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
			viewport: { width: 1440, height: 1000 },
		} );
		await admin.addCookies( fixture.cookies );
		const builder = await admin.newPage();
		builder.on( 'pageerror', ( error ) => errors.push( error.message ) );
		const renders = [];
		builder.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) renders.push( request.url() );
		} );
		await builder.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);
		await builder
			.locator( '[data-drag-prototype]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 5 ) );
		const style = builder.locator( '[data-setting-key=input_style]' );
		assert(
			( await style.inputValue() ) === 'dropdowns',
			'Date exposes the saved Input style setting'
		);
		await style.selectOption( 'picker' );
		assert(
			( await builder
				.locator( '[data-drag-key="5"] input[data-temporal-type=date]' )
				.count() ) === 1,
			'Date switches to a text/picker preview locally'
		);
		await style.selectOption( 'dropdowns' );
		await builder.locator( '[data-setting-key=format]' ).selectOption( 'd/m/Y' );
		assert(
			(
				await builder
					.locator( '[data-drag-key="5"] [data-temporal-part]' )
					.evaluateAll( ( nodes ) => nodes.map( ( node ) => node.dataset.temporalPart ) )
			 ).join( ',' ) === 'day,month,year',
			'Date format controls native dropdown order locally'
		);
		await builder.locator( '[data-setting-group=appearance]' ).evaluate( ( node ) => {
			node.open = true;
		} );
		const order = await builder
			.locator( '[data-setting-group=appearance] [data-setting-key]' )
			.evaluateAll( ( nodes ) => nodes.map( ( node ) => node.dataset.settingKey ) );
		assert(
			order.indexOf( 'hide_label' ) === order.indexOf( 'placeholder' ) + 1 &&
				! order.includes( 'enhanced' ),
			'Hide label follows Placeholder and the Enhanced checkbox is removed'
		);
		await builder
			.locator( '[data-drag-prototype]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 6 ) );
		await style.selectOption( 'picker' );
		assert(
			( await builder
				.locator( '[data-drag-key="6"] input[data-temporal-type=time]' )
				.count() ) === 1,
			'Time switches from parts to picker locally'
		);
		await style.selectOption( 'separate' );
		await builder.locator( '[data-setting-key=format]' ).selectOption( 'H:i' );
		assert(
			( await builder.locator( '[data-drag-key="6"] [data-temporal-part]' ).count() ) === 2,
			'24-hour Time removes AM/PM locally'
		);
		await builder.locator( '[data-drag-undo]' ).click();
		assert(
			( await builder.locator( '[data-drag-key="6"] [data-temporal-part]' ).count() ) === 3,
			'Undo restores the 12-hour component layout'
		);
		assert( renders.length === 0, 'No standard style/format edit requested a REST render' );
		await builder.locator( '[data-setting-group=appearance]' ).evaluate( ( node ) => {
			node.open = true;
		} );
		await builder.locator( '[data-setting-key=hour_label]' ).fill( 'Hours custom' );
		assert(
			( await builder
				.locator( '[data-setting-key=hour_label]' )
				.evaluate(
					( node ) => node.closest( '[data-setting-group]' ).dataset.settingGroup
				) ) === 'general',
			'Component labels are beside Input style and Format in General'
		);
		assert(
			(
				await builder
					.locator( '[data-drag-key="6"] .logical-forms-temporal-sub-label' )
					.allTextContents()
			 )[ 0 ] === 'Hours custom',
			'Time sub-label editing updates its native preview locally'
		);
		await builder.locator( '[data-setting-key=format]' ).selectOption( 'H:i' );
		assert(
			! ( await builder.locator( '[data-setting-key=period_label]' ).isVisible() ),
			'AM/PM label setting is hidden for 24-hour Time'
		);
		await style.selectOption( 'picker' );
		assert(
			! ( await builder.locator( '[data-setting-key=hour_label]' ).isVisible() ) &&
				( await builder.locator( '[data-setting-key=placeholder]' ).isVisible() ),
			'Picker style shows Placeholder and hides unused component captions'
		);
		await builder.reload( { waitUntil: 'networkidle' } );
		await builder
			.locator( '[data-drag-prototype]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 5 ) );
		await builder.locator( '[data-setting-group=appearance] > summary' ).evaluate( ( node ) => {
			node.parentElement.open = true;
		} );
		const customDayLabel = 'Day of visit ' + Date.now();
		await builder.locator( '[data-setting-key=day_placeholder]' ).fill( customDayLabel );
		await builder.locator( '[data-builder-save]' ).click();
		await builder.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await builder.reload( { waitUntil: 'networkidle' } );
		await builder
			.locator( '[data-drag-prototype]' )
			.evaluate( ( node ) => node.logicalFormsBuilder.selectField( 5 ) );
		assert(
			( await builder.locator( '[data-setting-key=day_placeholder]' ).inputValue() ) ===
				customDayLabel,
			'Custom Date dropdown prompt persists through Save and reload'
		);
		await builder.screenshot( { path: path.join( output, 'builder.png' ) } );
		// Discard the unsaved test draft; do not change persisted fixture settings.
		await admin.close();

		for ( const javaScriptEnabled of [ true, false ] ) {
			const context = await browser.newContext( {
				ignoreHTTPSErrors: true,
				javaScriptEnabled,
				viewport: { width: 1440, height: 1000 },
			} );
			const page = await context.newPage();
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );
			await page.goto( fixture.public_url, { waitUntil: 'networkidle' } );
			const form = page.locator( 'form.logical-forms' ).first();
			const field = ( id ) => form.locator( `[data-field-id="${ id }"]` );
			const part = ( id, name ) => field( id ).locator( `[data-temporal-part=${ name }]` );
			const label = javaScriptEnabled ? 'Styles JS' : 'Styles noJS';
			assert(
				( await part( 5, 'year' ).inputValue() ) === '2028' &&
					( await part( 6, 'hour' ).inputValue() ) === '1',
				label + ': canonical defaults populate parts'
			);
			assert(
				( await field( 8 ).locator( '[data-temporal-part]' ).count() ) === 2 &&
					( await form.locator( '[data-field-id="10"]' ).count() ) === 0,
				label + ': 24-hour and Internal markup follow the field contracts'
			);
			if ( javaScriptEnabled ) {
				assert(
					await page
						.locator( 'input[data-temporal-enhanced=true]' )
						.evaluateAll( ( nodes ) => nodes.every( ( node ) => !! node._flatpickr ) ),
					'Every picker-style control initializes automatically'
				);
				await part( 5, 'year' ).selectOption( '2026' );
				await part( 5, 'month' ).selectOption( '10' );
				await part( 5, 'day' ).selectOption( '30' );
				assert(
					! ( await field( 11 ).isVisible() ),
					'Dropdown component changes drive live Date conditions'
				);
				assert(
					await page
						.locator( 'form.logical-forms' )
						.nth( 1 )
						.locator( '[data-field-id="11"]' )
						.isVisible(),
					'Repeated forms keep independent component/condition state'
				);
				await form.evaluate( ( node ) => node.reset() );
				assert(
					( await part( 5, 'year' ).inputValue() ) === '2028' &&
						( await field( 11 ).isVisible() ),
					'Reset restores canonical component defaults and conditions'
				);
			}
			await form.locator( '[name="logical_forms[fields][3]"]' ).fill( label );
			await field( 4 ).locator( 'input' ).fill( '30/10/2026' );
			await part( 5, 'day' ).selectOption( '' );
			await part( 6, 'minute' ).fill( '' );
			if ( javaScriptEnabled ) {
				await field( 7 ).locator( 'input' ).fill( '2:00 AM' );
				await form.locator( '[name="logical_forms[fields][3]"]' ).click();
				assert(
					( await form.locator( '.logical-forms-field-error' ).count() ) === 0,
					'Incomplete components and valid unbounded times show no errors before a submit attempt'
				);
				await field( 7 ).locator( 'input' ).fill( '1:30 PM' );
				await form.locator( 'button[type=submit]' ).click();
				assert(
					! page.url().includes( 'lforms_receipt' ) &&
						( await field( 5 ).locator( '.logical-forms-field-error' ).count() ) === 1,
					'JS rejects incomplete Date parts before sending'
				);
				assert(
					( await field( 5 ).locator( '.logical-forms-field-error' ).textContent() ) ===
						'Enter a complete, valid date.',
					'Syntax feedback does not claim a bound was violated'
				);
				const rejected = await Promise.all( [
					page.waitForNavigation(),
					form.evaluate( ( node ) => HTMLFormElement.prototype.submit.call( node ) ),
				] );
				assert(
					rejected[ 0 ].status() === 422,
					'PHP independently rejects incomplete parts when JS is bypassed'
				);
			} else {
				const rejected = await Promise.all( [
					page.waitForNavigation(),
					form.locator( 'button[type=submit]' ).click(),
				] );
				assert(
					rejected[ 0 ].status() === 422,
					'No-JS incomplete Date/Time parts receive field validation errors'
				);
			}
			assert(
				( await part( 5, 'year' ).inputValue() ) === '2028' &&
					( await part( 5, 'day' ).inputValue() ) === '' &&
					( await part( 6, 'hour' ).inputValue() ) === '1' &&
					( await part( 6, 'minute' ).inputValue() ) === '',
				label + ': partial values survive PHP error redisplay'
			);
			await part( 5, 'day' ).selectOption( '29' );
			await part( 6, 'minute' ).fill( '30' );
			const offstep = await Promise.all( [
				page.waitForNavigation(),
				javaScriptEnabled
					? form.evaluate( ( node ) => HTMLFormElement.prototype.submit.call( node ) )
					: form.locator( 'button[type=submit]' ).click(),
			] );
			assert(
				offstep[ 0 ].status() === 422 &&
					( await part( 6, 'minute' ).inputValue() ) === '30',
				label + ': PHP enforces the Minimum-anchored interval without rounding'
			);
			await part( 6, 'minute' ).fill( '45' );
			await part( 8, 'hour' ).fill( '0' );
			await part( 8, 'minute' ).fill( '0' );
			await page.screenshot( {
				path: path.join( output, javaScriptEnabled ? 'frontend.png' : 'nojs.png' ),
			} );
			await Promise.all( [
				page.waitForNavigation(),
				form.locator( 'button[type=submit]' ).click(),
			] );
			assert(
				( await page.locator( '.logical-forms-confirmation' ).count() ) > 0,
				label + ': corrected native components and picker text submit successfully'
			);
			await context.close();
		}
		assert( errors.length === 0, 'Builder and frontend produced no JavaScript errors' );
	} catch ( error ) {
		failure = error;
		console.error( error.stack );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, failure: failure?.message || null }, null, 2 )
		);
		await browser.close();
	}
	if ( failure ) process.exitCode = 1;
} )();
