/** Verify settings persistence, builder history and local layout changes. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/text-placement/fixture.json' ) );
const checks = [];

/** Record the specific settings behavior being verified. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, ignoreHTTPSErrors: true } );
	try {
		const page = await browser.newPage();
		page.on( 'dialog', ( dialog ) => dialog.accept() );
		await page.setViewport( { width: 1440, height: 1000 } );
		await page.setCookie( ...fixture.cookies );
		const editor = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms.above;
		await page.goto( editor + '&view=settings', { waitUntil: 'networkidle0' } );
		check( ( await page.$$( 'select[name^="settings["][name$="_position]"]' ) ).length === 3, 'General Settings exposes all three form defaults' );
		await page.select( '[name="settings[description_position]"]', 'above' );
		await page.select( '[name="settings[description_position]"]', 'below' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '[data-general-settings] button[type=submit]' ) ] );
		check( await page.$eval( '[name="settings[description_position]"]', ( input ) => input.value ) === 'below', 'Native General Settings save persists placement' );
		fs.mkdirSync( 'artifacts/text-placement', { recursive: true } );
		await page.screenshot( { path: 'artifacts/text-placement/settings.png', fullPage: true } );
		await page.goto( editor, { waitUntil: 'networkidle0' } );
		await page.click( '[data-drag-key="2"]' );
		await page.click( '[data-setting-group="appearance"] summary' );
		let refreshes = 0;
		page.on( 'request', ( request ) => { if ( request.url().includes( '/builder/' ) ) refreshes++; } );
		const original = await page.$eval( '[data-setting-key="sub_label_position"]', ( input ) => input.value );
		const changed = original === 'below' ? 'above' : 'below';
		await page.select( '[data-setting-key="sub_label_position"]', changed );
		check( await page.$eval( '[data-drag-key="2"] [data-name-input=first]', ( input, changed ) => !! ( input.compareDocumentPosition( input.parentElement.querySelector( 'label' ) ) & Node.DOCUMENT_POSITION_FOLLOWING ) === ( changed === 'below' ), changed ), 'Local builder moves component labels' );
		await page.click( '[data-drag-undo]' );
		check( await page.$eval( '[data-setting-key="sub_label_position"]', ( input ) => input.value ) === original, 'Undo restores prior placement' );
		await page.select( '[data-setting-key="sub_label_position"]', 'below' );
		await page.select( '[data-setting-key="description_position"]', 'above' );
		check( refreshes === 0, 'Placement edits and Undo make no builder REST refresh' );
		await Promise.all( [ page.waitForResponse( ( response ) => response.request().method() === 'PUT' && response.url().includes( '/forms/' ) ), page.click( '[data-builder-save]' ) ] );
		await page.waitForFunction( () => document.querySelector( '[data-builder-save]' ).getAttribute( 'aria-busy' ) === 'false' );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.click( '[data-drag-key="2"]' );
		await page.click( '[data-setting-group="appearance"] summary' );
		check( await page.$eval( '[data-setting-key="sub_label_position"]', ( input ) => input.value ) === 'below', 'Builder Save retains field override' );
		await page.screenshot( { path: 'artifacts/text-placement/builder.png', fullPage: true } );
		await page.click( '[data-drag-key="4"]' );
		check( await page.$eval( '[data-setting-key="sub_label_position"]', ( input ) => input.value ) === 'below', 'Time retains its provider default' );
		await page.select( '[data-setting-key="input_style"]', 'picker' );
		check( await page.$eval( '[data-setting-key="sub_label_position"]', ( input ) => input.closest( '.logical-forms-settings-field' ).hidden ), 'Time picker hides inapplicable sub-label placement' );
		await page.goto( fixture.urls.above, { waitUntil: 'networkidle0' } );
		check( await page.$eval( '[data-field-id="1"]', ( field ) => field.classList.contains( 'logical-forms-description-below' ) ), 'Frontend inherits saved form default' );
		check( await page.$eval( '[data-field-id="2"]', ( field ) => field.classList.contains( 'logical-forms-description-above' ) && field.classList.contains( 'logical-forms-sub-label-below' ) ), 'Frontend uses saved per-field overrides' );
		await page.$eval( '[name="logical_forms[fields][1]"]', ( input ) => { input.value = 'skip'; input.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
		check( await page.$eval( '[data-field-id="7"]', ( field ) => field.classList.contains( 'logical-forms-condition-hidden' ) ), 'Conditional applicability remains independent of text placement' );
		await page.screenshot( { path: 'artifacts/text-placement/frontend.png', fullPage: true } );
		fs.writeFileSync( 'artifacts/text-placement/controls.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => { console.error( error.stack ); process.exitCode = 1; } );
