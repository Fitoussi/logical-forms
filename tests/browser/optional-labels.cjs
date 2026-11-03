/** Verify advisory labels and normal Save/Undo behavior on an owned form. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/optional-labels/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record observable behavior rather than implementation details. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const page = await browser.newPage();
		const errors = [];
		const requests = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/wp-json/' ) ) requests.push( request.url() );
		} );
		await page.setCookie( ...fixture.cookies );
		await page.setViewport( { width: 1400, height: 950 } );
		const url = `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`;
		await page.goto( url, { waitUntil: 'networkidle0' } );
		const card = `[data-drag-key="${ fixture.field_id }"]`;
		await page.waitForSelector( card );
		await page.click( card );
		const label = '[data-setting-key="label"]';
		await page.waitForSelector( label );
		check( await page.$eval( '[data-empty-label-hint]', ( hint ) => ! hint.hidden ), 'An empty input label shows non-blocking guidance' );
		check( await page.$eval( label, ( input ) => ! input.required && ! input.hasAttribute( 'aria-invalid' ) ), 'The label is neither required nor marked invalid' );
		check( await page.$eval( `${ card } [data-drag-remove]`, ( button ) => button.getAttribute( 'aria-label' ).includes( 'Text #' ) ), 'An unlabeled field retains a readable removal action' );
		const before = requests.length;
		await page.type( label, 'Contact detail' );
		check( await page.$eval( '[data-empty-label-hint]', ( hint ) => hint.hidden ), 'Typing a label immediately removes the guidance' );
		await page.click( '[data-drag-undo]' );
		check( await page.$eval( label, ( input ) => input.value === '' ), 'Undo restores the empty label' );
		check( await page.$eval( '[data-empty-label-hint]', ( hint ) => ! hint.hidden ), 'Undo restores the advisory hint' );
		check( before === requests.length, 'Label editing and Undo use no REST requests' );
		await page.click( '[data-builder-save]' );
		await page.waitForFunction( () => document.querySelector( '[data-builder-save-state]' )?.textContent === 'Changes saved' );
		check( true, 'Save succeeds with an empty label' );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.click( card );
		await page.waitForSelector( label );
		check( await page.$eval( label, ( input ) => input.value === '' ), 'Reload preserves the empty saved label' );
		check( errors.length === 0, 'The builder has no browser exceptions' );
		await page.screenshot( { path: directory + 'builder.png' } );
		fs.writeFileSync( directory + 'browser.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
