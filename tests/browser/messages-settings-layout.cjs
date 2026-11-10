/**
 * Read-only Messages section layout and local dirty feedback.
 * Uses entries-admin-fixtures cookies; never submits site settings.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/messages-layout' );
const checks = [];
const errors = [];

/** Record acceptance labels without printing saved messages or session data. */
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
	const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=messages';
	const routes = { general: [ 10, 3 ], limits: [ 7, 3 ], 'date-time': [ 7, 2 ], 'file-upload': [ 4, 1 ] };
	const posts = [];
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'dialog', ( dialog ) => dialog.accept() );
	page.on( 'request', ( request ) => {
		if ( request.method() === 'POST' ) {
			posts.push( request.url() );
		}
	} );
	try {
		for ( const [ route, [ count, groups ] ] of Object.entries( routes ) ) {
			await page.setViewport( { width: 1800, height: 1050 } );
			await page.goto( base + '&lforms_subtab=' + route, { waitUntil: 'networkidle0' } );
			check( await page.$$eval( '.logical-forms-messages-settings input[name^="settings["]', ( nodes, expected ) => nodes.length === expected && new Set( nodes.map( ( node ) => node.name ) ).size === expected, count ), route + ' retains its exact unique control count' );
			check( await page.$$eval( '.logical-forms-messages-settings .logical-forms-plugin-section', ( nodes, expected ) => nodes.length === expected && nodes.every( ( node ) => node.querySelector( 'h3' ).id === node.getAttribute( 'aria-labelledby' ) ), groups ), route + ' has correctly associated section headings' );
			check( await page.$eval( '[data-settings-form]', ( form ) => ! form.querySelector( 'form' ) && !! form.querySelector( '[name=lforms_main_nonce]' ) && !! form.querySelector( '[name=lforms_main_version]' ) && form.querySelectorAll( 'button[type=submit]' ).length === 1 ), route + ' retains one protected native form and Save' );
			for ( const width of [ 1800, 1200, 1024, 1000, 768, 390 ] ) {
				await page.setViewport( { width, height: 1050 } );
				const geometry = await page.$eval( '.logical-forms-messages-settings', ( root ) => {
					const sections = Array.from( root.querySelectorAll( '.logical-forms-plugin-section' ) );
					const column = sections[ 0 ].querySelector( ':scope > div' ).getBoundingClientRect();
					const save = root.parentElement.querySelector( '.logical-forms-save button' ).getBoundingClientRect();
					return {
						aligned: Math.abs( save.left - column.left ) < 1 && sections.every( ( section ) => {
							const content = section.querySelector( ':scope > div' ).getBoundingClientRect();
							return content.width <= 640 && Math.abs( content.left - column.left ) < 1 && Math.abs( content.width - column.width ) < 1 && Array.from( section.querySelectorAll( '.logical-forms-settings-field' ) ).every( ( node ) => Math.abs( node.getBoundingClientRect().width - content.width ) < 1 );
						} ),
						display: getComputedStyle( sections[ 0 ] ).display,
						top: sections.every( ( section ) => section.querySelector( 'h3' ).classList.contains( 'screen-reader-text' ) || Math.abs( section.querySelector( 'h3' ).getBoundingClientRect().top - section.querySelector( '.logical-forms-settings-field' ).getBoundingClientRect().top ) < 1 ),
					};
				} );
				check( geometry.aligned, route + ': fields, group columns and Save align at ' + width + 'px' );
				check( geometry.display === ( width > 1000 ? 'grid' : 'block' ) && ( width <= 1000 || geometry.top ), route + ': section labels align or stack correctly at ' + width + 'px' );
				check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), route + ': no horizontal overflow at ' + width + 'px' );
			}
			await page.setViewport( { width: 1800, height: 1050 } );
			const saveLeft = await page.$eval( '.logical-forms-save button', ( node ) => node.getBoundingClientRect().left );
			const input = await page.$( '.logical-forms-messages-settings input[name^="settings["]' );
			await input.evaluate( ( node ) => { node.value += ' QA draft'; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } );
			check( await page.$eval( '[data-settings-dirty]', ( node ) => ! node.hidden ), route + ' retains local Unsaved changes feedback' );
			check( await page.$eval( '.logical-forms-save button', ( node, left ) => Math.abs( node.getBoundingClientRect().left - left ) < 1, saveLeft ), route + ' keeps Save anchored when unsaved feedback appears' );
			await page.screenshot( { path: path.join( directory, route + '-desktop.png' ), fullPage: true } );
		}
		await page.setJavaScriptEnabled( false );
		for ( const [ route, [ count ] ] of Object.entries( routes ) ) {
			await page.setViewport( { width: 390, height: 1050 } );
			await page.goto( base + '&lforms_subtab=' + route, { waitUntil: 'networkidle0' } );
			check( await page.$$eval( '.logical-forms-messages-settings input[name^="settings["]', ( nodes, expected ) => nodes.length === expected && nodes.every( ( node ) => node.labels.length === 1 && node.getBoundingClientRect().width > 0 ), count ), route + ' renders labelled controls without JS' );
			check( await page.$eval( '[data-settings-form]', ( form ) => form.method === 'post' && form.action.includes( 'lforms_subtab=' ) && form.querySelector( '.logical-forms-save button' ).type === 'submit' ), route + ' retains its no-JS native Save action' );
			await page.screenshot( { path: path.join( directory, route + '-mobile.png' ), fullPage: true } );
		}
		check( posts.length === 0, 'No global settings were submitted during presentation acceptance' );
		check( errors.length === 0, 'No uncaught product JavaScript errors' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error.message ); process.exitCode = 1; } );
