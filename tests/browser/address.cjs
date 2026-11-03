/** Address fixed-layout editing, local previews and native submissions. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const output = path.join( root, 'artifacts/address-field' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const checks = [];
const errors = [];
const requests = [];

/**
 * Record one meaningful acceptance condition or stop with its explanation.
 *
 * @param {boolean} valid Whether the behavior matched expectations.
 * @param {string} label Acceptance description.
 * @return {void}
 */
function assert( valid, label ) {
	if ( ! valid ) {
		throw new Error( label );
	}

	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	let failure;

	try {
		const admin = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1440, height: 1100 } } );
		await admin.addCookies( fixture.cookies );
		const page = await admin.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/logical-forms/v1/forms/' ) && [ 'POST', 'PUT' ].includes( request.method() ) ) {
				requests.push( { url: request.url(), method: request.method() } );
			}
		} );
		await page.goto( `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`, { waitUntil: 'networkidle' } );
		await page.waitForFunction( () => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder );

		/**
		 * Execute a builder command and wait for its current queue only.
		 *
		 * @param {string} name Facade command.
		 * @param {...*} args Command arguments.
		 * @return {Promise<*>} Command result.
		 */
		async function command( name, ...args ) {
			return page.locator( '[data-drag-prototype]' ).evaluate( async ( element, command ) => {
				const result = await element.logicalFormsBuilder[ command.name ]( ...command.args );
				await element.logicalFormsBuilder.whenIdle();
				return result;
			}, { name, args } );
		}

		assert( await page.locator( '[data-drag-type=address]' ).count() === 1, 'Address appears in the registered field palette' );
		const added = await command( 'addField', 'address' );
		assert( Number.isSafeInteger( added ) && requests.some( ( request ) => request.url.includes( '/builder/fields' ) ), 'Address creation still allocates a numeric ID and PHP markup through REST' );
		await command( 'selectField', fixture.address_id );
		const card = page.locator( `[data-drag-key="${ fixture.address_id }"]` );
		const row = ( key ) => page.locator( `[data-address-input-row="${ key }"]` );
		assert( await page.locator( '[data-address-input-row]' ).count() === 6 && await page.locator( '[data-address-input-handle]' ).count() === 0, 'Address has six settings rows and no drag handles' );
		assert( await page.locator( '[data-setting-key=required]' ).count() === 0, 'Address has no duplicate whole-field Required editor' );
		await row( 'line1' ).locator( ':scope > summary' ).click();
		const before = requests.length;
		await row( 'line1' ).getByRole( 'textbox', { name: 'line1 Label', exact: true } ).fill( 'Street address' );
		await row( 'line1' ).getByRole( 'textbox', { name: 'line1 Placeholder', exact: true } ).fill( 'Street and number' );
		await row( 'line1' ).getByRole( 'textbox', { name: 'line1 Description', exact: true } ).fill( 'Include your building number.' );
		await row( 'line1' ).getByRole( 'textbox', { name: 'line1 Default value', exact: true } ).fill( '' );
		await row( 'city' ).locator( '[data-address-input-enabled]' ).uncheck();
		await command( 'whenIdle' );
		assert( await card.locator( '[data-address-input=line1]' ).getAttribute( 'placeholder' ) === 'Street and number', 'Address label and placeholder update locally' );
		assert( await card.locator( '[data-address-part=line1] .logical-forms-input-description' ).textContent() === 'Include your building number.', 'Part description updates locally as plain text' );
		assert( await row( 'line1' ).evaluate( ( element ) => element.open ) && await row( 'line1' ).getByRole( 'textbox', { name: 'line1 Default value', exact: true } ).isVisible(), 'Changing settings keeps the input open and all settings visible' );
		const stateWidth = await card.locator( '[data-address-part=state]' ).evaluate( ( element ) => element.getBoundingClientRect().width );
		const pairWidth = await card.locator( '[data-address-part=state]' ).evaluate( ( element ) => element.parentElement.getBoundingClientRect().width );
		assert( Math.abs( stateWidth - pairWidth ) < 2, 'Hiding City makes State fill its fixed row' );
		await row( 'city' ).locator( '[data-address-input-enabled]' ).check();
		await row( 'country' ).locator( ':scope > summary' ).click();
		await row( 'country' ).getByRole( 'combobox', { name: 'country Default value', exact: true } ).selectOption( 'us' );
		await page.locator( '[data-setting-key=allowed_countries]' ).evaluate( ( select ) => select.tomselect.setValue( [ 'us', 'ca' ] ) );
		await page.locator( '[data-setting-key=enhanced_country]' ).check();
		await command( 'whenIdle' );
		assert( ( await card.locator( '[data-address-input=country] option' ).count() ) === 3, 'Allowed countries immediately restrict the local Country preview' );
		assert( await card.locator( '[data-address-input=country]' ).inputValue() === 'us', 'Country default is selected by code' );
		await row( 'postal_code' ).locator( ':scope > summary' ).click();
		await row( 'postal_code' ).getByRole( 'checkbox', { name: 'postal_code Required', exact: true } ).check();
		await row( 'postal_code' ).getByRole( 'checkbox', { name: 'postal_code Required', exact: true } ).uncheck();
		assert( await row( 'postal_code' ).evaluate( ( element ) => element.open ), 'Required toggles retain the expanded Address input panel' );
		assert( requests.length === before, 'All ordinary Address settings edits send zero REST requests' );
		assert( await card.locator( 'input[name],select[name]' ).count() === 0 && await card.locator( 'input:not([disabled]),select:not([disabled])' ).count() === 0, 'Local Address controls remain inert and unnamed in the builder' );
		const saved = page.waitForResponse( ( response ) => response.request().method() === 'PUT' && response.url().includes( '/logical-forms/v1/forms/' ) );
		await page.locator( '[data-builder-save]' ).click();
		assert( ( await saved ).status() === 200, 'Address settings save through authoritative versioned validation' );
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', fixture.address_id );
		const settings = ( await command( 'getField', fixture.address_id ) ).settings;
		assert( settings.inputs[0].label === 'Street address' && settings.allowed_countries.slice().sort().join( ',' ) === 'ca,us', 'Address settings survive Save and reload' );
		const duplicate = await command( 'duplicateField', fixture.address_id );
		assert( Number.isSafeInteger( duplicate ) && duplicate !== fixture.address_id && ( await command( 'getField', duplicate ) ).settings.inputs[0].label === 'Street address', 'Duplication creates an independent Address with copied input settings' );
		await command( 'selectField', fixture.address_id );
		await page.screenshot( { path: path.join( output, 'builder.png' ), fullPage: true } );

		const publicContext = await browser.newContext( { ignoreHTTPSErrors: true, viewport: { width: 1200, height: 1100 } } );
		const publicPage = await publicContext.newPage();
		publicPage.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await publicPage.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const form = publicPage.locator( `form[data-logical-form="${ fixture.form_id }"]` ).first();
		const address = form.locator( `[data-address-input=country]` ).first();
		assert( await publicPage.locator( 'form.logical-forms' ).count() === 2, 'Repeated form embeds remain available' );
		assert( await address.evaluate( ( element ) => !!element.tomselect ), 'Enhanced Country reuses the existing Tom Select adapter' );
		for ( const code of [ 'ca', 'us' ] ) {
			await address.evaluate( ( element ) => element.tomselect.open() );
			await form.locator( `.ts-dropdown [data-value="${ code }"]` ).first().click();
			assert( await address.inputValue() === code && await address.evaluate( ( element ) => !element.tomselect.isOpen ), 'Country closes after selection: ' + code );
		}
		await form.locator( '[name="logical_forms[fields][3]"]' ).fill( 'Address browser QA' );
		for ( const part of [ 'first', 'last' ] ) {
			const input = form.locator( `[name="logical_forms[fields][${ fixture.name_id }][${ part }]"]` );
			if ( await input.count() ) await input.fill( part === 'first' ? 'Ada' : 'Lovelace' );
		}
		await address.evaluate( ( element ) => element.tomselect.setValue( 'ca' ) );
		await form.locator( `[name="logical_forms[fields][${ fixture.address_id }][line1]"]` ).fill( '' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle' } ), form.evaluate( ( element ) => { element.noValidate = true; element.requestSubmit(); } ) ] );
		const errorForm = publicPage.locator( 'form.logical-forms' ).first();
		assert( await errorForm.locator( `[name="logical_forms[fields][${ fixture.address_id }][line1]"]` ).getAttribute( 'aria-invalid' ) === 'true', 'Native submission returns an accessible Address part error' );
		assert( await errorForm.locator( '[data-address-input=country]' ).first().inputValue() === 'ca', 'Failed submissions retain the selected country instead of applying its default' );
		await errorForm.locator( `[name="logical_forms[fields][${ fixture.address_id }][line1]"]` ).fill( '44 Example Street' );
		await errorForm.locator( `[name="logical_forms[fields][${ fixture.address_id }][postal_code]"]` ).fill( '00123' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle' } ), errorForm.evaluate( ( element ) => element.requestSubmit() ) ] );
		assert( await publicPage.locator( '.logical-forms-confirmation' ).count() > 0, 'A valid native Address submission reaches confirmation' );
		await publicPage.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		await publicPage.setViewportSize( { width: 390, height: 1000 } );
		const pair = publicPage.locator( 'form.logical-forms' ).first().locator( '.logical-forms-address-row' ).nth( 2 );
		assert( await pair.evaluate( ( element ) => getComputedStyle( element ).flexDirection ) === 'column', 'Address pairs stack on mobile' );
		await publicPage.screenshot( { path: path.join( output, 'mobile.png' ), fullPage: true } );
		const native = await browser.newContext( { ignoreHTTPSErrors: true, javaScriptEnabled: false } );
		const nativePage = await native.newPage();
		await nativePage.goto( fixture.public_url );
		assert( await nativePage.locator( 'form.logical-forms' ).first().locator( '[data-address-input=country]' ).first().locator( 'option' ).count() === 3, 'Without JavaScript the Country dropdown remains a usable restricted native select' );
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
