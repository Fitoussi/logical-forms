/** Exercise local page navigation, validation, builder editing and native POSTs. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/multi-page/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record observable acceptance evidence. */
function check( valid, label ) {
	if ( ! valid ) throw new Error( label );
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
		const requests = [];
		page.on( 'dialog', async ( dialog ) => {
			await dialog.accept();
		} );
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/wp-json/' ) )
				requests.push( request.url() );
		} );
		await page.setViewport( { width: 1400, height: 1000 } );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		await page.waitForFunction(
			() =>
				!! document.querySelector( '[data-pagination]' )
					?.logicalFormsPages
		);
		const root = '.logical-forms[data-pagination]';
		/** Read instance-scoped navigation state. */
		const state = () =>
			page.$eval( root, ( form ) => ( {
				current: form.logicalFormsPages.getCurrentPage(),
				eligible: form.logicalFormsPages.getEligiblePages(),
			} ) );
		/** Edit a real native input and dispatch the same event as a visitor. */
		const value = async ( selector, text ) =>
			page.$eval(
				selector,
				( input, next ) => {
					input.value = next;
					input.dispatchEvent(
						new Event( 'input', { bubbles: true } )
					);
					input.dispatchEvent(
						new Event( 'change', { bubbles: true } )
					);
				},
				text
			);
		const field = ( id ) =>
			root + ' [name="logical_forms[fields][' + id + ']"]';
		await page.click( '[data-logical-page="0"] [data-page-next]' );
		check(
			( await state() ).current === 0,
			'Next validates the current page before advancing'
		);
		check(
			await page.$eval(
				'[data-logical-page="' + fixture.breaks[ 0 ] + '"]',
				( node ) =>
					node.hidden &&
					! node.querySelector( '[aria-invalid="true"]' )
			),
			'Untouched later-page required errors remain quiet'
		);
		await value( field( 1 ), 'yes' );
		await page.$eval( field( 2 ), ( input ) => {
			window.originalEmail = input;
		} );
		await page.click( '[data-logical-page="0"] [data-page-next]' );
		check(
			( await state() ).current === fixture.breaks[ 0 ],
			'Next shows the eligible following page locally'
		);
		await value( field( 2 ), 'person@example.com' );
		await value( '[data-email-confirmation]', 'different@example.com' );
		await page.click(
			'[data-logical-page="' + fixture.breaks[ 0 ] + '"] [data-page-next]'
		);
		check(
			( await state() ).current === fixture.breaks[ 0 ],
			'Scoped Next validation includes email confirmation'
		);
		await value( '[data-email-confirmation]', 'person@example.com' );
		await value(
			'[data-temporal-type=date] [data-temporal-part=day]',
			'31'
		);
		await value(
			'[data-temporal-type=date] [data-temporal-part=month]',
			'2'
		);
		await value(
			'[data-temporal-type=date] [data-temporal-part=year]',
			'2028'
		);
		await page.click(
			'[data-logical-page="' + fixture.breaks[ 0 ] + '"] [data-page-next]'
		);
		check(
			( await state() ).current === fixture.breaks[ 0 ],
			'Next validates combined Date components'
		);
		await value(
			'[data-temporal-type=date] [data-temporal-part=day]',
			'29'
		);
		await value(
			'[data-temporal-type=time] [data-temporal-part=hour]',
			'13'
		);
		await page.click(
			'[data-logical-page="' + fixture.breaks[ 0 ] + '"] [data-page-next]'
		);
		check(
			( await state() ).current === fixture.breaks[ 0 ],
			'Next rejects an incomplete Time without clearing its inputs'
		);
		await value(
			'[data-temporal-type=time] [data-temporal-part=minute]',
			'30'
		);
		await page.click(
			'[data-logical-page="' + fixture.breaks[ 0 ] + '"] [data-page-next]'
		);
		check(
			( await state() ).current === fixture.breaks[ 1 ],
			'Valid temporal components advance to the final page'
		);
		check(
			await page.$eval(
				field( 2 ),
				( input ) =>
					input === window.originalEmail &&
					! input.disabled &&
					input.value === 'person@example.com'
			),
			'Navigation retains real control identity, enabled state and values'
		);
		check(
			await page.$eval(
				'[data-logical-page="' +
					fixture.breaks[ 1 ] +
					'"] button[type=submit]',
				( button ) => ! button.closest( '[hidden]' )
			),
			'Existing Submit node appears only on the last eligible page'
		);
		await value( field( 5 ), 'finish' );
		await value( field( 7 ), 'child value' );
		await page.$eval( field( 2 ), ( input ) => {
			input.value = 'bad';
		} );
		await page.click( 'button[type=submit]' );
		check(
			( await state() ).current === fixture.breaks[ 0 ],
			'Final validation reveals the earliest invalid offscreen page'
		);
		await value( field( 2 ), 'person@example.com' );
		await page.click(
			'[data-logical-page="' +
				fixture.breaks[ 0 ] +
				'"] [data-page-previous]'
		);
		await value( field( 1 ), 'no' );
		check(
			( await state() ).eligible.join() ===
				[ 0, fixture.breaks[ 1 ] ].join(),
			'Conditional page exclusion updates the eligible progress count'
		);
		check(
			await page.$eval(
				field( 2 ),
				( input ) => input.disabled && input.value === ''
			),
			'Conditional exclusion clears and disables controls separately from navigation'
		);
		await page.click( '[data-logical-page="0"] [data-page-next]' );
		check(
			( await state() ).current === fixture.breaks[ 1 ],
			'Navigation skips conditionally excluded pages'
		);
		check(
			requests.length === 0,
			'No REST request or entry write occurs during navigation'
		);
		await page.screenshot( { path: directory + 'frontend.png' } );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[type=submit]' ),
		] );
		check(
			!! ( await page.$( '.logical-forms-confirmation' ) ),
			'JS multi-page final submission receives the normal confirmation'
		);

		// A server validation failure must reopen its page when scripts are restored.
		await page.setJavaScriptEnabled( false );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		check(
			await page.$$eval(
				'[data-logical-page]',
				( nodes ) =>
					nodes.length === 3 &&
					nodes.every( ( node ) => ! node.hidden )
			),
			'No-JS fallback renders all pages and all real controls'
		);
		await page.type( field( 1 ), 'yes' );
		await page.type( field( 5 ), 'no-js value' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[type=submit]' ),
		] );
		check(
			!! ( await page.$( '.logical-forms-errors' ) ),
			'No-JS submission receives PHP required-field validation'
		);
		await page.setJavaScriptEnabled( true );
		// Restore the inline configuration skipped while JavaScript was disabled.
		const configuration = await page.$eval(
			'#logical-forms-frontend-js-extra',
			( script ) => script.textContent
		);
		await page.addScriptTag( { content: configuration } );
		await page.addScriptTag( {
			url: 'https://gmwdev.local/wp-includes/js/jquery/jquery.min.js',
		} );
		await page.addScriptTag( {
			url: 'https://gmwdev.local/wp-content/plugins/logical-forms/build/js/frontend.min.js',
		} );
		await page.addScriptTag( {
			url: 'https://gmwdev.local/wp-content/plugins/logical-forms/build/js/conditional-logic.min.js',
		} );
		check(
			( await state() ).current === fixture.breaks[ 0 ],
			'PHP validation feedback reopens the failing page on enhancement'
		);
		await page.setJavaScriptEnabled( false );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		await page.type( field( 1 ), 'no' );
		await page.type( field( 5 ), 'no-js accepted' );
		await page.type( field( 7 ), 'no-js child' );
		await Promise.all( [
			page.waitForNavigation( { waitUntil: 'networkidle0' } ),
			page.click( 'button[type=submit]' ),
		] );
		check(
			!! ( await page.$( '.logical-forms-confirmation' ) ),
			'No-JS final submission applies page conditions and saves normally'
		);

		await page.setJavaScriptEnabled( true );
		await page.setCookie( ...fixture.cookies );
		await page.goto(
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.form_id,
			{ waitUntil: 'networkidle0' }
		);
		await page.waitForSelector( '[data-drag-mounted=true]' );
		/** Invoke the documented builder interface. */
		const command = ( method, ...args ) =>
			page.$eval(
				'[data-drag-prototype]',
				async ( node, call ) => {
					const result = await node.logicalFormsBuilder[
						call.method
					]( ...call.args );
					await node.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ method, args }
			);
		check(
			!! ( await page.$( '[data-builder-pagination-select]' ) ),
			'Multi-page builder has a fixed first-page settings header'
		);
		const original = await command( 'getForm' );
		const count = Object.keys( original.definition.fields ).length;
		check(
			await command( 'removeField', fixture.breaks[ 0 ] ),
			'Builder removes a Page Break through the existing delete command'
		);
		check(
			Object.keys( ( await command( 'getForm' ) ).definition.fields )
				.length ===
				count - 1,
			'Builder deletion preserves all fields following the boundary'
		);
		await page.click( '[data-drag-undo]' );
		await page.waitForFunction(
			( id ) => document.querySelector( '[data-drag-key="' + id + '"]' ),
			{},
			fixture.breaks[ 0 ]
		);
		check(
			Object.keys( ( await command( 'getForm' ) ).definition.fields )
				.length === count,
			'Undo restores the Page Break without replacing its surrounding fields'
		);
		check(
			! ( await command( 'moveField', fixture.breaks[ 0 ], {
				kind: 'row',
				group: '6',
				before: null,
			} ) ),
			'Builder blocks Page Break placement inside a Section'
		);
		await page.click( '[data-builder-pagination-select]' );
		await value(
			'[data-builder-options] [data-pagination-setting=first_page_title]',
			'Introduction'
		);
		check(
			( await command( 'getForm' ) ).definition.settings.pagination
				.first_page_title === 'Introduction',
			'First-page settings update the local form draft'
		);
		await Promise.all( [
			page.waitForResponse(
				( response ) =>
					response.request().method() === 'PUT' &&
					response.url().includes( '/forms/' )
			),
			page.click( '[data-builder-save]' ),
		] );
		await page.waitForFunction(
			() => ! document.querySelector( '[data-builder-save]' ).disabled
		);
		await command( 'selectField', fixture.breaks[ 0 ] );
		check(
			!! ( await page.$(
				'[data-builder-options] [data-setting-key=next_label]'
			) ),
			'Page Break exposes following-page navigation overrides'
		);
		await page.screenshot( { path: directory + 'builder.png' } );
		await page.goto(
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.form_id +
				'&view=settings&section=pagination',
			{ waitUntil: 'networkidle0' }
		);
		check(
			! ( await page.$( '[data-pagination-setting]' ) ),
			'Settings has no duplicate pagination editor'
		);
		await page.goto(
			'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' +
				fixture.form_id,
			{ waitUntil: 'networkidle0' }
		);
		await page.click( '[data-builder-pagination-select]' );
		check(
			await page.$eval(
				'[data-pagination-setting=first_page_title]',
				( input ) => input.value === 'Introduction'
			),
			'Builder Save persists the shared pagination block'
		);
		await page.select( '[data-pagination-setting=progress]', 'bar' );
		await Promise.all( [
			page.waitForResponse(
				( response ) =>
					response.request().method() === 'PUT' &&
					response.url().includes( '/forms/' )
			),
			page.click( '[data-builder-save]' ),
		] );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.click( '[data-builder-pagination-select]' );
		check(
			await page.$eval(
				'[data-pagination-setting=progress]',
				( input ) => input.value === 'bar'
			),
			'Builder pagination Save retains the chosen progress type'
		);
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		check(
			!! ( await page.$( '[data-page-progress] progress' ) ),
			'Saved Bar progress renders on the public form'
		);
		await value( field( 1 ), 'no' );
		check(
			await page.$eval(
				root,
				( form, last ) => {
					const remove = form.logicalFormsConditions.addFilter(
						'field_visibility',
						( visible, field, context ) =>
							context.fieldId === last ? false : visible
					);
					form.logicalFormsConditions.refresh();
					const result =
						form.logicalFormsPages.getEligiblePages().join() ===
							'0' &&
						! form
							.querySelector( 'button[type=submit]' )
							.closest( '[hidden]' );
					remove();
					form.logicalFormsConditions.refresh();
					return result;
				},
				fixture.breaks[ 1 ]
			),
			'Skipping the last page relocates Submit to the last remaining eligible page'
		);
		check(
			await page.$eval( root, ( form ) => {
				form.addEventListener(
					'logicalforms:page.beforeChange',
					( event ) => event.preventDefault(),
					{ once: true }
				);
				return (
					! form.logicalFormsPages.next() &&
					form.logicalFormsPages.getCurrentPage() === 0
				);
			} ),
			'Cancelable page navigation hooks prevent a page change'
		);
		check(
			await page.$eval(
				root,
				( form, last ) =>
					form.logicalFormsPages.getFieldPage( 7 ) === last &&
					form.logicalFormsPages.getPages().length === 3,
				fixture.breaks[ 1 ]
			),
			'Public browser API exposes pages and Section descendant membership'
		);
		await page.setViewport( { width: 390, height: 800 } );
		check(
			await page.$eval(
				'.logical-forms[data-pagination]',
				( form ) => form.scrollWidth <= form.clientWidth + 1
			),
			'Pagination controls fit the narrow form without horizontal overflow'
		);
		await page.goto( fixture.repeat_url, { waitUntil: 'networkidle0' } );
		check(
			await page.$$eval( root, ( forms ) => {
				const input = forms[ 1 ].querySelector(
					'[name="logical_forms[fields][1]"]'
				);
				input.value = 'no';
				input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
				forms[ 1 ].logicalFormsPages.next();
				return (
					forms.length === 2 &&
					forms[ 0 ].logicalFormsPages.getCurrentPage() === 0 &&
					forms[ 1 ].logicalFormsPages.getCurrentPage() !== 0
				);
			} ),
			'Repeated copies of a form keep page state and value lookups independent'
		);
		check(
			! errors.length,
			'No browser runtime errors: ' + errors.join( '; ' )
		);
		fs.writeFileSync(
			directory + 'browser-checks.json',
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
