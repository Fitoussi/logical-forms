/** Conditional modal layout, local draft lifecycle and retained PHP controls. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/choices/fixtures.json' ) ) );
const output = path.join( root, 'artifacts/conditions-modal' );
const checks = [];
const errors = [];
const requests = [];
fs.mkdirSync( output, { recursive: true } );

/** Record an observable acceptance condition or stop at its failure. */
function assert( valid, label ) {
	if ( ! valid ) throw new Error( label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	let page;
	let failure;

	try {
		const context = await browser.newContext( {
			ignoreHTTPSErrors: true,
			viewport: { width: 1440, height: 1050 },
		} );
		await context.addCookies( fixture.cookies );
		page = await context.newPage();
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/builder/render' ) ) requests.push( request.url() );
		} );
		await page.goto(
			`https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=${ fixture.form_id }`,
			{ waitUntil: 'networkidle' }
		);

		/** Execute a public builder command, including its existing idle queue. */
		async function command( name, ...args ) {
			return page.locator( '[data-form-builder]' ).evaluate(
				async ( element, call ) => {
					const result = await element.logicalFormsBuilder[ call.name ]( ...call.args );
					await element.logicalFormsBuilder.whenIdle();
					return result;
				},
				{ name, args }
			);
		}

		await command( 'selectField', 3 );
		const original = await command( 'getField', 3 );
		const trigger = page.locator( '[data-condition-manage]' );
		const dialog = page.locator( '[data-condition-dialog]' );
		assert(
			( await page.locator( 'details[data-conditions-editor]' ).count() ) === 0 &&
				( await trigger.isVisible() ),
			'Sidebar uses a settings trigger without a conditional disclosure'
		);
		assert(
			( await page.locator( '[data-condition-status]' ).textContent() ) ===
				'Enabled · 1 rule',
			'Trigger summarizes the configured enabled state and rule count'
		);
		const wasSaved = await page.locator( '[data-builder-save]' ).isDisabled();
		await trigger.click();
		assert(
			JSON.stringify( original ) === JSON.stringify( await command( 'getField', 3 ) ) &&
				( await page.locator( '[data-builder-save]' ).isDisabled() ) === wasSaved,
			'Opening the modal does not dirty or change the form'
		);
		assert(
			await dialog.locator( '.logical-forms-condition-sentence' ).evaluate( ( sentence ) => {
				const action = sentence.querySelector( '[data-condition-key=action]' ).getBoundingClientRect();
				const relation = sentence.querySelector( '[data-condition-key=relation]' ).getBoundingClientRect();
				return action.height > 0 && action.top === relation.top && action.right < relation.left;
			} ),
			'Desktop Show and All selectors fit together on the same line'
		);
		await dialog.locator( '[data-condition-key=action]' ).evaluate( ( element ) => {
			window.qaConditionAction = element;
			element.dataset.qaFixed = 'retained';
		} );
		await dialog.locator( '[data-condition-key=relation]' ).selectOption( 'any' );
		assert(
			await dialog
				.locator( '[data-condition-key=action]' )
				.evaluate(
					( element ) =>
						element === window.qaConditionAction &&
						element.dataset.qaFixed === 'retained'
				),
			'Rule rendering keeps the same fixed PHP controls and added presentation attributes'
		);
		await dialog
			.locator( '[data-condition-key=source]' )
			.selectOption( JSON.stringify( [ fixture.conditions_number_id, '' ] ) );
		await dialog.locator( '[data-condition-key=operator]' ).selectOption( 'greater_or_equal' );
		await dialog.locator( '[data-condition-key=value]' ).fill( '12.5' );
		assert(
			( await command( 'getField', 3 ) ).conditional_logic.rules[ 0 ].value === '12.5',
			'Numeric comparison values remain exact strings in the local draft'
		);
		assert(
			await dialog.locator( '[data-condition-row]' ).evaluate( ( row ) => {
				const controls = [ ...row.querySelectorAll( 'select,input' ) ].map( ( element ) =>
					element.getBoundingClientRect()
				);
				return (
					controls.length === 3 &&
					controls.every(
						( box ) => box.height === 40 && Math.abs( box.y - controls[ 0 ].y ) < 1
					) &&
					controls[ 1 ].x > controls[ 0 ].right &&
					controls[ 2 ].x > controls[ 1 ].right
				);
			} ),
			'Desktop Field, Comparison and Value controls align with equal 40px heights'
		);
		await dialog.locator( '[data-condition-key=operator]' ).selectOption( 'is_empty' );
		assert(
			( await dialog.locator( '[data-condition-key=value]' ).count() ) === 0 &&
				( await dialog.locator( '[data-condition-action=add]' ).isVisible() ),
			'Value-free operators retain their compact row actions without a dummy value control'
		);
		await dialog.locator( '[data-condition-action=add]' ).click();
		assert(
			( await page.locator( '[data-condition-status]' ).textContent() ) ===
				'Enabled · 2 rules',
			'Adding a row updates the trigger summary immediately'
		);
		const added = dialog.locator( '[data-condition-row]' ).last();
		assert(
			( await added.locator( '[data-condition-key=source]' ).inputValue() ) === '' &&
				( await added.locator( '[data-condition-key=operator]' ).isDisabled() ),
			'Adding a rule waits for the user to choose a source'
		);
		await dialog.locator( '[data-condition-action=remove]' ).last().click();
		await dialog.locator( '[data-condition-action=remove]' ).click();
		assert(
			! ( await dialog.locator( '[data-condition-key=enabled]' ).isChecked() ) &&
				! ( await dialog.locator( '[data-condition-settings]' ).isVisible() ) &&
				( await page.locator( '[data-condition-status]' ).textContent() ) === 'Disabled',
			'Removing the final rule retains automatic disabling inside the open modal'
		);
		await dialog.locator( '[data-condition-key=enabled]' ).check();
		assert(
			( await dialog.locator( '[data-condition-row]' ).count() ) === 1,
			'Re-enabling an empty group creates a rule ready for source selection'
		);
		await page.locator( '[data-form-builder]' ).evaluate( ( element ) => {
			window.qaStopCondition = element.logicalFormsBuilder.on(
				'conditions.before_change',
				() => false
			);
		} );
		await dialog.locator( '[data-condition-key=enabled]' ).click();
		assert(
			await dialog.locator( '[data-condition-key=enabled]' ).isChecked(),
			'Canceled UI changes restore the accepted fixed control state'
		);
		await page.evaluate( () => window.qaStopCondition() );
		await dialog.locator( '[data-condition-done]' ).click();
		assert(
			await trigger.evaluate( ( element ) => element === document.activeElement ),
			'Done returns focus to the settings trigger'
		);
		await page.locator( '[data-drag-undo]' ).click();
		await command( 'whenIdle' );
		assert(
			( await command( 'getField', 3 ) ).conditional_logic.enabled === false,
			'Page-level Undo restores the previous conditional change after closing'
		);

		const longGroup = {
			enabled: true,
			action: 'show',
			relation: 'all',
			rules: Array.from( { length: 24 }, () => ( {
				field: 1,
				input: '',
				operator: 'is',
				value: 'design',
			} ) ),
		};
		await command( 'setConditionalLogic', 3, longGroup );
		await trigger.click();
		await dialog.locator( '.logical-forms-condition-dialog-body' ).evaluate( ( element ) => {
			element.scrollTop = element.scrollHeight;
		} );
		assert(
			await dialog.evaluate( ( element ) => {
				const box = element.getBoundingClientRect();
				const body = element.querySelector( '.logical-forms-condition-dialog-body' );
				return (
					body.scrollTop > 0 &&
					element.querySelector( 'header' ).getBoundingClientRect().top >= box.top &&
					element.querySelector( 'footer' ).getBoundingClientRect().bottom <= box.bottom
				);
			} ),
			'Long rule lists scroll within the modal while Close and Done remain accessible'
		);
		await page.screenshot( { path: path.join( output, 'desktop.png' ), fullPage: true } );
		await page.setViewportSize( { width: 390, height: 844 } );
		assert(
			await dialog.evaluate(
				( element ) =>
					element.scrollWidth <= element.clientWidth &&
					element.getBoundingClientRect().right <= innerWidth
			),
			'Conditional modal fits a narrow viewport without horizontal scrolling'
		);
		assert(
			await dialog
				.locator( '[data-condition-row]' )
				.last()
				.evaluate( ( row ) => {
					const controls = [ ...row.querySelectorAll( 'select,input' ) ].map(
						( element ) => element.getBoundingClientRect()
					);
					return (
						controls[ 0 ].bottom < controls[ 1 ].top &&
						Math.abs( controls[ 1 ].top - controls[ 2 ].top ) < 1 &&
						controls.every( ( box ) => box.height === 40 )
					);
				} ),
			'Mobile rows stack the source above aligned comparison/value controls'
		);
		await page.screenshot( { path: path.join( output, 'mobile.png' ), fullPage: true } );
		await page.keyboard.press( 'Escape' );
		assert(
			( await dialog.getAttribute( 'open' ) ) === null &&
				( await trigger.evaluate( ( element ) => element === document.activeElement ) ),
			'Escape closes the modal and restores trigger focus'
		);
		await page.setViewportSize( { width: 1440, height: 1050 } );
		await trigger.click();
		assert(
			( await dialog.locator( '[data-condition-row]' ).count() ) === 24,
			'Reopening retains every local rule'
		);
		await command( 'selectField', 1 );
		assert(
			( await page.locator( 'dialog[open]' ).count() ) === 0 &&
				( await page.locator( '[data-condition-dialog]' ).count() ) === 1,
			'Field switching unmounts the old modal without leaving a top-layer dialog'
		);
		await trigger.click();
		assert(
			! ( await dialog.locator( '[data-condition-key=enabled]' ).isChecked() ),
			'Another field opens with its own independent conditional state'
		);
		await dialog.locator( '[data-condition-close]' ).click();
		await page.locator( '[data-choice-manage]' ).click();
		assert(
			( await page.locator( '[data-choice-dialog][open]' ).count() ) === 1 &&
				( await page.locator( '[data-condition-dialog][open]' ).count() ) === 0,
			'Choices and Conditional dialogs keep separate lifecycles'
		);
		await page.locator( '[data-choice-done]' ).click();
		assert(
			requests.length === 0,
			'Rule editing and modal navigation make no automatic REST render requests'
		);
		await page.reload( { waitUntil: 'networkidle' } );
		await command( 'selectField', 3 );
		assert(
			JSON.stringify( original ) === JSON.stringify( await command( 'getField', 3 ) ),
			'Unsaved modal edits never change the persisted form'
		);
		assert(
			errors.length === 0,
			'No JavaScript errors during conditional editor editing and cleanup'
		);
	} catch ( error ) {
		failure = error;
		console.error( error.stack );
		if ( page )
			await page
				.screenshot( { path: path.join( output, 'failure.png' ), fullPage: true } )
				.catch( () => {} );
	} finally {
		fs.writeFileSync(
			path.join( output, 'browser.json' ),
			JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 )
		);
		await browser.close();
	}
	if ( failure ) process.exitCode = 1;
} )();
