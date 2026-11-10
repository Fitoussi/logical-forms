/**
 * Shared Form Settings presentation on disposable forms, without saving drafts.
 * Run entries-admin-fixtures setup/cookies first and cleanup after acceptance.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/settings-content' );
const checks = [];
const errors = [];

/** Record only acceptance labels, keeping sessions and form values private. */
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
	const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms[ 0 ] + '&view=settings';
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'dialog', ( dialog ) => dialog.accept() );

	/** Load the native route and dismiss only unrelated WordPress tour overlays. */
	async function go( url ) {
		await page.goto( url, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	try {
		const routes = [
			{ name: 'General', url: base },
			{ name: 'Appearance', url: base + '&section=appearance' },
		];
		for ( const section of [ 'confirmations', 'notifications' ] ) {
			await go( base + '&section=' + section );
			routes.push( { name: section + ' list', url: page.url() } );
			routes.push( { name: section + ' edit', url: await page.$eval( '.logical-forms-action-title h2 a', ( node ) => node.href ) } );
			routes.push( { name: section + ' add', url: await page.$eval( '.logical-forms-general-save', ( node ) => node.href ) } );
		}

		for ( const route of routes ) {
			await page.setViewport( { width: 1800, height: 1050 } );
			await go( route.url );
			const style = await page.evaluate( () => {
				const panel = document.querySelector( '.logical-forms-general-main' );
				const heading = panel.querySelector( '.logical-forms-settings-heading' );
				const title = heading.querySelector( 'h1' );
				const description = heading.querySelector( 'p' );
				const panelStyle = getComputedStyle( panel );
				const titleStyle = getComputedStyle( title );
				return {
					padding: panelStyle.padding,
					radius: panelStyle.borderRadius,
					border: panelStyle.borderTopColor,
					background: panelStyle.backgroundColor,
					title: [ titleStyle.fontSize, titleStyle.fontWeight, titleStyle.lineHeight, titleStyle.letterSpacing, titleStyle.margin ],
					description: [ getComputedStyle( description ).fontSize, getComputedStyle( description ).lineHeight ],
					gap: getComputedStyle( heading ).marginBottom,
					count: panel.querySelectorAll( 'h1' ).length,
				};
			} );
			check( style.padding === '24px' && style.radius === '4px' && style.border === 'rgb(222, 219, 211)' && style.background === 'rgb(255, 255, 255)', route.name + ' uses General panel geometry and colors' );
			check( JSON.stringify( style.title ) === JSON.stringify( [ '27px', '650', '35.1px', 'normal', '0px' ] ) && style.count === 1, route.name + ' uses the unchanged General title typography' );
			check( JSON.stringify( style.description ) === JSON.stringify( [ '13px', '20.8px' ] ) && style.gap === '22px', route.name + ' uses shared description spacing' );
			check( await page.$$eval( '.logical-forms-settings-field > label:not(.logical-forms-config-check), .logical-forms-settings-label-row > label, .logical-forms-editor-heading > label', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).fontWeight === '500' ) ), route.name + ' keeps labels at 500 weight' );
			check( await page.$$eval( '.logical-forms-settings-field > input:not([type=hidden]):not([type=checkbox]), .logical-forms-settings-field > select:not([multiple])', ( nodes ) => nodes.filter( ( node ) => node.getBoundingClientRect().height > 0 ).every( ( node ) => getComputedStyle( node ).height === '38px' && getComputedStyle( node ).borderRadius === '4px' && getComputedStyle( node ).fontWeight === '400' ) ), route.name + ' shares native control sizing and normal value weight' );
			if ( route.name.endsWith( ' edit' ) || route.name.endsWith( ' add' ) ) {
				check( await page.$eval( '.logical-forms-settings-heading-actions input[type=checkbox]', ( node ) => node.labels.length === 1 && node.labels[ 0 ].textContent.includes( 'Enable' ) && node.form === document.querySelector( '[data-confirmation-settings], [data-notification-settings]' ) ), route.name + ' retains the named enable control in its native form' );
				check( await page.$( '.wp-editor-wrap' ) && await page.$( '[data-merge-open]' ), route.name + ' retains the rich editor and merge-tag trigger' );
			}
			if ( route.name === 'Appearance' ) {
				check( await page.evaluate( () => Math.abs( document.querySelector( '.logical-forms-appearance-preview' ).getBoundingClientRect().top - document.querySelector( '.logical-forms-appearance-controls' ).getBoundingClientRect().top ) < 1 ), 'Appearance controls and preview align at the top' );
				const before = await page.$eval( 'iframe', ( node ) => getComputedStyle( node.contentDocument.querySelector( '.logical-forms' ) ).getPropertyValue( '--logical-forms-font-size' ) );
				await page.$eval( '[data-appearance-key=font_size]', ( node ) => { node.value = node.value === '19' ? '18' : '19'; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); } );
				check( await page.$eval( '[data-general-save-state]', ( node ) => node.dataset.state === 'dirty' ), 'Appearance edits still update local dirty state' );
				check( await page.$eval( 'iframe', ( node, old ) => getComputedStyle( node.contentDocument.querySelector( '.logical-forms' ) ).getPropertyValue( '--logical-forms-font-size' ) !== old, before ), 'Appearance still updates the isolated preview locally' );
			}
			await page.screenshot( { path: path.join( directory, route.name.replaceAll( ' ', '-' ) + '-desktop.png' ), fullPage: true } );
			for ( const width of [ 1024, 768, 390 ] ) {
				await page.setViewport( { width, height: 950 } );
				check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth && document.querySelector( '.logical-forms-settings-heading h1' ).getBoundingClientRect().width > 0 ), route.name + ' fits ' + width + 'px without horizontal overflow' );
			}
			check( await page.$eval( '.logical-forms-general-main', ( node ) => getComputedStyle( node ).padding === '20px' ), route.name + ' shares the mobile panel inset' );
			await page.screenshot( { path: path.join( directory, route.name.replaceAll( ' ', '-' ) + '-mobile.png' ), fullPage: true } );
		}
		await page.setJavaScriptEnabled( false );
		for ( const route of routes ) {
			await go( route.url );
			check( await page.$eval( '.logical-forms-settings-heading', ( node ) => node.querySelector( 'h1' ).textContent.length > 0 && node.querySelector( 'p' ).textContent.length > 0 ), route.name + ' heading and description render without JS' );
		}
		check( errors.length === 0, 'No product JavaScript errors during content layout acceptance' );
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
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
