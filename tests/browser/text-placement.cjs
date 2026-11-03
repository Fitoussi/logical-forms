/** Verify DOM and visual placement through browser and native form workflows. */
const fs = require( 'node:fs' );
const { execFileSync } = require( 'node:child_process' );
const puppeteer = require( 'puppeteer-core' );
const fixture = JSON.parse( fs.readFileSync( '.cache/text-placement/fixture.json' ) );
const checks = [];
const errors = [];

/** Record observable checks without exposing temporary cookies or user data. */
function check( valid, message ) {
	if ( ! valid ) throw new Error( message );
	checks.push( message );
	console.log( 'PASS ' + message );
}

/** Switch only the recorded fixture's submission transport through PHP. */
function command( mode ) {
	execFileSync( 'bash', [ 'tools/wp-local', '--skip-plugins', '--skip-themes', '--user=1', 'eval',
		'require WP_PLUGIN_DIR . "/logical-forms/logical-forms.php"; require LFORMS_PATH . "tests/integration/text-placement-fixtures.php";',
	], { env: { ...process.env, LFORMS_PLACEMENT_QA: mode }, stdio: 'pipe' } );
}

/** Edit as a visitor and notify the existing form-scoped validators. */
async function edit( page, selector, value ) {
	await page.$eval( selector, ( input, value ) => {
		input.value = value;
		input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		input.dispatchEvent( new FocusEvent( 'blur' ) );
	}, value );
}

/** Check the actual node order as well as its vertical rendered position. */
async function placement( page, fieldId, selector, position ) {
	return page.$eval( '[data-field-id="' + fieldId + '"]', ( field, args ) => {
		const message = field.querySelector( args.selector );
		const control = field.querySelector( ':scope > .logical-forms-control' );
		if ( ! message || ! control ) return false;
		const before = !! ( message.compareDocumentPosition( control ) & Node.DOCUMENT_POSITION_FOLLOWING );
		const input = control.querySelector( 'input:not([type=hidden]),select,textarea' );
		const box = message.getBoundingClientRect();
		const inputBox = input.getBoundingClientRect();
		return args.position === 'above'
			? before && box.bottom <= inputBox.top + 1
			: ! before && box.top >= inputBox.bottom - 1;
	}, { selector, position } );
}

/** Wait for local navigation, AJAX or a full reload as configured. */
async function next( page, mode, javascript ) {
	const selector = '[data-logical-page]:not([hidden]) [data-page-next]';
	if ( ! javascript || mode === 'reload' ) {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	} else if ( mode === 'ajax' ) {
		await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ), page.click( selector ) ] );
		await page.waitForFunction( () => ! document.querySelector( 'form.logical-forms' ).hasAttribute( 'aria-busy' ) );
	} else {
		await page.click( selector );
	}
}

/** Submit without skipping PHP checks, using the configured transport. */
async function submit( page, mode, javascript ) {
	const selector = '.logical-forms-actions button[type=submit]';
	if ( javascript && mode === 'ajax' ) {
		await Promise.all( [ page.waitForResponse( ( response ) => response.url().includes( '/submissions' ) && response.request().method() === 'POST' ), page.click( selector ) ] );
	} else {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	}
}

/** Exercise both message sides, including PHP compound errors without JS. */
async function flow( browser, mode, position, javascript ) {
	const context = await browser.createIncognitoBrowserContext();
	const page = await context.newPage();
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	await page.setJavaScriptEnabled( javascript );
	await page.goto( fixture.urls[ position ], { waitUntil: 'networkidle0' } );
	const label = mode + '/' + position + '/' + ( javascript ? 'JS' : 'no-JS' );
	check( await placement( page, 1, '.logical-forms-field-description', position ), label + ': description DOM and visual order' );
	if ( javascript ) {
		await page.click( '[data-logical-page]:not([hidden]) [data-page-next]' );
		await page.waitForSelector( '[data-field-id="1"] > .logical-forms-field-error' );
	} else {
		await next( page, mode, false );
		check( await page.$eval( '[data-name-input=first]', ( input, position ) => {
			const row = input.parentElement;
			const error = row.querySelector( '.logical-forms-field-error' );
			return error && ( !! ( error.compareDocumentPosition( input ) & Node.DOCUMENT_POSITION_FOLLOWING ) ) === ( position === 'above' );
		}, position ), label + ': PHP component error follows placement' );
	}
	check( await placement( page, 1, ':scope > .logical-forms-field-error', position ), label + ': Required feedback DOM and visual order' );
	await edit( page, '[data-name-input=first]', 'Alex' );
	await edit( page, '[name="logical_forms[fields][1]"]', 'taken' );
	if ( mode !== 'js' || ! javascript ) {
		await next( page, mode, javascript );
		check( await placement( page, 1, ':scope > .logical-forms-field-error', position ), label + ': PHP uniqueness feedback placement' );
	}
	await edit( page, '[name="logical_forms[fields][1]"]', 'visit-' + Date.now() + '-' + Math.random() );
	await next( page, mode, javascript );
	check( await page.$eval( '[name="logical_forms[page]"]', ( input ) => input.value ) === '2', label + ': navigation retained' );
	check( await placement( page, 6, '.logical-forms-field-description', position ), label + ': Email grid description has its own row' );
	await edit( page, '[data-email-primary]', 'visitor@example.test' );
	await edit( page, '[data-email-confirmation]', 'different@example.test' );
	if ( javascript ) {
		await page.waitForSelector( '[data-field-id="6"] > .logical-forms-input-error' );
		check( await placement( page, 6, '.logical-forms-input-error', position ), label + ': live Email feedback placement' );
	} else {
		await submit( page, mode, false );
		check( await placement( page, 6, ':scope > .logical-forms-field-error', position ), label + ': native Email error placement' );
	}
	await edit( page, '[data-email-confirmation]', 'visitor@example.test' );
	await edit( page, '[name="logical_forms[fields][7]"]', 'completed' );
	await submit( page, mode, javascript );
	await page.waitForSelector( '.logical-forms-confirmation' );
	check( true, label + ': successful submission' );
	await context.close();
}

( async () => {
	const browser = await puppeteer.launch( { executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', headless: true, ignoreHTTPSErrors: true } );
	try {
		for ( const mode of [ 'ajax', 'reload', 'js' ] ) {
			command( mode );
			for ( const position of [ 'above', 'below' ] ) {
				for ( const javascript of [ true, false ] ) await flow( browser, mode, position, javascript );
			}
		}
		check( errors.length === 0, 'No JavaScript runtime errors' );
		const page = await browser.newPage();
		await page.setCookie( ...fixture.cookies );
		await page.goto( 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms.above, { waitUntil: 'networkidle0' } );
		await page.click( '[data-drag-key="2"]' );
		await page.click( '[data-setting-group="appearance"] summary' );
		const control = '[data-setting-key="sub_label_position"]';
		await page.select( control, 'below' );
		check( await page.$eval( '[data-drag-key="2"] [data-name-input=first]', ( input ) => !! ( input.compareDocumentPosition( input.parentElement.querySelector( 'label' ) ) & Node.DOCUMENT_POSITION_FOLLOWING ) ), 'Builder moves sub-label locally' );
		fs.mkdirSync( 'artifacts/text-placement', { recursive: true } );
		await page.screenshot( { path: 'artifacts/text-placement/builder.png', fullPage: true } );
		fs.writeFileSync( 'artifacts/text-placement/browser.json', JSON.stringify( checks, null, 2 ) );
	} finally {
		await browser.close();
	}
} )().catch( ( error ) => { console.error( error.stack ); process.exitCode = 1; } );
