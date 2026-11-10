/**
 * Read-only Captcha section alignment and native control-contract acceptance.
 * Uses entries-admin-fixtures cookies; never saves keys or verifies a token.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const crypto = require( 'node:crypto' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/captcha-layout' );
const checks = [];

/** Record labels only; never expose credentials or field values. */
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
	// Keep the real provider idle; PHP renders every control and widget binding.
	await page.setJavaScriptEnabled( false );
	try {
		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=captcha', { waitUntil: 'networkidle0' } );
		const contract = await page.$eval( '.logical-forms-plugin-settings', ( root ) => ( {
			forms: Array.from( root.querySelectorAll( 'form' ) ).map( ( form ) => ( {
				method: form.method,
				action: form.action,
				controls: Array.from( form.elements ).map( ( node ) => ( { name: node.name, type: node.type, id: node.id, value: node.value, checked: node.checked } ) ),
			} ) ),
			widget: root.querySelector( '[data-captcha-test]' )?.dataset.captchaOptions,
		} ) );
		const baselinePath = path.join( directory, 'contract-before.json' );
		if ( fs.existsSync( baselinePath ) ) {
			const baseline = JSON.parse( fs.readFileSync( baselinePath ) );
			check( crypto.createHash( 'sha256' ).update( JSON.stringify( contract ) ).digest( 'hex' ) === baseline.digest, 'Native form, controls, values and public widget options match the pre-edit digest' );
		}
		check( await page.$$eval( '.logical-forms-captcha-settings .logical-forms-plugin-section', ( nodes ) => nodes.length === 2 && nodes.every( ( node ) => node.querySelector( 'h2' ).id === node.getAttribute( 'aria-labelledby' ) ) ), 'Configuration and Verification have accessible section headings' );
		check( await page.$eval( '.logical-forms-captcha-settings', ( node ) => node.querySelectorAll( 'form' ).length === 1 && ! node.querySelector( 'form form' ) && ! node.querySelector( 'form [data-captcha-test]' ) ), 'Verification stays outside the native credentials form' );
		check( await page.$eval( '[name="captcha_settings[secret_key]"]', ( node ) => node.type === 'password' && node.value === '' ), 'Saved secret is never rendered into its password control' );
		check( await page.$( '[name=_captcha_nonce]' ) && await page.$( '[name="captcha_settings[clear_secret]"]' ), 'Native nonce and explicit secret-removal control are retained' );
		check( await page.$eval( '.logical-forms-captcha-settings > .logical-forms-plugin-title', ( node ) => node.textContent === 'Captcha' && getComputedStyle( node ).fontSize === '27px' && getComputedStyle( node ).fontWeight === '650' ), 'Captcha title is restored with General typography' );
		for ( const width of [ 1800, 1200, 1024, 1000, 768, 390 ] ) {
			await page.setViewport( { width, height: 1050 } );
			const layout = await page.$eval( '.logical-forms-captcha-settings', ( root ) => {
				const sections = Array.from( root.querySelectorAll( '.logical-forms-plugin-section' ) );
				const controls = Array.from( root.querySelectorAll( '.logical-forms-settings-field' ) );
				const content = sections[ 0 ].querySelector( ':scope > div' ).getBoundingClientRect();
				const verification = sections[ 1 ].querySelector( ':scope > div' ).getBoundingClientRect();
				const save = root.querySelector( 'button[type=submit]' ).getBoundingClientRect();
				return {
					columns: getComputedStyle( sections[ 0 ] ).display,
					top: Math.abs( controls[ 0 ].getBoundingClientRect().top - sections[ 0 ].querySelector( 'h2' ).getBoundingClientRect().top ) < 1,
					aligned: Math.abs( content.left - verification.left ) < 1 && Math.abs( content.width - verification.width ) < 1 && Math.abs( save.left - content.left ) < 1,
					controls: controls.every( ( node ) => Math.abs( node.getBoundingClientRect().left - content.left ) < 1 && Math.abs( node.getBoundingClientRect().width - content.width ) < 1 ),
					cap: content.width <= 640,
					divider: getComputedStyle( sections[ 1 ] ).borderTopColor,
					heading: sections.every( ( node ) => { const style = getComputedStyle( node.querySelector( 'h2' ) ); return style.fontSize === '14px' && style.fontWeight === '600'; } ),
				};
			} );
			check( layout.aligned && layout.controls && layout.cap, 'Inputs, Save and Verification share one capped column at ' + width + 'px' );
			check( layout.heading && layout.divider === 'rgb(222, 219, 211)', 'Section headings and divider match General at ' + width + 'px' );
			check( layout.columns === ( width > 1000 ? 'grid' : 'block' ), 'Section labels use the expected desktop/stacked layout at ' + width + 'px' );
			if ( width > 1000 ) {
				check( layout.top, 'First setting label aligns with its section heading at ' + width + 'px' );
			}
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'No horizontal overflow at ' + width + 'px' );
			if ( width === 1800 || width === 390 ) {
				await page.screenshot( { path: path.join( directory, width + '.png' ), fullPage: true } );
			}
		}
		if ( await page.$( '[data-captcha-test]' ) ) {
			check( await page.$eval( '[data-captcha-test]', ( node ) => JSON.parse( node.dataset.captchaOptions ).size === 'flexible' && !! node.dataset.testUrl && !! node.dataset.testNonce && node.querySelector( '[data-captcha-status][aria-live=polite]' ) && node.querySelector( '[data-captcha-test-button]' ).type === 'button' ), 'Flexible widget, protected test endpoint and status/button bindings are retained' );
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
} )().catch( ( error ) => { console.error( error.message ); process.exitCode = 1; } );
