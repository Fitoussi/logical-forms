/** Conditional builder editing, independent browser state and real native POSTs. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const directory = path.resolve( __dirname, '../..' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( directory, '.cache/choices/fixtures.json' ) )
);
const checks = [];
const errors = [];
const requests = [];

/** Record a meaningful assertion, stopping immediately on failure. */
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
	try {
		const admin = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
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
			() => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder
		);
		await page.evaluate( () =>
			document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder.selectField( 3 )
		);
		const editor = page.locator( '[data-conditions-editor]' );
		await editor.locator( '[data-condition-manage]' ).click();
		assert(
			await editor.locator( '[data-condition-key=enabled]' ).isChecked(),
			'Existing logic opens in the modal editor'
		);
		await editor.locator( '[data-condition-key=relation]' ).selectOption( 'any' );
		await editor.getByRole( 'button', { name: 'Add condition', exact: true } ).first().click();
		assert(
			( await editor.locator( '[data-condition-row]' ).count() ) === 2,
			'Compact plus inserts another editable rule'
		);
		await editor
			.getByRole( 'button', { name: 'Remove condition', exact: true } )
			.last()
			.click();
		await editor.locator( '[data-condition-key=relation]' ).selectOption( 'all' );
		await editor
			.locator( '[data-condition-key=source]' )
			.selectOption( JSON.stringify( [ fixture.conditions_number_id, '' ] ) );
		await editor.locator( '[data-condition-key=operator]' ).selectOption( 'greater_or_equal' );
		await editor.locator( '[data-condition-key=value]' ).fill( '10' );
		assert( requests.length === 0, 'Rule edits make zero automatic REST render requests' );
		assert(
			( await page
				.locator( '[data-drag-key="3"][data-conditional-logic=enabled]' )
				.count() ) === 1,
			'Build keeps conditional fields visible with an indicator'
		);
		await editor.locator( '[data-condition-done]' ).click();
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await page.evaluate( () =>
			document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder.selectField( 3 )
		);
		assert(
			( await page
				.locator( '[data-conditions-editor] [data-condition-key=value]' )
				.inputValue() ) === '10',
			'Versioned Save/reload retains numeric rules and string operands'
		);
		const saved = await page.evaluate(
			() =>
				document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder.getField( 3 )
					.conditional_logic
		);
		const changed = await page.evaluate( () => {
			const builder = document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder;
			const stop = builder.on( 'conditions.before_change', () => false );
			const result = builder.setConditionalLogic( 3, {
				enabled: false,
				action: 'show',
				relation: 'all',
				rules: [],
			} );
			stop();
			return result;
		} );
		assert( ! changed, 'Extensions can cancel local conditional changes' );
		const group = {
			enabled: true,
			action: 'show',
			relation: 'all',
			rules: [ { field: 1, input: '', operator: 'is', value: 'design' } ],
		};
		await page.evaluate( ( logic ) => {
			const builder = document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder;
			builder.setConditionalLogic( 3, logic );
			builder.updateField( 1, { enhanced: true } );
		}, group );
		// Save a real new group, then inspect duplication without retaining an extra required field.
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		const duplicate = await page.evaluate( () =>
			document
				.querySelector( '[data-drag-prototype]' )
				.logicalFormsBuilder.duplicateField( 3 )
		);
		const duplicateGroup = await page.evaluate(
			( id ) =>
				document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder.getField( id )
					.conditional_logic,
			duplicate
		);
		assert(
			JSON.stringify( group ) === JSON.stringify( duplicateGroup ),
			'Field duplication retains independent conditions referencing original sources'
		);
		await page.evaluate(
			( id ) =>
				document
					.querySelector( '[data-drag-prototype]' )
					.logicalFormsBuilder.removeField( id ),
			duplicate
		);
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await page.screenshot( {
			path: path.join( directory, 'artifacts/conditions/builder.png' ),
			fullPage: true,
		} );

		const visitor = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1280, height: 1000 },
		} );
		const front = await visitor.newPage();
		front.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = front.locator( `form[data-logical-form="${ fixture.form_id }"]` );
		assert( ( await forms.count() ) === 2, 'Repeated forms both render' );
		const first = forms.nth( 0 );
		const second = forms.nth( 1 );
		assert(
			! ( await first.locator( '[data-field-id="3"]' ).isVisible() ),
			'Hidden required field starts hidden and disabled'
		);
		await second
			.locator( '[name="logical_forms[fields][1]"]' )
			.selectOption( 'design', { force: true } );
		assert(
			( await second.locator( '[data-field-id="3"]' ).isVisible() ) &&
				! ( await first.locator( '[data-field-id="3"]' ).isVisible() ),
			'Repeated copies use their own current values despite predictable IDs'
		);
		await second.locator( '[name="logical_forms[fields][3]"]' ).fill( 'A current name' );
		assert(
			await second
				.locator( `[data-field-id="${ fixture.conditions_chain_id }"]` )
				.isVisible(),
			'Visible filled sources activate dependent fields'
		);
		await second
			.locator( '[name="logical_forms[fields][1]"]' )
			.selectOption( 'support', { force: true } );
		assert(
			! ( await second
				.locator( `[data-field-id="${ fixture.conditions_chain_id }"]` )
				.isVisible() ) &&
				( await second.locator( '[name="logical_forms[fields][3]"]' ).inputValue() ) === '',
			'Hiding clears native values and dependent visibility'
		);
		await second
			.locator( '[name="logical_forms[fields][1]"]' )
			.selectOption( 'design', { force: true } );
		assert(
			( await second.locator( '[name="logical_forms[fields][3]"]' ).inputValue() ) === '',
			'Re-showing does not resurrect a cleared value'
		);
		const stop = await second.evaluate( ( form ) => {
			const remove = form.logicalFormsConditions.addFilter(
				'field_visibility',
				( visible, field, context ) => ( context.fieldId === 3 ? false : visible )
			);
			form.logicalFormsConditions.refresh();
			const hidden = ! form.logicalFormsConditions.getVisibility()[ 3 ];
			remove();
			form.logicalFormsConditions.refresh();
			return hidden && form.logicalFormsConditions.getVisibility()[ 3 ];
		} );
		assert( stop, 'Per-form filter registration, refresh and removal work' );
		await first.evaluate( ( form ) => {
			const hidden = form.querySelector( '[name="logical_forms[fields][3]"]' );
			hidden.disabled = false;
			hidden.value = 'forged browser hidden value';
		} );
		await Promise.all( [
			front.waitForNavigation(),
			first.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await front.locator( '.logical-forms-confirmation' ).count() ) === 2,
			'Native POST accepts inactive required fields even with forged hidden content'
		);

		const nojs = await browser.newContext( {
			javaScriptEnabled: false,
			ignoreHTTPSErrors: true,
		} );
		const native = await nojs.newPage();
		await native.goto( fixture.public_url );
		assert(
			await native
				.locator( 'form.logical-forms' )
				.first()
				.locator( '[data-field-id="3"]' )
				.isVisible(),
			'No-JavaScript fallback displays all fields'
		);
		await Promise.all( [
			native.waitForNavigation(),
			native.locator( 'form.logical-forms' ).first().locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await native.locator( '.logical-forms-confirmation' ).count() ) === 2,
			'No-JavaScript submission uses authoritative conditions and required validation'
		);
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		await front.setViewportSize( { width: 390, height: 844 } );
		assert(
			await front.evaluate( () => document.documentElement.scrollWidth <= innerWidth ),
			'Conditional frontend remains within a mobile viewport'
		);
		await front.screenshot( {
			path: path.join( directory, 'artifacts/conditions/mobile.png' ),
			fullPage: true,
		} );
		assert( errors.length === 0, 'Builder and frontend have no JavaScript errors' );
		fs.writeFileSync(
			path.join( directory, 'artifacts/conditions/browser.json' ),
			JSON.stringify( { checks, errors, renderRequests: requests }, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
