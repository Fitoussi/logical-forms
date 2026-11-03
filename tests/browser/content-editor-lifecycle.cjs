/** REST allocation, Undo and media/editor lifecycle without saving draft fields. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) )
);
const checks = [];

/** Record an observable lifecycle assertion. */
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
		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
		} );
		await context.addCookies( fixture.cookies );
		const page = await context.newPage();
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);

		/** Run a public builder command and settle its allocation/render queue. */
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

		const id = fixture.content_hidden.content;
		const originalForm = await command( 'getForm' );
		await command( 'selectField', id );
		const original = await command( 'getField', id );
		const editorId = await page
			.locator( 'textarea[data-setting-key=content]' )
			.getAttribute( 'id' );
		await page.waitForFunction(
			( value ) => window.tinymce?.get( value )?.initialized,
			editorId
		);
		await page.evaluate( ( value ) => {
			const editor = window.tinymce.get( value );
			editor.setContent( '<p>Undo this edit</p>' );
			editor.fire( 'change' );
		}, editorId );
		await page.locator( '[data-drag-undo]' ).click();
		await page.waitForFunction(
			( value ) => window.tinymce?.get( value )?.initialized,
			editorId
		);
		assert(
			JSON.stringify( await command( 'getField', id ) ) ===
				JSON.stringify( original ),
			'Global Undo restores the previous Content settings'
		);
		assert(
			( await page.locator( '.wp-editor-wrap' ).count() ) === 1 &&
				( await page.locator( '[data-builder-save]' ).isDisabled() ),
			'Undo remounts one editor without dirtying the restored form'
		);
		await page.locator( '.insert-media' ).first().click();
		await page.locator( '.media-modal' ).waitFor();
		assert(
			await page.locator( '.media-modal' ).isVisible(),
			'WordPress Media Library opens through its native button'
		);
		await page.locator( '.media-modal-close' ).click();
		const added = await command( 'addField', 'content' );
		assert(
			Number( added ) > id &&
				( await command( 'getField', added ) ).type === 'content',
			'REST creates Content with a newly allocated numeric ID'
		);
		await command( 'selectField', added );
		await page
			.locator( '[data-builder-options] textarea[data-setting-key=content]' )
			.waitFor( { state: 'attached' } );
		assert(
			( await page
				.locator( `[data-drag-key="${ added }"] [data-preview-content]` )
				.textContent() ) === 'Add text, links or images.',
			'New Content has an editable empty preview'
		);
		const duplicate = await command( 'duplicateField', id );
		assert(
			Number( duplicate ) > Number( added ) &&
				( await command( 'getField', duplicate ) ).settings.content ===
					original.settings.content,
			'REST duplication preserves Content settings with an independent ID'
		);
		await page.locator( '[data-drag-undo]' ).click();
		await command( 'whenIdle' );
		await page.locator( '[data-drag-undo]' ).click();
		await command( 'whenIdle' );
		fs.writeFileSync(
			path.join( root, 'artifacts/content-hidden/undo-state.json' ),
			JSON.stringify(
				{ originalForm, current: await command( 'getForm' ) },
				null,
				2
			)
		);
		assert(
			await page.locator( '[data-builder-save]' ).isDisabled(),
			'Allocation and duplication can be undone without saving fields'
		);
		await page.reload( { waitUntil: 'networkidle' } );
		assert(
			! ( await command( 'getField', added ) ) &&
				! ( await command( 'getField', duplicate ) ),
			'Discarded allocated fields are absent after reload'
		);
		fs.writeFileSync(
			path.join( root, 'artifacts/content-hidden/lifecycle.json' ),
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
