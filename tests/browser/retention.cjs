/** Retention preview, native settings, both editors and physical cleanup via native cron. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const { execFileSync } = require( 'node:child_process' );
const directory = process.env.LFORMS_PRIVACY_QA;
const fixture = JSON.parse( fs.readFileSync( path.join( directory, 'browser-private.json' ) ) );
const checks = [];
const command = [ '/usr/local/bin/wp', '--path=' + process.env.LFORMS_JS_WORDPRESS_PATH, '--user=1', 'eval-file', path.resolve( __dirname, '../integration/retention-browser.php' ) ];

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

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, args: [ '--no-first-run', '--disable-background-networking' ] } );
	try {
		const context = await browser.createIncognitoBrowserContext();
		const page = await context.newPage();
		await page.setRequestInterception( true );
		page.on( 'request', request => new URL( request.url() ).hostname === '127.0.0.1' || request.url().startsWith( 'data:' ) ? request.continue() : request.abort() );
		page.on( 'dialog', dialog => dialog.accept() );
		page.setDefaultTimeout( 30000 );
		await page.setCookie( ...fixture.cookies );
		await page.setViewport( { width: 1280, height: 1000 } );
		await page.goto( fixture.settings, { waitUntil: 'networkidle0' } );
		assert( await page.$( '[name="settings[privacy][subject]"]' ) );
		assert( await page.$eval( '[name=retention_preview]', button => getComputedStyle( button ).borderRadius === '4px' && button.getBoundingClientRect().height >= 38 ) );
		checks.push( 'Native retention controls render with shared settings controls' );
		await set( page, 'email_field', 1 );
		await set( page, 'export', true );
		await set( page, 'erasure', 'delete' );
		assert.equal( await page.$eval( '[name="settings[privacy][retention]"]', control => control.value ), 'keep' );
		await set( page, 'retention', 'delete' );
		await set( page, 'retention_days', 90 );
		const initial = JSON.parse( execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'state' ), { env: process.env } ) );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '[name=retention_preview]' ) ] );
		const previewed = JSON.parse( execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'state' ), { env: process.env } ) );
		assert.equal( previewed.version, initial.version );
		assert.equal( previewed.policy.retention, 'keep' );
		assert( await page.$$eval( '[role=status]', elements => elements.some( element => element.textContent.includes( 'Nothing was saved' ) ) ) );
		assert.equal( await page.$eval( '[name="settings[privacy][retention]"]', control => control.value ), 'delete' );
		checks.push( 'Native preview retains proposed controls while preserving saved policy and version' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[type="submit"]' ) ] );
		assert.equal( await page.$eval( '[name="settings[privacy][email_field]"]', control => control.value ), '1' );
		assert.equal( await page.$eval( '[name="settings[privacy][erasure]"]', control => control.value ), 'delete' );
		assert.equal( await page.$eval( '[name="settings[privacy][export]"][type="checkbox"]', control => control.checked ), true );
		assert.equal( await page.$( '.lforms-notice-error' ), null );
		checks.push( 'Native Save persists identifier, export and erasure policy' );
		const saved = JSON.parse( execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'state' ), { env: process.env } ) );
		assert.equal( saved.policy.retention, 'delete' );
		assert.equal( saved.policy.retention_days, 90 );
		checks.push( 'Native Save persists the reviewed retention opt-in and period' );
		assert( await page.$eval( '[name="settings[privacy][email_field]"]', control => Boolean( control.tomselect ) ) );
		checks.push( 'Email identifier uses searchable Tom Select' );
		await page.screenshot( { path: path.join( directory, 'retention-desktop.png' ), fullPage: true } );
		await page.setViewport( { width: 390, height: 844 } );
		assert( await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ), 'Retention controls overflow the phone viewport' );
		await page.reload( { waitUntil: 'networkidle0' } );
		assert( await page.$eval( '[name="settings[privacy][erasure]"]', control => control.getBoundingClientRect().width > 100 ) );
		await page.screenshot( { path: path.join( directory, 'retention-mobile.png' ), fullPage: true } );
		checks.push( 'Mobile settings remain usable with saved policy' );
		await page.setJavaScriptEnabled( false );
		await page.reload( { waitUntil: 'networkidle0' } );
		const beforeNoJsPreview = JSON.parse( execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'state' ), { env: process.env } ) );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '[name=retention_preview]' ) ] );
		const afterNoJsPreview = JSON.parse( execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'state' ), { env: process.env } ) );
		assert.equal( afterNoJsPreview.version, beforeNoJsPreview.version );
		checks.push( 'Native retention preview works without JavaScript and does not save' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[type="submit"]' ) ] );
		assert.equal( await page.$eval( '[name="settings[privacy][erasure]"]', control => control.value ), 'delete' );
		checks.push( 'Native retention settings Save works without JavaScript' );
		await page.setJavaScriptEnabled( true );
		await page.reload( { waitUntil: 'networkidle0' } );

		await page.goto( fixture.home + '/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=user_registration', { waitUntil: 'networkidle0' } );
		assert.equal( await page.$eval( '[name="settings[completed_details]"]', control => control.value ), 'keep' );
		await page.select( '[name="settings[completed_details]"]', 'minimize' );
		await page.$eval( '[name="settings[retention_days]"]', control => { control.value = '31'; control.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[type=submit]' ) ] );
		assert.equal( await page.$eval( '[name="settings[completed_details]"]', control => control.value ), 'minimize' );
		assert.equal( await page.$eval( '[name="settings[retention_days]"]', control => control.value ), '31' );
		await page.screenshot( { path: path.join( directory, 'retention-advanced.png' ), fullPage: true } );
		await page.select( '[name="settings[completed_details]"]', 'keep' );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( 'button[type=submit]' ) ] );
		checks.push( 'Advanced completed-details settings use native versioned Save and retain opt-in choices' );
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
		checks.push( 'Front-end owner editor saves the existing entry while retention is enabled' );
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

		execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'retention-fail' ), { env: process.env, stdio: 'pipe' } );
		checks.push( 'Failed original-file deletion remains discoverable after scheduled-policy entry deletion' );
		await guest.evaluate( async base => { await fetch( base + '/wp-cron.php', { method: 'POST' } ); }, fixture.home );
		let status;
		for ( let retry = 0; retry < 30; retry++ ) {
			status = JSON.parse( execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'state' ), { env: process.env } ) );
			if ( status.cron_complete && status.originals_remaining === 0 ) break;
			await page.waitForTimeout( 250 );
		}
		assert( status.cron_complete && status.originals_remaining === 0, 'Native guest cron did not complete checked original-file retry' );
		checks.push( 'Actual unauthenticated WordPress cron invokes bounded retention and retries the original file' );
		execFileSync( '/opt/homebrew/opt/php@8.3/bin/php', command.concat( 'verify' ), { env: process.env, stdio: 'pipe' } );
		checks.push( 'Physical originals are removed while independent native post/media copies remain' );
		console.log( JSON.stringify( { checks: checks.length, passed: checks }, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( error => { console.error( JSON.stringify( { completed: checks } ) ); console.error( error ); process.exitCode = 1; } );
