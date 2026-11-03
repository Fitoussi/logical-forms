/** Upload concurrency, browser ownership, page retention and native multiple files. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const directory = path.resolve( __dirname, '../../.cache/upload-rich-text' );
const fixture = JSON.parse(
	fs.readFileSync( path.join( directory, 'fixture.json' ) )
);
const checks = [];

/** Record a tested assertion without leaking signed browser credentials. */
function assert( value, message ) {
	if ( ! value ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Issue real multipart requests sharing one verified browser attempt. */
async function concurrent( page ) {
	const files = [ 'sample.pdf', 'second.pdf' ].map( ( name ) => ( {
		name,
		bytes: fs
			.readFileSync( path.join( directory, name ) )
			.toString( 'base64' ),
	} ) );
	return page.evaluate(
		async ( args ) => {
			const root = document.querySelector( 'form.logical-forms' );
			return Promise.all(
				args.files.map( async ( file ) => {
					const body = new FormData();
					for ( const input of root.querySelectorAll(
						'[name^="logical_forms["]'
					) )
						body.append( input.name, input.value );
					body.append(
						'file',
						new Blob( [
							Uint8Array.from( atob( file.bytes ), ( c ) =>
								c.charCodeAt( 0 )
							),
						] ),
						file.name
					);
					const response = await fetch(
						'/wp-json/logical-forms/v1/forms/' +
							args.id +
							'/fields/2/uploads',
						{ method: 'POST', body }
					);
					return {
						status: response.status,
						body: await response.json(),
					};
				} )
			);
		},
		{ id: fixture.form_id, files }
	);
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
		await page.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		const results = await concurrent( page );
		assert(
			results.filter( ( row ) => row.status === 201 ).length === 1 &&
				results.filter( ( row ) => row.status === 422 ).length === 1,
			'Concurrent uploads cannot exceed one field/attempt file limit'
		);
		const id = results.find( ( row ) => row.status === 201 ).body.id;
		const forbidden = await page.evaluate(
			async ( args ) => {
				const roots = document.querySelectorAll( 'form.logical-forms' );
				const lforms = Object.fromEntries(
					[
						...roots[ 1 ].querySelectorAll( '[name^="logical_forms["]' ),
					].map( ( input ) => [
						input.name.match( /^logical_forms\[([^\]]+)\]$/ )[ 1 ],
						input.value,
					] )
				);
				return (
					await fetch(
						'/wp-json/logical-forms/v1/forms/' +
							args.form +
							'/fields/2/uploads/' +
							args.id,
						{
							method: 'DELETE',
							headers: { 'Content-Type': 'application/json' },
							body: JSON.stringify( { logical_forms: lforms } ),
						}
					)
				 ).status;
			},
			{ form: fixture.form_id, id }
		);
		assert(
			forbidden === 403,
			'A sibling form attempt cannot delete another instance’s staged file'
		);
		const removed = await page.evaluate(
			async ( args ) => {
				const root = document.querySelector( 'form.logical-forms' );
				const lforms = Object.fromEntries(
					[ ...root.querySelectorAll( '[name^="logical_forms["]' ) ].map(
						( input ) => [
							input.name.match( /^logical_forms\[([^\]]+)\]$/ )[ 1 ],
							input.value,
						]
					)
				);
				return (
					await fetch(
						'/wp-json/logical-forms/v1/forms/' +
							args.form +
							'/fields/2/uploads/' +
							args.id,
						{
							method: 'DELETE',
							headers: { 'Content-Type': 'application/json' },
							body: JSON.stringify( { logical_forms: lforms } ),
						}
					)
				 ).status;
			},
			{ form: fixture.form_id, id }
		);
		assert(
			removed === 200,
			'The owning attempt can explicitly remove an unclaimed file'
		);
		await page.type( '[name="logical_forms[fields][1]"]', 'Upload pages' );
		await (
			await page.$( '[data-field-id="2"] input[type=file]' )
		 ).uploadFile( path.join( directory, 'sample.pdf' ) );
		await page.waitForSelector( '[data-upload-reference]' );
		const staged = await page.$eval(
			'[data-upload-reference]',
			( node ) => node.value
		);
		await page.click( 'form.logical-forms [data-page-next]' );
		assert(
			await page.$eval(
				'[data-upload-input]',
				( input ) => ! input.required
			),
			'Condition reevaluation does not re-require the empty chooser after successful staging'
		);
		await page.click(
			'form.logical-forms [data-logical-page]:not([hidden]) [data-page-previous]'
		);
		assert(
			await page.$eval(
				'[data-upload-reference]',
				( node, expected ) =>
					node.value === expected && ! node.disabled,
				staged
			),
			'Page navigation retains the selected upload reference'
		);
		await page.$eval( '[data-upload-list] button:not([hidden])', ( node ) =>
			node.click()
		);
		await page.waitForFunction(
			() => ! document.querySelector( '[data-upload-reference]' )
		);
		assert(
			await page.$eval(
				'[data-upload-input]',
				( input ) => input.required
			),
			'Removing the last staged file restores Required validation'
		);
		const native = await context.newPage();
		await native.setJavaScriptEnabled( false );
		await native.goto( fixture.url.replace( 'http:', 'https:' ), {
			waitUntil: 'networkidle0',
		} );
		await native.type(
			'[name="logical_forms[fields][1]"]',
			'Native multiple upload'
		);
		await (
			await native.$( '[data-field-id="2"] input[type=file]' )
		 ).uploadFile( path.join( directory, 'sample.pdf' ) );
		await (
			await native.$(
				'[data-field-id="' + fixture.multi_id + '"] input[type=file]'
			)
		 ).uploadFile(
			path.join( directory, 'second.pdf' ),
			path.join( directory, 'third.pdf' )
		);
		await Promise.all( [
			native.waitForNavigation( { waitUntil: 'networkidle0' } ),
			native.click( 'form.logical-forms button[type=submit]' ),
		] );
		assert(
			await native.$( '.logical-forms-confirmation' ),
			'A real no-JS POST accepts native single and multiple uploads together'
		);
		fs.writeFileSync(
			path.join( directory, 'upload-edge-browser.json' ),
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
