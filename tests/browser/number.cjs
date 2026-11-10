/** Number builder settings, native validation, error redisplay and submissions. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/number-field' );
const checks = [];
const errors = [];
const requests = [];

/**
 * Record meaningful browser behavior or stop at the first failed expectation.
 *
 * @param {boolean} valid Whether the expectation holds.
 * @param {string} message Acceptance label.
 * @return {void}
 */
function assert( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await chromium.launch( { headless: true, executablePath: process.env.CHROME_EXECUTABLE } );
	let failure;

	try {
		const admin = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1440, height: 1050 } } );
		await admin.addCookies( fixture.cookies );
		const page = await admin.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/logical-forms/v1/forms/' ) && [ 'POST', 'PUT' ].includes( request.method() ) ) {
				requests.push( { url: request.url(), method: request.method() } );
			}
		} );
		await page.goto( `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`, { waitUntil: 'networkidle' } );
		await page.waitForFunction( () => document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder );

		/**
		 * Call the actual builder facade and wait only for its current queue.
		 *
		 * @param {string} name Command name.
		 * @param {...*} args Command arguments.
		 * @return {Promise<*>} Command result.
		 */
		async function command( name, ...args ) {
			return page.locator( '[data-form-builder]' ).evaluate( async ( element, command ) => {
				const result = await element.logicalFormsBuilder[ command.name ]( ...command.args );
				await element.logicalFormsBuilder.whenIdle();
				return result;
			}, { name, args } );
		}

		/**
		 * Save the current draft through its real guarded REST route.
		 *
		 * @return {Promise<number>} HTTP status.
		 */
		async function save() {
			const response = page.waitForResponse( ( response ) => response.request().method() === 'PUT' && response.url().includes( '/logical-forms/v1/forms/' ) );
			await page.locator( '[data-builder-save]' ).click();
			const status = ( await response ).status();
			await page.waitForFunction( () => ! document.querySelector( '.logical-forms-drag-workspace' ).inert );
			return status;
		}

		assert( await page.locator( '[data-drag-type=number] .logical-forms-icon-number' ).count() === 1, 'Number palette uses the shared icon' );
		const created = await command( 'addField', 'number' );
		assert( Number.isSafeInteger( created ) && requests.some( ( request ) => request.url.includes( '/builder/fields' ) ), 'REST creates a Number with a server-allocated ID' );
		await command( 'selectField', fixture.number_id );
		await page.locator( '[data-setting-group=advanced] > summary' ).click();
		const settingOrder = await page.locator( '[data-setting-key]' ).evaluateAll( ( controls ) => controls.map( ( control ) => control.dataset.settingKey ) );
		assert( settingOrder.indexOf( 'required' ) > settingOrder.indexOf( 'placeholder' ), 'Required follows Placeholder in Number settings' );
		const card = page.locator( `[data-drag-key="${ fixture.number_id }"]` );
		const input = () => card.locator( 'input[type=number]' );
		const before = requests.length;

		for ( const [ key, value ] of Object.entries( { placeholder: 'Enter a quantity', min: '-10', max: '10', step: '0.1', default: '2.5' } ) ) {
			await page.locator( `[data-setting-key="${ key }"]` ).fill( value );
		}
		await page.locator( '[data-setting-key=required]' ).check();
		await command( 'whenIdle' );
		assert( await input().getAttribute( 'min' ) === '-10' && await input().getAttribute( 'max' ) === '10' && await input().getAttribute( 'step' ) === '0.1', 'Local edits update numeric bounds and step' );
		assert( await input().inputValue() === '2.5' && await input().getAttribute( 'placeholder' ) === 'Enter a quantity', 'Default and placeholder preview locally' );
		assert( await input().isDisabled() && await input().getAttribute( 'name' ) === null, 'Builder Number stays inert and unnamed' );
		assert( requests.length === before, 'Ordinary numeric settings send no REST requests' );
		await page.locator( '[data-setting-key=min]' ).fill( '' );
		await command( 'whenIdle' );
		assert( await input().getAttribute( 'min' ) === null, 'Clearing a bound removes the old native attribute' );
		await command( 'updateField', fixture.number_id, { default: '0.2', step: '1' } );
		assert( await save() === 200, 'Numeric settings save with authoritative validation' );
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', fixture.number_id );
		const saved = await command( 'getField', fixture.number_id );
		assert( saved.settings.default === '0.2' && saved.settings.step === '1' && saved.settings.min === '', 'Number settings survive Save and reload as strings' );
		await command( 'updateField', fixture.number_id, { min: '20' } );
		const rejected = await save();
		assert( [ 400, 422 ].includes( rejected ), 'Conflicting bounds are rejected by Save' );
		await command( 'updateField', fixture.number_id, { min: '', label: 'Quantity revised ' + created } );
		assert( await save() === 200, 'Correcting invalid settings allows the draft to save' );
		const refreshed = requests.length;
		await command( 'refreshField', fixture.number_id );
		assert( requests.length > refreshed && await input().getAttribute( 'step' ) === '1', 'Explicit server refresh remains available' );
		const duplicate = await command( 'duplicateField', fixture.number_id );
		assert( duplicate !== fixture.number_id && ( await command( 'getField', duplicate ) ).settings.default === '0.2', 'Duplication copies independent numeric settings' );
		await command( 'selectField', fixture.number_id );
		await page.screenshot( { path: path.join( output, 'builder.png' ), fullPage: true } );

		const visitor = await browser.newContext( { ignoreHTTPSErrors: true } );
		const publicPage = await visitor.newPage();
		publicPage.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await publicPage.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const form = () => publicPage.locator( 'form.logical-forms' ).first();
		const number = () => form().locator( `[name="logical_forms[fields][${ fixture.number_id }]"]` );
		assert( await publicPage.locator( 'form.logical-forms' ).count() === 2 && await number().inputValue() === '0.2', 'Repeated embeds render independent controls with configured defaults' );
		await form().locator( '[name="logical_forms[fields][3]"]' ).fill( 'Number browser QA' );
		await number().fill( '0.3' );
		assert( await number().evaluate( ( input ) => input.validity.stepMismatch ), 'Native validation uses the configured default as a step base' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle' } ), form().evaluate( ( element ) => { element.noValidate = true; element.requestSubmit(); } ) ] );
		assert( await number().getAttribute( 'aria-invalid' ) === 'true' && await number().inputValue() === '0.3', 'Server rejects a step mismatch and redisplays the submitted candidate' );
		await number().fill( '1.2' );
		assert( await number().evaluate( ( input ) => input.checkValidity() && input.defaultValue === '0.2' ), 'Error redisplay keeps the configured native step base and accepts a corrected increment' );
		await number().fill( '1e3' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle' } ), form().evaluate( ( element ) => { element.noValidate = true; element.requestSubmit(); } ) ] );
		assert( await number().getAttribute( 'aria-invalid' ) === 'true' && ( await publicPage.locator( '.logical-forms-field-error' ).allTextContents() ).join( ' ' ).includes( 'exponent' ), 'Server rejects scientific notation even when the browser accepts that syntax' );
		await number().fill( '1.2' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle' } ), form().evaluate( ( element ) => element.requestSubmit() ) ] );
		assert( await publicPage.locator( '.logical-forms-confirmation' ).count() > 0, 'Corrected native submission reaches confirmation' );

		const native = await browser.newContext( { ignoreHTTPSErrors: true, javaScriptEnabled: false } );
		const nativePage = await native.newPage();
		await nativePage.goto( fixture.public_url );
		const nativeForm = nativePage.locator( 'form.logical-forms' ).first();
		await nativeForm.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Number no-JS QA' );
		await nativeForm.locator( `[name="logical_forms[fields][${ fixture.number_id }]"]` ).fill( '2.2' );
		await Promise.all( [ nativePage.waitForNavigation(), nativeForm.locator( 'button[type=submit]' ).click() ] );
		assert( await nativePage.locator( '.logical-forms-confirmation' ).count() > 0, 'Native Number submits successfully with JavaScript disabled' );
		await publicPage.goto( fixture.public_url );
		await publicPage.setViewportSize( { width: 390, height: 900 } );
		assert( await number().evaluate( ( input ) => input.getBoundingClientRect().right <= window.innerWidth ), 'Number stays within the mobile form width' );
		await publicPage.screenshot( { path: path.join( output, 'mobile.png' ), fullPage: true } );
		assert( errors.length === 0, 'No browser JavaScript errors occurred' );
	} catch ( error ) {
		failure = error;
		console.error( error.stack );
	} finally {
		fs.writeFileSync( path.join( output, 'browser.json' ), JSON.stringify( { passed: checks.length, checks, errors, requests, failure: failure?.message || null }, null, 2 ) );
		await browser.close();
	}

	if ( failure ) process.exitCode = 1;
} )();
