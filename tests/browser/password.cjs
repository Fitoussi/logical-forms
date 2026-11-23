/** Test actual Password forms, native navigation, and both existing entry editors. */
const assert = require( 'node:assert/strict' );
const { execFileSync } = require( 'node:child_process' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const directory = process.env.LFORMS_PASSWORD_QA;
const site = process.env.LFORMS_JS_WORDPRESS_PATH;
assert.ok( directory && site );
const fixture = JSON.parse( fs.readFileSync( path.join( directory, 'fixture.json' ) ) );
const home = new URL( fixture.urls.single ).origin;
assert.equal( new URL( home ).hostname, '127.0.0.1' );
const checks = [];
const errors = [];
const password = 'rare satellite apricot glacier 936!';
const marker = 'Password browser ' + Date.now();
const primary = '[data-password-primary]';
const repeated = '[data-password-confirmation]';
const submit = 'button[name="logical_forms[intent]"][value="submit"]';

/** Read only the disposable forms' entry records. */
function entries() {
	return JSON.parse( execFileSync( process.env.LFORMS_PHP_BINARY || '/opt/homebrew/opt/php@8.3/bin/php', [ '/usr/local/bin/wp', '--path=' + site, '--user=1', 'eval-file', path.resolve( __dirname, '../integration/password.php' ), 'read' ], { env: process.env, encoding: 'utf8' } ) );
}

/** Record observable behavior without printing credentials or cookies. */
function pass( message ) {
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Set native form values and notify the existing validators. */
async function set( page, selector, value ) {
	await page.$eval( selector, ( node, candidate ) => {
		node.value = candidate;
		node.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		node.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}, value );
}

/** Open an isolated browser session using only disposable-user cookies. */
async function session( browser, role ) {
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	page.setDefaultTimeout( 20000 );
	page.on( 'pageerror', error => errors.push( error.message ) );
	await page.setCookie( ...fixture.cookies[ role ] );
	return page;
}

/** Wait for a native POST or redirect. */
async function save( page, selector ) {
	await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
}

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, args: [ '--no-first-run', '--disable-background-networking' ] } );
	try {
		const owner = await session( browser, 'owner' );
		await owner.setViewport( { width: 1280, height: 1000 } );
		await owner.goto( fixture.urls.single, { waitUntil: 'networkidle0' } );
		await owner.waitForFunction( () => typeof window.zxcvbn === 'function' );
		let bounds = await owner.evaluate( () => {
			const first = document.querySelector( '[data-password-primary]' ).getBoundingClientRect();
			const second = document.querySelector( '[data-password-confirmation]' ).getBoundingClientRect();
			return { aligned: Math.abs( first.top - second.top ) < 2, columns: second.left > first.right, widths: Math.abs( first.width - second.width ) < 2 };
		} );
		assert.ok( bounds.aligned && bounds.columns && bounds.widths );
		pass( 'Frontend confirmation uses equal aligned desktop columns' );
		await owner.screenshot( { path: path.join( directory, 'desktop.png' ), fullPage: true } );
		await set( owner, '[data-field-id="1"] input', marker );
		await set( owner, primary, 'Password123!' );
		await set( owner, repeated, 'Password123!' );
		await owner.click( submit );
		assert.ok( await owner.$eval( '[data-field-id="2"]', node => node.innerText.includes( 'stronger password' ) ) );
		pass( 'WordPress live scoring rejects predictable mixed-character passwords' );
		await set( owner, primary, password );
		await set( owner, repeated, password );
		await owner.click( '[data-password-toggle]' );
		assert.ok( await owner.$eval( '[data-password-toggle]', node => node.getAttribute( 'aria-label' ) === 'Hide password' && !! node.querySelector( '.logical-forms-icon-hidden' ) ) );
		assert.ok( await owner.$eval( repeated, node => node.type === 'text' ) );
		await owner.click( '[data-password-toggle]' );
		assert.ok( await owner.$eval( primary, node => node.type === 'password' ) );
		pass( 'Eye and crossed-eye controls mask both inputs and update accessible labels' );
		await owner.$eval( '[data-field-id="3"]', node => { node.hidden = true; } );
		await owner.click( submit );
		await owner.waitForFunction( () => document.querySelector( '[data-submission-feedback]' ).innerText.includes( 'highlighted' ) );
		assert.ok( await owner.$$eval( '[data-password-primary],[data-password-confirmation]', nodes => nodes.every( node => ! node.value && node.type === 'password' ) ) );
		pass( 'A real server rejection clears both passwords and retains ordinary answers' );
		await owner.$eval( '[data-field-id="3"]', node => { node.hidden = false; } );
		await set( owner, '[data-field-id="3"] input', marker );
		await set( owner, primary, password );
		await set( owner, repeated, password );
		await owner.click( submit );
		await owner.waitForFunction( () => document.body.innerText.includes( 'Password QA saved.' ) );
		let entry = entries().find( item => item.user_id === fixture.users.owner && item.field_values[1] === marker );
		assert.ok( entry && ! Object.hasOwn( entry.field_values, '2' ) );
		const id = entry.id;
		const count = entries().length;
		const created = entry.created_at;
		pass( 'Actual AJAX submission saves ordinary answers with no password in its entry or receipt' );
		const edit = new URL( fixture.urls.single );
		edit.searchParams.set( 'lforms_edit_entry', id );
		await owner.goto( edit.href, { waitUntil: 'networkidle0' } );
		assert.equal( await owner.$( primary ), null );
		await set( owner, '[data-field-id="1"] input', marker + ' owner' );
		await save( owner, submit );
		entry = entries().find( item => item.id === id );
		assert.ok( entry.field_values[1] === marker + ' owner' && entry.created_at === created && entries().length === count );
		pass( 'Owner editing omits Password and saves ordinary fields to the same entry' );
		const admin = await session( browser, 'admin' );
		await admin.goto( home + '/wp-admin/admin.php?page=logical-forms-entries&context=form&form_id=' + fixture.forms.single + '&entry_id=' + id + '&entry_view=edit', { waitUntil: 'networkidle0' } );
		await admin.waitForSelector( '[data-entry-edit-save]:enabled' );
		assert.equal( await admin.$( primary ), null );
		await set( admin, '[data-field-id="1"] input', marker + ' staff' );
		await save( admin, '[data-entry-edit-save]' );
		entry = entries().find( item => item.id === id );
		assert.ok( entry.field_values[1] === marker + ' staff' && entry.created_at === created && ! Object.hasOwn( entry.field_values, '2' ) );
		pass( 'Pro dashboard editing omits Password and updates the same entry' );
		await admin.goto( home + '/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms.single, { waitUntil: 'networkidle0' } );
		await admin.waitForSelector( '.logical-forms-drag-card:has([data-password-primary])' );
		bounds = await admin.evaluate( () => {
			const first = document.querySelector( '[data-password-primary]' ).getBoundingClientRect();
			const second = document.querySelector( '[data-password-confirmation]' ).getBoundingClientRect();
			return Math.abs( first.top - second.top ) < 2 && second.left > first.right;
		} );
		assert.ok( bounds );
		pass( 'Builder confirmation preview uses the same aligned columns' );
		await admin.screenshot( { path: path.join( directory, 'builder.png' ), fullPage: true } );
		await owner.goto( fixture.urls.single, { waitUntil: 'networkidle0' } );
		await owner.setViewport( { width: 390, height: 844 } );
		bounds = await owner.evaluate( () => {
			const first = document.querySelector( '[data-password-primary]' ).getBoundingClientRect();
			const second = document.querySelector( '[data-password-confirmation]' ).getBoundingClientRect();
			return second.top > first.bottom && document.documentElement.scrollWidth <= innerWidth;
		} );
		assert.ok( bounds );
		await owner.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
		pass( 'Mobile confirmation stacks without horizontal overflow' );
		const native = await session( browser, 'owner' );
		await native.setJavaScriptEnabled( false );
		await native.goto( fixture.urls.pages, { waitUntil: 'networkidle0' } );
		await set( native, '[data-field-id="1"] input', marker + ' native' );
		await set( native, primary, 'Password123!' );
		await set( native, repeated, 'Password123!' );
		await save( native, 'button[name="logical_forms[intent]"][value="next"]' );
		assert.ok( await native.$eval( primary, node => ! node.value ) );
		assert.ok( ( await native.$eval( 'body', node => node.innerText ) ).includes( 'stronger password' ) );
		pass( 'Without JavaScript, PHP rejects a weak password on Next and clears it' );
		await set( native, primary, password );
		await set( native, repeated, password );
		await save( native, 'button[name="logical_forms[intent]"][value="next"]' );
		assert.ok( await native.$eval( 'form[data-logical-form]', node => node.dataset.currentPage === '2' ) );
		assert.ok( await native.$eval( primary, ( node, expected ) => node.value === expected, password ) );
		await set( native, '[data-field-id="4"] input', marker + ' native' );
		await save( native, submit );
		assert.ok( ( await native.$eval( 'body', node => node.innerText ) ).includes( 'Password QA saved.' ) );
		entry = entries().find( item => item.field_values[1] === marker + ' native' );
		assert.ok( entry && ! Object.hasOwn( entry.field_values, '2' ) );
		pass( 'Successful native page navigation carries current inputs only in the response and final Save stores no password' );
		assert.deepEqual( errors, [] );
		fs.writeFileSync( path.join( directory, 'browser-checks.json' ), JSON.stringify( { checks }, null, 2 ) );
		console.log( checks.length + ' Password browser groups passed.' );
	} finally {
		await browser.close();
	}
} )().catch( error => { console.error( error ); process.exitCode = 1; } );
