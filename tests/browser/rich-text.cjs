/** Real WordPress editor, native fallback, pages, conditions and local builder lifecycle. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const directory = path.resolve( __dirname, '../../.cache/upload-rich-text' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( directory, 'fixture.json' ) )
);
const checks = [];
const errors = [];

/** Record a tested behavior and fail immediately when it differs. */
function assert( condition, message ) {
	if ( ! condition ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Set actual visual content and allow its ordinary input listeners to run. */
async function content( page, value ) {
	await page.evaluate( ( html ) => {
		const input = document.querySelector( 'textarea[data-rich-text]' );
		window.tinymce.get( input.id ).setContent( html );
	}, value );
}

( async () => {
	const browser = await puppeteer.launch( {
		headless: true,
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const context = await browser.createIncognitoBrowserContext();
		const page = await context.newPage();
		page.on( 'pageerror', ( error ) =>
			errors.push( 'public: ' + error.stack )
		);
		await page.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		await page.waitForFunction( () => {
			const control = document.querySelector(
				'textarea[data-rich-text]'
			);
			return window.tinymce?.get( control.id )?.initialized;
		} );
		assert(
			! ( await page.$( '#wp-preferences-js' ) ),
			'The Classic editor does not pull the block-editor preference store into a guest form'
		);
		assert(
			await page.$$eval(
				'iframe[id$="_ifr"]',
				( nodes ) => nodes.length === 1
			),
			'One real WordPress editor mounts; the repeated predictable-ID instance retains its usable native fallback'
		);
		assert(
			await page.$$eval(
				'form.logical-forms',
				( forms ) =>
					! forms[ 1 ].querySelector( 'textarea[data-rich-text]' )
						.hidden &&
					forms[ 1 ].querySelector( 'textarea[data-rich-text]' )
						.offsetHeight > 0
			),
			'The repeated form textarea remains visible and independent'
		);
		await page.type( '[name="logical_forms[fields][1]"]', 'Rich JS' );
		await content( page, '<p>&nbsp;<br></p>' );
		await page.click( 'form.logical-forms [data-page-next]' );
		assert(
			( await page.$eval(
				'form.logical-forms [data-logical-page]',
				( node ) => ! node.hidden
			) ) &&
				( await page.$eval(
					'.logical-forms-field-rich_text .logical-forms-field-error',
					( node ) => node.textContent.includes( 'required' )
				) ),
			'Formatting-only content fails JS Required before leaving the page'
		);
		await content( page, '<p>😀</p>' );
		assert(
			await page.$eval(
				'.logical-forms-field-rich_text .logical-forms-field-error',
				( node ) => node.textContent.includes( 'at least 2' )
			),
			'JS counts one emoji as one readable character'
		);
		await content( page, '<p>' + 'x'.repeat( 81 ) + '</p>' );
		assert(
			await page.$eval(
				'.logical-forms-field-rich_text .logical-forms-field-error',
				( node ) => node.textContent.includes( 'at most 80' )
			),
			'JS character limits exclude HTML source length'
		);
		await content( page, '<p>Hello <strong>visual</strong></p>' );
		const before = await page.$eval(
			'textarea[data-rich-text]',
			( node ) => node.value
		);
		assert(
			before.includes( '<strong>visual</strong>' ),
			'Visual changes synchronize into the only submitted field value'
		);
		await page.click( 'form.logical-forms [data-page-next]' );
		assert(
			( await page.$eval(
				'form.logical-forms [data-page-previous]',
				( node ) => ! node.hidden
			) ) &&
				( await page.$eval(
					'form.logical-forms [data-field-id="' +
						fixture.follow_id +
						'"]',
					( node ) => ! node.hidden
				) ),
			'Page navigation preserves content and rich-text sources drive conditions using readable text'
		);
		await page.click(
			'form.logical-forms [data-logical-page]:not([hidden]) [data-page-previous]'
		);
		assert(
			await page.$eval(
				'textarea[data-rich-text]',
				( node, expected ) => node.value === expected,
				before
			),
			'Returning to the editor preserves its HTML value'
		);
		const code =
			'button#' +
			'logical-forms-' +
			fixture.form_id +
			'-' +
			fixture.rich_id +
			'-html';
		await page.click( code );
		await page.$eval( 'textarea[data-rich-text]', ( node ) => {
			node.value = '<h2>Hello Code</h2><p>Editor text</p>';
			node.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await page.click( 'form.logical-forms [data-page-next]' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'form.logical-forms button[type=submit]' ),
		] );
		assert(
			await page.$( '.logical-forms-confirmation' ),
			'Code edits submit through ordinary browser validation and PHP acceptance'
		);
		const native = await context.newPage();
		await native.setJavaScriptEnabled( false );
		await native.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		await native.type( '[name="logical_forms[fields][1]"]', 'Rich native' );
		await native.$eval(
			'textarea[data-rich-text]',
			( node ) => ( node.value = '<p>&nbsp;</p>' )
		);
		await Promise.all( [
			native.waitForNavigation( { waitUntil: 'networkidle0' } ),
			native.click( 'form.logical-forms button[type=submit]' ),
		] );
		assert(
			await native.$(
				'.logical-forms-field-rich_text .logical-forms-field-error'
			),
			'No-JS submission enforces the same readable-text Required policy in PHP'
		);
		await native.$eval(
			'textarea[data-rich-text]',
			( node ) =>
				( node.value =
					'<p>Hello <em>native</em> &amp; 😀</p><script>bad()</script>' )
		);
		await Promise.all( [
			native.waitForNavigation( { waitUntil: 'networkidle0' } ),
			native.click( 'form.logical-forms button[type=submit]' ),
		] );
		assert(
			await native.$( '.logical-forms-confirmation' ),
			'Native textarea HTML submits successfully without editor JavaScript'
		);
		const reset = await context.newPage();
		await reset.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		await reset.waitForFunction( () => window.tinymce?.editors?.length );
		await content( reset, '<p>Changed text</p>' );
		await reset.$eval( 'form.logical-forms', ( form ) => form.reset() );
		assert(
			await reset.$eval( 'textarea[data-rich-text]', ( node ) =>
				window.tinymce.get( node.id ).getContent().includes( 'Initial' )
			),
			'Form reset restores the saved default in both editor and textarea'
		);
		const admin = await browser.createIncognitoBrowserContext();
		const builder = await admin.newPage();
		await builder.setCookie( ...fixture.cookies );
		let renders = 0;
		builder.on( 'pageerror', ( error ) =>
			errors.push( 'builder: ' + error.stack )
		);
		builder.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) renders++;
		} );
		await builder.goto(
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.form_id,
			{ waitUntil: 'networkidle0' }
		);
		await builder.waitForFunction(
			() =>
				document.querySelector( '[data-drag-prototype]' )
					?.logicalFormsBuilder
		);
		await builder.$eval(
			'[data-drag-prototype]',
			( root, id ) => root.logicalFormsBuilder.selectField( id ),
			fixture.rich_id
		);
		const previousRenders = renders;
		assert(
			! ( await builder.$(
				'[data-drag-key="' + fixture.rich_id + '"] iframe'
			) ),
			'The draggable rich field preview is inert, not a nested editor instance'
		);
		await builder.waitForFunction(
			() =>
				window.tinymce?.get(
					document.querySelector( '[data-setting-key=default]' ).id
				)?.initialized
		);
		await builder.$eval( '[data-setting-key=default]', ( node ) => {
			window.tinymce
				.get( node.id )
				.setContent( '<p>Local <strong>preview</strong></p>' );
		} );
		assert(
			( await builder.$eval( '[data-preview-rich-text]', ( node ) =>
				node.innerHTML.includes( '<strong>preview</strong>' )
			) ) && renders === previousRenders,
			'Default-content edits update safe local preview without REST rendering'
		);
		await builder.click( '[data-drag-undo]' );
		assert(
			await builder.$eval( '[data-preview-rich-text]', ( node ) =>
				node.textContent.includes( 'Initial' )
			),
			'Undo restores the rich default preview'
		);
		await builder.$eval( '[data-drag-prototype]', ( root ) =>
			root.logicalFormsBuilder.selectField( 2 )
		);
		assert(
			await builder.$eval(
				'[data-setting-key=allowed_types]',
				( node ) => !! node.tomselect
			),
			'Upload allowed types uses the shared searchable settings control'
		);
		assert(
			await builder.$eval(
				'[data-upload-count-setting]',
				( node ) => node.hidden
			),
			'Single-file settings hide the dormant multiple-file count'
		);
		await builder.$eval( '[data-setting-key=multiple]', ( node ) => {
			node.checked = true;
			node.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		assert(
			await builder.$eval(
				'[data-upload-count-setting]',
				( node ) => ! node.hidden
			),
			'Multiple mode reveals its PHP count setting locally'
		);
		assert(
			errors.length === 0,
			'Rich editor and builder interactions have no uncaught errors: ' +
				JSON.stringify( errors )
		);
		fs.writeFileSync(
			path.join( directory, 'rich-browser.json' ),
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
