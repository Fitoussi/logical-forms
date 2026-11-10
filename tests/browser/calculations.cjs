/**
 * Exercise the disposable quote in Builder, public form and private Preview.
 */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( path.resolve( __dirname, '../../.cache/calculations/fixture.json' ) ) );
let checks = 0;

function check( result, message ) {
	assert.ok( result, message );
	checks++;
	console.log( 'PASS ' + message );
}

async function checkFieldDragging( page, touchPage, openBuilder ) {
	const builder = '[data-form-builder]';
	const preview = '[data-drag-preview]';
	const indicator = '[data-drag-indicator]';
	const label = ( id ) => '[data-drag-key="' + id + '"] [data-drag-heading] > strong';
	const active = ( root ) => root.dataset.dragActive === 'true';
	const wait = ( milliseconds ) => new Promise( ( resolve ) => setTimeout( resolve, milliseconds ) );
	const waitForDrag = ( target ) => target.waitForSelector( builder + '[data-drag-active="true"]', { timeout: 4000 } );
	const point = ( target, selector ) => target.$eval( selector, ( element ) => {
		element.scrollIntoView( { block: 'nearest' } );
		const rect = element.getBoundingClientRect();
		return { x: Math.round( rect.x + rect.width / 2 ), y: Math.round( rect.y + rect.height / 2 ) };
	} );
	const startMouse = async ( selector, offset = 18 ) => {
		const { x, y } = await point( page, selector );
		await page.mouse.move( x, y );
		await page.mouse.down();
		await page.mouse.move( x + offset, y + 8, { steps: 4 } );
	};
	const previewContents = ( target, expected ) => target.$eval( preview, ( node, text ) => {
		const bounds = node.getBoundingClientRect();
		return ! node.hidden && node.getAttribute( 'aria-hidden' ) === 'true' &&
			node.lastElementChild.textContent === text &&
			node.firstElementChild.classList.contains( 'logical-forms-icon' ) &&
			getComputedStyle( node.firstElementChild, '::before' ).maskImage !== 'none' &&
			node.children.length === 2 && ! node.querySelector( 'input, button, select, textarea' ) &&
			bounds.width <= 220 && bounds.height > 0 && bounds.height <= 40;
	}, expected );

	await page.click( label( 1 ) );
	check( await page.$eval( '[data-setting-key="label"]', ( input ) => input.value === 'Quantity' ),
		'Clicking a heading still selects its field and opens its options' );
	await startMouse( '[data-drag-key="1"] .logical-forms-drag-field-preview' );
	check( ! await page.$eval( builder, active ), 'Dragging from the field preview does not start a move' );
	await page.mouse.up();
	await startMouse( label( 2 ) );
	await waitForDrag( page );
	check( await previewContents( page, 'Unit price' ) && await page.$eval(
		'[data-drag-board] [data-drag-key="2"]', ( card ) =>
			getComputedStyle( card ).opacity === '0.2' && !! card.querySelector( 'input' )
	), 'Moving a field shows its icon and label while its full card stays faded in place' );
	const destination = await page.$eval( '[data-drag-key="1"]', ( card ) => {
		const row = card.closest( '[data-drag-row]' ).getBoundingClientRect();
		return { x: row.left + row.width / 2, y: row.top + 8 };
	} );
	await page.mouse.move( destination.x, destination.y, { steps: 8 } );
	await page.waitForSelector( indicator + ':not([hidden])', { visible: true } );
	check( await page.$eval( preview, ( node, pointer ) => {
		const bounds = node.getBoundingClientRect();
		return Math.abs( bounds.left - pointer.x - 12 ) < 1 &&
			Math.abs( bounds.top - pointer.y - 12 ) < 1 &&
			getComputedStyle( node ).pointerEvents === 'none';
	}, destination ), 'The compact preview stays beside the pointer while the drop guide remains visible' );
	await page.mouse.up();
	await page.waitForFunction( ( selector ) => {
		const definition = document.querySelector( selector ).logicalFormsBuilder.getForm().definition;
		return String( definition.layout.rows[0].fields[0] ) === '2';
	}, { timeout: 4000 }, builder );
	check( true, 'Dragging the Unit price heading moves it ahead of Quantity in the draft' );
	check( await page.$eval( preview, ( node ) => node.hidden ), 'Dropping the field hides the compact preview' );

	page.once( 'dialog', ( dialog ) => dialog.accept() );
	await openBuilder( page );
	await startMouse( '[data-drag-key="6"] [data-preview-page-title]' );
	await waitForDrag( page );
	await page.keyboard.press( 'Escape' );
	await page.mouse.up();
	check( ! await page.$eval( builder, active ), 'The Page Break title also starts a mouse drag that can be cancelled' );
	await startMouse( '[data-resize="1"]', -160 );
	check( await page.$eval( builder, ( root ) => root.classList.contains( 'is-resizing' ) && root.dataset.dragActive !== 'true' ),
		'The resize handle still resizes without starting a field drag' );
	await page.mouse.up();
	// The builder suppresses clicks briefly after ending a field drag.
	await wait( 400 );
	await page.click( '[data-drag-duplicate="1"]' );
	await page.waitForSelector( '[data-drag-remove="7"]' );
	check( !! await page.$( '[data-drag-key="7"]' ), 'The Duplicate button still creates a separate field' );
	page.once( 'dialog', ( dialog ) => dialog.accept() );
	await page.click( '[data-drag-remove="7"]' );
	await page.waitForSelector( '[data-drag-key="7"]', { hidden: true } );
	check( ! await page.$( '[data-drag-key="7"]' ), 'The Remove button still removes the duplicated field' );

	await page.click( '[data-builder-add-tab]' );
	const addressButton = '[data-drag-type="address"]';
	await startMouse( addressButton );
	await waitForDrag( page );
	check( await previewContents( page, 'Address' ), 'Dragging from the palette shows the Address type icon and name' );
	const addPoint = await page.$eval( '[data-drag-key="1"]', ( card ) => {
		const row = card.closest( '[data-drag-row]' ).getBoundingClientRect();
		return { x: row.left + row.width / 2, y: row.top + 8 };
	} );
	await page.mouse.move( addPoint.x, addPoint.y, { steps: 8 } );
	await page.waitForSelector( indicator + ':not([hidden])', { visible: true } );
	await page.mouse.up();
	const addressInputs = '[data-drag-board] .logical-forms-address-inputs';
	await page.waitForSelector( addressInputs );
	const addressId = await page.$eval( addressInputs, ( node ) => node.closest( '[data-drag-key]' ).dataset.dragKey );
	check( await page.$eval( preview, ( node ) => node.hidden ), 'Dropping from the palette adds a full Address field and hides the compact preview' );
	const addressLabel = 'Primary delivery address for commercial and residential orders';
	await page.$eval( builder, ( root, id, title ) => {
		const api = root.logicalFormsBuilder;
		api.updateField( id, { label: title, admin_label: 'Shipping location' } );
		for ( const key of [ 2, 3, 4 ] ) {
			api.moveField( key, { kind: 'beside', field: 1, side: 'right' } );
		}
	}, addressId, addressLabel );
	await startMouse( label( addressId ) );
	await waitForDrag( page );
	await page.mouse.move( 1436, 946, { steps: 8 } );
	check( await previewContents( page, addressLabel ) && await page.$eval( preview, ( node ) => {
		const bounds = node.getBoundingClientRect();
		const text = node.lastElementChild;
		return bounds.right < innerWidth && bounds.bottom < innerHeight &&
			getComputedStyle( text ).textOverflow === 'ellipsis' && text.scrollWidth > text.clientWidth;
	} ), 'A compound field keeps its configured label in a single line inside the viewport' );
	const fullRowPoint = await point( page, '[data-drag-key="1"]' );
	await page.mouse.move( fullRowPoint.x, fullRowPoint.y, { steps: 8 } );
	await page.waitForSelector( preview + '.is-invalid', { visible: true, timeout: 4000 } );
	check( await page.$eval( indicator, ( guide ) => ! guide.hidden && guide.classList.contains( 'is-invalid' ) ),
		'The compact preview and existing indicator both show a rejected full-row drop' );
	await page.keyboard.press( 'Escape' );
	await page.mouse.up();
	check( await page.$eval( preview, ( node ) => node.hidden && ! node.classList.contains( 'is-invalid' ) ),
		'Cancelling clears the compact preview and rejected-drop state' );

	await touchPage.setViewport( { width: 1024, height: 640, isMobile: true, hasTouch: true } );
	await openBuilder( touchPage );
	const session = await touchPage.target().createCDPSession();
	const sendTouch = ( type, touchPoints ) => session.send( 'Input.dispatchTouchEvent', { type, touchPoints } );
	const startTouch = async ( selector ) => {
		const { x, y } = await point( touchPage, selector );
		await sendTouch( 'touchStart', [ { x, y } ] );
		await wait( 250 );
		await sendTouch( 'touchMove', [ { x: x + 18, y: y - 38 } ] );
	};

	await startTouch( label( 1 ) );
	check( ! await touchPage.$eval( builder, active ), 'Holding and moving a field heading by touch does not start a drag' );
	await sendTouch( 'touchEnd', [] );
	await startTouch( '[data-drag-key="1"] [data-drag-handle]' );
	await waitForDrag( touchPage );
	check( await touchPage.$eval( builder, active ), 'Touch dragging still starts on the field grip' );
	check( await previewContents( touchPage, 'Quantity' ), 'Touch dragging uses the same compact field preview' );
	await sendTouch( 'touchCancel', [] );
	check( await touchPage.$eval( preview, ( node ) => node.hidden ), 'Cancelling a touch drag hides the compact preview' );
}

