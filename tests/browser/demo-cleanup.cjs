/** Exercise production screens and saved builder behavior after demo removal. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const directory = path.join( root, '.cache/demo-cleanup' );
const fixture = JSON.parse( fs.readFileSync( path.join( directory, 'fixture.json' ) ) );
const checks = [];
const errors = [];

/** Record one observable outcome without exposing fixture credentials. */
function check( valid, message ) {
	assert.ok( valid, message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Read the detached definition through the existing extension facade. */
async function definition( page ) {
	return page.$eval( '[data-form-builder]', ( root ) => root.logicalFormsBuilder.getForm().definition );
}

/** Run a serialized production builder command. */
async function command( page, method, ...args ) {
	return page.$eval( '[data-form-builder]', ( root, method, args ) => root.logicalFormsBuilder[ method ]( ...args ), method, args );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		protocolTimeout: 30000,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	page.on( 'dialog', ( dialog ) => dialog.accept() );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.setViewport( { width: 1440, height: 1000 } );
	const site = fixture.url.replace( /^http:/, 'https:' );
	await page.setCookie( ...fixture.cookies.map( ( cookie ) => ( { ...cookie, url: site } ) ) );
	const admin = site + '/wp-admin/admin.php?page=logical-forms-';
	const formRoute = 'forms&form_id=' + fixture.form_id;
	let failure;
	try {
		const screens = [
			[ 'forms', fixture.title ],
			[ 'entries', 'Entries' ],
			[ 'settings&lforms_tab=email', 'Sending mode' ],
			[ 'settings&lforms_tab=messages&lforms_child=general', 'Required field' ],
			[ 'tools&lforms_tab=import', 'Import' ],
			[ 'tools&lforms_tab=export&lforms_child=forms', 'Export' ],
			[ formRoute + '&view=settings', 'General settings' ],
			[ formRoute + '&view=settings&section=appearance', 'Style preset' ],
			[ formRoute + '&view=settings&section=confirmations', 'Confirmations' ],
			[ formRoute + '&view=settings&section=notifications', 'Notifications' ],
		];
		for ( const [ route, text ] of screens ) {
			const response = await page.goto( admin + route, { waitUntil: 'networkidle0' } );
			check( response.status() === 200 && ( await page.$eval( 'body', ( body ) => body.textContent ) ).includes( text ), 'Production screen loads: ' + route );
			check( await page.$$eval( '#adminmenu a', ( links ) => ! links.some( ( link ) => /logical-forms-(overview|settings-demo|isolation|fields|drag)(?:&|$)/.test( link.href ) ) ), 'WordPress menu has no demo links on ' + route );
		}
		for ( const route of [ '', 'overview', 'settings-demo', 'isolation', 'fields', 'drag' ] ) {
			const response = await page.goto( route ? admin + route : admin.slice( 0, -1 ), { waitUntil: 'domcontentloaded' } );
			check( response.status() === 403, 'Removed route is unregistered: ' + ( route || 'former root Overview' ) );
		}
		await page.goto( admin + formRoute, { waitUntil: 'networkidle0' } );
		await page.waitForFunction( () => !! document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder );
		check( await page.$$eval( '[data-drag-document], [data-drag-count], [data-builder-input-template], [data-builder-option-template]', ( nodes ) => nodes.length === 0 ), 'Builder has no demo document output or generic templates' );
		let state = await definition( page );
		check( Object.keys( state.fields ).length === 5, 'PHP renders every saved field into the production builder' );
		const textId = Object.keys( state.fields ).find( ( id ) => state.fields[ id ].type === 'text' );
		const field = await command( page, 'getField', textId );
		check( await command( page, 'updateField', textId, { ...field.settings, label: 'Production editor check' } ), 'Standard settings update locally' );
		const id = await command( page, 'addField', 'text' );
		check( Number.isSafeInteger( id ) && id > 0, 'Field creation reserves its identity through REST' );
		const duplicate = await command( page, 'duplicateField', textId );
		check( Number.isSafeInteger( duplicate ) && duplicate !== id, 'Duplication reserves a separate real field identity' );
		state = await definition( page );
		check( state.layout.rows.some( ( row ) => row.fields.length === 1 && row.fields[ 0 ] === duplicate ), 'Duplicate occupies its own row' );
		check( await command( page, 'resizeField', duplicate, 6 ), 'Production grid resize accepts the duplicate' );
		check( await command( page, 'removeField', duplicate ), 'Production removal accepts the duplicate' );
		await page.click( '[data-drag-undo]' );
		check( !! ( await definition( page ) ).fields[ duplicate ], 'Undo restores the removed real field' );
		const saved = page.waitForResponse( ( response ) => response.request().method() === 'PUT' && response.url().includes( '/logical-forms/v1/forms/' ) );
		await page.click( '[data-builder-save]' );
		check( ( await saved ).status() === 200, 'Production Save commits the draft' );
		await page.waitForFunction( () => ! document.querySelector( '[data-builder-save]' ).disabled );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.waitForFunction( () => !! document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder );
		state = await definition( page );
		check( state.fields[ textId ].settings.label === 'Production editor check' && !! state.fields[ duplicate ], 'Saved settings and fields survive reload' );
		await page.screenshot( { path: path.join( directory, 'saved-builder.png' ), fullPage: false } );
		await page.setViewport( { width: 390, height: 844 } );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth + 1 ), 'Production builder fits a narrow viewport' );
		check( errors.length === 0, 'No production JavaScript errors' );
		console.log( checks.length + ' demo-removal browser checks passed.' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ) } ).catch( () => {} );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message || null }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) throw failure;
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
