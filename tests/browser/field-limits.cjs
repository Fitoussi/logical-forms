/** Exercise generic limits and automatic final-page CAPTCHA placement in the real builder. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/field-limits/fixture.json' ) );
const checks = [];
const errors = [];

/** Stop on a visible behavior mismatch. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Open one test-owned builder and wait for its normal public extension API. */
async function open( page, name ) {
	await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms[ name ], { waitUntil: 'networkidle0' } );
	await page.waitForFunction( () => !! document.querySelector( '[data-form-builder]' )?.logicalFormsBuilder );
}

( async () => {
	fs.mkdirSync( 'artifacts/field-limits', { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true, ignoreHTTPSErrors: true, args: [ '--no-sandbox' ],
	} );
	try {
		const context = await browser.createIncognitoBrowserContext();
		const page = await context.newPage();
		await page.setCookie( ...fixture.cookies );
		await page.setViewport( { width: 1440, height: 1000 } );
		page.on( 'pageerror', error => errors.push( error.message ) );
		page.on( 'dialog', dialog => dialog.accept() );
		let allocations = 0;
		page.on( 'request', request => {
			if ( request.method() === 'POST' && request.url().includes( '/builder/fields' ) ) allocations++;
		} );
		await open( page, 'add' );
		const cancelled = await page.evaluate( async () => {
			const root = document.querySelector( '[data-form-builder]' );
			const api = root.logicalFormsBuilder;
			const before = JSON.stringify( api.getForm() );
			root.addEventListener( 'logicalforms:field.before_create', event => event.preventDefault(), { once: true } );
			const result = await api.addField( 'captcha' );
			return result === false && before === JSON.stringify( api.getForm() );
		} );
		check( cancelled && allocations === 0, 'The existing before_create hook can cancel without changing state or allocating' );
		const added = await page.evaluate( async () => {
			const root = document.querySelector( '[data-form-builder]' );
			const api = root.logicalFormsBuilder;
			const id = await api.addField( 'captcha', { kind: 'row', before: 'r_first' } );
			const draft = api.getForm().definition;
			return {
				id,
				last: draft.layout.rows.at( -1 ).fields[0] === id,
				standalone: draft.layout.rows.at( -1 ).spans[ id ] === 12,
				message: root.querySelector( '[data-builder-field-message]' ).textContent,
			};
		} );
		check( added.id > 4 && added.last && added.standalone, 'A first-page target creates a full-row CAPTCHA at the end of the final page' );
		check( added.message.includes( 'final page' ), 'Automatic placement is explained beside the field controls' );
		check( await page.$eval( '[data-builder-field-message]', ( notice ) =>
			! notice.hidden && notice.matches( '.logical-forms-notice.logical-forms-notice--info' ) &&
			notice.getAttribute( 'role' ) === 'status' && notice.querySelector( 'p' ).textContent.includes( 'final page' ) &&
			notice.previousElementSibling.matches( '[role="tablist"]' ) && getComputedStyle( notice ).marginBottom === '16px'
		), 'Automatic placement uses the shared info notice beside the sidebar tabs' );
		check( allocations === 1, 'Successful creation reserves one field ID' );
		await page.screenshot( { path: 'artifacts/field-limits/added-final.png', fullPage: true } );
		await page.evaluate( () => {
			document.querySelector( '[data-builder-add-tab]' ).click();
			document.querySelector( '[data-drag-type=captcha]' ).scrollIntoView( { block: 'center' } );
		} );
		await page.click( '[data-drag-type=captcha]' );
		await page.waitForSelector( '[data-builder-field-message].logical-forms-notice--error:not([hidden])' );
		check( await page.$eval( '[data-builder-field-message]', ( notice ) => {
			const style = getComputedStyle( notice );
			return notice.matches( '.logical-forms-notice.logical-forms-notice--error:not(.logical-forms-notice--info)' ) &&
				notice.getAttribute( 'role' ) === 'alert' && notice.getAttribute( 'aria-live' ) === 'polite' &&
				style.borderInlineStartWidth === '4px' && style.paddingBlockStart === '12px';
		} ), 'Rejected operations switch the same sidebar notice to the shared error style and alert role' );
		check( allocations === 1, 'Clicking an existing single-instance type is rejected before REST allocation' );
		check( await page.$eval( '[data-builder-field-message]', el => !el.hidden && el.textContent.includes( 'Only one CAPTCHA' ) && el.getBoundingClientRect().top >= 0 && el.getBoundingClientRect().bottom <= innerHeight ), 'The limit alert is visible in the sidebar without scrolling the whole form' );
		check( !! await page.$( '[data-drag-key].is-limit-highlight' ), 'The existing field is highlighted' );
		const rejected = await page.evaluate( async id => {
			const api = document.querySelector( '[data-form-builder]' ).logicalFormsBuilder;
			const before = JSON.stringify( api.getForm() );
			await api.duplicateField( id ).catch( () => false );
			return before === JSON.stringify( api.getForm() );
		}, added.id );
		check( rejected && allocations === 1, 'Duplication leaves draft/version unchanged without allocating an ID' );
		await page.screenshot( { path: 'artifacts/field-limits/limit-alert.png', fullPage: true } );
		const unlimited = await page.evaluate( async () => {
			const api = document.querySelector( '[data-form-builder]' ).logicalFormsBuilder;
			return [ await api.addField( 'text', { kind: 'row', before: 'r_break' } ), await api.addField( 'text', { kind: 'row', before: 'r_break' } ) ];
		} );
		check( unlimited.every( id => id > 0 ) && allocations === 3, 'Ordinary fields keep unlimited creation' );
		// Reload discards the unsaved draft while retaining legitimate allocator reservations.
		await open( page, 'add' );
		await page.evaluate( () => {
			document.querySelector( '[data-builder-add-tab]' ).click();
			document.querySelector( '[data-drag-scroller]' ).scrollTop = 0;
			document.querySelector( '[data-drag-type=captcha]' ).scrollIntoView( { block: 'center' } );
		} );
		const source = await page.$eval( '[data-drag-type=captcha]', el => {
			const box = el.getBoundingClientRect();
			return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
		} );
		const destination = await page.$eval( '[data-drag-key="1"]', el => {
			const box = el.getBoundingClientRect();
			return { x: box.x + box.width / 2, y: box.y + box.height / 2 };
		} );
		await page.mouse.move( source.x, source.y );
		await page.mouse.down();
		await page.mouse.move( source.x + 20, source.y + 10, { steps: 5 } );
		await new Promise( resolve => setTimeout( resolve, 150 ) );
		await page.mouse.move( destination.x, destination.y, { steps: 15 } );
		await new Promise( resolve => setTimeout( resolve, 150 ) );
		await page.mouse.up();
		await page.waitForFunction( () => Object.values( document.querySelector( '[data-form-builder]' ).logicalFormsBuilder.getForm().definition.fields ).some( field => field.type === 'captcha' ) );
		check( await page.evaluate( () => {
			const draft = document.querySelector( '[data-form-builder]' ).logicalFormsBuilder.getForm().definition;
			return draft.fields[ draft.layout.rows.at( -1 ).fields[0] ].type === 'captcha';
		} ), 'Actual palette dragging onto the first page also places CAPTCHA on the final page' );
		await page.click( '[data-drag-undo]' );
		check( await page.evaluate( () => !Object.values( document.querySelector( '[data-form-builder]' ).logicalFormsBuilder.getForm().definition.fields ).some( field => field.type === 'captcha' ) ), 'Undo removes the automatically placed field in one step' );
		await open( page, 'add' );
		const sectionTarget = await page.evaluate( async () => {
			const api = document.querySelector( '[data-form-builder]' ).logicalFormsBuilder;
			const id = await api.addField( 'captcha', { kind: 'row', group: 4, before: null } );
			const draft = api.getForm().definition;
			return draft.layout.rows.at( -1 ).fields[0] === id && draft.layout.groups[4].rows.length === 0;
		} );
		check( sectionTarget, 'A Section target adds CAPTCHA at the final main boundary without changing the Section' );
		await page.click( '[data-builder-save]' );
		await page.waitForFunction( () => document.querySelector( '[data-form-builder]' ).logicalFormsBuilder.getForm().version > 1 );
		await page.setViewport( { width: 390, height: 844 } );
		const narrow = await page.evaluate( async () => {
			const root = document.querySelector( '[data-form-builder]' );
			await root.logicalFormsBuilder.addField( 'captcha' ).catch( () => false );
			return !root.querySelector( '[data-builder-field-message]' ).hidden && document.documentElement.scrollWidth <= innerWidth + 1;
		} );
		check( narrow, 'The limit message fits a narrow viewport' );
		await page.screenshot( { path: 'artifacts/field-limits/mobile.png', fullPage: true } );
		await page.setViewport( { width: 1440, height: 1000 } );
		await open( page, 'group' );
		const beforeGroup = allocations;
		const group = await page.evaluate( async () => {
			const root = document.querySelector( '[data-form-builder]' );
			const api = root.logicalFormsBuilder;
			const before = JSON.stringify( api.getForm() );
			await api.duplicateField( 3 ).catch( () => false );
			return before === JSON.stringify( api.getForm() ) && root.querySelector( '[data-builder-field-message]' ).textContent.includes( 'Only one CAPTCHA' );
		} );
		check( group && allocations === beforeGroup, 'Copying a Section containing CAPTCHA fails atomically before any field allocation' );
		check( !await page.$( '[data-captcha-widget]' ), 'Builder previews never mount live CAPTCHA challenges' );
		check( errors.length === 0, 'No JavaScript errors occurred' );
	} finally {
		await browser.close();
		fs.writeFileSync( 'artifacts/field-limits/browser.json', JSON.stringify( { passed: checks.length, checks, errors }, null, 2 ) );
	}
} )().catch( error => { console.error( error ); process.exitCode = 1; } );