async function run() {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const publicContext = await ( browser.createBrowserContext?.() || browser.createIncognitoBrowserContext() );
	const publicPage = await publicContext.newPage();
	const admin = await browser.newPage();
	const errors = [];
	const secure = ( url ) => url.replace( /^http:/, 'https:' );
	const field = ( id ) => '[data-field-id="' + id + '"] input[type="number"]';
	const go = ( page, url ) => page.goto( secure( url ), { waitUntil: 'networkidle0' } );
	const next = 'section:not([hidden]) [data-page-next]';
	const submit = 'button[value="submit"]';
	const total = ( page, id ) => page.$eval( field( id ), ( input ) => input.value );

	try {
		for ( const page of [ publicPage, admin ] ) {
			page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		}
		await admin.setCookie( ...fixture.cookies.map( ( cookie ) => ( { ...cookie, url: secure( fixture.builder ) } ) ) );
		const dragPage = await browser.newPage();
		const touchPage = await browser.newPage();
		await dragPage.setViewport( { width: 1440, height: 950 } );
		const openBuilder = async ( page ) => {
			await page.bringToFront();
			await go( page, fixture.builder );
		};
		await openBuilder( dragPage );
		await checkFieldDragging( dragPage, touchPage, openBuilder );
		await dragPage.close();
		await touchPage.close();

		await openBuilder( admin );
		const status = ( kind ) => admin.$eval( '[data-' + kind + '-status]', ( element ) => ( {
			text: element.textContent,
			dot: getComputedStyle( element, '::before' ).inlineSize === '6px',
		} ) );
		await admin.click( '[data-drag-key="2"]' );
		const condition = await status( 'condition' );
		check( condition.dot && condition.text === 'Enabled · 1 rule', 'Enabled Conditional logic keeps the rule count and shows a status dot' );
		await admin.click( '[data-condition-manage]' );
		await admin.click( '[data-condition-key="enabled"]' );
		await admin.click( '[data-condition-done]' );
		const disabledCondition = await status( 'condition' );
		check( ! disabledCondition.dot && disabledCondition.text === 'Disabled', 'Turning Conditional logic off restores the neutral status' );
		admin.once( 'dialog', ( dialog ) => dialog.accept() );
		await admin.reload( { waitUntil: 'networkidle0' } );
		await admin.click( '[data-drag-key="4"]' );
		check( ! await admin.$( '[data-calculation-editor]' ), 'Calculation is absent from Text field options' );
		await admin.click( '[data-drag-key="3"]' );
		const open = '[data-calculation-open]';
		const done = '[data-calculation-done]';
		const toggle = '[data-setting-key="calculation_enabled"]';
		const formula = '[data-setting-key="formula"]';
		const round = '[data-setting-key="calculation_places"]';
		const search = '[data-merge-search]';
		const pick = '[data-merge-open]';
		const feedback = '[data-calculation-feedback]';
		const firstResult = '[data-merge-value]:not([hidden])';
		const pickerPaint = async () => {
			const normal = await admin.$eval( firstResult, ( result ) => [
				getComputedStyle( result.closest( '[data-merge-panel]' ) ).backgroundColor,
				getComputedStyle( result ).backgroundColor,
				getComputedStyle( result.querySelector( 'code' ) ).backgroundColor,
			] );
			await admin.hover( firstResult );
			return [ ...normal, await admin.$eval( firstResult, ( result ) => getComputedStyle( result ).backgroundColor ) ];
		};
		const write = ( selector, value ) => admin.$eval( selector, ( input, nextValue ) => {
			input.value = nextValue;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}, value );
		const validate = async ( expected ) => {
			const request = admin.waitForResponse( ( response ) =>
				response.request().method() === 'POST' && response.url().includes( '/builder/calculation' )
			);
			await admin.click( '[data-calculation-validate]' );
			const response = await request;
			await admin.waitForSelector( feedback + '.logical-forms-notice--' + expected );
			return response;
		};
		const visibleSources = () => admin.$$eval( '[data-merge-value]:not([hidden])', ( buttons ) =>
			buttons.map( ( button ) => button.dataset.mergeValue )
		);
		check( await admin.$eval( '[data-calculation-editor]', ( row ) =>
			row.nextElementSibling.matches( '[data-condition-target="field"]' ) &&
			row.querySelector( '[data-calculation-status]' ).textContent === 'Enabled' &&
			! row.querySelector( 'dialog' ).open
		), 'Enabled Calculation row sits directly above Conditional Logic' );
		check( ( await status( 'calculation' ) ).dot && ! ( await status( 'condition' ) ).dot,
			'Enabled Calculation shows a status dot while Disabled Conditional logic stays neutral' );
		check( await admin.$eval( '[data-setting-key="step"]', ( input ) => input.disabled ), 'Calculated Number disables ordinary step' );
		await admin.click( open );
		await admin.click( toggle );
		check( await admin.$eval( '[data-calculation-settings]', ( settings ) => settings.hidden ) &&
			await admin.$eval( '[data-setting-key="step"]', ( input ) => ! input.disabled ), 'Turning calculation off hides the formula and restores Number controls' );
		const disabledCalculation = await status( 'calculation' );
		check( ! disabledCalculation.dot && disabledCalculation.text === 'Disabled', 'Turning Calculation off restores the neutral status' );
		await admin.click( toggle );
		check( ( await status( 'calculation' ) ).dot, 'Turning Calculation back on restores its status dot' );
		check( await admin.$eval( round, ( input ) =>
			input.labels[0].textContent === 'Round to' && input.min === '0' && input.max === '30' && input.value === '2'
		), 'Round to defaults to two decimal places and accepts zero through thirty' );

		const layout = () => admin.$eval( formula, ( input ) => {
			const dialog = input.closest( 'dialog' );
			const bounds = ( selector ) => dialog.querySelector( selector ).getBoundingClientRect();
			const editor = input.getBoundingClientRect();
			const label = input.labels[0].getBoundingClientRect();
			const help = document.getElementById( input.id + '-help' ).getBoundingClientRect();
			const operators = bounds( '.logical-forms-calculation-operators' );
			const picker = bounds( '[data-merge-open]' );
			const validate = bounds( '[data-calculation-validate]' );
			return {
				toolbarAbove: label.bottom <= operators.top && Math.max( operators.bottom, picker.bottom ) <= editor.top,
				pickerOnRight: picker.left >= operators.right && Math.abs( picker.right - editor.right ) < 2,
				validateBesideHelp: help.right <= validate.left && help.top < validate.bottom && validate.top < help.bottom,
				validateBelowHelp: help.bottom <= validate.top,
				roundWidth: bounds( '[data-setting-key="calculation_places"]' ).width,
			};
		} );
		const desktop = await layout();
		check( desktop.toolbarAbove && desktop.pickerOnRight && desktop.validateBesideHelp && desktop.roundWidth <= 180,
			'Desktop layout puts the toolbar above Formula, Validate beside help and Round to in a compact input' );
		const viewport = admin.viewport();
		await admin.setViewport( { width: 390, height: 844 } );
		const narrow = await layout();
		check( narrow.toolbarAbove && narrow.validateBelowHelp && narrow.roundWidth <= 180,
			'Narrow layout keeps the toolbar above Formula and wraps Validate below the help text' );
		await admin.click( pick );
		check( await admin.$eval( '[data-merge-panel]', ( panel ) => {
			const picker = panel.getBoundingClientRect();
			const dialog = panel.closest( 'dialog' ).getBoundingClientRect();
			return picker.width > 0 && picker.left >= dialog.left && picker.right <= dialog.right;
		} ), 'The open picker fits inside the narrow dialog' );
		await admin.keyboard.press( 'Escape' );
		await admin.setViewport( viewport );

		await admin.click( pick );
		const fieldPickerPaint = await pickerPaint();
		check( ( await visibleSources() ).join() === '{field:1},{field:2}', 'Picker lists only eligible Number fields' );
		await admin.type( search, 'unit price' );
		check( ( await visibleSources() ).join() === '{field:2}', 'Picker searches by field label' );
		await write( search, 'missing' );
		check( await admin.$eval( '[data-merge-empty]', ( empty ) => ! empty.hidden ), 'Picker shows an empty search result' );
		await admin.keyboard.press( 'Escape' );
		check( await admin.$eval( '[data-calculation-dialog]', ( dialog ) => dialog.open ), 'Escape closes the picker first' );

		await write( formula, '()' );
		await admin.$eval( formula, ( input ) => {
			input.focus();
			input.setSelectionRange( 1, 1 );
		} );
		await admin.click( pick );
		await admin.hover( firstResult );
		await admin.mouse.down();
		check( await admin.$eval( search, ( input ) => document.activeElement === input ), 'Mouse press on a result keeps search focused until activation' );
		await admin.mouse.up();
		check( await admin.$eval( formula, ( input ) => input.value === '({field:1})' && document.activeElement === input ), 'Mouse click inserts the field at the caret and returns focus' );

		await write( formula, '()' );
		await admin.$eval( formula, ( input ) => {
			input.focus();
			input.setSelectionRange( 1, 1 );
		} );
		await admin.click( pick );
		await admin.type( search, '#1' );
		check( ( await visibleSources() ).join() === '{field:1}', 'Picker searches by numeric field ID' );
		await admin.keyboard.press( 'ArrowDown' );
		await admin.keyboard.press( 'Enter' );
		check( await admin.$eval( formula, ( input ) => input.value === '({field:1})' && document.activeElement === input ), 'Keyboard selection inserts at the caret and returns focus' );
		await admin.click( '[data-calculation-operator="*"]' );
		check( await admin.$eval( formula, ( input ) => input.value === '({field:1}*)' ), 'Operator inserts the supported token at the caret' );
		check( ( await validate( 'error' ) ).status() === 400 &&
			await admin.$eval( feedback, ( node ) => node.textContent.includes( 'valid calculation formula' ) ), 'Validate formula shows the authoritative syntax error' );
		const errorBackground = await admin.$eval( feedback, ( node ) => getComputedStyle( node ).backgroundColor );
		await admin.click( done );

		const draftId = await admin.evaluate( ( getBuilder ) => {
			const api = document.querySelector( getBuilder ).logicalFormsBuilder;
			const before = api.getForm().definition.layout.rows.find( ( row ) => row.fields.includes( 6 ) ).id;
			return api.addField( 'number', { kind: 'row', before }, { label: 'Draft quantity' } );
		}, '[data-form-builder]' );
		check( Number.isInteger( draftId ) && draftId > 6, 'Builder allocates an unsaved Number on the same page' );
		await admin.click( '[data-drag-key="3"]' );
		await admin.click( open );
		await admin.click( pick );
		await admin.type( search, 'draft quantity' );
		check( ( await visibleSources() ).join() === '{field:' + draftId + '}', 'Picker includes eligible unsaved Numbers' );
		await admin.keyboard.press( 'Escape' );
		await write( formula, '{field:' + draftId + '}%' );
		check( ( await validate( 'success' ) ).ok(), 'Validate formula accepts a percentage of an unsaved Number' );
		check( await admin.$eval( feedback, ( node, invalidBackground ) => {
			const style = getComputedStyle( node );
			return node.matches( '.logical-forms-notice.logical-forms-notice--success' ) &&
				node.querySelector( 'p' ).textContent === 'Formula is valid.' && node.getAttribute( 'role' ) === 'status' &&
				style.paddingBlockStart === '12px' && style.borderInlineStartWidth === '4px' &&
				style.backgroundColor !== invalidBackground &&
				![ style.backgroundColor, invalidBackground ].includes( 'rgba(0, 0, 0, 0)' );
		}, errorBackground ), 'Validation uses the shared notice classes and styles in the live region' );
		await write( formula, '{field:1} * {field:2}' );
		check( await admin.$eval( feedback, ( node ) => ! node.textContent ), 'Editing clears stale validation feedback' );
		await admin.click( done );
		check( await admin.$eval( open, ( trigger ) => document.activeElement === trigger ), 'Done returns focus to the Calculation row' );
		admin.once( 'dialog', ( dialog ) => dialog.accept() );
		check( await admin.evaluate( ( id ) =>
			document.querySelector( '[data-form-builder]' ).logicalFormsBuilder.removeField( id ),
		draftId ), 'Disposable draft Number is removed before Save' );
		check( await admin.evaluate( () =>
			document.querySelector( '[data-form-builder]' ).logicalFormsBuilder.updateField( 5, { formula: '' } )
		), 'An unrelated calculation can be incomplete in the draft' );
		await admin.click( '[data-drag-key="3"]' );
		await admin.click( open );
		const revised = '({field:1} * {field:2}) * 100%';
		await write( formula, revised.slice( 0, -1 ) );
		await admin.$eval( formula, ( input ) => {
			input.focus();
			input.setSelectionRange( input.value.length, input.value.length );
		} );
		await admin.click( '[data-calculation-operator="%"]' );
		check( await admin.$eval( formula, ( input, value ) => input.value === value, revised ), 'Percentage button inserts the suffix at the caret' );
		await write( round, '3' );
		check( ( await validate( 'success' ) ).ok(), 'Validate formula accepts the selected formula with an unrelated incomplete calculation' );
		await admin.click( done );
		const waitForSave = () => admin.waitForResponse( ( response ) =>
			response.request().method() === 'PUT' && response.url().includes( '/forms/' + fixture.form )
		);
		const rejected = waitForSave();
		await admin.click( '[data-builder-save]' );
		const failure = await rejected;
		check( failure.status() === 400 && ( await failure.json() ).data.fields[5].settings.formula,
			'Save reports the incomplete formula on the other field' );
		await admin.waitForSelector( '[data-calculation-dialog][open] [data-field-key="5"][data-setting-key="formula"]' );
		check( await admin.$eval( '[data-builder-notice]', ( notice, background ) => {
			const style = getComputedStyle( notice );
			return ! notice.hidden && notice.matches( '.logical-forms-notice.logical-forms-notice--error' ) &&
				notice.getAttribute( 'role' ) === 'alert' && notice.querySelector( 'p' ).textContent.trim() &&
				notice.nextElementSibling.matches( '[data-drag-board]' ) &&
				style.marginTop === '20px' && style.marginInlineStart === '36px' && style.marginBottom === '0px' &&
				style.backgroundColor === background && style.borderInlineStartWidth === '4px';
		}, errorBackground ), 'Save failures use the shared error banner above the canvas with its existing spacing' );
		check( await admin.$eval( feedback, ( node, background ) => {
			const input = node.closest( 'dialog' ).querySelector( '[data-setting-key="formula"]' );
			return node.matches( '.logical-forms-notice.logical-forms-notice--error' ) &&
				node.querySelector( 'p' ).textContent === 'Enter a valid calculation formula.' &&
				getComputedStyle( node ).backgroundColor === background &&
				input.getAttribute( 'aria-describedby' ).split( ' ' ).includes( node.id ) &&
				! node.closest( 'dialog' ).querySelector( '.logical-forms-builder-option-error' );
		}, errorBackground ), 'Save uses the same styled formula notice and associates it with the invalid input' );
		await admin.click( done );
		await admin.click( open );
		check( await admin.$eval( feedback, ( node ) => node.classList.contains( 'logical-forms-notice--error' ) ), 'Reopening retains the Save notice while the formula is unchanged' );
		await write( formula, '{field:3} * (1 + 10%)' );
		check( await admin.$eval( feedback, ( node ) => ! node.textContent && ! node.classList.contains( 'logical-forms-notice' ) ), 'Editing clears the Save notice and its styling' );
		await admin.click( done );
		const saved = waitForSave();
		await admin.click( '[data-builder-save]' );
		const response = await saved;
		const savedSettings = ( await response.json() ).definition?.fields[3].settings;
		check( response.ok() && savedSettings.formula === revised && savedSettings.calculation_places === 3, 'Builder Save persists the edited formula and rounding' );

		await go( publicPage, fixture.url );
		await publicPage.type( field( 1 ), '2' );
		await publicPage.type( 'input[name="logical_forms[fields][4]"]', 'hide' );
		await publicPage.waitForFunction( ( selector ) => document.querySelector( selector ).value === '', {}, field( 3 ) );
		check( await publicPage.$eval( field( 2 ), ( input ) => input.disabled ), 'Hiding a source clears the live result' );

		await go( publicPage, fixture.url );
		check( await publicPage.$eval( field( 3 ), ( input ) => input.readOnly && ! input.name ) && await total( publicPage, 3 ) === '', 'Frontend Subtotal is read-only and blank until Quantity is available' );
		await publicPage.type( field( 1 ), '0' );
		check( await total( publicPage, 3 ) === '0', 'Live calculation preserves zero' );
		await publicPage.$eval( field( 1 ), ( input ) => {
			input.value = '';
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		} );
		await publicPage.type( field( 1 ), '3' );
		check( await total( publicPage, 3 ) === '59.85', 'Live decimal multiplication updates the first page' );
		await publicPage.click( next );
		await publicPage.waitForSelector( 'section[data-logical-page="6"]:not([hidden])' );
		check( await total( publicPage, 5 ) === '65.84', 'Live chained percentage crosses pages and rounds ties away from zero' );
		await publicPage.$eval( field( 5 ), ( input ) => {
			input.name = 'logical_forms[fields][5]';
			input.value = '9999';
		} );
		await publicPage.click( submit );
		await publicPage.waitForFunction( () => document.body.innerText.includes( 'Your quote total is 65.84.' ) );
		check( true, 'Server ignores a forged browser result and confirms the verified quote' );

		await publicPage.setJavaScriptEnabled( false );
		await go( publicPage, fixture.url );
		await publicPage.type( field( 1 ), '4' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle0' } ), publicPage.click( next ) ] );
		check( await total( publicPage, 5 ) === '87.78', 'PHP renders the calculated value on the next page without JavaScript' );
		await Promise.all( [ publicPage.waitForNavigation( { waitUntil: 'networkidle0' } ), publicPage.click( submit ) ] );
		check( await publicPage.evaluate( () => document.body.innerText.includes( 'Your quote total is 87.78.' ) ), 'Native form confirmation uses the calculated quote' );

		const preview = await admin.$eval( '.logical-forms-form-header-preview', ( link ) => link.href );
		await go( admin, preview );
		await admin.type( field( 1 ), '5' );
		await admin.click( next );
		await admin.waitForSelector( 'section[data-logical-page="6"]:not([hidden])' );
		check( await total( admin, 5 ) === '109.73', 'Private Preview updates the same calculated quote' );
		await admin.click( submit );
		await admin.waitForFunction( () => document.body.innerText.includes( 'Your quote total is 109.73.' ) );
		await go( admin, fixture.builder + '&view=settings&section=confirmations&confirmation=1' );
		await admin.click( pick );
		check( JSON.stringify( await pickerPaint() ) === JSON.stringify( fieldPickerPaint ) &&
			fieldPickerPaint[1] !== fieldPickerPaint[3], 'Field and merge-tag pickers share panel, result, badge and hover colors' );
		check( ! errors.length, 'Quote workflow completes without browser JavaScript errors' );
		console.log( checks + ' calculation browser checks passed.' );
	} finally {
		await browser.close();
	}
}

run().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
