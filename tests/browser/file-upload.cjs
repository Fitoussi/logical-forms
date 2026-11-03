/** Real HTTP uploads, independent widgets, retries and native multipart acceptance. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const directory = path.resolve( __dirname, '../../.cache/upload-rich-text' );
const uiDirectory = path.resolve( __dirname, '../../.cache/upload-ui' );
fs.mkdirSync( uiDirectory, { recursive: true } );
const fixture = JSON.parse(
	fs.readFileSync( path.join( directory, 'fixture.json' ) )
);
const checks = [];
const errors = [];
const results = { api: [] };

/** Stop on a meaningful acceptance failure. */
function assert( condition, message ) {
	if ( ! condition ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Use credentials belonging to one actual DOM form, not its repeated sibling. */
async function stage(
	page,
	field,
	filename,
	index = 0,
	api = false,
	version = fixture.version
) {
	const bytes = fs
		.readFileSync( path.join( directory, filename ) )
		.toString( 'base64' );
	return page.evaluate(
		async ( args ) => {
			const root =
				document.querySelectorAll( 'form.logical-forms' )[ args.index ];
			const body = new FormData();
			if ( args.api ) {
				body.append( 'origin', 'api' );
				body.append( 'version', args.version );
			} else {
				for ( const input of root.querySelectorAll(
					'[name^="logical_forms["]'
				) )
					body.append( input.name, input.value );
			}
			body.append(
				'file',
				new Blob(
					[
						Uint8Array.from( atob( args.bytes ), ( c ) =>
							c.charCodeAt( 0 )
						),
					],
					{ type: 'application/octet-stream' }
				),
				args.filename
			);
			const response = await fetch(
				'/wp-json/logical-forms/v1/forms/' +
					args.form +
					'/fields/' +
					args.field +
					'/uploads',
				{
					method: 'POST',
					headers: args.api ? { 'X-WP-Nonce': args.nonce } : {},
					body,
				}
			);
			return { status: response.status, body: await response.json() };
		},
		{
			bytes,
			field,
			filename,
			index,
			api,
			version,
			form: fixture.form_id,
			nonce: fixture.nonce,
		}
	);
}

/** Wait for native navigation; validation errors intentionally return HTTP 422. */
async function submit( page ) {
	await Promise.all( [
		page.waitForNavigation( { waitUntil: 'networkidle0' } ),
		page.click( 'form.logical-forms button[type=submit]' ),
	] );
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
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		assert(
			await page.$$eval(
				'form.logical-forms .logical-forms-upload.is-enhanced',
				( nodes ) => nodes.length === 4
			),
			'Both repeated forms enhance their own upload widgets'
		);
		await page.click( 'form.logical-forms button[type=submit]' );
		assert(
			await page.$eval(
				'.logical-forms-field-error',
				( error ) =>
					error.tagName === 'DIV' &&
					error.getAttribute( 'role' ) === 'alert'
			),
			'JavaScript field validation renders an associated div alert'
		);
		assert(
			await page.$eval( '.logical-forms-upload', ( widget ) => {
				const drop = widget.querySelector( '[data-upload-dropzone]' );
				return (
					! drop.contains(
						widget.querySelector( '[data-upload-list]' )
					) &&
					getComputedStyle( drop ).backgroundColor ===
						'rgba(0, 0, 0, 0)' &&
					getComputedStyle( drop.querySelector( 'input' ) )
						.opacity === '0' &&
					drop
						.querySelector( 'svg use' )
						.getAttribute( 'href' )
						.endsWith( 'icons.svg#upload' )
				);
			} ),
			'The transparent drop area uses shared artwork and keeps file rows outside it'
		);
		const [ chooser ] = await Promise.all( [
			page.waitForFileChooser(),
			page.click(
				'form.logical-forms [data-field-id="2"] [data-upload-select]'
			),
		] );
		await chooser.accept( [ path.join( directory, 'sample.pdf' ) ] );
		await page.waitForFunction( () =>
			document.querySelector(
				'form.logical-forms [data-field-id="2"] [data-upload-reference]'
			)
		);
		const id = await page.$eval(
			'[data-upload-reference]',
			( node ) => node.value
		);
		assert(
			await page.$eval( '.logical-forms-upload-file', ( row ) => {
				const progress = row.querySelector( 'progress' );
				const remove = row.querySelector(
					'.logical-forms-upload-remove'
				);
				return (
					row.querySelector( '.logical-forms-upload-size' )
						.textContent.length > 0 &&
					progress.value === 100 &&
					! progress.hidden &&
					progress.getBoundingClientRect().width >
						row.clientWidth * 0.8 &&
					getComputedStyle( row ).borderTopWidth === '1px' &&
					remove.textContent === '×' &&
					remove.getAttribute( 'aria-label' ).includes( 'sample.pdf' )
				);
			} ),
			'Completed rows show filename, size, border, full-width 100% progress and an accessible X'
		);
		await (
			await page.$( '.logical-forms-upload' )
		 ).screenshot( {
			path: path.join( uiDirectory, 'desktop.png' ),
		} );
		await page.setViewport( { width: 390, height: 844 } );
		assert(
			await page.$eval(
				'.logical-forms-upload',
				( widget ) => widget.scrollWidth <= widget.clientWidth + 1
			),
			'The upload area and file row fit a narrow viewport'
		);
		await page.setViewport( { width: 1280, height: 1000 } );
		assert(
			await page.$$eval(
				'form.logical-forms',
				( roots ) =>
					! roots[ 1 ].querySelector( '[data-upload-reference]' )
			),
			'Staging in one repeated instance does not populate the other'
		);
		const sibling = await page.$(
			'form.logical-forms:nth-of-type(2) [data-field-id="2"] input[type=file]'
		);
		await sibling.uploadFile( path.join( directory, 'sample.pdf' ) );
		await page.waitForFunction( () =>
			document
				.querySelectorAll( 'form.logical-forms' )[ 1 ]
				.querySelector( '[data-upload-reference]' )
		);
		await page.$$eval( 'form.logical-forms', ( roots ) =>
			roots[ 1 ].querySelector( '.logical-forms-upload-remove' ).click()
		);
		await page.waitForFunction(
			() =>
				! document
					.querySelectorAll( 'form.logical-forms' )[ 1 ]
					.querySelector( '[data-upload-reference]' )
		);
		assert(
			true,
			'The X removes the staged file from its own repeated instance'
		);
		const repeat = await stage( page, 2, 'sample.pdf' );
		assert(
			repeat.status === 201 && String( repeat.body.id ) === id,
			'An uncertain repeated upload reuses the same staged attachment'
		);
		const extra = await stage( page, 2, 'second.pdf' );
		assert(
			extra.status === 422,
			'PHP enforces the single-file limit even with crafted requests'
		);
		const executable = await stage( page, 3, 'script.php' );
		const spoof = await stage( page, 3, 'fake.png' );
		const large = await stage( page, 3, 'oversize.pdf' );
		assert(
			executable.status === 422 &&
				spoof.status === 422 &&
				large.status === 422,
			'PHP rejects executable extensions, spoofed images and oversized files'
		);
		const badTarget = await stage( page, 1, 'sample.pdf' );
		assert(
			badTarget.status === 403,
			'A text field cannot be used as an upload target'
		);
		// Force a failed network request, then explicitly retry the same selection.
		await page.setRequestInterception( true );
		let failNext = true;
		const intercept = ( request ) => {
			if ( failNext && request.url().endsWith( '/fields/3/uploads' ) ) {
				failNext = false;
				request.abort();
			} else request.continue();
		};
		page.on( 'request', intercept );
		const multi = await page.$(
			'form.logical-forms [data-field-id="3"] input[type=file]'
		);
		await multi.uploadFile( path.join( directory, 'second.pdf' ) );
		await page.waitForSelector( '[data-field-id="3"] li.has-error' );
		await page.evaluate( () => {
			const root = document.querySelector( 'form.logical-forms' );
			root.querySelector( '[name="logical_forms[fields][1]"]' ).value =
				'Upload JS';
			root.dispatchEvent(
				new Event( 'submit', { cancelable: true, bubbles: true } )
			);
		} );
		assert(
			await page.$eval(
				'[data-field-id="3"] [data-upload-feedback]',
				( node ) => node.textContent.includes( 'Wait' )
			),
			'A failed upload blocks acceptance until retry or removal'
		);
		await page.$eval( '[data-field-id="3"] li.has-error', ( row ) =>
			[ ...row.querySelectorAll( 'button' ) ]
				.find( ( button ) => button.textContent === 'Retry' )
				.click()
		);
		await page.waitForFunction( () =>
			document.querySelector(
				'[data-field-id="3"] [data-upload-reference]'
			)
		);
		page.off( 'request', intercept );
		await page.setRequestInterception( false );
		assert(
			! ( await page.$( '[data-field-id="3"] li.has-error' ) ),
			'Explicit retry succeeds and clears the failed state'
		);
		await submit( page );
		assert(
			await page.$( '.logical-forms-confirmation' ),
			'JS upload references are accepted through the ordinary submission pipeline'
		);
		// Real no-JS multipart with another invalid field must preserve the staged file.
		const native = await context.newPage();
		await native.setJavaScriptEnabled( false );
		await native.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		await (
			await native.$( '[data-field-id="2"] input[type=file]' )
		 ).uploadFile( path.join( directory, 'sample.pdf' ) );
		// Disable native validation only to exercise PHP's error/retention path.
		await native.$eval(
			'form.logical-forms',
			( form ) => ( form.noValidate = true )
		);
		await submit( native );
		assert(
			( await native.$( '[data-upload-id]' ) ) &&
				( await native.$( '.logical-forms-field-error' ) ),
			'A no-JS PHP validation failure keeps the successfully uploaded file selected'
		);
		assert(
			( await native.$eval(
				'.logical-forms-field-error',
				( error ) => error.tagName === 'DIV'
			) ) &&
				( await native.$eval(
					'[data-upload-id]',
					( row ) =>
						! row.closest( '[data-upload-dropzone]' ) &&
						row.querySelector( 'progress' ).value === 100 &&
						!! row.querySelector( '.logical-forms-upload-size' )
				) ) &&
				( await native.$eval(
					'[data-upload-input]',
					( input ) => getComputedStyle( input ).opacity === '1'
				) ),
			'No-JS retention uses the same bordered rows and div errors, with a visible native chooser'
		);
		await native.type(
			'[name="logical_forms[fields][1]"]',
			'Upload native'
		);
		await submit( native );
		assert(
			await native.$( '.logical-forms-confirmation' ),
			'No-JS multipart submission claims the preserved file without reuploading'
		);
		// API uploads use authenticated REST, not guest browser ownership.
		const admin = await browser.createIncognitoBrowserContext();
		const apiPage = await admin.newPage();
		await apiPage.setCookie( ...fixture.cookies );
		await apiPage.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		for ( const field of [ 2, 3 ] ) {
			const response = await stage(
				apiPage,
				field,
				field === 2 ? 'sample.pdf' : 'second.pdf',
				0,
				true
			);
			assert(
				response.status === 201 && response.body.id,
				'Authenticated API stages field ' + field
			);
			results.api.push( response.body.id );
		}
		const expiry = await stage( apiPage, 3, 'third.pdf', 0, true );
		assert(
			expiry.status === 201,
			'A second file can be staged in multiple mode'
		);
		results.expiry = expiry.body.id;
		assert(
			( await stage( page, 3, 'sample.pdf', 0, true ) ).status === 403,
			'Guest requests cannot impersonate the developer upload API'
		);
		assert(
			( await stage( apiPage, 3, 'third.pdf', 0, true, 1 ) ).status ===
				409,
			'Stale form versions are rejected before storing a file'
		);
		assert(
			errors.length === 0,
			'Upload interactions have no uncaught browser errors'
		);
		fs.writeFileSync(
			path.join( directory, 'upload-browser-data.json' ),
			JSON.stringify( results, null, 2 )
		);
		fs.writeFileSync(
			path.join( directory, 'upload-browser.json' ),
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
