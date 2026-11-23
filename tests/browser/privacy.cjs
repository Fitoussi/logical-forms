/** Native Privacy settings, searchable controls and WordPress privacy AJAX acceptance. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const { execFileSync } = require( 'node:child_process' );
const directory = process.env.LFORMS_PRIVACY_QA;
const fixture = JSON.parse( fs.readFileSync( path.join( directory, 'browser-private.json' ) ) );
const checks = [];
const command = [ '/usr/local/bin/wp', '--path=' + process.env.LFORMS_JS_WORDPRESS_PATH, '--user=1', 'eval-file', path.resolve( __dirname, '../integration/privacy-browser.php' ) ];

/** Set a native/select-enhanced setting through its ordinary change events. */
async function set( page, name, value ) {
	await page.$eval( '[name="settings[privacy][' + name + ']"]', ( control, next ) => {
		control = Array.from( document.getElementsByName( control.name ) ).find( element => element.type === 'checkbox' ) || control;
		if ( control.tomselect ) {
			control.tomselect.setValue( String( next ) );
		} else if ( control.type === 'checkbox' ) {
			control.checked = next;
		} else {
			control.value = String( next );
		}
		control.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		control.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}, value );
}

/** Invoke the real WordPress AJAX controller with native nonce and request identity. */
async function privacy( page, erase, number, forged = false ) {
	return page.evaluate( async ( config, operation, batch, wrong ) => {
		const body = new URLSearchParams( {
			action: operation ? 'wp-privacy-erase-personal-data' : 'wp-privacy-export-personal-data',
			id: config[ operation ? 'erase' : 'export' ],
			security: wrong ? 'incorrect' : config[ operation ? 'erase_nonce' : 'export_nonce' ],
			page: batch,
			sendAsEmail: false,
		} );
		body.set( operation ? 'eraser' : 'exporter', config[ operation ? 'erase_index' : 'export_index' ] );
		const result = await fetch( config.home + '/wp-admin/admin-ajax.php', { method: 'POST', body } );
		return { status: result.status, text: await result.text() };
	}, fixture, erase, number, forged );
}

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, args: [ '--no-first-run', '--disable-background-networking' ] } );
	try {
		const context = await browser.createIncognitoBrowserContext();
		const page = await context.newPage();
		await page.setRequestInterception( true );
		page.on( 'request', request => new URL( request.url() ).hostname === '127.0.0.1' || request.url().startsWith( 'data:' ) ? request.continue() : request.abort() );
		page.on( 'dialog', dialog => dialog.accept() );
		page.setDefaultTimeout( 15000 );
		await page.setCookie( ...fixture.cookies );
		await page.setViewport( { width: 1280, height: 1000 } );
		await page.goto( fixture.settings, { waitUntil: 'networkidle0' } );
		assert( await page.$( '[name="settings[privacy][subject]"]' ) );
		checks.push( 'Native Privacy tab renders with shared settings controls' );
		await set( page, 'email_field', 1 );
		await set( page, 'export', true );
		await set( page, 'erasure', 'delete' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[type="submit"]' ) ] );
		assert.equal( await page.$eval( '[name="settings[privacy][email_field]"]', control => control.value ), '1' );
		assert.equal( await page.$eval( '[name="settings[privacy][erasure]"]', control => control.value ), 'delete' );
		assert.equal( await page.$eval( '[name="settings[privacy][export]"][type="checkbox"]', control => control.checked ), true );
		assert.equal( await page.$( '.lforms-notice-error' ), null );
		checks.push( 'Native Save persists identifier, export and erasure policy' );
		assert( await page.$eval( '[name="settings[privacy][email_field]"]', control => Boolean( control.tomselect ) ) );
		checks.push( 'Email identifier uses searchable Tom Select' );
		await page.screenshot( { path: path.join( directory, 'privacy-desktop.png' ), fullPage: true } );
		await page.setViewport( { width: 390, height: 844 } );
		await page.reload( { waitUntil: 'networkidle0' } );
		assert( await page.$eval( '[name="settings[privacy][erasure]"]', control => control.getBoundingClientRect().width > 100 ) );
		await page.screenshot( { path: path.join( directory, 'privacy-mobile.png' ), fullPage: true } );
		checks.push( 'Mobile settings remain usable with saved policy' );
		await page.setJavaScriptEnabled( false );
		await page.reload( { waitUntil: 'networkidle0' } );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[type="submit"]' ) ] );
		assert.equal( await page.$eval( '[name="settings[privacy][erasure]"]', control => control.value ), 'delete' );
		checks.push( 'Native settings Save works without JavaScript' );
		await page.setJavaScriptEnabled( true );
		await page.reload( { waitUntil: 'networkidle0' } );
		const owner = await ( await browser.createIncognitoBrowserContext() ).newPage();
		await owner.setCookie( fixture.owner_cookie );
			await owner.goto( fixture.public, { waitUntil: 'networkidle0' } );
			await owner.type( '[data-field-id="1"] input', fixture.email );
			await owner.type( '[data-field-id="2"] input', 'Real signed-in owner submission' );
			await owner.click( 'form.logical-forms button[type=submit]' );
			await owner.waitForSelector( '.logical-forms-confirmation' );
			execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'owner' ), { env: process.env, stdio: 'pipe' } );
			Object.assign( fixture, JSON.parse( fs.readFileSync( path.join( directory, 'browser-private.json' ) ) ) );
		await owner.goto( fixture.edit, { waitUntil: 'networkidle0' } );
		await owner.$eval( '[data-field-id="2"] input', input => { input.value = 'Owner edited privacy fixture'; input.dispatchEvent( new Event( 'input', { bubbles: true } ) ); input.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
		await Promise.all( [ owner.waitForNavigation( { waitUntil: 'networkidle0' } ), owner.click( 'form.logical-forms button[type=submit]' ) ] );
		await owner.goto( fixture.edit, { waitUntil: 'networkidle0' } );
		assert.equal( await owner.$eval( '[data-field-id="2"] input', input => input.value ), 'Owner edited privacy fixture' );
		checks.push( 'Front-end owner editor saves the existing entry while privacy is enabled' );
		await page.goto( fixture.home + '/wp-admin/admin.php?page=logical-forms-entries&context=form&form_id=' + fixture.form + '&entry_id=' + fixture.entry + '&entry_view=edit', { waitUntil: 'networkidle0' } );
		await page.$eval( '[data-field-id="2"] input', input => { input.value = 'Staff edited privacy fixture'; input.dispatchEvent( new Event( 'input', { bubbles: true } ) ); input.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
		await page.waitForSelector( '[data-entry-edit-save]:enabled' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '[data-entry-edit-save]' ) ] );
		checks.push( 'Dashboard entry editor saves with the privacy guard inactive for normal edits' );
		const guest = await ( await browser.createIncognitoBrowserContext() ).newPage();
		await guest.goto( fixture.public, { waitUntil: 'networkidle0' } );
		await guest.type( '[data-field-id="1"] input', fixture.email );
		const sample = path.join( directory, 'privacy-sample.png' );
		fs.writeFileSync( sample, Buffer.from( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aX1kAAAAASUVORK5CYII=', 'base64' ) );
		await ( await guest.$( '[data-field-id="3"] input[type=file]' ) ).uploadFile( sample );
		await guest.waitForSelector( '[data-field-id="3"] [data-upload-reference]' );
		await guest.click( 'form.logical-forms button[type=submit]' );
		await guest.waitForSelector( '.logical-forms-confirmation' );
		execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'capture' ), { env: process.env, stdio: 'pipe' } );
		checks.push( 'Guest submission accepts a real uploaded image and Create Posts copies it independently' );
		assert.equal( ( await privacy( page, false, 1, true ) ).status, 403 );
		checks.push( 'Native privacy endpoint rejects forged nonce' );
		for ( const erase of [ false, true ] ) {
			let number = 1;
			let done = false;
			do {
				const response = await privacy( page, erase, number );
				assert.equal( response.status, 200, response.text.slice( 0, 200 ) );
				const parsed = JSON.parse( response.text );
				assert.equal( parsed.success, true, response.text.slice( 0, 300 ) );
				done = parsed.data.done;
				++number;
				assert( number < 15 );
			} while ( ! done );
			checks.push( erase ? 'Real WordPress privacy eraser completes checked entry deletion' : 'Real WordPress privacy exporter completes native packaging flow' );
			if ( ! erase && process.env.LFORMS_PRIVACY_FAIL_FILES === '1' ) {
				execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'fail' ), { env: process.env, stdio: 'pipe' } );
				checks.push( 'Failed physical deletion is reported and remains discoverable after the entry is gone' );
			}
		}
		execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'verify' ), { env: process.env, stdio: 'pipe' } );
		checks.push( 'Erasure removes the source attachment and physical file while preserving the post/media copy' );
		console.log( JSON.stringify( { checks: checks.length, passed: checks }, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( error => { console.error( error ); process.exitCode = 1; } );
