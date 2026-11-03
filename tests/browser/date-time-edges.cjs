/** Picker hooks, time-spinner/keyboard behavior, cleanup and library fallback. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const checks = [];

/** Stop on observable picker behavior that would change the submitted value. */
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
	try {
		const page = await browser.newPage( { ignoreHTTPSErrors: true } );
		await page.addInitScript( () => {
			window.temporalEvents = { before: 0, ready: 0, change: 0 };
			for ( const type of [ 'datepicker', 'timepicker' ] ) {
				document.addEventListener( 'logicalforms:' + type + ':before-init', ( event ) => {
					++window.temporalEvents.before;
					event.detail.options.onChange = () => ++window.temporalEvents.change;
				} );
				document.addEventListener( 'logicalforms:' + type + ':ready', ( event ) => {
					if ( event.detail.instance && event.detail.element && event.detail.form )
						++window.temporalEvents.ready;
				} );
			}
		} );
		await page.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const first = page.locator( 'form.logical-forms' ).first();
		const time = first.locator( '[name="logical_forms[fields][5]"]' );
		const date = first.locator( '[name="logical_forms[fields][4]"]' );
		assert(
			await page.evaluate( () => temporalEvents.before === 4 && temporalEvents.ready === 4 ),
			'Before-init and ready hooks expose each actual enhanced element once'
		);
		await time.click();
		await page
			.locator( '.flatpickr-calendar.open .flatpickr-minute' )
			.locator( '..' )
			.locator( '.arrowUp' )
			.click();
		assert(
			( await time.inputValue() ) === '2:15 PM',
			'Time spinner uses the anchored 30-minute increment across an hour'
		);
		assert(
			await page.evaluate( () => temporalEvents.change > 0 ),
			'Extension onChange callbacks remain active alongside plugin validation'
		);
		await first.locator( '[name="logical_forms[fields][3]"]' ).click();
		await date.click();
		await page.locator( '.flatpickr-calendar.open .flatpickr-day.selected' ).focus();
		await page.keyboard.press( 'ArrowRight' );
		await page.keyboard.press( 'Enter' );
		assert(
			( await date.inputValue() ) === '03/01/2028',
			'Keyboard day navigation and Enter select a real calendar date'
		);
		await first.evaluate( ( form ) => {
			window.undoTemporalHide = form.logicalFormsConditions.addFilter(
				'field_visibility',
				( value, field, context ) => ( context.fieldId === 5 ? false : value )
			);
			form.logicalFormsConditions.refresh();
		} );
		assert(
			( await time.isDisabled() ) &&
				( await time.inputValue() ) === '' &&
				( await time.evaluate(
					( input ) =>
						input._flatpickr.selectedDates.length === 0 &&
						input.validationMessage === ''
				) ),
			'Conditional inactivity clears the native Time, picker selection and active validity'
		);
		await first.evaluate( ( form ) => {
			window.undoTemporalHide();
			form.logicalFormsConditions.refresh();
		} );
		assert(
			! ( await time.isDisabled() ) && ( await time.inputValue() ) === '',
			'Reactivation does not silently restore a discarded Time default'
		);
		await page.evaluate( () =>
			document.dispatchEvent( new CustomEvent( 'logicalforms:temporal:initialize' ) )
		);
		assert(
			await page.evaluate( () => temporalEvents.ready === 4 ),
			'Explicit reinitialization never duplicates existing picker instances/hooks'
		);
		await time.evaluate( ( input ) => input._flatpickr.destroy() );
		await page.evaluate( () =>
			document.dispatchEvent( new CustomEvent( 'logicalforms:temporal:initialize' ) )
		);
		assert(
			( await time.evaluate( ( input ) => !! input._flatpickr?.config ) ) &&
				( await page.evaluate( () => temporalEvents.ready === 5 ) ),
			'A destroyed picker can be reinitialized with old listeners removed'
		);
		await page.screenshot( { path: path.join( root, 'artifacts/date-time/desktop.png' ) } );
		const fallback = await browser.newPage( { ignoreHTTPSErrors: true } );
		await fallback.route( '**/temporal-picker.min.js*', ( route ) => route.abort() );
		await fallback.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const raw = fallback
			.locator( 'form.logical-forms' )
			.first()
			.locator( '[name="logical_forms[fields][4]"]' );
		await raw.fill( 'not a date' );
		await raw.press( 'Tab' );
		assert(
			! ( await raw.evaluate( ( input ) => !! input._flatpickr ) ) &&
				( await raw.inputValue() ) === 'not a date' &&
				( await raw.getAttribute( 'aria-invalid' ) ) === null,
			'A missing picker bundle keeps typed input without premature feedback'
		);
		await fallback
			.locator( 'form.logical-forms' )
			.first()
			.locator( 'button[type=submit]' )
			.click();
		assert(
			( await raw.getAttribute( 'aria-invalid' ) ) === 'true',
			'Plain fallback reveals validation on submission without needing the picker bundle'
		);
		fs.writeFileSync(
			path.join( root, 'artifacts/date-time/picker-edges.json' ),
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error.stack );
	process.exitCode = 1;
} );
