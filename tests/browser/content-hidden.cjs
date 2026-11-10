/** Content editor lifecycle and native JS/no-JS submissions on owned fixtures. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) )
);
const ids = fixture.content_hidden;
const checks = [];
const errors = [];
const requests = [];
const output = path.join( root, 'artifacts/content-hidden' );

/** Record a meaningful externally observable acceptance result. */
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
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) )
				requests.push( request.url() );
		} );
		const builderUrl = `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`;
		await page.goto( builderUrl, { waitUntil: 'networkidle' } );

		/** Call the existing public builder interface and settle queued REST commands. */
		async function command( name, ...args ) {
			return page.locator( '[data-form-builder]' ).evaluate(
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

		await command( 'selectField', ids.content );
		const textarea = page.locator(
			'[data-builder-options] textarea[data-setting-key=content]'
		);
		await textarea.waitFor( { state: 'attached' } );
		const editorId = await textarea.getAttribute( 'id' );
		await page.waitForFunction(
			( id ) => window.tinymce?.get( id )?.initialized,
			editorId
		);
		assert(
			await page.locator( '[data-builder-save]' ).isDisabled(),
			'Opening the visual editor does not dirty the form'
		);
		assert(
			( await page.locator( '[data-builder-options] .wp-editor-wrap' ).count() ) ===
				1,
			'PHP owns exactly one editor frame and tab pair'
		);
		assert(
			( await page
				.locator( '[data-builder-options] .switch-html' )
				.textContent() ) === 'Code',
			'Content has native Visual/Code tabs'
		);
		assert(
			( await page
				.locator( '[data-builder-options] [data-setting-key=required]' )
				.count() ) === 0,
			'Content has no input-only settings'
		);
		await page.evaluate( ( id ) => {
			const editor = window.tinymce.get( id );
			editor.setContent(
				'<h2>Visual draft</h2><p><strong>Local</strong> edit.</p>'
			);
			editor.fire( 'change' );
		}, editorId );
		assert(
			( await command( 'getField', ids.content ) ).settings.content.includes(
				'Visual draft'
			),
			'Visual edits enter the local draft'
		);
		assert(
			( await page
				.locator( `[data-drag-key="${ ids.content }"] h2` )
				.textContent() ) === 'Visual draft',
			'Visual preview updates without replacing the active editor'
		);
		await page.locator( '[data-builder-options] .switch-html' ).click();
		await textarea.fill(
			'<h2>Code draft</h2><form><input name="evil"></form><img src="https://example.com/p.png" onerror="window.bad=true">[foreign]'
		);
		assert(
			( await page
				.locator(
					`[data-drag-key="${ ids.content }"] [data-preview-content] form, [data-drag-key="${ ids.content }"] [data-preview-content] input`
				)
				.count() ) === 0,
			'Unsafe unsaved form markup is excluded from the inert preview'
		);
		assert(
			( await page
				.locator( `[data-drag-key="${ ids.content }"] [onerror]` )
				.count() ) === 0,
			'Unsaved event attributes do not enter the builder DOM'
		);
		await command( 'selectField', ids.hidden );
		assert(
			await page.evaluate( ( id ) => ! window.tinymce.get( id ), editorId ),
			'Switching fields destroys the old editor instance'
		);
		assert(
			( await page
				.locator( '[data-builder-options] [data-setting-key=visibility]' )
				.count() ) === 0,
			'Hidden has no conflicting visibility selector'
		);
		await page.locator( '[data-condition-manage]' ).click();
		assert(
			( await page
				.locator(
					'[data-condition-dialog] [data-condition-key=action] option[value=show]'
				)
				.textContent() ) === 'Include',
			'Hidden conditions describe value inclusion'
		);
		assert(
			( await page
				.locator( `[data-condition-row] option[value="${ ids.content }"]` )
				.count() ) === 0,
			'Content is absent from condition-source options'
		);
		await page.keyboard.press( 'Escape' );
		await command( 'selectField', ids.content );
		await page.waitForFunction(
			( id ) => window.tinymce?.get( id )?.initialized,
			editorId
		);
		assert(
			( await command( 'getField', ids.content ) ).settings.content.includes(
				'Code draft'
			),
			'Editor remount retains unsaved Code changes'
		);
		assert(
			requests.length === 0,
			'Standard editor changes issue zero REST refreshes'
		);
		await page.locator( '[data-builder-save]' ).click();
		await page.waitForFunction(
			() =>
				document.querySelector( '[data-builder-save]' ).disabled &&
				! document.querySelector( '.logical-forms-drag-workspace' ).inert
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', ids.content );
		assert(
			! ( await command( 'getField', ids.content ) ).settings.content.includes(
				'<form'
			),
			'Versioned Save applies authoritative PHP HTML restrictions'
		);
		await page.screenshot( {
			path: path.join( output, 'builder.png' ),
			fullPage: false,
		} );
		await page.setViewportSize( { width: 760, height: 900 } );
		assert(
			await page
				.locator( '[data-builder-options] .wp-editor-wrap' )
				.evaluate(
					( el ) =>
						el.getBoundingClientRect().width <=
						el.closest( '[data-builder-options]' ).getBoundingClientRect()
							.width
				),
			'Editor fits the narrow settings sidebar'
		);

		for ( const javaScriptEnabled of [ true, false ] ) {
			const frontend = await browser.newContext( {
				ignoreHTTPSErrors: true,
				javaScriptEnabled,
			} );
			const visitor = await frontend.newPage();
			visitor.on( 'pageerror', ( error ) => errors.push( error.message ) );
			await visitor.goto( fixture.public_url, {
				waitUntil: 'networkidle',
			} );
			let form = visitor
				.locator( `form[data-logical-form="${ fixture.form_id }"]` )
				.first();
			assert(
				( await form.count() ) === 1 &&
					( await visitor
						.locator( `form[data-logical-form="${ fixture.form_id }"]` )
						.count() ) === 2,
				'Repeated form instances still render'
			);
			assert(
				( await form
					.locator( `[name="logical_forms[fields][${ ids.hidden }]"]` )
					.getAttribute( 'type' ) ) === 'hidden',
				'Frontend Hidden uses a native hidden control'
			);
			assert(
				( await form
					.locator( `[name="logical_forms[fields][${ ids.content }]"]` )
					.count() ) === 0,
				'Content never generates a submitted control'
			);
			await form
				.locator( 'select[name="logical_forms[fields][1]"]' )
				.selectOption( 'design' );
			if ( ! javaScriptEnabled ) {
				await form
					.locator( `[name="logical_forms[fields][${ ids.hidden }]"]` )
					.evaluate( ( input ) => {
						input.value = 'retry-campaign';
					} );
				await Promise.all( [
					visitor.waitForNavigation(),
					form.locator( '[type=submit]' ).click(),
				] );
				form = visitor
					.locator( `form[data-logical-form="${ fixture.form_id }"]` )
					.first();
				assert(
					( await form.locator( '.logical-forms-errors' ).count() ) === 1,
					'PHP rejects the incomplete submission'
				);
				assert(
					( await form
						.locator( `[name="logical_forms[fields][${ ids.hidden }]"]` )
						.inputValue() ) === 'retry-campaign',
					'Failed submission retains the posted Hidden value instead of its default'
				);
			}
			await form.locator( 'input[name="logical_forms[fields][3]"]' ).fill( 'show' );
			if ( javaScriptEnabled ) {
				assert(
					await form
						.locator( `[data-field-id="${ ids.content }"]` )
						.isVisible(),
					'Content conditional target can become visible'
				);
				await form
					.locator( 'input[name="logical_forms[fields][3]"]' )
					.fill( 'hide' );
				assert(
					! ( await form
						.locator( `[data-field-id="${ ids.content }"]` )
						.isVisible() ),
					'Content conditional target hides locally'
				);
				await form
					.locator( 'input[name="logical_forms[fields][3]"]' )
					.fill( 'show' );
			}
			await form
				.locator( `[name="logical_forms[fields][${ ids.hidden }]"]` )
				.evaluate(
					( input, value ) => {
						input.value = value;
					},
					javaScriptEnabled ? 'js-campaign' : 'nojs-campaign'
				);
			await form
				.locator( `[name="logical_forms[fields][${ ids.conditional }]"]` )
				.evaluate( ( input ) => {
					input.value = 'included';
				} );
			await Promise.all( [
				visitor.waitForNavigation(),
				form.locator( '[type=submit]' ).click(),
			] );
			assert(
				( await visitor.locator( '.logical-forms-confirmation' ).count() ) > 0,
				`${
					javaScriptEnabled ? 'JS' : 'No-JS'
				} native POST accepts Content and Hidden`
			);
			await frontend.close();
		}
		assert(
			errors.length === 0,
			'Builder and frontend have no uncaught JavaScript errors'
		);
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, requests }, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
