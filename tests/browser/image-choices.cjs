/** Verify real Chrome, WordPress media, protected Save and native submissions. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/image-choices/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record an observable result. */
function check( valid, label ) {
	if ( ! valid ) throw new Error( label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const page = await browser.newPage();
		page.on( 'dialog', async function ( dialog ) { await dialog.accept(); } );
		await page.setViewport( { width: 1440, height: 1000 } );
		await page.setCookie( ...fixture.cookies );
		const errors = [];
		const renders = [];
		page.on( 'pageerror', function ( error ) { errors.push( error.message ); } );
		page.on( 'request', function ( request ) {
			if ( request.url().includes( '/builder/render' ) ) renders.push( request.url() );
		} );
		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.form_id, { waitUntil: 'networkidle0' } );
		await page.waitForSelector( '[data-drag-mounted=true]' );

		/** Call the same public builder interface extensions use. */
		async function command( method, ...args ) {
			return page.$eval( '[data-form-builder]', async function ( root, call ) {
				const result = await root.logicalFormsBuilder[ call.method ]( ...call.args );
				await root.logicalFormsBuilder.whenIdle();
				return result;
			}, { method, args } );
		}

		await command( 'selectField', 1 );
		await page.click( '[data-builder-options] [data-choice-manage]' );
		await page.click( '[data-builder-options] [data-choice-image-choose]' );
		await page.waitForSelector( '.media-modal', { visible: true } );
		check( await page.$eval( '[data-choice-dialog]', function ( dialog ) { return ! dialog.open; } ), 'Native dialog releases its top layer for the WordPress Media Library' );
		const libraryTab = await page.$( '.media-router .media-menu-item:last-child' );
		if ( libraryTab ) await libraryTab.click();
		await page.waitForSelector( '.attachment[data-id="' + fixture.media[ 1 ] + '"]', { visible: true } );
		await page.click( '.attachment[data-id="' + fixture.media[ 1 ] + '"]' );
		await page.click( '.media-modal .media-button-select' );
		await page.waitForFunction( function () { return document.querySelector( '[data-builder-options] [data-choice-dialog]' ).open; } );
		check( ( await command( 'getForm' ) ).definition.fields[ 1 ].settings.choices[ 0 ].image_id === fixture.media[ 1 ], 'Real media selection updates only the local attachment ID' );
		check( await page.$eval( '[data-drag-key="1"] img', function ( image ) { return image.complete && image.naturalWidth > 0; } ), 'Local preview displays the selected attachment' );
		await page.screenshot( { path: directory + 'choices-modal.png' } );
		await page.click( '[data-builder-options] [data-choice-image-choose]' );
		await page.waitForSelector( '.media-modal', { visible: true } );
		await page.click( '.media-modal .media-modal-close' );
		await page.waitForFunction( function () { return document.querySelector( '[data-builder-options] [data-choice-dialog]' ).open; } );
		check( ( await command( 'getForm' ) ).definition.fields[ 1 ].settings.choices[ 0 ].image_id === fixture.media[ 1 ], 'Repeated Media Library open/cancel keeps the current choice and restores the editor' );
		check( await page.$eval( '[data-choice-rows] .logical-forms-choice-primary', function ( row ) {
			const label = row.querySelector( '[data-choice-label]' ).getBoundingClientRect();
			const image = row.querySelector( '[data-choice-image-choose]' ).getBoundingClientRect();
			return row.getBoundingClientRect().height <= 44 && image.left >= label.right && image.top === label.top;
		} ), 'Image and label share one compact desktop row' );
		check( await page.$eval( '[data-choice-rows] .logical-forms-choice-row:last-child [data-choice-image-choose]', function ( button ) {
			return Boolean( button.getAttribute( 'aria-label' ) ) && ! button.querySelector( '.logical-forms-icon' ).hidden;
		} ), 'Empty thumbnail exposes an accessible image chooser' );
		await page.click( '[data-choice-show-values]' );
		const choicesDialog = await page.$( '[data-choice-dialog]' );
		await choicesDialog.screenshot( { path: directory + 'choices-modal-compact.png' } );
		check( await page.$eval( '[data-choice-dialog]', function ( dialog ) { return dialog.scrollWidth <= dialog.clientWidth; } ), 'Optional saved values fit beside labels on desktop' );
		await page.setViewport( { width: 390, height: 844 } );
		await choicesDialog.screenshot( { path: directory + 'choices-modal-compact-mobile.png' } );
		check( await page.$eval( '[data-choice-dialog]', function ( dialog ) {
			const row = dialog.querySelector( '.logical-forms-choice-primary' );
			const label = row.querySelector( '[data-choice-label]' ).getBoundingClientRect();
			const value = row.querySelector( '[data-choice-value]' ).getBoundingClientRect();
			return dialog.scrollWidth <= dialog.clientWidth && value.top >= label.bottom && value.width > label.width;
		} ), 'Narrow editors wrap saved values without horizontal overflow' );
		await page.setViewport( { width: 1440, height: 1000 } );
		await page.click( '[data-choice-show-values]' );
		await page.click( '[data-builder-options] [data-choice-done]' );
		await page.click( '[data-drag-undo]' );
		check( ( await command( 'getForm' ) ).definition.fields[ 1 ].settings.choices[ 0 ].image_id === fixture.media[ 0 ], 'Undo restores the original image after Media Library closes' );
		await command( 'selectField', 1 );
		await page.select( '[data-setting-key=selection_mode]', 'multiple' );
		check( await page.$eval( '[data-drag-key="1"] .logical-forms-image-choice input', function ( input ) { return input.type === 'checkbox'; } ), 'Mode changes redraw native preview controls immediately' );
		await page.select( '[data-setting-key=selection_mode]', 'single' );
		await command( 'updateField', 1, { help: 'Browser Save verification ' + Date.now() } );
		const previousVersion = ( await command( 'getForm' ) ).version;
		const saveResponse = page.waitForResponse( function ( response ) { return response.request().method() === 'PUT' && response.url().includes( 'logical-forms/v1' ); } );
		await page.click( '[data-builder-save]' );
		const saved = await saveResponse;
		if ( ! saved.ok() ) {
			const result = await saved.json();
			throw new Error( 'Save failed: ' + result.code + ' ' + result.message );
		}
		await page.waitForFunction( function () {
			const root = document.querySelector( '[data-form-builder]' );
			return root.dataset.builderBusy === 'false';
		} );
		const saveNotice = await page.$eval( '[data-builder-notice]', function ( notice ) { return notice.hidden ? '' : notice.textContent; } );
		check( ! saveNotice, 'Save completes without an editor error: ' + saveNotice );
		check( ( await command( 'getForm' ) ).version > previousVersion, 'Protected Save advances the held form version' );
		check( renders.length === 0, 'Image choices, mode changes and Undo do not refresh previews through REST' );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.waitForSelector( '[data-drag-mounted=true]' );
		check( ( await command( 'getForm' ) ).definition.fields[ 1 ].settings.selection_mode === 'single', 'Protected Save and reopen retain Image Choices settings' );
		await command( 'addField', 'image_choices' );
		check( Object.keys( ( await command( 'getForm' ) ).definition.fields ).length === 3, 'REST creates a dedicated Image Choices field' );
		await page.click( '[data-drag-undo]' );
		check( Object.keys( ( await command( 'getForm' ) ).definition.fields ).length === 2, 'New field creation remains undoable' );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		const fields = await page.$$( '.logical-forms-image-choices' );
		check( fields.length === 2, 'Real frontend renders both modes' );
		check( await page.$eval( '.logical-forms-image-choice img', function ( image ) { return image.complete && image.naturalWidth > 0; } ), 'Frontend attachment images load' );
		await page.$eval( '.logical-forms-image-choices input[type=checkbox][value=orange]', function ( input ) { input.click(); } );
		await page.click( '.logical-forms-actions button[type=submit]' );
		check( await page.$( '.logical-forms-field-error' ) !== null, 'Browser validates image selection bounds before submission' );
		await page.$eval( '.logical-forms-image-choices input[type=checkbox][value=orange]', function ( input ) { input.click(); } );
		await page.screenshot( { path: directory + 'frontend-desktop.png' } );
		await page.setViewport( { width: 390, height: 844 } );
		await page.screenshot( { path: directory + 'frontend-mobile.png', fullPage: true } );
		check( await page.$eval( 'form.logical-forms', function ( form ) { return form.scrollWidth <= form.clientWidth + 1; } ), 'Cards fit a narrow mobile form without horizontal overflow' );
		check( await page.$eval( '.logical-forms-image-labels-hidden img', function ( image ) {
			const card = image.closest( '.logical-forms-image-choice' );
			image.dispatchEvent( new Event( 'error' ) );
			return ! card.classList.contains( 'has-image' ) && ! card.querySelector( 'img' ) && getComputedStyle( card.querySelector( 'span' ) ).clipPath === 'none';
		} ), 'A failed media load reveals the caption even when image labels are hidden' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-actions button[type=submit]' ) ] );
		check( await page.$eval( 'body', function ( body ) { return body.textContent.includes( 'Your submission has been received' ); } ), 'Valid image selections submit with production frontend JavaScript' );
		check( errors.length === 0, 'No browser JavaScript errors' );
		fs.writeFileSync( directory + 'browser-results.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( function ( error ) {
	console.error( error );
	process.exitCode = 1;
} );
