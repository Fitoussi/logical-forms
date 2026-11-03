/** Exercise localized validation through real controls and native JS/no-JS POSTs. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/validation-metadata/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record an observable behavior or stop at the first failed expectation. */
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
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		const initial = await page.evaluate( () => ( {
			roots: document.querySelectorAll( 'form.logical-forms' ).length,
			maps: Object.keys( window.logicalFormsValidation.forms ).length,
			assignments: Array.from( document.scripts ).filter(
				( script ) => script.textContent.includes( 'var logicalFormsValidation =' )
			).length,
			clean: Array.from( document.querySelectorAll( '[data-validation]' ) ).every(
				( node ) => node.getAttribute( 'data-validation' ) === ''
			),
			errors: document.querySelectorAll( '.logical-forms-field-error' ).length,
		} ) );
		check( initial.roots === 3 && initial.maps === 2 && initial.assignments === 1, 'One localized map serves two forms and a repeated instance' );
		check( initial.clean, 'Public markup contains validation markers without JSON payloads' );
		check( initial.errors === 0, 'Untouched required and compound inputs remain quiet' );

		/** Edit a control in one actual form without using duplicate global DOM IDs. */
		async function edit( index, id, value, part = '' ) {
			await page.evaluate( ( index, id, value, part ) => {
				const form = document.querySelectorAll( 'form.logical-forms' )[ index ];
				const wrapper = form.querySelector( '[data-field-id="' + id + '"]' );
				const selector = part
					? '[data-temporal-part="' + part + '"]'
					: '[name="logical_forms[fields][' + id + ']"]';
				const input = wrapper.querySelector( selector );
				input.value = value;
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}, index, id, value, part );
		}

		/** Request the existing shared validator and read field-local feedback. */
		async function validate( index ) {
			return page.evaluate( ( index ) => {
				const form = document.querySelectorAll( 'form.logical-forms' )[ index ];
				const detail = { scope: form, invalid: [] };
				form.dispatchEvent( new CustomEvent( 'logicalforms:validate', { detail } ) );
				const messages = {};
				for ( const field of form.querySelectorAll( '[data-field-id]' ) ) {
					messages[ field.dataset.fieldId ] = field.querySelector( '.logical-forms-field-error' )?.textContent || '';
				}
				return { invalid: detail.invalid.length, messages };
			}, index );
		}

		await edit( 0, 6, '2', 'day' );
		check( await page.$$eval( '.logical-forms-field-error', ( nodes ) => nodes.length === 0 ), 'Partial Date editing does not reveal validation before submission' );
		let result = await validate( 0 );
		check( result.messages[2] === 'Please complete this question.', 'Localized custom Required text is unchanged' );
		check( result.messages[6] === 'Check the date.' && result.messages[7] === 'Choose a time.', 'Temporal custom invalid and Required messages use the localized overrides' );
		check( await page.$$eval( 'form.logical-forms', ( forms ) => ! forms[1].querySelector( '.logical-forms-field-error' ) && ! forms[2].querySelector( '.logical-forms-field-error' ) ), 'Validating one form does not reveal errors in other or repeated forms' );
		await edit( 0, 2, 'a' );
		result = await validate( 0 );
		check( result.messages[2] === 'Check "value" & retry.', 'Custom invalid feedback remains plain text and updates after correction' );
		await edit( 0, 2, '😀😀😀😀' );
		await edit( 0, 3, '😀😀😀' );
		result = await validate( 0 );
		check( result.messages[2] === '' && result.messages[3] === 'Use at most 2 characters.', 'Unicode counting and a maximum-only constraint retain their behavior' );
		await edit( 0, 3, '😀😀' );
		await edit( 0, 4, '001-02' );
		check( ( await validate( 0 ) ).messages[4] === '', 'The active mask supersedes dormant character limits' );
		await edit( 0, 4, '001-0' );
		check( ( await validate( 0 ) ).messages[4] === 'Check the mask.', 'Incomplete mask values retain custom invalid feedback' );
		await edit( 0, 4, '001-02' );
		await page.evaluate( () => {
			const inputs = document.querySelectorAll( 'form.logical-forms' )[0].querySelectorAll( '[data-field-id="5"] input[type=checkbox]' );
			inputs[0].checked = true;
		} );
		check( ( await validate( 0 ) ).messages[5] === 'Select at least 2 options.', 'Minimum selection validation retains its exact translated message' );
		await page.evaluate( () => {
			const inputs = document.querySelectorAll( 'form.logical-forms' )[0].querySelectorAll( '[data-field-id="5"] input[type=checkbox]' );
			inputs[1].checked = true;
			inputs[2].checked = true;
		} );
		check( ( await validate( 0 ) ).messages[5] === 'Select no more than 2 options.', 'Maximum selection validation remains active' );
		await page.evaluate( () => {
			for ( const input of document.querySelectorAll( 'form.logical-forms' )[0].querySelectorAll( '[data-field-id="5"] input' ) ) input.checked = false;
		} );
		check( ( await validate( 0 ) ).messages[5] === '', 'An optional empty selection still passes configured nonempty limits' );
		await edit( 0, 6, '2028', 'year' );
		await edit( 0, 6, '2', 'month' );
		await edit( 0, 6, '29', 'day' );
		await edit( 0, 7, '12', 'hour' );
		await edit( 0, 7, '16', 'minute' );
		check( ( await validate( 0 ) ).messages[7] === 'Check the time.', 'Time interval errors retain custom invalid text' );
		await edit( 0, 7, '15', 'minute' );
		result = await validate( 0 );
		check( result.invalid === 0, 'Corrected scalar, masked, selection and temporal values all pass JS validation' );
		await edit( 0, 8, 'person@example.com' );
		await page.$$eval( 'form.logical-forms', ( forms ) => {
			const input = forms[0].querySelector( '[data-email-confirmation]' );
			input.value = 'other@example.com';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		check( ( await validate( 0 ) ).invalid > 0, 'Email confirmation still rejects mismatched values' );
		await page.$$eval( 'form.logical-forms', ( forms ) => {
			const input = forms[0].querySelector( '[data-email-confirmation]' );
			input.value = 'person@example.com';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		check( ( await validate( 0 ) ).invalid === 0, 'Correcting email confirmation clears its owned error' );
		check( ( await validate( 1 ) ).messages[1] === 'Second form needs a value.', 'Overlapping field IDs resolve each form’s own message' );
		await edit( 1, 1, 'Second form value' );
		check( ( await validate( 1 ) ).invalid === 0, 'The second form corrects independently of the first' );

		// Exercise the exported reader directly without adding a production test API.
		const reader = require( 'esbuild' ).buildSync( {
			stdin: {
				contents: "import { fieldValidationOptions } from './assets/js/_validation-config.js'; window.readValidation = fieldValidationOptions;",
				resolveDir: process.cwd(),
			},
			bundle: true,
			write: false,
			format: 'iife',
		} );
		await page.addScriptTag( { content: reader.outputFiles[0].text } );
		check( await page.evaluate( () => {
			const forms = document.querySelectorAll( 'form.logical-forms' );
			const first = forms[0].querySelector( '[data-field-id="4"]' );
			const copy = forms[2].querySelector( '[data-field-id="4"]' );
			const metadata = window.readValidation( forms[0], first );
			metadata.input_mask.tokens[0].kind = 'changed';
			return window.readValidation( forms[2], copy ).input_mask.tokens[0].kind !== 'changed';
		} ), 'Nested validation metadata is detached between repeated instances' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.$$eval( 'form.logical-forms', ( forms ) => forms[0].querySelector( 'button[type=submit]' ).click() ),
		] );
		check( !! await page.$( '.logical-forms-confirmation' ), 'A valid JS submission follows ordinary PHP acceptance' );

		await page.setJavaScriptEnabled( false );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.$$eval( 'form.logical-forms', ( forms ) => forms[1].querySelector( 'button[type=submit]' ).click() ),
		] );
		check( await page.$eval( '.logical-forms-errors', ( node ) => node.textContent.includes( 'Second form needs a value.' ) ), 'No-JS POST still receives authoritative custom Required validation' );
		await edit( 1, 1, 'Native accepted' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.$$eval( 'form.logical-forms', ( forms ) => forms[1].querySelector( 'button[type=submit]' ).click() ),
		] );
		check( !! await page.$( '.logical-forms-confirmation' ), 'A corrected no-JS POST saves normally' );
		check( errors.length === 0, 'No browser runtime errors: ' + errors.join( '; ' ) );
		fs.writeFileSync( directory + 'browser.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
