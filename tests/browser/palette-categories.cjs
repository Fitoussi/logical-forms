/** Category grids must remain real click/drag creation sources. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const directory = path.resolve( __dirname, '../..' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( directory, '.cache/choices/fixtures.json' ) )
);

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	try {
		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
		} );
		await context.addCookies( fixture.cookies );
		const page = await context.newPage();
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);
		await page.waitForFunction(
			() => document.querySelector( '[data-drag-prototype]' )?.logicalFormsBuilder
		);
		const before = await page.locator( '[data-drag-key]' ).count();
		await page.locator( '[data-field-category=personal] [data-drag-type=email]' ).click();
		await page.waitForFunction(
			( count ) => document.querySelectorAll( '[data-drag-key]' ).length === count + 1,
			before
		);
		await page.locator( '[data-builder-add-tab]' ).click();
		const button = await page
			.locator( '[data-field-category=basic] [data-drag-type=text]' )
			.boundingBox();
		const target = await page.locator( '[data-drag-key="1"]' ).boundingBox();
		await page.mouse.move( button.x + button.width / 2, button.y + button.height / 2 );
		await page.mouse.down();
		await page.mouse.move(
			button.x + button.width / 2 + 10,
			button.y + button.height / 2 + 10,
			{ steps: 4 }
		);
		await page.waitForTimeout( 200 );
		await page.mouse.move( target.x + target.width / 2, target.y + 5, { steps: 20 } );
		await page.waitForTimeout( 200 );
		await page.mouse.up();
		await page.waitForFunction(
			( count ) => document.querySelectorAll( '[data-drag-key]' ).length === count + 2,
			before
		);
		const result = {
			click: true,
			drag: true,
			newCards: ( await page.locator( '[data-drag-key]' ).count() ) - before,
		};
		fs.writeFileSync(
			path.join( directory, 'artifacts/shared-settings/palette-browser.json' ),
			JSON.stringify( result, null, 2 )
		);
		console.log(
			'Palette click and actual pointer drag both create fields from their category grids.'
		);
		// Leave the generated draft unsaved; the fixture cleanup owns its ID allocations.
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error.stack );
	process.exitCode = 1;
} );
