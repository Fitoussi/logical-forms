/**
 * Verify saved Submit widths in the builder, public form and private Preview.
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( path.resolve( __dirname, '../../.cache/submit-button-fixture.json' ) ) );
const builder = '[data-form-builder]';
const widthControl = '[data-button-setting="button_span"]';
const submit = '.logical-forms-actions:not([hidden]) button[value="submit"]';
const next = 'section:not([hidden]) [data-page-next]';
const secure = ( url ) => url.replace( /^http:/, 'https:' );
let checks = 0;

function check( result, message ) {
	assert.ok( result, message );
	checks++;
	console.log( 'PASS ' + message );
}

function geometry( page ) {
	return page.$eval( submit, ( button ) => {
		const actions = button.parentElement;
		const container = actions.parentElement;
		const previous = container.querySelector( '[data-page-previous]:not([hidden])' );
		const bounds = button.getBoundingClientRect();
		const text = document.createRange();
		text.selectNodeContents( button );
		return {
			width: bounds.width,
			containerWidth: container.clientWidth,
			previous: !! previous,
			previousAbove: !! previous && previous.getBoundingClientRect().bottom <= bounds.top,
			lines: text.getClientRects().length,
		};
	} );
}

async function run() {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );

	try {
		const admin = await browser.newPage();
		const publicContext = await ( browser.createBrowserContext?.() || browser.createIncognitoBrowserContext() );
		const front = await publicContext.newPage();
		const preview = await browser.newPage();
		const editor = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.id;
		const go = async ( page, url ) => {
			await page.bringToFront();
			await page.goto( secure( url ), { waitUntil: 'networkidle0' } );
		};
		const editorSpan = () => admin.$eval( builder, ( root ) => root.logicalFormsBuilder.getSubmitSettings().button_span );
		const choose = async ( width ) => {
			await admin.bringToFront();
			await admin.select( widthControl, width );
		};
		const save = async () => {
			await admin.bringToFront();
			const response = admin.waitForResponse( ( result ) =>
				result.request().method() === 'PUT' && result.url().includes( '/logical-forms/v1/forms/' )
			);
			await admin.click( '[data-builder-save]' );
			const result = await response;
			assert.ok( result.ok(), 'Builder Save should succeed: ' + await result.text() );
			await admin.waitForSelector( '[data-builder-save-state][data-save-state="saved"]:not([hidden])' );
		};
		const visitFinalPage = async () => {
			await go( front, fixture.url );
			await front.click( next );
			await front.waitForSelector( submit, { visible: true } );
			return geometry( front );
		};
		const fills = ( box ) => Math.abs( box.width - box.containerWidth ) < 2;

		await admin.setViewport( { width: 1440, height: 950 } );
		await front.setViewport( { width: 1440, height: 950 } );
		await preview.setViewport( { width: 1440, height: 950 } );
		await admin.setCookie( ...fixture.cookies );
		await go( admin, editor );
		await admin.$eval( builder, async ( root ) => {
			const api = root.logicalFormsBuilder;
			await api.addField( 'text' );
			api.selectSubmit();
		} );
		await admin.waitForSelector( widthControl );
		check( await admin.$eval( widthControl, ( control ) =>
			control.value === '0' && [...control.options].map( ( option ) => option.text ).join( ',' ) === 'Auto,Full width'
		) && ! await admin.$( '[data-builder-submit] [data-resize]' ), 'Submit starts at Auto and offers Full width without a resize handle' );
		await save();
		await go( front, fixture.url );
		const singleAuto = await geometry( front );
		check( singleAuto.width < singleAuto.containerWidth / 2 && singleAuto.lines === 1, 'Single-page Auto fits the label on the public form' );

		await choose( '12' );
		check( 12 === await editorSpan(), 'Full width changes the builder draft to a native integer' );
		await save();
		await go( front, fixture.url );
		check( fills( await geometry( front ) ), 'Single-page Full width fills the public form' );
		const previewUrl = await admin.$eval( '.logical-forms-form-header-preview', ( link ) => link.href );
		await go( preview, previewUrl );
		check( fills( await geometry( preview ) ), 'Single-page Full width also fills the saved Preview' );

		await admin.bringToFront();
		await admin.$eval( builder, async ( root ) => {
			const api = root.logicalFormsBuilder;
			await api.addField( 'page_break' );
			await api.addField( 'text' );
		} );
		await save();
		await go( admin, editor );
		await admin.click( '[data-builder-submit-select]' );
		check( await admin.$eval( widthControl, ( control ) =>
			control.value === '12' && control.options.length === 2
		), 'Reopening preserves Full width and the two supported options' );
		const full = await visitFinalPage();
		check( fills( full ) && full.previousAbove && full.lines === 1, 'Multipage Full width wraps below Previous and keeps the label readable' );
		await front.setViewport( { width: 390, height: 900 } );
		const narrow = await geometry( front );
		check( fills( narrow ) && narrow.previousAbove, 'Multipage Full width fits a narrow viewport' );
		await front.setViewport( { width: 1440, height: 950 } );
		await front.setJavaScriptEnabled( false );
		await go( front, fixture.url );
		await Promise.all( [ front.waitForNavigation( { waitUntil: 'networkidle0' } ), front.click( next ) ] );
		check( fills( await geometry( front ) ), 'Multipage Full width works after native navigation with JavaScript disabled' );
		await front.setJavaScriptEnabled( true );

		await choose( '0' );
		await save();
		const restored = await visitFinalPage();
		check( restored.width === singleAuto.width && restored.previous && ! restored.previousAbove && restored.lines === 1,
			'Returning to Auto restores natural width beside Previous' );
	} finally {
		await browser.close();
	}

	console.log( checks + ' Submit width browser checks passed.' );
}

run().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
