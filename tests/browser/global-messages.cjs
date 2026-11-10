/**
 * Exercise global validation text, native Settings saves and JS/no-JS feedback.
 * Run after tests/integration/global-messages.php prepares its owned fixture.
 */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/global-messages/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record an observable expectation without printing user values or credentials. */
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
		check( await page.$( 'form.logical-forms' ), 'Disposable public form renders' );
		check( await page.$$eval( '.logical-forms-field-error', ( nodes ) => ! nodes.length ), 'Untouched fields remain quiet' );

		/** Edit one native control and notify its existing field-specific adapters. */
		async function edit( id, value, suffix = '' ) {
			await page.evaluate( ( id, value, suffix ) => {
				const name = 'logical_forms[fields][' + id + ']' + suffix;
				const input = document.querySelector( '[name="' + name + '"]' );
				if ( ! input ) throw new Error( 'Missing fixture input ' + name );
				input.value = value;
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			}, id, value, suffix );
		}

		/** Ask the same validation event used by navigation and final submission. */
		async function validate() {
			return page.evaluate( () => {
				const form = document.querySelector( 'form.logical-forms' );
				form.dispatchEvent( new CustomEvent( 'logicalforms:validate', {
					detail: { scope: form, invalid: [] },
				} ) );
				const messages = {};
				for ( const field of form.querySelectorAll( '[data-field-id]' ) ) {
					messages[ field.dataset.fieldId ] =
						field.querySelector( '.logical-forms-field-error' )?.textContent || '';
				}
				return messages;
			} );
		}

		let messages = await validate();
		check( messages[ 1 ] === 'Global required.', 'Global Required reaches JS feedback' );
		await edit( 1, 'valid' );
		await edit( 2, 'ab' );
		await edit( 3, 'bad' );
		await edit( 4, '1' );
		await edit( 5, '2', '[day]' );
		await edit( 6, '12', '[hour]' );
		await edit( 6, '07', '[minute]' );
		await edit( 7, '123' );
		await page.$eval( '[name="logical_forms[fields][8][]"]', ( input ) => {
			input.checked = true;
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		messages = await validate();
		check( messages[ 2 ] === 'At least 3 characters, please.', 'Character bound is formatted in PHP and displayed by JS' );
		check( messages[ 3 ] === 'Global email.', 'Email family overrides browser-native syntax text' );
		check( messages[ 4 ] === 'Minimum is 2.', 'Numeric minimum retains its actual bound' );
		check( messages[ 5 ] === 'Global date.', 'Incomplete Date uses its global syntax message after validation' );
		check( messages[ 6 ] === 'Every 15 minutes from 00:00.', 'Time interval preserves step and base' );
		check( messages[ 7 ] === 'Format 000-00-0000.', 'Mask feedback includes its formatted example' );
		check( messages[ 8 ] === 'Choose at least 2.', 'Selection count retains its limit' );
		await edit( 4, '11' );
		check( ( await validate() )[ 4 ] === 'Maximum is 10.', 'Numeric maximum has its own message' );
		await edit( 4, '3' );
		check( ( await validate() )[ 4 ] === 'Step 2 from 2.', 'Numeric increment uses the native step base' );
		await page.$eval( '[data-upload-input]', ( input ) => {
			const data = new DataTransfer();
			data.items.add( new File( [ 'unsupported' ], 'bad.exe' ) );
			input.files = data.files;
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		check( await page.$eval( '[data-upload-feedback]', ( node ) => node.textContent.startsWith( 'Allowed jpg' ) ), 'Upload selection uses its effective global type/size message' );
		await page.screenshot( { path: directory + 'frontend.png', fullPage: true } );

		// Native POST bypasses client validation deliberately to test authoritative PHP.
		for ( const javascript of [ true, false ] ) {
			const native = await browser.newPage();
			await native.setJavaScriptEnabled( javascript );
			await native.goto( fixture.url, { waitUntil: 'networkidle0' } );
			await native.evaluate( () => {
				const form = document.querySelector( 'form.logical-forms' );
				form.querySelector( '[name="logical_forms[fields][2]"]' ).value = 'a';
				form.querySelector( '[name="logical_forms[fields][3]"]' ).value = 'bad';
				HTMLFormElement.prototype.submit.call( form );
			} );
			await native.waitForNavigation( { waitUntil: 'networkidle0' } );
			const text = await native.$eval( 'body', ( node ) => node.textContent );
			check( text.includes( 'Global required.' ) && text.includes( 'At least 3 characters, please.' ) && text.includes( 'Global email.' ), 'PHP returns contextual messages for native POST, JS ' + javascript );
			await native.close();
		}

		const admin = await browser.newPage();
		await admin.setViewport( { width: 1920, height: 1080 } );
		await admin.setCookie( ...fixture.cookies.map( ( cookie ) => ( {
			...cookie,
			url: cookie.url.replace( 'http:', 'https:' ),
		} ) ) );
		const settingsUrl = new URL( '/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=messages', fixture.url.replace( 'http:', 'https:' ) ).href;
		await admin.goto( settingsUrl, { waitUntil: 'networkidle0' } );
		check( await admin.$$eval( 'input[name^="settings["]', ( inputs ) => inputs.length === 10 ), 'Messages defaults to its ten General controls' );
		check( await admin.$eval( 'body', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(247, 247, 244)' ), 'Plugin Settings shares the pale Form Settings canvas' );
		check( await admin.$eval( '.logical-forms-settings-content', ( node ) => getComputedStyle( node ).backgroundColor === 'rgb(255, 255, 255)' ), 'Plugin Settings uses the white bordered working panel' );
		await admin.screenshot( { path: directory + 'settings-1920.png', fullPage: true } );
		await admin.setViewport( { width: 390, height: 844 } );
		check( await admin.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Mobile Settings has no horizontal overflow' );
		await admin.screenshot( { path: directory + 'settings-390.png', fullPage: true } );

		// A real no-JS form submission verifies shared nonce/redirect handling.
		await admin.setJavaScriptEnabled( false );
		await admin.goto( settingsUrl, { waitUntil: 'networkidle0' } );
		await admin.$eval( '[name="settings[required]"]', ( node ) => { node.value = 'Saved through native Settings.'; } );
		await Promise.all( [
			admin.waitForNavigation( { waitUntil: 'networkidle0' } ),
			admin.click( 'form[data-settings-form] button[type=submit]' ),
		] );
		check( await admin.$eval( '[name="settings[required]"]', ( node ) => node.value === 'Saved through native Settings.' ), 'No-JS Settings Save persists through its redirect' );
		await admin.$eval( '[name="settings[required]"]', ( node ) => { node.value = 'Global required.'; } );
		await Promise.all( [
			admin.waitForNavigation( { waitUntil: 'networkidle0' } ),
			admin.click( 'form[data-settings-form] button[type=submit]' ),
		] );
		check( await admin.$eval( '[name="settings[email_invalid]"]', ( node ) => node.value === 'Global email.' ), 'Saving one message preserves every other value' );
		await admin.$eval( 'input[name$="_nonce"]', ( node ) => { node.value = 'invalid'; } );
		await Promise.all( [
			admin.waitForNavigation( { waitUntil: 'networkidle0' } ),
			admin.click( 'form[data-settings-form] button[type=submit]' ),
		] );
		check( await admin.$eval( 'body', ( node ) => node.textContent.includes( 'session expired' ) ), 'Invalid native Save nonce fails visibly' );
		check( ! errors.length, 'No frontend JavaScript errors' );
		fs.writeFileSync( directory + 'browser-checks.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
