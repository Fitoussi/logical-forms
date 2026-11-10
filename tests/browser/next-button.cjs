/** Exercise Next gates without changing page applicability or entry validation. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/next-button/';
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
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.setViewport( { width: 1400, height: 1000 } );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		await page.waitForFunction(
			() =>
				!! document.querySelector( '[data-pagination]' )
					?.logicalFormsConditions
		);
		const root = '[data-pagination]';

		/** Edit one original native control in this form. */
		async function value( id, next ) {
			await page.$eval(
				`[name="logical_forms[fields][${ id }]"]`,
				( control, text ) => {
					control.value = text;
					control.dispatchEvent(
						new Event( 'input', { bubbles: true } )
					);
				},
				next
			);
		}

		/** Read page and control state through the public instance API. */
		async function state() {
			return page.$eval( root, ( form ) => {
				const api = form.logicalFormsPages;
				const current = form.querySelector(
					`[data-logical-page="${ api.getCurrentPage() }"]`
				);
				return {
					id: api.getCurrentPage(),
					eligible: api.getEligiblePages(),
					next: ! current.querySelector( '[data-page-next]' ).hidden,
					previous: ! current.querySelector( '[data-page-previous]' )
						.hidden,
					canAdvance: api.canAdvance(),
				};
			} );
		}

		check(
			! ( await state() ).next && ( await state() ).eligible.length === 3,
			'First-page Next hides while all three pages remain eligible'
		);
		await value( 1, 'no' );
		await value( 2, 'A' );
		await value( 3, 'block' );
		await value( 4, 'B' );
		await value( 5, 'C' );
		check(
			await page.$eval(
				root,
				( form ) =>
					! form.logicalFormsPages.next() &&
					! form.logicalFormsPages.goTo(
						form.logicalFormsPages.getEligiblePages().at( -1 )
					)
			),
			'Next and forward goTo respect a blocked gate'
		);
		check(
			await page.$eval(
				'[name="logical_forms[fields][3]"]',
				( input ) => ! input.disabled && input.value === 'block'
			),
			'Blocking Next does not clear or disable another page’s control'
		);
		await value( 1, 'yes' );
		check(
			( await state() ).next,
			'Current-page typing reveals Next immediately'
		);
		await value( 2, '' );
		check(
			await page.$eval(
				root,
				( form ) => ! form.logicalFormsPages.next()
			),
			'An allowed Next still validates Required fields'
		);
		await value( 2, 'A' );
		await page.$eval( root, ( form ) => form.logicalFormsPages.next() );
		check(
			( await state() ).id === fixture.breaks[ 0 ] &&
				! ( await state() ).next &&
				( await state() ).previous,
			'Second-page Hide rule blocks Next while retaining Previous'
		);
		await page.$eval( root, ( form ) => form.logicalFormsPages.previous() );
		check(
			( await state() ).id === 0,
			'Previous works while Next is blocked'
		);
		await page.$eval( root, ( form ) => form.logicalFormsPages.next() );
		await value( 3, 'allow' );
		check(
			( await state() ).next,
			'A Hide rule reveals Next when it no longer matches'
		);
		await page.$eval( root, ( form ) => form.logicalFormsPages.next() );
		check(
			( await state() ).id === fixture.breaks[ 1 ] &&
				! ( await state() ).next,
			'The last page keeps Submit instead of Next'
		);
		await value( 1, 'no' );
		await value( 3, 'block' );
		check(
			( await state() ).eligible.length === 3,
			'Changing gates does not skip or exclude pages'
		);
		await page.$eval( root, ( form ) => form.logicalFormsPages.previous() );
		check(
			( await state() ).previous && ! ( await state() ).next,
			'Backward navigation remains available after a gate changes'
		);
		await page.$eval( root, ( form ) => form.reset() );
		check(
			( await state() ).id === 0 && ! ( await state() ).next,
			'Reset restores the first page and its gate'
		);

		await page.setCookie( ...fixture.cookies );
		const admin = `https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`;
		await page.goto( admin, { waitUntil: 'networkidle0' } );
		await page.click( '[data-builder-pagination-select]' );
		const nextEditor = '[data-condition-target="next"]';
		check(
			! ( await page.$( nextEditor ) ),
			'The fixed Pagination header has no redundant first-page Next setting'
		);
		await page.click( `[data-drag-key="${ fixture.breaks[ 0 ] }"]` );
		check(
			await page.$$eval(
				'.logical-forms-builder-options [data-condition-manage]',
				( nodes ) => nodes.length === 2
			),
			'Page Break shows separate page and Next-button triggers'
		);
		await page.click( `${ nextEditor } [data-condition-manage]` );
		check(
			await page.$$eval(
				`${ nextEditor } .logical-forms-condition-source option`,
				( nodes ) =>
					nodes.every(
						( node ) =>
							! node.textContent.includes( '#3' ) &&
							! node.textContent.includes( '#5' )
					)
			),
			'First boundary picker excludes fields on all following pages'
		);
		await page.click( `${ nextEditor } [data-condition-done]` );
		await page.click( `[data-drag-key="${ fixture.breaks[ 1 ] }"]` );
		await page.click( `${ nextEditor } [data-condition-manage]` );
		const ruleValue = `${ nextEditor } [data-condition-row="0"] [data-condition-key="value"]`;
		await page.$eval( ruleValue, ( input ) => {
			input.value = 'stop';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await page.click( `${ nextEditor } [data-condition-done]` );
		await page.click( '[data-drag-undo]' );
		check(
			await page.$eval(
				'[data-setting-key="next_button_logic"]',
				( input ) =>
					JSON.parse( input.value ).rules[ 0 ].value === 'block'
			),
			'Undo restores the independent navigation rule'
		);
		await page.click( `${ nextEditor } [data-condition-manage]` );
		await page.$eval( ruleValue, ( input ) => {
			input.value = 'stop';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await page.click( `${ nextEditor } [data-condition-done]` );
		await page.click( '[data-builder-save]' );
		await page.waitForFunction(
			() =>
				document.querySelector( '[data-builder-save-state]' )
					?.textContent === 'Changes saved'
		);
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.click( `[data-drag-key="${ fixture.breaks[ 1 ] }"]` );
		check(
			await page.$eval(
				'[data-setting-key="next_button_logic"]',
				( input ) =>
					JSON.parse( input.value ).rules[ 0 ].value === 'stop'
			),
			'Builder Save and reload preserve the Next rule'
		);
		await page.screenshot( { path: directory + 'builder.png' } );
		await page.goto( admin + '&view=settings&section=pagination', {
			waitUntil: 'networkidle0',
		} );
		check(
			! ( await page.$( '[data-pagination-setting]' ) ),
			'Settings does not duplicate the builder pagination editor'
		);
		await page.goto( admin, { waitUntil: 'networkidle0' } );
		await page.click( '[data-builder-pagination-select]' );
		await page.select( '[data-pagination-setting="progress"]', 'bar' );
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
				'[data-pagination-setting="progress"]',
				( input ) => input.value === 'bar'
			),
			'Builder pagination Save retains shared progress settings'
		);
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		check(
			! ( await state() ).next,
			'Pagination Save preserves the first Page Break Next rule'
		);
		check(
			errors.length === 0,
			'Runtime and editor have no browser exceptions'
		);

		const native = await browser.newPage();
		await native.setJavaScriptEnabled( false );
		await native.goto( fixture.url, { waitUntil: 'networkidle0' } );
		for ( const [ id, text ] of [
			[ 1, 'no' ],
			[ 2, 'A' ],
			[ 3, 'stop' ],
			[ 4, 'B' ],
			[ 5, 'C' ],
		] ) {
			await native.$eval(
				`[name="logical_forms[fields][${ id }]"]`,
				( input, value ) => {
					input.value = value;
				},
				text
			);
		}
		check(
			await native.$$eval( '[data-logical-page]', ( pages ) =>
				pages.every( ( item ) => ! item.hidden )
			),
			'No-JS retains the complete long form'
		);
		await Promise.all( [
			native.waitForNavigation( { waitUntil: 'networkidle0' } ),
			native.click( 'button[type="submit"]' ),
		] );
		check(
			( await native.content() ).includes(
				'Your submission has been received'
			),
			'No-JS final submission still uses ordinary PHP acceptance'
		);
		fs.writeFileSync(
			directory + 'browser.json',
			JSON.stringify( checks, null, 2 )
		);
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
