/**
 * Read-only Settings/Tools presentation review using an isolated QA session.
 * No settings are saved, CAPTCHA tests run, or import/export commands submitted.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/settings-tools-layout' );
const checks = [];

/** Record only layout expectations, never credentials or configuration values. */
function check( condition, label ) {
	assert.ok( condition, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	fs.mkdirSync( directory, { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		pipe: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	// These are PHP controls. Keep CAPTCHA widgets and external provider scripts idle.
	await page.setJavaScriptEnabled( false );
	const routes = [
		[ 'Captcha', 'logical-forms-settings&lforms_tab=captcha' ],
		[ 'Email', 'logical-forms-settings&lforms_tab=email' ],
		... [ 'general', 'limits', 'date-time', 'file-upload' ].map( ( group ) => [ 'Messages-' + group, 'logical-forms-settings&lforms_tab=messages&lforms_subtab=' + group ] ),
		[ 'Import', 'logical-forms-tools&lforms_tab=import' ],
		[ 'Export-forms', 'logical-forms-tools&lforms_tab=export&lforms_subtab=forms' ],
		[ 'Export-entries', 'logical-forms-tools&lforms_tab=export&lforms_subtab=entries&form_id=' + fixture.forms[ 0 ] ],
		[ 'Export-settings', 'logical-forms-tools&lforms_tab=export&lforms_subtab=settings' ],
	];
	try {
		for ( const [ name, route ] of routes ) {
			await page.setViewport( { width: 1800, height: 1050 } );
			await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=' + route, { waitUntil: 'networkidle0' } );
			check( await page.$eval( '.logical-forms-settings-content', ( node ) => { const style = getComputedStyle( node ); return style.padding === '24px' && style.borderRadius === '4px' && style.borderTopColor === 'rgb(222, 219, 211)' && style.backgroundColor === 'rgb(255, 255, 255)'; } ), name + ' uses the General panel inset, corners and warm border' );
			check( await page.$eval( '.logical-forms-content', ( node ) => Math.round( node.getBoundingClientRect().width ) === 1110 ), name + ' retains the 1110px layout and reserved sidebar alignment' );
			check( await page.$$eval( '.logical-forms-settings-field > input:not([type=hidden]):not([type=checkbox]), .logical-forms-settings-field > select:not([multiple])', ( nodes ) => nodes.filter( ( node ) => node.getBoundingClientRect().height > 0 ).every( ( node ) => getComputedStyle( node ).height === '38px' && getComputedStyle( node ).borderRadius === '4px' ) ), name + ' shares ordinary control sizing' );
			check( await page.$$eval( '.logical-forms-settings-field > label:not(.logical-forms-config-check), .logical-forms-settings-label-row > label', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).fontWeight === '500' ) ), name + ' keeps consistent setting-label weight' );
			check( await page.$$eval( '.logical-forms-button, .logical-forms-save .button', ( nodes ) => nodes.filter( ( node ) => node.getBoundingClientRect().height > 0 ).every( ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ) ), name + ' uses matching native action button dimensions' );
			check( await page.evaluate( () => ! document.querySelector( 'form form' ) ), name + ' retains native forms without nesting' );
			if ( name === 'Captcha' || name === 'Email' || name.startsWith( 'Messages-' ) ) {
				check( await page.$eval( '.logical-forms-plugin-settings > .logical-forms-plugin-title', ( node ) => { const style = getComputedStyle( node ); return node.textContent.length > 0 && ! node.classList.contains( 'screen-reader-text' ) && style.fontSize === '27px' && style.fontWeight === '650' && style.margin === '0px'; } ), name + ' has a visible title matching General typography' );
				check( await page.$eval( '.logical-forms-plugin-title + p', ( node ) => getComputedStyle( node ).fontSize === '13px' && getComputedStyle( node ).marginTop === '7px' && getComputedStyle( node ).marginBottom === '22px' ), name + ' uses shared title-description spacing' );
			}
			if ( name.startsWith( 'Messages-' ) ) {
				check( await page.$eval( '.logical-forms-settings-field', ( node ) => node.getBoundingClientRect().width <= 640 ) && await page.$eval( '.logical-forms-save', ( node ) => getComputedStyle( node ).justifyContent === 'flex-start' ), name + ' retains the 640px controls and left-aligned Save' );
			}
			if ( name.startsWith( 'Export-' ) || name === 'Import' ) {
				check( await page.$eval( '.logical-forms-transfer h2', ( node ) => { const style = getComputedStyle( node ); return style.fontSize === '27px' && style.fontWeight === '650' && style.letterSpacing === 'normal'; } ), name + ' title matches the General typography' );
				check( await page.$( '[name=nonce]' ) && await page.$( '[name=command]' ), name + ' keeps the existing protected native command' );
			}
			await page.screenshot( { path: path.join( directory, name + '-desktop.png' ), fullPage: true } );
			for ( const width of [ 768, 390 ] ) {
				await page.setViewport( { width, height: 950 } );
				check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), name + ' fits ' + width + 'px without horizontal overflow' );
			}
			check( await page.$eval( '.logical-forms-settings-content', ( node ) => getComputedStyle( node ).padding === '20px' ), name + ' retains the shared mobile inset' );
			await page.screenshot( { path: path.join( directory, name + '-mobile.png' ), fullPage: true } );
		}
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
