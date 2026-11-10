/** Verify pagination has one builder editor while General saves preserve it. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse(
	fs.readFileSync( '.cache/navigation/fixture.json' )
);
const checks = [];

/** Record observable acceptance without logging credentials. */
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
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.setCookie( ...fixture.cookies );
		const admin =
			'http://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
			fixture.forms.ajax;
		await page.goto( admin, { waitUntil: 'networkidle0' } );
		await page.waitForSelector( '[data-drag-mounted=true]' );

		/** Read the current draft through the existing public builder API. */
		const draft = () =>
			page.$eval( '[data-form-builder]', ( root ) =>
				root.logicalFormsBuilder.getForm()
			);

		/** Wait for the guarded form PUT to finish before leaving the editor. */
		async function save() {
			await Promise.all( [
				page.waitForResponse(
					( response ) =>
						response.request().method() === 'PUT' &&
						response.url().includes( '/forms/' ) &&
						response.ok()
				),
				page.click( '[data-builder-save]' ),
			] );
			await page.$eval( '[data-form-builder]', ( root ) =>
				root.logicalFormsBuilder.whenIdle()
			);
		}

		const original = await draft();
		await page.click( '[data-builder-pagination-select]' );
		check(
			await page.$$eval(
				'[data-builder-options] [data-pagination-setting]',
				( controls ) => controls.length === 6
			),
			'Builder header retains all six PHP-rendered pagination controls'
		);
		await page.$eval(
			'[data-pagination-setting=first_page_title]',
			( control ) => {
				control.value = 'Temporary title';
				control.dispatchEvent(
					new Event( 'input', { bubbles: true } )
				);
			}
		);
		check(
			( await draft() ).definition.settings.pagination
				.first_page_title === 'Temporary title',
			'Pagination edits update the builder draft locally'
		);
		await page.click( '[data-drag-undo]' );
		check(
			( await draft() ).definition.settings.pagination
				.first_page_title ===
				original.definition.settings.pagination.first_page_title,
			'Undo restores the previous pagination value'
		);
		await page.click( '[data-builder-pagination-select]' );
		const expected = {
			first_page_title: 'Overview',
			progress: 'bar',
			show_page_titles: false,
			next_label: 'Continue',
			previous_label: 'Back',
			button_alignment: 'center',
		};
		await page.evaluate( ( values ) => {
			for ( const [ key, value ] of Object.entries( values ) ) {
				const control = document.querySelector(
					'[data-builder-options] [data-pagination-setting="' +
						key +
						'"]'
				);
				if ( control.type === 'checkbox' ) control.checked = value;
				else control.value = value;
				control.dispatchEvent(
					new Event( 'input', { bubbles: true } )
				);
				control.dispatchEvent(
					new Event( 'change', { bubbles: true } )
				);
			}
		}, expected );
		await save();
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.waitForSelector( '[data-drag-mounted=true]' );
		const saved = await draft();
		check(
			JSON.stringify( saved.definition.settings.pagination ) ===
				JSON.stringify( expected ),
			'Builder Save/reload preserves every pagination value in form settings'
		);
		check(
			JSON.stringify( saved.definition.fields ) ===
				JSON.stringify( original.definition.fields ) &&
				JSON.stringify( saved.definition.layout ) ===
					JSON.stringify( original.definition.layout ) &&
				JSON.stringify( saved.definition.actions ) ===
					JSON.stringify( original.definition.actions ),
			'Pagination Save preserves fields, layout and Actions'
		);
		for ( const section of [
			'',
			'confirmations',
			'notifications',
			'pagination',
		] ) {
			await page.goto(
				admin +
					'&view=settings' +
					( section ? '&section=' + section : '' ),
				{ waitUntil: 'networkidle0' }
			);
			check(
				( await page.$$eval(
					'.logical-forms-general-sidebar a',
					( links ) =>
						links.length === 3 &&
						links.every(
							( link ) =>
								! link.href.includes( 'section=pagination' )
						)
				) ) && ! ( await page.$( '[data-pagination-setting]' ) ),
				'Settings ' +
					( section || 'general' ) +
					' has no pagination menu item or duplicate editor'
			);
		}
		check(
			await page.$eval(
				'.logical-forms-general-main h1',
				( title ) => title.textContent === 'General settings'
			),
			'The removed section query no longer opens a Pagination page'
		);
		await page.$eval( '[name="settings[description]"]', ( control ) => {
			control.value = 'General settings preservation test';
			control.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( '.logical-forms-general-save' ),
		] );
		check(
			await page.$eval(
				'[name="settings[description]"]',
				( control ) =>
					control.value === 'General settings preservation test'
			),
			'General Settings still saves normally'
		);
		await page.goto( admin, { waitUntil: 'networkidle0' } );
		await page.waitForSelector( '[data-drag-mounted=true]' );
		check(
			JSON.stringify(
				( await draft() ).definition.settings.pagination
			) === JSON.stringify( expected ),
			'A General Settings save leaves the builder pagination block unchanged'
		);
		await page.goto( fixture.urls.ajax, { waitUntil: 'networkidle0' } );
		check(
			( await page.$eval(
				'[data-page-progress] progress',
				( progress ) => progress.max === 3
			) ) &&
				( await page.$eval(
					'[data-page-next]',
					( button ) => button.textContent.trim() === 'Continue'
				) ),
			'Frontend still uses the saved progress and navigation values'
		);
		check(
			errors.length === 0,
			'Builder and settings have no browser exceptions'
		);
		fs.writeFileSync(
			'.cache/pagination-editor/browser.json',
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exit( 1 );
} );
