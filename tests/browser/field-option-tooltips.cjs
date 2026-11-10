/** Verify explicit tooltip help and compact field-option spacing. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/optional-labels/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record observable browser behavior. */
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
		await page.goto( `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`, { waitUntil: 'networkidle0' } );
		await page.click( `[data-drag-key="${ fixture.field_id }"]` );
		const appearance = '[data-setting-group="appearance"]';
		await page.waitForSelector( appearance );
		check( await page.$$eval( '.logical-forms-builder-options p.logical-forms-config-help', ( nodes ) => nodes.length === 0 ), 'Built-in descriptions are absent beneath the controls' );
		await page.click( `${ appearance } > summary` );
		const input = '[data-setting-key="css_class"]';
		check( await page.$eval( input, ( control ) => getComputedStyle( control.closest( '.logical-forms-settings-field' ) ).marginBottom === '18px' ), 'Field options use an 18px bottom margin' );
		const help = await page.$eval( input, ( control ) => '#' + control.closest( '.logical-forms-settings-field' ).querySelector( '[data-settings-tooltip]' ).querySelector( 'div' ).id );
		const trigger = `[aria-controls="${ help.slice( 1 ) }"]`;
		check( await page.$eval( help, ( node ) => node.textContent.includes( 'Separate class names with spaces.' ) && node.textContent.includes( 'outer field wrapper' ) ), 'The help icon retains both CSS-class instructions' );
		const before = requests.length;
		await page.focus( trigger );
		check( await page.$eval( help, ( node ) => node.parentElement.open ), 'Keyboard focus reveals the help' );
		await page.keyboard.press( 'Escape' );
		check( await page.$eval( help, ( node ) => ! node.parentElement.open ), 'Escape dismisses the help' );
		await page.click( trigger );
		await page.mouse.move( 900, 500 );
		check( await page.$eval( help, ( node ) => node.parentElement.open ), 'Click pins help while the pointer moves away' );
		check( await page.$eval( '[data-builder-save-state]', ( node ) => node.hidden ), 'Help interactions do not mark the form as edited' );
		check( before === requests.length, 'Help interactions do not request REST refreshes' );
		await page.screenshot( { path: directory + 'field-option-tooltips.png' } );
		await page.mouse.click( 1000, 600 );
		check( await page.evaluate( ( selector ) => ! document.querySelector( selector )?.parentElement.open, help ), 'Clicking outside dismisses pinned help' );
		check( errors.length === 0, 'The builder has no browser exceptions' );
		fs.writeFileSync( directory + 'field-option-tooltips.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
