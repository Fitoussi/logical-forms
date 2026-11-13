/** Exercise long choice lists, modal lifecycle, bulk values and full visitor output. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/choices-modal' );
const checks = [];
const errors = [];
const requests = [];
fs.mkdirSync( output, { recursive: true } );

/** Record an observable acceptance condition or stop at its failure. */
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
	let failure;

	try {
		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
		} );
		await context.addCookies( fixture.cookies );
		page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) requests.push( request.url() );
		} );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);

		/** Use the public builder API, awaiting its existing local/REST queue. */
		async function command( name, ...args ) {
			return page.locator( '[data-form-builder]' ).evaluate(
				async ( element, call ) => {
					const result = await element.logicalFormsBuilder[ call.name ]( ...call.args );
					await element.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		}

		const choices = Array.from( { length: 180 }, ( _, index ) => ( {
			label: `Option ${ index }`,
			value: `v${ index }`,
		} ) );
		await command( 'setChoices', 2, choices, [ 'v179' ] );
		await command( 'selectField', 2 );
		const card = page.locator( '[data-drag-key="2"]' );
		assert(
			( await card.locator( 'input[type=radio]' ).count() ) === 5 &&
				( await card.locator( '[data-choice-more]' ).textContent() ) ===
					'+175 more choices',
			'Local Radio canvas limits the preview while preserving the complete draft'
		);
		assert(
			( await page.locator( '[data-choice-count]' ).textContent() ) === '180 choices' &&
				( await page.locator( '[data-choice-row]:visible' ).count() ) === 0,
			'Sidebar shows the count and Manage choices without inline rows'
		);
		assert( requests.length === 0, 'Local choice changes do not request server rendering' );
		await command( 'refreshField', 2 );
		assert(
			( await card.locator( 'input[type=radio]' ).count() ) === 5 &&
				( await command( 'getField', 2 ) ).settings.choices.length === 180,
			'Explicit PHP refresh also truncates only the canvas preview'
		);
		await page.locator( '[data-choice-manage]' ).click();
		const dialog = page.locator( '[data-choice-dialog]' );
		assert(
			( await dialog.locator( '[data-choice-row]' ).count() ) === 180 &&
				( await dialog.locator( '[data-choice-default]' ).last().isChecked() ),
			'Modal includes every choice and defaults beyond the canvas limit'
		);
		const firstRow = dialog.locator( '[data-choice-row]' ).first();
		assert(
			! ( await firstRow.locator( '[data-choice-value]' ).isVisible() ) &&
				( await firstRow.evaluate( ( row ) => {
					const label = row.querySelector( '[data-choice-label]' ).getBoundingClientRect();
					return [ ...row.querySelectorAll( '[data-choice-insert], [data-choice-remove]' ) ].every( ( button ) => {
						const box = button.getBoundingClientRect();
						return box.left >= label.right && box.top >= label.top && box.bottom <= label.bottom;
					} );
				} ) ),
			'With Show values unchecked, the value is hidden and both buttons fit beside the label'
		);
		await dialog.locator( '[data-choice-show-values]' ).check();
		assert(
			await dialog.locator( '[data-choice-value]' ).first().isVisible(),
			'Show values reveals aligned inputs in the modal'
		);
		await dialog.locator( '.logical-forms-choice-dialog-body' ).evaluate( ( element ) => {
			element.scrollTop = element.scrollHeight;
		} );
		assert(
			await dialog.evaluate( ( element ) => {
				const box = element.getBoundingClientRect();
				const header = element.querySelector( 'header' ).getBoundingClientRect();
				const footer = element.querySelector( 'footer' ).getBoundingClientRect();
				const body = element.querySelector( '.logical-forms-choice-dialog-body' );
				return (
					body.scrollTop > 0 &&
					header.top >= box.top &&
					footer.bottom <= box.bottom &&
					box.bottom <= innerHeight
				);
			} ),
			'Long modal body scrolls independently with header and Done still visible'
		);
		await dialog.locator( '.logical-forms-choice-bulk summary' ).click();
		await dialog
			.locator( '[data-choice-bulk]' )
			.fill( 'Canada || ca\nZero || 0\nLabel only\nBlank value ||\nDuplicate || ca' );
		await dialog.locator( '[data-choice-bulk-add]' ).click();
		const edited = ( await command( 'getField', 2 ) ).settings;
		assert(
			edited.choices.length === 184 &&
				edited.choices.at( -4 ).value === 'ca' &&
				edited.choices.at( -3 ).value === '0' &&
				edited.choices.at( -1 ).value === 'Blank value',
			'Bulk accepts labels, optional values and zero while skipping exact duplicate values'
		);
		assert(
			( await page.locator( '[data-choice-count]' ).textContent() ) === '184 choices' &&
				( await card.locator( '[data-choice-more]' ).textContent() ) ===
					'+179 more choices',
			'Bulk updates the compact count and canvas remaining count immediately'
		);
		await dialog.locator( '[data-choice-default]' ).nth( 181 ).check();
		assert(
			await dialog
				.locator( '[data-choice-default]:checked' )
				.evaluate( ( input ) => getComputedStyle( input, '::before' ).content === 'none' ),
			'Native default radio has no overlapping WordPress pseudo mark'
		);
		await dialog.locator( '[data-choice-presets]' ).click();
		const presets = page.locator( '[data-choice-preset-dialog]' );
		await presets.locator( '[data-choice-preset]' ).selectOption( 'countries' );
		await presets.locator( '[data-choice-preset-search]' ).fill( 'Canada' );
		assert(
			( await presets.locator( '.logical-forms-choice-preset-row:visible' ).count() ) === 1 &&
				( await presets.locator( '.logical-forms-choice-preset-row:visible input' ).isDisabled() ),
			'Nested presets retain searching and exact-value duplicate detection'
		);
		await presets.locator( '[data-choice-preset-close]' ).click();
		assert(
			( await dialog.getAttribute( 'open' ) ) !== null &&
				( await dialog
					.locator( '[data-choice-presets]' )
					.evaluate( ( element ) => element === document.activeElement ) ),
			'Closing presets returns focus to the still-open choice editor'
		);
		await page.screenshot( { path: path.join( output, 'modal-desktop.png' ), fullPage: true } );
		await page.setViewportSize( { width: 390, height: 844 } );
		assert(
			await dialog.evaluate(
				( element ) =>
					element.scrollWidth <= element.clientWidth &&
					element.getBoundingClientRect().right <= innerWidth
			),
			'Long choice editor fits the narrow viewport'
		);
		await page.screenshot( { path: path.join( output, 'modal-mobile.png' ), fullPage: true } );
		await page.keyboard.press( 'Escape' );
		assert(
			( await dialog.getAttribute( 'open' ) ) === null &&
				( await page
					.locator( '[data-choice-manage]' )
					.evaluate( ( element ) => element === document.activeElement ) ),
			'Escape closes the modal and restores Manage choices focus'
		);
		await page.setViewportSize( { width: 1440, height: 1050 } );
		await page.locator( '[data-choice-manage]' ).click();
		assert(
			await dialog.locator( '[data-choice-default]' ).nth( 181 ).isChecked(),
			'Reopening retains local choices and the zero default'
		);
		await dialog.locator( '[data-choice-close]' ).click();
		await page.locator( '[data-drag-undo]' ).click();
		await command( 'whenIdle' );
		assert(
			( await command( 'getField', 2 ) ).settings.defaults[ 0 ] === 'v179',
			'Undo after closing restores the preceding choice default'
		);
		await page.locator( '[data-choice-manage]' ).click();
		await dialog.locator( '[data-choice-default]' ).nth( 181 ).check();
		await dialog.locator( '[data-choice-done]' ).click();

		const checkboxId = await command( 'addField', 'checkboxes' );
		await command( 'setChoices', checkboxId, choices, [ 'v0', 'v179' ] );
		const checkboxCard = page.locator( `[data-drag-key="${ checkboxId }"]` );
		assert(
			( await checkboxCard.locator( 'input[type=checkbox]' ).count() ) === 5 &&
				( await checkboxCard.locator( '[data-choice-more]' ).textContent() ) ===
					'+175 more choices',
			'Checkbox canvas uses the same five-option limit'
		);
		assert(
			await checkboxCard
				.locator( 'input:checked' )
				.evaluate( ( input ) => getComputedStyle( input, '::before' ).content === 'none' ),
			'Native checkbox preview has no overlapping WordPress pseudo mark'
		);
		await page.locator( '[data-choice-manage]' ).click();
		assert(
			( await dialog.locator( '[data-choice-default]:checked' ).count() ) === 2,
			'Modal Checkboxes keeps several defaults including off-canvas choices'
		);
		await dialog.locator( '[data-choice-done]' ).click();
		await page.screenshot( { path: path.join( output, 'builder.png' ), fullPage: true } );
		const saved = page.waitForResponse(
			( response ) =>
				response.request().method() === 'PUT' &&
				response.url().includes( '/logical-forms/v1/forms/' )
		);
		await page.locator( '[data-builder-save]' ).click();
		assert(
			( await saved ).status() === 200,
			'Versioned Save accepts the complete long lists and bulk values'
		);
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', 2 );
		assert(
			( await command( 'getField', 2 ) ).settings.choices.length === 184 &&
				( await page.locator( '[data-choice-count]' ).textContent() ) === '184 choices',
			'Long lists and counts survive Save and reload'
		);
		const front = await context.newPage();
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const form = front.locator( 'form.logical-forms' ).first();
		assert(
			( await form.locator( 'input[name="logical_forms[fields][2]"]' ).count() ) === 184 &&
				( await form
					.locator( `input[name="logical_forms[fields][${ checkboxId }][]"]` )
					.count() ) === 180,
			'Frontend renders every Radio and Checkbox option'
		);
		assert(
			await form.locator( 'input[name="logical_forms[fields][2]"][value="0"]' ).isChecked(),
			'Frontend retains the bulk-added zero default'
		);
		const previewUrl = await page.locator( '.logical-forms-form-header-preview' ).getAttribute( 'href' );
		if ( ! previewUrl ) throw new Error( 'Missing protected Preview link' );
		await front.goto( previewUrl, { waitUntil: 'networkidle' } );
		assert(
			( await front
				.locator( '.logical-forms input[name="logical_forms[fields][2]"]' )
				.count() ) === 184 && ( await front.locator( '[data-choice-more]' ).count() ) === 0,
			'Protected frontend Preview also keeps every choice'
		);
		assert( errors.length === 0, 'No JavaScript errors during modal editing or remounting' );
	} catch ( error ) {
		failure = error;
		console.error( error.stack );
		if ( page )
			await page
				.screenshot( { path: path.join( output, 'failure.png' ), fullPage: true } )
				.catch( () => {} );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 )
		);
		await browser.close();
	}
	if ( failure ) process.exitCode = 1;
} )();
