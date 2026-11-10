/**
 * Read-only Email layout and existing local lifecycle acceptance.
 * Uses entries-admin-fixtures cookies; never saves sending settings or sends mail.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/email-layout' );
const checks = [];

/** Record expectations without printing settings or session values. */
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
	const posts = [];
	const errors = [];
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'request', ( request ) => {
		if ( request.method() === 'POST' ) {
			posts.push( request.url() );
		}
	} );
	try {
		await page.setJavaScriptEnabled( false );
		await page.setViewport( { width: 1800, height: 1050 } );
		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-settings&lforms_tab=email', { waitUntil: 'networkidle0' } );
		check( await page.$eval( '[data-email-delivery]', ( form ) => form.method === 'post' && form.action.includes( 'lforms_tab=email' ) && form.querySelectorAll( 'select[name=mode]' ).length === 1 && !! form.querySelector( '[name=nonce]' ) && !! form.querySelector( '[name=version]' ) && form.querySelectorAll( 'button[type=submit]' ).length === 1 ), 'Email retains one protected native form without JS' );
		check( await page.$eval( '.logical-forms-email-settings .logical-forms-plugin-section', ( section ) => section.getAttribute( 'aria-labelledby' ) === section.querySelector( 'h3' ).id && section.querySelector( 'h3' ).textContent === 'Delivery' ), 'Email has a single associated Delivery heading' );
		for ( const width of [ 1800, 1200, 1024, 1000, 768, 390 ] ) {
			await page.setViewport( { width, height: 1050 } );
			const geometry = await page.$eval( '.logical-forms-email-settings .logical-forms-plugin-section', ( section ) => {
				const column = section.querySelector( ':scope > div' ).getBoundingClientRect();
				const field = section.querySelector( '.logical-forms-settings-field' ).getBoundingClientRect();
				const select = section.querySelector( 'select' ).getBoundingClientRect();
				const save = section.querySelector( '.logical-forms-save button' ).getBoundingClientRect();
				return {
					aligned: column.width <= 640 && Math.abs( field.left - column.left ) < 1 && Math.abs( select.width - column.width ) < 1 && Math.abs( save.left - column.left ) < 1,
					top: Math.abs( section.querySelector( 'h3' ).getBoundingClientRect().top - field.top ) < 1,
					display: getComputedStyle( section ).display,
				};
			} );
			check( geometry.aligned, 'Email control and Save share one capped column at ' + width + 'px' );
			check( geometry.display === ( width > 1000 ? 'grid' : 'block' ) && ( width <= 1000 || geometry.top ), 'Delivery label aligns or stacks correctly at ' + width + 'px' );
			check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Email has no horizontal overflow at ' + width + 'px' );
			if ( width === 1800 || width === 390 ) {
				await page.screenshot( { path: path.join( directory, 'email-' + width + '.png' ), fullPage: true } );
			}
		}
		await page.setJavaScriptEnabled( true );
		await page.reload( { waitUntil: 'networkidle0' } );
		const events = await page.$eval( '[data-email-delivery]', ( form ) => {
			const names = [];
			form.addEventListener( 'logicalforms:settings.change', ( event ) => names.push( event.detail.area ) );
			form.addEventListener( 'logicalforms:settings.save.before', ( event ) => { names.push( 'save.before' ); event.preventDefault(); } );
			const select = form.querySelector( '[name=mode]' );
			select.value = select.value === 'background' ? 'synchronous' : 'background';
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			form.querySelector( 'button[type=submit]' ).click();
			return names;
		} );
		check( JSON.stringify( events ) === JSON.stringify( [ 'email-delivery', 'save.before' ] ), 'Local change and cancellable Save events remain intact' );
		check( posts.length === 0, 'Acceptance never submits sending settings or sends mail' );
		check( errors.length === 0, 'Email has no uncaught JavaScript errors' );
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
