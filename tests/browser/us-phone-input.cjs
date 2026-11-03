/** Isolated browser editing/clipboard-style/IME/history checks without database writes. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { chromium } = require( process.env.PLAYWRIGHT_MODULE || 'playwright' );
const root = path.resolve( __dirname, '../..' );
const checks = [];

/** Record an observable editing guarantee or fail with its explanation. */
function assert( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
}

( async () => {
	const browser = await chromium.launch( {
		headless: true,
		executablePath: process.env.CHROME_EXECUTABLE,
	} );
	try {
		const page = await browser.newPage();
		await page.setContent( `
			<form class="logical-forms" data-processing-label="Sending">
				<input type="tel" data-phone-format="us" aria-label="Phone">
				<input type="tel" data-phone-format="us" value="2025550123" readonly aria-label="Read only">
				<input type="tel" data-phone-format="us" value="2025550123" disabled aria-label="Disabled">
				<button type="submit">Send</button>
			</form>
		` );
		await page.addScriptTag( { path: path.join( root, 'build/js/frontend.min.js' ) } );
		const phone = page.getByLabel( 'Phone', { exact: true } );
		assert(
			( await page.getByLabel( 'Read only' ).inputValue() ) === '2025550123' &&
				( await page.getByLabel( 'Disabled' ).inputValue() ) === '2025550123',
			'Read-only and disabled controls remain untouched'
		);
		await phone.pressSequentially( '2025550123' );
		await phone.press( 'ControlOrMeta+z' );
		assert(
			( await phone.inputValue() ).replace( /\D/g, '' ).length < 10,
			'Native Undo remains functional during masked typing'
		);
		await phone.press( 'ControlOrMeta+Shift+z' );
		assert(
			( await phone.inputValue() ) === '(202) 555-0123',
			'Native Redo restores formatted typing'
		);
		await phone.fill( '' );
		await phone.evaluate( ( input ) => {
			input.value = '2025';
			input.dispatchEvent( new InputEvent( 'input', { bubbles: true, isComposing: true } ) );
		} );
		assert(
			( await phone.inputValue() ) === '2025',
			'Active composition is not rewritten mid-edit'
		);
		await phone.dispatchEvent( 'compositionend' );
		assert(
			( await phone.inputValue() ) === '(202) 5',
			'Composition completion restores presentation'
		);
		const paste = '+1 202 555 0123 ext. 0042';
		await phone.fill( '' );
		const allowed = await phone.evaluate(
			( input, data ) =>
				input.dispatchEvent(
					new InputEvent( 'beforeinput', {
						bubbles: true,
						cancelable: true,
						inputType: 'insertFromPaste',
						data,
					} )
				),
			paste
		);
		assert( allowed, 'Paste events are not blocked by the single-character typing filter' );
		await page.keyboard.insertText( paste );
		assert(
			( await phone.inputValue() ) === '+1 (202) 555-0123 ext. 0042',
			'Bulk inserted prefix/extension data is fully retained and formatted'
		);
		await phone.fill( '' );
		await page.keyboard.insertText( '202bad5550123' );
		assert(
			( await phone.inputValue() ) === '202bad5550123',
			'Malformed bulk inserted data stays visible instead of becoming another number'
		);
		await phone.press( 'ControlOrMeta+a' );
		await phone.press( 'Backspace' );
		assert(
			( await phone.inputValue() ) === '',
			'Select-all deletion leaves a truly empty control without mask scaffolding'
		);
		await phone.pressSequentially( '12025550123x0042' );
		assert(
			( await phone.inputValue() ) === '1 (202) 555-0123 x0042',
			'Sequential typing supports an unpunctuated country prefix and x extension'
		);
		console.log( checks.length + ' isolated browser input checks passed.' );
	} finally {
		fs.writeFileSync(
			path.join( root, 'artifacts/us-phone/input-browser.json' ),
			JSON.stringify( checks, null, 2 )
		);
		await browser.close();
	}
} )().catch( ( error ) => {
	console.error( error.stack );
	process.exitCode = 1;
} );
