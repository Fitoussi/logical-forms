/** Enhanced controls, compound sources and row starts under conditional visibility. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const checks = [];

/** Record a stateful browser contract or stop at its failing transition. */
function assert( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	try {
		const context = await browser.newContext( { ignoreHTTPSErrors: true } );
		const page = await context.newPage();
		await page.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const form = page.locator( `form[data-logical-form="${ fixture.form_id }"]` ).first();
		const control = form.locator( '[name="logical_forms[fields][1]"]' );
		assert(
			await control.evaluate( ( node ) => !! node.tomselect ),
			'Enhanced Dropdown remains initialized with conditions'
		);
		assert(
			await form
				.locator( `[data-field-id="${ fixture.conditions_number_id }"]` )
				.evaluate( ( node ) => node.classList.contains( 'logical-forms-row-start' ) ),
			'Hiding the first member transfers its explicit row start'
		);
		await control.evaluate( ( node ) => node.tomselect.setValue( 'design' ) );
		const multi = form.locator(
			`[data-field-id="${ fixture.conditions_multiselect_id }"] select`
		);
		assert(
			await multi.evaluate(
				( node ) =>
					!! node.tomselect && node.tomselect.items.length === 0 && ! node.disabled
			),
			'Initially hidden enhanced Multi-select clears defaults and enables blank'
		);
		await multi.evaluate( ( node ) => node.tomselect.setValue( [ 'first', 'second' ] ) );
		await form
			.locator( `[name="logical_forms[fields][${ fixture.conditions_name_id }][first]"]` )
			.fill( 'Ada' );
		await form
			.locator( `[name="logical_forms[fields][${ fixture.conditions_address_id }][city]"]` )
			.fill( 'Test City' );
		await control.evaluate( ( node ) => node.tomselect.setValue( 'support' ) );
		assert(
			await multi.evaluate(
				( node ) =>
					node.disabled && node.tomselect.isDisabled && node.tomselect.items.length === 0
			),
			'Hiding synchronizes enhanced selection and disabled state'
		);
		assert(
			( await form
				.locator( `[name="logical_forms[fields][${ fixture.conditions_name_id }][first]"]` )
				.inputValue() ) === '' &&
				( await form
					.locator(
						`[name="logical_forms[fields][${ fixture.conditions_address_id }][city]"]`
					)
					.inputValue() ) === '',
			'Hiding clears Name and Address parts'
		);
		assert(
			( await form
				.locator( `[data-field-id="${ fixture.conditions_checkboxes_id }"] input:checked` )
				.count() ) === 0,
			'Hidden Checkboxes clears multiple defaults'
		);
		await control.evaluate( ( node ) => node.tomselect.setValue( 'design' ) );
		assert(
			await multi.evaluate(
				( node ) =>
					! node.disabled &&
					! node.tomselect.isDisabled &&
					node.tomselect.items.length === 0
			),
			'Re-showing restores enhanced availability without restoring defaults'
		);
		await context.addCookies( fixture.cookies );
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
		await page.locator( '[data-condition-manage]' ).click();
		await page
			.locator( '[data-conditions-editor] [data-condition-key=source]' )
			.selectOption( JSON.stringify( [ fixture.conditions_address_id, 'country' ] ) );
		assert(
			( await page
				.locator( '[data-conditions-editor] [data-condition-key=value] option[value="us"]' )
				.count() ) === 1,
			'Country source exposes stable codes in the rule editor'
		);
		await page.locator( '[data-condition-done]' ).click();
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			( await page.evaluate(
				() =>
					document
						.querySelector( '[data-drag-prototype]' )
						.logicalFormsBuilder.getField( 3 ).conditional_logic.rules[ 0 ].field
			) ) === 1,
			'Undo restores the previous condition source'
		);
		page.on( 'dialog', async ( dialog ) => {
			assert(
				! dialog.message().includes( 'Affected' ) && ! dialog.message().includes( '#1' ),
				'Delete retains the simple singular data-loss warning'
			);
			await dialog.accept();
		} );
		await page.evaluate( () =>
			document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder.removeField( 1 )
		);
		await page.evaluate( () =>
			document.querySelector( '[data-drag-prototype]' ).logicalFormsBuilder.selectField( 3 )
		);
		assert(
			( await page
				.locator( '[data-conditions-editor] .lforms-condition-warning' )
				.count() ) === 1,
			'Deleted sources remain visibly marked without replacing rules'
		);
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			await page.evaluate(
				() =>
					!! document
						.querySelector( '[data-drag-prototype]' )
						.logicalFormsBuilder.getField( 1 )
			),
			'Undo restores the source with its dependent rules intact'
		);
		await page.screenshot( {
			path: path.join( root, 'artifacts/conditions/editor.png' ),
			fullPage: true,
		} );
		fs.writeFileSync(
			path.join( root, 'artifacts/conditions/inputs-browser.json' ),
			JSON.stringify( checks, null, 2 )
		);
		console.log( checks.length + ' conditional enhanced/compound browser checks passed.' );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
