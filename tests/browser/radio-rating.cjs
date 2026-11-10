/** Verify radio clearing preferences and presentation-only Rating hover previews. */
const fs = require( 'node:fs' );
const puppeteer = require( 'puppeteer-core' );
const directory = '.cache/radio-rating/';
const fixture = JSON.parse( fs.readFileSync( directory + 'fixture.json' ) );
const checks = [];

/** Record observable acceptance evidence. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

( async () => {
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	try {
		const page = await browser.newPage();
		const errors = [];
		page.on( 'pageerror', ( error ) => errors.push( error.message ) );
		await page.setViewport( { width: 1200, height: 1000 } );
		await page.goto( fixture.url, { waitUntil: 'networkidle0' } );
		const root = 'form.logical-forms:first-of-type';
		const field = ( id ) => root + ' [data-field-id="' + id + '"]';
		const stars = field( 4 ) + ' .logical-forms-rating-choice';
		const clear = field( 2 ) + ' [data-clear-choice]';
		check( ! await page.$( field( 1 ) + ' [data-clear-choice]' ), 'Radio clearing is absent by default' );
		check( await page.$eval( clear, ( button ) => button.hidden ), 'An opted-in clear control stays hidden until a selection exists' );
		check( ! await page.$( field( 3 ) + ' [data-clear-choice]' ), 'Required Radio does not offer clearing' );
		check( ! await page.$( field( 4 ) + ' [data-clear-choice]' ), 'Rating has no separate clear button' );
		check( ! await page.$( field( 5 ) + ' [data-clear-choice]' ), 'Image Choices clearing is absent by default' );
		check( await page.$eval( field( 6 ) + ' [data-clear-choice]', ( button ) => button.hidden ), 'Opted-in Image Choices clearing starts hidden without a selection' );
		check( ! await page.$( field( 7 ) + ' [data-clear-choice]' ) && ! await page.$( field( 8 ) + ' [data-clear-choice]' ), 'Multiple and Required Image Choices suppress the single-selection clear control' );
		await page.click( field( 6 ) + ' .logical-forms-image-choice:first-child' );
		check( await page.$eval( field( 6 ) + ' [data-clear-choice]', ( button ) => ! button.hidden ), 'Selecting an image card reveals its opted-in clear control' );
		await page.click( field( 6 ) + ' [data-clear-choice]' );
		check( await page.$eval( field( 6 ), ( node ) => ! node.querySelector( 'input:checked' ) && node.querySelector( '[data-clear-choice]' ).hidden ), 'Image Choices clears its native selection and hides the control again' );
		await page.click( field( 2 ) + ' input[value=second]' );
		check( await page.$eval( clear, ( button ) => ! button.hidden ), 'Selecting an option reveals its opted-in clear control' );
		await page.click( field( 2 ) + ' input[value=second]' );
		check( await page.$eval( field( 2 ) + ' input[value=second]', ( input ) => input.checked ), 'Clicking a selected radio preserves familiar native behavior' );
		await page.click( clear );
		check( await page.$eval( field( 2 ), ( node ) => ! node.querySelector( 'input:checked' ) && node.querySelector( '[data-clear-choice]' ).hidden ), 'Clear removes the value and hides its control again' );
		check( await page.$eval( field( 2 ) + ' input', ( input ) => document.activeElement === input ), 'Clearing returns keyboard focus to the group' );

		/** Read the committed value and the number of accent-colored star glyphs. */
		async function rating() {
			return page.$eval( field( 4 ), ( node ) => ( {
				value: node.querySelector( 'input:checked' )?.value || '',
				filled: Array.from( node.querySelectorAll( '.logical-forms-rating-star' ) ).filter(
					( star ) => getComputedStyle( star ).color === 'rgb(203, 72, 39)'
				).length,
			} ) );
		}

		await page.$eval( field( 4 ), ( node ) => {
			window.ratingChanges = 0;
			node.addEventListener( 'change', () => window.ratingChanges++ );
		} );
		await page.hover( stars + ':nth-child(1)' );
		let state = await rating();
		check( state.filled === 1 && state.value === '', 'Hovering the first star previews one star without selecting it' );
		await page.hover( stars + ':nth-child(4)' );
		state = await rating();
		check( state.filled === 4 && state.value === '', 'Hovering the fourth star colors all four without selecting' );
		check( await page.evaluate( () => window.ratingChanges === 0 ), 'Hover emits no value-change events' );
		await page.mouse.move( 1, 1 );
		check( ( await rating() ).filled === 0, 'Leaving an unselected rating restores its empty appearance' );
		await page.click( stars + ':nth-child(5)' );
		check( ( await rating() ).value === '5', 'Click commits the native radio value' );
		await page.hover( stars + ':nth-child(2)' );
		state = await rating();
		check( state.filled === 2 && state.value === '5', 'Hovering a lower score temporarily replaces the color without changing the selection' );
		await page.mouse.move( 1, 1 );
		state = await rating();
		check( state.filled === 5 && state.value === '5', 'Leaving restores the committed five-star appearance' );
		await page.focus( stars + ':nth-child(5) input' );
		await page.keyboard.press( 'ArrowLeft' );
		state = await rating();
		check( state.value === '4' && state.filled === 4, 'Native keyboard selection and its color remain intact' );
		await page.click( stars + ':nth-child(4)' );
		check( ( await rating() ).value === '', 'Clicking the selected star deselects the Rating' );
		await page.click( stars + ':nth-child(4)' );
		check( ( await rating() ).value === '4', 'Clicking the same star again selects it normally' );
		await page.keyboard.press( 'Space' );
		check( ( await rating() ).value === '', 'Space also clears the selected Rating for keyboard users' );
		await page.keyboard.press( 'Space' );
		check( ( await rating() ).value === '4', 'Space selects an empty Rating normally' );
		check( await page.$$eval( 'form.logical-forms', ( forms ) => ! forms[1].querySelector( '.logical-forms-rating input:checked' ) ), 'Another copy of the form keeps an independent rating' );
		await page.mouse.move( 1, 1 );
		await page.$eval( root, ( form ) => form.reset() );
		await page.waitForFunction( () => ! document.querySelector( '.logical-forms-rating input:checked' ) );
		check( ( await rating() ).value === '' && ( await rating() ).filled === 0, 'Reset restores an empty rating' );

		await page.setCookie( ...fixture.cookies );
		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.form_id, { waitUntil: 'networkidle0' } );
		await page.$eval( '[data-form-builder]', ( node ) => node.logicalFormsBuilder.selectField( 1 ) );
		const setting = '[data-setting-key=show_clear_selection]';
		check( await page.$eval( setting, ( input ) => input.type === 'checkbox' && ! input.checked ), 'Builder exposes the default-off checkbox' );
		await page.click( setting );
		check( !! await page.$( '[data-drag-key="1"] [data-clear-choice]' ), 'The builder previews the preference immediately' );
		await page.click( '[data-drag-undo]' );
		check( ! await page.$( '[data-drag-key="1"] [data-clear-choice]' ), 'Undo restores the clear preference and preview' );
		await page.click( setting );
		await page.click( '[data-builder-save]' );
		await page.waitForFunction( () => document.querySelector( '[data-builder-save-state]' )?.textContent === 'Changes saved' );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.$eval( '[data-form-builder]', ( node ) => node.logicalFormsBuilder.selectField( 1 ) );
		check( await page.$eval( setting, ( input ) => input.checked ), 'Save and reload persist the admin preference' );
		await page.$eval( '[data-form-builder]', ( node ) => node.logicalFormsBuilder.selectField( 5 ) );
		check( await page.$eval( setting, ( input ) => ! input.checked && ! input.closest( '.logical-forms-settings-field' ).hidden ), 'Single Image Choices exposes the default-off General checkbox' );
		await page.click( setting );
		check( !! await page.$( '[data-drag-key="5"] [data-clear-choice]' ), 'Image Choices previews the clearing preference locally' );
		await page.select( '[data-setting-key=selection_mode]', 'multiple' );
		check( await page.$eval( setting, ( input ) => input.checked && input.closest( '.logical-forms-settings-field' ).hidden ) && ! await page.$( '[data-drag-key="5"] [data-clear-choice]' ), 'Multiple mode hides the setting and control while retaining the preference' );
		await page.select( '[data-setting-key=selection_mode]', 'single' );
		check( await page.$eval( setting, ( input ) => input.checked && ! input.closest( '.logical-forms-settings-field' ).hidden ) && !! await page.$( '[data-drag-key="5"] [data-clear-choice]' ), 'Returning to single mode restores the preference and preview' );
		await page.click( '[data-builder-save]' );
		await page.waitForFunction( () => document.querySelector( '[data-builder-save-state]' )?.textContent === 'Changes saved' );
		await page.reload( { waitUntil: 'networkidle0' } );
		await page.$eval( '[data-form-builder]', ( node ) => node.logicalFormsBuilder.selectField( 5 ) );
		check( await page.$eval( setting, ( input ) => input.checked ), 'Save and reload persist the Image Choices preference' );
		check( errors.length === 0, 'No browser runtime errors: ' + errors.join( '; ' ) );
		fs.writeFileSync( directory + 'browser.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
