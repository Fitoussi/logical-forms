/** Shared setting groups, local editing, persistence and accessible frontend controls. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const directory = path.resolve( __dirname, '../..' );
const output = path.join( directory, 'artifacts/shared-settings' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( directory, '.cache/choices/fixtures.json' ) )
);
const checks = [];
const errors = [];
const requests = [];

/** Record an acceptance check and stop on failure. */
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
		await page.waitForFunction(
			() => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder
		);
		/** Run a public builder command and wait for actual queued work. */
		const command = ( name, ...args ) =>
			page.locator( '[data-drag-prototype]' ).evaluate(
				async ( element, call ) => {
					const result = await element.logicalFormsBuilder[ call.name ]( ...call.args );
					await element.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		const setting = ( key ) => page.locator( `[data-setting-key="${ key }"]` );
		const group = ( key ) => page.locator( `[data-setting-group="${ key }"]` );
		const card = ( id ) => page.locator( `[data-drag-key="${ id }"]` );
		assert(
			await page.locator( '[data-builder-save]' ).isDisabled(),
			'Loading new setting defaults does not mark a saved form dirty'
		);
		assert(
			( await page.locator( '[data-field-category]' ).count() ) === 2,
			'Palette shows only populated Basic and Personal categories'
		);
		assert(
			( await page
				.locator( '[data-field-category=basic] [data-drag-type=text]' )
				.count() ) === 1 &&
				( await page
					.locator( '[data-field-category=personal] [data-drag-type=name]' )
					.count() ) === 1,
			'Purpose categories contain the expected current field types'
		);
		const personal = page.locator( '[data-field-category=personal]' );
		await personal.locator( 'summary' ).click();
		await page.waitForFunction(
			() =>
				JSON.parse( sessionStorage.getItem( 'logicalForms.builderCategories' ) )
					?.personal === false
		);
		await page.locator( '[data-drag-search]' ).fill( 'email' );
		assert(
			( await personal.evaluate( ( node ) => node.open ) ) &&
				! ( await page.locator( '[data-field-category=basic]' ).isVisible() ),
			'Search reveals matches inside collapsed categories and hides empty categories'
		);
		await page.locator( '[data-drag-search]' ).fill( '' );
		assert(
			! ( await personal.evaluate( ( node ) => node.open ) ),
			'Clearing search restores the chosen category collapse state'
		);
		await command( 'selectField', 3 );
		assert(
			( await page.locator( '[data-setting-group] > summary' ).allTextContents() ).join(
				','
			) === 'General,Appearance,Advanced',
			'Settings have three ordered, clearly named groups'
		);
		assert(
			( await group( 'general' ).evaluate( ( node ) => node.open ) ) &&
				! ( await group( 'advanced' ).evaluate( ( node ) => node.open ) ),
			'General opens initially and secondary settings start collapsed'
		);
		assert(
			( await group( 'general' ).getByText( 'Description', { exact: true } ).count() ) ===
				1 && ( await page.locator( '[data-conditions-editor]' ).count() ) === 1,
			'Description uses consistent wording while Conditional logic remains separate'
		);
		assert(
			await group( 'general' )
				.evaluate( ( node ) =>
					[ ...node.querySelectorAll( '[data-setting-key]' ) ]
						.map( ( input ) => input.dataset.settingKey )
						.join( ',' )
				)
				.then( ( keys ) => keys.indexOf( 'placeholder' ) < keys.indexOf( 'required' ) ),
			'Placeholder precedes Required in the General settings flow'
		);
		await group( 'appearance' ).locator( 'summary' ).click();
		await setting( 'css_class' ).fill( 'browser-wrapper browser-accent' );
		await setting( 'hide_label' ).uncheck();
		await setting( 'hide_label' ).check();
		await group( 'advanced' ).locator( 'summary' ).click();
		await setting( 'admin_label' ).fill( 'Browser internal label' );
		await setting( 'default' ).fill( 'Browser initial name' );
		await setting( 'autocomplete' ).fill( 'nickname' );
		assert(
			( await setting( 'autocomplete' ).evaluate(
				( input ) => input === document.activeElement
			) ) && ( await group( 'advanced' ).evaluate( ( node ) => node.open ) ),
			'Local edits preserve focus and open settings sections'
		);
		assert(
			( await card( 3 ).locator( '.browser-wrapper' ).count() ) === 1 &&
				( await card( 3 ).evaluate( ( node ) =>
					node.classList.contains( 'is-label-hidden' )
				) ),
			'Wrapper classes and visually hidden label preview update locally'
		);
		assert(
			( await card( 3 ).locator( 'input' ).inputValue() ) === 'Browser initial name' &&
				( await card( 3 ).locator( 'input' ).getAttribute( 'autocomplete' ) ) ===
					'nickname',
			'Default and autocomplete preview update without a server render'
		);
		await setting( 'default' ).fill( 'Undo this default' );
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			( await setting( 'default' ).inputValue() ) === 'Browser initial name' &&
				( await group( 'advanced' ).evaluate( ( node ) => node.open ) ),
			'Undo restores the setting while retaining disclosure state'
		);
		await command( 'selectField', fixture.shared_paragraph_id );
		await setting( 'rows' ).fill( '3' );
		assert(
			( await card( fixture.shared_paragraph_id )
				.locator( 'textarea' )
				.getAttribute( 'rows' ) ) === '3',
			'Paragraph row count changes the live native textarea'
		);
		await setting( 'rows' ).fill( '2' );
		await command( 'selectField', 3 );
		assert(
			( await group( 'appearance' ).evaluate( ( node ) => node.open ) ) &&
				( await group( 'advanced' ).evaluate( ( node ) => node.open ) ),
			'Switching fields retains the chosen settings groups'
		);
		assert(
			requests.length === 0,
			'Standard settings make zero automatic REST render requests'
		);
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() => document.querySelector( '[data-builder-save]' ).disabled
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', 3 );
		await group( 'advanced' ).locator( 'summary' ).click();
		assert(
			( await setting( 'default' ).inputValue() ) === 'Browser initial name' &&
				( await setting( 'admin_label' ).inputValue() ) === 'Browser internal label' &&
				( await page.locator( '[data-builder-save]' ).isDisabled() ),
			'Versioned Save/reload retains shared settings with a clean initial state'
		);
		await page.screenshot( { path: path.join( output, 'builder.png' ), fullPage: true } );
		// A category grid is a Sortable source as well as an ordinary click palette.
		await page.locator( '[data-builder-add-tab]' ).click();
		await personal.locator( 'summary' ).click();
		const created = await command( 'addField', 'email' );
		assert(
			Number.isSafeInteger( created ) && ( await card( created ).count() ) === 1,
			'Creation still uses REST and renders a new configured field'
		);
		// Do not save this temporary draft field; the owned fixture is removed after acceptance.
		const visitor = await browser.newContext( { ignoreHTTPSErrors: true } );
		const front = await visitor.newPage();
		front.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await front.goto( fixture.public_url, { waitUntil: 'networkidle' } );
		const forms = front.locator( `form[data-logical-form="${ fixture.form_id }"]` );
		const form = forms.first();
		const text = form.locator( '[name="logical_forms[fields][3]"]' );
		const paragraph = form.locator(
			`[name="logical_forms[fields][${ fixture.shared_paragraph_id }]"]`
		);
		assert(
			( await forms.count() ) === 2 && ( await text.inputValue() ) === 'Browser initial name',
			'Repeated forms render independently with the configured initial value'
		);
		assert(
			( await form
				.locator( '[data-field-id="3"].browser-wrapper.logical-forms-label-hidden' )
				.count() ) === 1 &&
				( await form.getByLabel( 'Visitor name', { exact: false } ).count() ) === 1,
			'Hidden visible labels keep the native accessible label association'
		);
		assert(
			( await text.getAttribute( 'autocomplete' ) ) === 'nickname' &&
				( await paragraph.getAttribute( 'rows' ) ) === '2' &&
				( await paragraph.inputValue() ) === 'First line\nSecond line',
			'Frontend retains native autocomplete, textarea rows and multiline defaults'
		);
		assert(
			! ( await form.textContent() ).includes( 'Browser internal label' ),
			'Admin labels stay out of visitor-facing field text'
		);
		assert(
			( await form
				.locator( `[name="logical_forms[fields][${ fixture.shared_name_id }][first]"]` )
				.getAttribute( 'autocomplete' ) ) === 'given-name',
			'Compound inputs retain their own autocomplete tokens'
		);
		await front.screenshot( { path: path.join( output, 'frontend.png' ), fullPage: true } );
		await text.fill( 'Visitor submitted value' );
		await Promise.all( [
			front.waitForNavigation( { waitUntil: 'networkidle' } ),
			form.locator( 'button[type=submit]' ).click(),
		] );
		assert(
			( await front.locator( '.logical-forms-confirmation' ).count() ) > 0,
			'A native submission with shared settings reaches confirmation'
		);
		assert( errors.length === 0, 'No browser JavaScript errors occurred' );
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
			JSON.stringify(
				{
					passed: checks.length,
					checks,
					requests,
					errors,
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
