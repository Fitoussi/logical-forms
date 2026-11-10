/** Single-page, authenticated and failed-network acceptance on owned fixtures. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse(
	fs.readFileSync( '.cache/navigation/fixture.json' )
);
const checks = [];

/** Record a verified observable behavior. */
function check( value, label ) {
	assert.ok( value, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath:
			'/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const page = await browser.newPage();
		await page.goto( fixture.urls.single, { waitUntil: 'networkidle0' } );
		check(
			await page.evaluate( async () => {
				const form = document.querySelector( 'form.logical-forms' );
				await form.logicalFormsSubmission.request( 'submit' );
				return (
					!! form.querySelector( '.logical-forms-errors' ) &&
					! form.logicalFormsPages
				);
			} ),
			'Single-page AJAX uses the same PHP validation without pagination'
		);
		await page.click( '[data-error-target]' );
		check(
			await page.evaluate(
				() => document.activeElement.name === 'logical_forms[fields][1]'
			),
			'Single-page error target focuses its control without resubmitting'
		);
		await page.type( '[name="logical_forms[fields][1]"]', 'Single AJAX' );
		await page.click( 'button[value="submit"]' );
		await page.waitForSelector( '.logical-forms-confirmation' );
		check( true, 'Single-page AJAX accepts valid input' );
		await page.setJavaScriptEnabled( false );
		await page.goto( fixture.urls.single, { waitUntil: 'networkidle0' } );
		await page.type( '[name="logical_forms[fields][1]"]', 'Single native' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[value="submit"]' ),
		] );
		check(
			!! ( await page.$( '.logical-forms-confirmation' ) ),
			'Single-page AJAX setting retains native no-JS fallback'
		);
		await page.setJavaScriptEnabled( true );
		await page.goto( fixture.urls.ajax, { waitUntil: 'networkidle0' } );
		await page.type( '[name="logical_forms[fields][1]"]', 'Network retry' );
		await page.setRequestInterception( true );
		let aborted = false;
		page.on( 'request', ( request ) => {
			if ( ! aborted && request.url().includes( '/submissions' ) ) {
				aborted = true;
				request.abort();
			} else request.continue();
		} );
		check(
			await page.evaluate( async () => {
				const form = document.querySelector( 'form.logical-forms' );
				const attempt = form.querySelector(
					'[name="logical_forms[attempt]"]'
				).value;
				await form.logicalFormsPages.next();
				const retained =
					attempt ===
					form.querySelector( '[name="logical_forms[attempt]"]' )
						.value;
				return (
					retained &&
					form.logicalFormsPages.getCurrentPage() === 0 &&
					! form.hasAttribute( 'aria-busy' ) &&
					! form.querySelector( '[data-page-next]' ).disabled &&
					!! form.querySelector( '.logical-forms-errors' )
				);
			} ),
			'Network failure keeps values/attempt/page and restores navigation controls'
		);
		check(
			await page.evaluate( async () =>
				document
					.querySelector( 'form.logical-forms' )
					.logicalFormsPages.next()
			),
			'Retry after network failure advances safely'
		);
		page.removeAllListeners( 'request' );
		await page.setRequestInterception( false );
		await page.setCookie( ...fixture.cookies );
		await page.goto( fixture.urls.ajax, { waitUntil: 'networkidle0' } );
		check(
			await page.evaluate( () => !! window.logicalFormsSubmission.nonce ),
			'Logged-in frontend localizes its WordPress REST nonce'
		);
		await page.type(
			'[name="logical_forms[fields][1]"]',
			'Authenticated navigation'
		);
		check(
			await page.evaluate( async () =>
				document
					.querySelector( 'form.logical-forms' )
					.logicalFormsPages.next()
			),
			'Logged-in AJAX preserves actor/session binding through the REST nonce'
		);
		check(
			await page.evaluate( () => {
				const form = document.querySelector( 'form.logical-forms' );
				const trigger = document.createElement( 'button' );
				trigger.type = 'submit';
				trigger.dataset.errorField = '3';
				trigger.dataset.errorTarget = 'missing-compound-base';
				const wrapper = document.createElement( 'div' );
				wrapper.className = 'logical-forms-errors';
				wrapper.append( trigger );
				form.querySelector( '[data-submission-feedback]' ).append(
					wrapper
				);
				trigger.click();
				return (
					document.activeElement.closest( '[data-field-id]' )?.dataset
						.fieldId === '3'
				);
			} ),
			'Compound/scalar presentations without a base control ID focus their first real input'
		);
		check(
			await page.evaluate( () => {
				const form = document.querySelector( 'form.logical-forms' );
				const summary = document.createElement( 'div' );
				summary.className = 'logical-forms-errors';
				const group = document.createElement( 'div' );
				group.dataset.errorPage = '3';
				summary.append( group );
				form.querySelector( '[data-submission-feedback]' ).append(
					summary
				);
				const field = form.querySelector( '[data-field-id="6"]' );
				field.hidden = true;
				form.logicalFormsPages.refresh();
				const hidden = group.hidden && summary.hidden;
				field.hidden = false;
				form.logicalFormsPages.refresh();
				return hidden && ! group.hidden && ! summary.hidden;
			} ),
			'Error-page feedback follows conditional eligibility without losing other feedback'
		);
		await page.goto( fixture.urls.js, { waitUntil: 'networkidle0' } );
		const local = await page.evaluate( async () => {
			const form = document.querySelector( 'form.logical-forms' );
			const pages = form.logicalFormsPages;
			for ( const [ name, value ] of Object.entries( {
				'logical_forms[fields][1]': 'Local API',
				'logical_forms[fields][2]': 'qa@example.com',
				'logical_forms[confirmations][2]': 'qa@example.com',
				'logical_forms[fields][3]': '2026-11-01',
			} ) )
				form.elements.namedItem( name ).value = value;
			const forward = await pages.goTo( 8 );
			const reached = pages.getCurrentPage();
			const backward = await pages.goTo( 0 );
			form.addEventListener(
				'logicalforms:page.beforeChange',
				( event ) => event.preventDefault(),
				{ once: true }
			);
			const vetoed =
				! ( await pages.next() ) && pages.getCurrentPage() === 0;
			return { forward, reached, backward, vetoed };
		} );
		check(
			local.forward && local.reached === 8 && local.backward,
			'JS navigation API validates intervening pages and supports local backward movement'
		);
		check(
			local.vetoed,
			'JS navigation preserves the cancelable page lifecycle'
		);
		await page.goto(
			'http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.forms.js +
				'&view=settings',
			{ waitUntil: 'networkidle0' }
		);
		const selector = '[name="settings[submission_method]"]';
		check(
			await page.$eval(
				selector,
				( select ) =>
					select.value === 'js' &&
					Array.from( select.options )
						.map( ( option ) => option.value )
						.join() === 'ajax,reload,js'
			),
			'General Settings exposes all three modes and reads the saved JS option'
		);
		for ( const mode of [ 'ajax', 'js' ] ) {
			await page.select( selector, mode );
			await Promise.all( [
				page.waitForNavigation( { waitUntil: 'networkidle0' } ),
				page.click( '.logical-forms-general-save' ),
			] );
			check(
				await page.$eval(
					selector,
					( select, mode ) => select.value === mode,
					mode
				),
				'General Settings saves and reopens ' +
					mode +
					' through its guarded handler'
			);
		}
		fs.writeFileSync(
			'.cache/navigation/extra-results.json',
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
