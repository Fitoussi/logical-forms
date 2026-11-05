/** Check the PHP-rendered Rating with real native controls and production JS. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const directory = path.join( root, '.cache/rating-validation' );
const fixture = JSON.parse( fs.readFileSync( path.join( directory, 'fixture.json' ) ) );
const checks = [];

/** Record one observable regression check. */
function check( condition, message ) {
	assert.ok( condition, message );
	checks.push( message );
}

/** Validate the actual form through its existing shared validation event. */
async function validate( page ) {
	return page.evaluate( () => {
		const form = document.querySelector( 'form' );
		const detail = { scope: form, invalid: [] };
		form.dispatchEvent( new CustomEvent( 'logicalforms:validate', { detail } ) );
		return {
			invalid: detail.invalid.length,
			message: form.querySelector( '.logical-forms-field-error' )?.textContent || '',
		};
	} );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
	} );
	try {
		const page = await browser.newPage();
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.setViewport( { width: 390, height: 844 } );
		await page.setContent( '<!doctype html><meta name="viewport" content="width=device-width"><form class="logical-forms" data-logical-form="1" data-processing-label="Processing">' + fixture.html + '</form>' );
		await page.addStyleTag( { path: path.join( root, 'build/css/frontend.min.css' ) } );
		await page.addScriptTag( { path: path.resolve( root, '../../../wp-includes/js/jquery/jquery.min.js' ) } );
		await page.evaluate( ( fixture ) => {
			window.logicalFormsValidation = { defaults: fixture.defaults, forms: { 1: { 1: fixture.options } } };
		}, fixture );
		await page.addScriptTag( { path: path.join( root, 'build/js/frontend.min.js' ) } );
		check( await page.$$eval( '.logical-forms-field-error', ( nodes ) => nodes.length === 0 ), 'Untouched Rating has no error' );
		let result = await validate( page );
		check( result.invalid === 1 && result.message === 'Choose a rating.', 'Browser shows the custom Required message' );
		await page.click( '.logical-forms-rating-choice:has(input[value="4"])' );
		result = await validate( page );
		check( result.invalid === 0 && result.message === '', 'Choosing a star clears Required feedback' );
		check( await page.$eval( 'input[value="4"]', ( input ) => input.checked ), 'The clicked whole-star value stays selected' );
		await page.click( '.logical-forms-rating-choice:has(input[value="4"])' );
		check( await page.$$eval( 'input:checked', ( nodes ) => nodes.length === 0 ), 'Clicking the selected star still clears Rating' );
		await page.focus( 'input[value="1"]' );
		await page.keyboard.press( 'ArrowRight' );
		check( await page.$eval( 'form', ( form ) => form.checkValidity() ), 'Native keyboard selection satisfies Required' );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Rating fits a 390px viewport without warning text' );
		check( errors.length === 0, 'Production frontend initializes without JavaScript errors' );

		const native = await browser.newPage();
		await native.setJavaScriptEnabled( false );
		await native.setContent( '<form>' + fixture.html + '</form>' );
		check( await native.$eval( 'form', ( form ) => ! form.checkValidity() ), 'Without JS, native Required rejects an empty rating' );
		await native.click( 'input[value="5"]' );
		check( await native.$eval( 'form', ( form ) => form.checkValidity() && new FormData( form ).get( 'logical_forms[fields][1]' ) === '5' ), 'Without JS, native form data contains one canonical rating' );
		fs.writeFileSync( path.join( directory, 'browser-results.json' ), JSON.stringify( { checks }, null, 2 ) );
		console.log( checks.length + ' Rating browser checks passed.' );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
