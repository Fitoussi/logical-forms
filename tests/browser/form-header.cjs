/**
 * Shared header acceptance on recorded disposable forms, without owner writes.
 * Run entries-admin-fixtures setup/cookies first and cleanup afterward.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/form-header' );
const checks = [];
const errors = [];

/** Record acceptance labels without printing session cookies or saved values. */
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
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const admin = 'https://gmwdev.local/wp-admin/admin.php?';
	const base = admin + 'page=logical-forms-forms&form_id=';
	const current = fixture.forms[ 0 ];
	const other = fixture.forms[ 1 ];
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1800, height: 1050 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );

	/** Load a route and remove only unrelated WordPress onboarding overlays. */
	async function go( url ) {
		await page.goto( url, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Open the native switcher and obtain one destination without intercepting it. */
	async function destination() {
		await page.click( '.logical-forms-form-switcher > summary' );
		return page.$eval( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]`, ( node ) => node.href );
	}

	try {
		for ( const section of [ 'general', 'appearance', 'confirmations', 'notifications' ] ) {
			const suffix = '&view=settings' + ( section === 'general' ? '' : '&section=' + section );
			await go( base + current + suffix );
			check( await page.$$eval( '[data-form-header]', ( nodes ) => nodes.length === 1 ), section + ' uses one shared header' );
			check( await page.$eval( '.logical-forms-form-header .logical-forms-general-save', ( node ) => { const css = getComputedStyle( node ); return Math.round( node.getBoundingClientRect().height ) === 38 && css.borderRadius === '4px' && css.color === 'rgb(255, 255, 255)'; } ), section + ' primary header action is 38px with 4px corners and white text' );
			check( await page.evaluate( () => {
				const preview = document.querySelector( '.logical-forms-form-header-preview' ).getBoundingClientRect();
				const embed = document.querySelector( '.logical-forms-form-header-embed' ).getBoundingClientRect();
				const primary = document.querySelector( '.logical-forms-form-header .logical-forms-general-save' ).getBoundingClientRect();
				return Math.round( embed.left - preview.right ) === 10 && Math.round( primary.left - embed.right ) === 10;
			} ), section + ' preview, Embed and primary action have 10px gaps' );
			check( await page.$eval( '.logical-forms-form-header-preview', ( node ) => { const css = getComputedStyle( node ); const box = node.getBoundingClientRect(); return box.width === 38 && box.height === 38 && css.borderTopStyle === 'solid' && node.target === '_blank' && node.rel.includes( 'noopener' ) && node.getAttribute( 'aria-label' ).includes( 'saved form' ) && node.title && node.textContent.trim() === '' && getComputedStyle( node.firstElementChild, '::before' ).maskImage !== 'none'; } ), section + ' has an outlined decorative eye with accessible saved-preview label' );
			const target = new URL( await destination() );
			check( await page.$$eval( '.logical-forms-form-switcher-menu a', ( nodes ) => nodes.every( ( node ) => getComputedStyle( node ).color === getComputedStyle( document.querySelector( '.logical-forms-form-header-brand' ) ).color && getComputedStyle( node ).textDecorationLine === 'none' ) ), section + ' switcher uses quiet charcoal links without underlines' );
			check( target.searchParams.get( 'form_id' ) === String( other ) && target.searchParams.get( 'view' ) === 'settings' && ( target.searchParams.get( 'section' ) || 'general' ) === section && ! target.searchParams.has( 'action_id' ), section + ' switcher preserves the section and resets action identity' );
			await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]` ) ] );
			check( new URL( page.url() ).searchParams.get( 'form_id' ) === String( other ) && await page.$eval( '.logical-forms-form-switcher-menu [aria-current]', ( node, id ) => node.href.includes( 'form_id=' + id ), other ), section + ' native switch loads the destination and marks its current form' );
		}

		await go( base + current + '&view=settings' );
		await destination();
		await page.keyboard.press( 'Escape' );
		check( await page.$eval( '.logical-forms-form-switcher', ( node ) => ! node.open && document.activeElement === node.querySelector( 'summary' ) ), 'Escape closes the switcher and returns keyboard focus' );
		await destination();
		await page.click( '.logical-forms-general-main h1' );
		check( await page.$eval( '.logical-forms-form-switcher', ( node ) => ! node.open ), 'Clicking outside closes the switcher' );

		// Dirty navigation uses the existing browser leave-page guard, including cancellation.
		await page.click( '[name=title]' );
		await page.type( '[name=title]', ' unsaved header test' );
		await destination();
		const blocked = new Promise( ( resolve ) => page.once( 'dialog', async ( dialog ) => { const type = dialog.type(); await dialog.dismiss(); resolve( type ); } ) );
		await page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]` );
		check( await blocked === 'beforeunload' && new URL( page.url() ).searchParams.get( 'form_id' ) === String( current ), 'Canceling the existing leave prompt preserves the draft and current form' );
		check( await page.$eval( '[name=title]', ( node ) => node.value.endsWith( ' unsaved header test' ) ), 'Canceled switching leaves edited controls intact' );
		page.once( 'dialog', ( dialog ) => dialog.accept() );
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]` ) ] );

		for ( const section of [ 'confirmations', 'notifications' ] ) {
			await go( base + current + '&view=settings&section=' + section + ( section === 'confirmations' ? '&confirmation=new' : '&notification=new' ) );
			check( await page.$( section === 'confirmations' ? '[data-confirmation-settings]' : '[data-notification-settings]' ), section + ' editor retains its protected form' );
			const target = new URL( await destination() );
			check( target.searchParams.get( 'section' ) === section && ! target.searchParams.has( 'confirmation' ) && ! target.searchParams.has( 'notification' ), section + ' editor switch returns to the other form list' );
			await page.keyboard.press( 'Escape' );
			await page.click( '[name="name"]' );
			await page.type( '[name="name"]', ' header draft' );
			await destination();
			const guard = new Promise( ( resolve ) => page.once( 'dialog', async ( dialog ) => { await dialog.dismiss(); resolve( dialog.type() ); } ) );
			await page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]` );
			check( await guard === 'beforeunload', section + ' editor retains its unsaved-change prompt' );
			page.once( 'dialog', ( dialog ) => dialog.accept() );
			await go( base + current );
		}

		await go( base + current );
		check( await page.$( 'input[data-builder-title]' ) && await page.$( '.logical-forms-form-switcher' ), 'Builder keeps its editable name beside the form switcher' );
		check( await page.$eval( '[data-builder-save]', ( node ) => Math.round( node.getBoundingClientRect().height ) === 38 && getComputedStyle( node ).borderRadius === '4px' ), 'Builder Save shares the header button dimensions' );
		check( new URL( await destination() ).searchParams.get( 'view' ) === null, 'Builder switches to the other builder' );
		await page.keyboard.press( 'Escape' );
		await page.setViewport( { width: 390, height: 950 } );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Builder header fits a 390px viewport' );
		await page.setViewport( { width: 1800, height: 1050 } );
		await page.click( '[data-builder-title]' );
		await page.type( '[data-builder-title]', ' header draft' );
		await destination();
		const builderGuard = new Promise( ( resolve ) => page.once( 'dialog', async ( dialog ) => { await dialog.dismiss(); resolve( dialog.type() ); } ) );
		await page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]` );
		check( await builderGuard === 'beforeunload', 'Builder retains its unsaved-change prompt' );
		page.once( 'dialog', ( dialog ) => dialog.accept() );

		await go( admin + 'page=logical-forms-entries&form_id=' + current + '&paged=2&search=hello&entry_id=' + fixture.entries[ 0 ] );
		const entryTarget = new URL( await destination() );
		check( entryTarget.searchParams.get( 'page' ) === 'logical-forms-entries' && entryTarget.searchParams.get( 'form_id' ) === String( other ) && ! entryTarget.searchParams.has( 'entry_id' ) && ! entryTarget.searchParams.has( 'search' ) && ! entryTarget.searchParams.has( 'paged' ), 'Entry switching resets entry, filters and pagination' );
		await go( admin + 'page=logical-forms-entries&form_id=' + current );
		check( ! await page.$( '.logical-forms-entry-form-picker' ) && await page.$( '.logical-forms-form-switcher' ), 'Selected-form Entries has one form chooser in its header' );
		await go( admin + 'page=logical-forms-entries' );
		check( await page.$( '.logical-forms-entry-form-picker' ) && ! await page.$( '.logical-forms-form-switcher' ), 'All forms Entries retains its global form chooser' );

		await go( base + current + '&view=settings' );
		for ( const width of [ 1280, 1024, 768, 390 ] ) {
			await page.setViewport( { width, height: 950 } );
			await destination();
			check( await page.$eval( '.logical-forms-form-switcher-menu', ( node ) => { const rect = node.getBoundingClientRect(); return rect.left >= 0 && rect.right <= innerWidth && document.documentElement.scrollWidth <= innerWidth; } ), 'Switcher fits the viewport at ' + width + 'px' );
			await page.keyboard.press( 'Escape' );
		}
		await page.screenshot( { path: path.join( directory, 'mobile.png' ), fullPage: true } );
		await page.setViewport( { width: 1800, height: 1050 } );
		await go( base + current + '&view=settings&section=appearance' );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ), fullPage: true } );
		await page.setJavaScriptEnabled( false );
		await go( base + current + '&view=settings&section=appearance' );
		await destination();
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( `.logical-forms-form-switcher-menu a[href*="form_id=${ other }"]` ) ] );
		check( new URL( page.url() ).searchParams.get( 'form_id' ) === String( other ) && new URL( page.url() ).searchParams.get( 'section' ) === 'appearance', 'Native details and form links work without JavaScript' );
		check( errors.length === 0, 'No product JavaScript errors on the tested workspaces' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message || null }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) { throw failure; }
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
