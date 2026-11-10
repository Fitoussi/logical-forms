/**
 * Appearance disclosures, live preview and native saves on a disposable form.
 * Run entries-admin-fixtures setup/cookies first, then cleanup after acceptance.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/appearance-layout' );
const checks = [];
const errors = [];

/** Record acceptance labels without exposing session credentials or owner data. */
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
	const url = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms[ 0 ] + '&view=settings&section=appearance';
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1800, height: 1050 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'dialog', ( dialog ) => dialog.accept() );

	/** Load the real editor; remove only unrelated WordPress tour overlays. */
	async function go() {
		await page.goto( url, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Change the existing native control using its ordinary preview binding. */
	async function edit( key, value ) {
		await page.$eval( '[data-appearance-key="' + key + '"]', ( node, text ) => {
			node.value = text;
			node.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}, value );
	}

	/** Submit the native form and follow its server response without interception. */
	async function save() {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-general-save[type=submit]' ) ] );
	}

	try {
		await go();
		await page.waitForSelector( '[data-appearance-preview][data-ready=true]' );
		const original = await page.$eval( '[data-appearance-settings]', ( form ) => Array.from( new FormData( form ).entries() ) );
		const geometry = await page.evaluate( () => {
			const controls = document.querySelector( '.logical-forms-appearance-controls' ).getBoundingClientRect();
			const preview = document.querySelector( '.logical-forms-appearance-preview' );
			return { controls: controls.width, preview: preview.getBoundingClientRect().width, padding: getComputedStyle( preview ).padding, sticky: getComputedStyle( preview ).position };
		} );
		check( geometry.controls === 300 && geometry.preview > 450 && geometry.preview > geometry.controls, 'Desktop gives the preview more width beside 300px controls' );
		check( geometry.padding === '12px' && geometry.sticky === 'sticky', 'Preview has a compact inset and retains sticky positioning' );
		check( await page.$eval( '.logical-forms-general-layout', ( node ) => getComputedStyle( node ).maxWidth === '1110px' ), 'Overall Settings width is unchanged' );
		check( await page.$eval( '.logical-forms-settings-heading h1', ( node ) => getComputedStyle( node ).fontSize === '27px' && getComputedStyle( node ).fontWeight === '650' ), 'General title typography is unchanged' );
		check( await page.$$eval( '.logical-forms-appearance-group', ( groups ) => groups.length === 4 && groups.filter( ( group ) => group.open ).length === 1 && groups[ 0 ].open ), 'Typography opens initially while other optional groups are collapsed' );
		check( await page.$eval( '[data-appearance-key=preset]', ( node ) => ! node.closest( 'details' ) && node.getBoundingClientRect().height === 38 ), 'Preset is always visible with the standard control size' );
		await page.focus( '.logical-forms-appearance-group:nth-of-type(2) > summary' );
		await page.keyboard.press( 'Enter' );
		check( await page.$eval( '[data-appearance-key=row_gap]', ( node ) => node.closest( 'details' ).open && node.getBoundingClientRect().height === 38 ), 'Keyboard activation opens Spacing with native controls' );
		check( await page.$eval( '[data-appearance-settings]', ( form, values ) => JSON.stringify( Array.from( new FormData( form ).entries() ) ) === JSON.stringify( values ), original ), 'Opening groups preserves every successful control and value' );
		check( await page.$eval( '[data-general-save-state]', ( node ) => node.textContent === '' ), 'Disclosure changes do not mark the form dirty' );
		const requests = [];
		const recordRequest = ( request ) => {
			if ( [ 'xhr', 'fetch' ].includes( request.resourceType() ) ) {
				requests.push( request.url() );
			}
		};
		page.on( 'request', recordRequest );
		await edit( 'font_size', '19' );
		await edit( 'row_gap', '25' );
		await page.select( '[data-appearance-key=preset]', 'soft' );
		check( await page.$eval( '[data-appearance-preview]', ( frame ) => {
			const form = frame.contentDocument.querySelector( '.logical-forms' );
			return form.classList.contains( 'logical-forms-theme-soft' ) && getComputedStyle( form ).getPropertyValue( '--logical-forms-font-size' ).trim() === '19px' && getComputedStyle( frame.contentDocument.querySelector( '.logical-forms-preview-canvas' ) ).padding === '16px';
		} ), 'Live preset and value changes still update the isolated preview with a smaller inner inset' );
		check( requests.length === 0, 'Standard style edits make no AJAX requests' );
		page.off( 'request', recordRequest );
		await page.screenshot( { path: path.join( directory, 'desktop.png' ) } );

		await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => {
			node.value = '1';
			node.closest( 'details' ).open = false;
		} );
		await page.click( '.logical-forms-general-save[type=submit]' );
		check( await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => node.closest( 'details' ).open && ! node.validity.valid && document.activeElement === node ), 'Native validation reveals and focuses an invalid collapsed control' );
		await edit( 'button_padding_x', '' );
		await save();
		check( await page.$eval( '[data-appearance-settings]', ( node ) => node.dataset.saved === 'true' ), 'Grouped Appearance saves through the existing native controller' );
		await go();
		check( await page.$eval( '[data-appearance-key=font_size]', ( node ) => node.value === '19' ) && await page.$eval( '[data-appearance-key=row_gap]', ( node ) => node.value === '25' ), 'Saved overrides survive closing groups and reloading' );
		await page.$eval( '[data-appearance-settings]', ( form ) => {
			form.noValidate = true;
			form.querySelector( '[data-appearance-key=accent]' ).value = 'invalid';
			form.querySelector( '[data-appearance-key=button_padding_x]' ).value = '1';
		} );
		await save();
		check( await page.$eval( '[data-appearance-settings]', ( node ) => node.dataset.hasError === 'true' ), 'PHP still rejects invalid Appearance settings' );
		check( await page.$$eval( '[data-appearance-key=accent], [data-appearance-key=button_padding_x]', ( nodes ) => nodes.every( ( node ) => node.closest( 'details' ).open && node.getAttribute( 'aria-invalid' ) === 'true' ) ), 'PHP opens all groups containing rejected controls' );
		await go();
		check( await page.$eval( '[data-appearance-key=accent]', ( node ) => node.value === '' ) && await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => node.value === '' ), 'Rejected settings do not overwrite saved values' );
		await page.click( '[data-appearance-reset]' );
		check( await page.$$eval( '[data-appearance-key]:not([data-appearance-key=preset])', ( nodes ) => nodes.every( ( node ) => node.value === '' ) ), 'Reset clears overrides in open and collapsed groups locally' );
		await go();
		for ( const width of [ 1280, 1024, 768, 390 ] ) {
			await page.setViewport( { width, height: 950 } );
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Appearance fits ' + width + 'px without horizontal overflow' );
			await page.$$eval( '.logical-forms-appearance-group', ( groups ) => groups.forEach( ( group ) => { group.open = true; } ) );
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Expanded controls fit ' + width + 'px without horizontal overflow' );
		}
		await page.screenshot( { path: path.join( directory, 'mobile.png' ) } );
		await page.setJavaScriptEnabled( false );
		await go();
		await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => node.closest( 'details' ).querySelector( 'summary' ).click() );
		check( await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => node.closest( 'details' ).open && node.getBoundingClientRect().height === 38 ), 'Native disclosures expose settings without JavaScript' );
		await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => { node.value = '20'; } );
		await save();
		check( await page.$eval( '[data-appearance-settings]', ( node ) => node.dataset.saved === 'true' ) && await page.$eval( '[data-appearance-key=button_padding_x]', ( node ) => node.value === '20' ), 'No-JS Save retains controls in collapsed groups' );
		check( errors.length === 0, 'No uncaught product JavaScript errors' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ) } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
