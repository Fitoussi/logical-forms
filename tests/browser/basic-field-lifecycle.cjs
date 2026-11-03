/** REST allocation, duplication and Undo stay shared across the four providers. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) )
);
const checks = [];

/** Record a field lifecycle result. */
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
	try {
		const context = await browser.newContext( { ignoreHTTPSErrors: true } );
		await context.addCookies( fixture.cookies );
		const page = await context.newPage();
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);

		/** Invoke one existing builder command and settle queued work. */
		async function command( name, ...args ) {
			return page.locator( '[data-drag-prototype]' ).evaluate(
				async ( element, call ) => {
					const result = await element.logicalFormsBuilder[ call.name ](
						...call.args
					);
					await element.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		}

		for ( const type of [ 'section', 'consent', 'slider', 'rating' ] ) {
			const added = await command( 'addField', type );
			const field = await command( 'getField', added );
			assert(
				Number( added ) > 7 && field.type === type,
				`${ type } allocates a numeric ID and PHP markup through REST`
			);
			const duplicate = await command( 'duplicateField', added );
			const copy = await command( 'getField', duplicate );
			assert(
				Number( duplicate ) > Number( added ) &&
					JSON.stringify( copy.settings ) === JSON.stringify( field.settings ),
				`${ type } duplicates settings with an independent ID`
			);
			await page.locator( '[data-drag-undo]' ).click();
			await command( 'whenIdle' );
			await page.locator( '[data-drag-undo]' ).click();
			await command( 'whenIdle' );
			assert(
				! ( await command( 'getField', added ) ) &&
					! ( await command( 'getField', duplicate ) ),
				`${ type } creation and duplication Undo removes only draft fields`
			);
		}
		assert(
			await page.locator( '[data-builder-save]' ).isDisabled(),
			'Undo returns to the saved form without data changes'
		);
		await page.reload( { waitUntil: 'networkidle' } );
		assert(
			( await page.locator( '[data-drag-key]' ).count() ) === 7,
			'Unsaved allocated fields are absent after reload'
		);
		fs.writeFileSync(
			path.join( root, 'artifacts/basic-field-batch/lifecycle.json' ),
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
