/** Exercise searchable country settings, native values and panel lifecycle. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/allowed-countries' );
const checks = [];
const errors = [];
const requests = [];

/** Record a meaningful acceptance condition or stop at its failure. */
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
		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1100 },
		} );
		await context.addCookies( fixture.cookies );
		const page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) requests.push( request.url() );
		} );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);

		/** Execute one public builder command without causing a refresh. */
		async function command( name, ...args ) {
			return page.locator( '[data-form-builder]' ).evaluate(
				async ( root, call ) => {
					const result = await root.logicalFormsBuilder[ call.name ]( ...call.args );
					await root.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		}

		await command( 'selectField', fixture.address_id );
		const native = page.locator( '[data-setting-key=allowed_countries]' );
		const host = native.locator( '..' );
		assert(
			await native.evaluate( ( select ) => !! select.tomselect ),
			'Allowed countries initializes Tom Select automatically'
		);
		assert(
			await native.evaluate( ( select ) => select.multiple && select.options.length === 257 ),
			'PHP country catalog and native multiple-select transport are retained'
		);
		const initial = ( await command( 'getField', fixture.address_id ) ).settings
			.allowed_countries;
		const countries = [
			[ 'us', 'United States' ],
			[ 'ca', 'Canada' ],
			initial.includes( 'jp' ) ? [ 'au', 'Australia' ] : [ 'jp', 'Japan' ],
		];
		const expected = countries
			.map( ( country ) => country[ 0 ] )
			.sort()
			.join( ',' );
		await native.evaluate( ( select ) => select.tomselect.clear() );
		const search = host.locator( '.ts-control > input' );
		assert(
			( await search.getAttribute( 'aria-label' ) ) === 'Allowed countries',
			'Search control has the setting label as its accessible name'
		);

		for ( const [ code, label ] of countries ) {
			await search.fill( label );
			await host.locator( `.ts-dropdown [data-value="${ code }"]` ).click();
			assert(
				( await host
					.getByRole( 'button', { name: 'Remove ' + label, exact: true } )
					.count() ) === 1,
				'Search selects a removable country chip: ' + label
			);
		}

		assert(
			( await command( 'getField', fixture.address_id ) ).settings.allowed_countries
				.slice()
				.sort()
				.join( ',' ) === expected,
			'Selections update the local draft as stable country codes'
		);
		await search.fill( 'zzzz-no-country' );
		assert(
			( await host.getByRole( 'status' ).textContent() ) === 'No matching countries.',
			'Unknown search text shows feedback without creating a country'
		);
		await search.fill( '' );
		await host.getByRole( 'button', { name: 'Remove Canada', exact: true } ).click();
		assert(
			( await command( 'getField', fixture.address_id ) ).settings.allowed_countries
				.slice()
				.sort()
				.join( ',' ) ===
				countries
					.filter( ( country ) => country[ 0 ] !== 'ca' )
					.map( ( country ) => country[ 0 ] )
					.sort()
					.join( ',' ),
			'Removing a chip updates the same native setting'
		);
		await page.locator( '[data-drag-undo]' ).click();
		assert(
			( await command( 'getField', fixture.address_id ) ).settings.allowed_countries
				.slice()
				.sort()
				.join( ',' ) === expected,
			'Undo restores the countries and rebuilt widget'
		);
		await native.evaluate( ( select ) => {
			window.countrySourceBefore = select;
		} );
		await command( 'selectField', fixture.name_id );
		assert(
			await page.evaluate( () => ! window.countrySourceBefore.tomselect ),
			'Switching fields destroys the old widget'
		);
		await command( 'selectField', fixture.address_id );
		await page.locator( '[data-form-builder]' ).evaluate( ( root ) => {
			window.logicalFormsSettingControls.mount(
				root.querySelector( '[data-builder-options]' ) || root
			);
		} );
		assert(
			( await host.locator( '.ts-wrapper' ).count() ) === 1 &&
				( await native.evaluate( ( select ) =>
					select.tomselect.items.slice().sort().join( ',' )
				) ) === expected,
			'Remounting retains unsaved selections without duplicate widgets'
		);
		assert(
			requests.length === 0,
			'Search, selection, removal, Undo and field switching make no REST render requests'
		);
		const saved = page.waitForResponse(
			( response ) =>
				response.request().method() === 'PUT' &&
				response.url().includes( '/logical-forms/v1/forms/' )
		);
		await page.locator( '[data-builder-save]' ).click();
		assert(
			( await saved ).status() === 200,
			'Changed country restrictions save through current PHP validation'
		);
		await command( 'whenIdle' );
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', fixture.address_id );
		assert(
			( await native.evaluate( ( select ) =>
				select.tomselect.items.slice().sort().join( ',' )
			) ) === expected,
			'Selected country codes survive Save and reload'
		);

		for ( const [ , name ] of countries ) {
			await host.getByRole( 'button', { name: 'Remove ' + name, exact: true } ).click();
		}
		assert(
			( await command( 'getField', fixture.address_id ) ).settings.allowed_countries
				.length === 0,
			'Removing the final chip retains the empty-list meaning: allow all countries'
		);
		const cleared = page.waitForResponse(
			( response ) =>
				response.request().method() === 'PUT' &&
				response.url().includes( '/logical-forms/v1/forms/' )
		);
		await page.locator( '[data-builder-save]' ).click();
		assert(
			( await cleared ).status() === 200,
			'An empty restriction list saves successfully'
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', fixture.address_id );
		assert(
			await native.evaluate(
				( select ) => select.tomselect.items.length === 0 && select.options.length === 257
			),
			'Cleared restrictions survive Save and reload without losing the catalog'
		);
		const geometry = await page.locator( '[data-form-builder]' ).evaluate( ( root ) => {
			const heading = root.querySelector( '[data-builder-field-heading]' );
			const icon = heading.querySelector( '.logical-forms-icon' );
			const actions = root.querySelector( '.logical-forms-drag-card-actions' );
			return {
				rowPadding: getComputedStyle( root.querySelector( '.logical-forms-drag-row' ) ).padding,
				actionGap: getComputedStyle( actions ).gap,
				titleGap: getComputedStyle( heading ).gap,
				iconSize: icon.getBoundingClientRect().width,
			};
		} );
		assert(
			geometry.rowPadding === '6px 0px' &&
				geometry.actionGap === '0px' &&
				geometry.titleGap === '6px' &&
				geometry.iconSize === 18,
			'Builder row, action and icon/title spacing follow the requested compact styling'
		);
		await page.screenshot( { path: path.join( output, 'builder.png' ), fullPage: true } );
		const fallbackContext = await browser.newContext( { javaScriptEnabled: false } );
		const fallback = await fallbackContext.newPage();
		await fallback.setContent(
			fs.readFileSync(
				path.join( root, 'artifacts/compound-settings/address-settings.html' ),
				'utf8'
			)
		);
		const fallbackSelect = fallback.locator( '[data-setting-key=allowed_countries]' );
		await fallbackSelect.selectOption( [ 'ca' ] );
		assert(
			await fallbackSelect.evaluate(
				( select ) =>
					! select.tomselect &&
					select.multiple &&
					select.selectedOptions[ 0 ].value === 'ca'
			),
			'PHP native multiple-select remains usable without JavaScript'
		);
		await fallbackContext.close();
		assert( errors.length === 0, 'No browser JavaScript errors occurred' );
	} catch ( error ) {
		failure = error.message;
		console.error( error.stack );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, failure }, null, 2 )
		);
		await browser.close();
	}

	if ( failure ) process.exitCode = 1;
} )();
