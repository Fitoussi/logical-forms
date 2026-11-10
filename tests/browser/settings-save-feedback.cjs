/**
 * Shared Save feedback on disposable forms; controllers and native POST stay in use.
 * Run entries-admin-fixtures setup/cookies first and cleanup after acceptance.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/settings-save-feedback' );
const checks = [];
const errors = [];

/** Record acceptance without exposing owner values or session cookies. */
function check( condition, label ) {
	assert.ok( condition, label );
	checks.push( label );
	console.log( 'PASS ' + label );
}

( async () => {
	fs.mkdirSync( directory, { recursive: true } );
	const browser = await puppeteer.launch( {
		executablePath: '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
		headless: true,
		pipe: true,
		args: [ '--ignore-certificate-errors' ],
	} );
	const page = await browser.newPage();
	const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms[ 0 ] + '&view=settings';
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1800, height: 1050 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'dialog', ( dialog ) => dialog.accept() );

	/** Load an editor; dismiss only the unrelated WordPress onboarding overlays. */
	async function go( url ) {
		await page.goto( url, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Change a native control using the editor's existing input/change bindings. */
	async function edit( selector, value ) {
		await page.$eval( selector, ( node, text ) => { node.value = text; node.dispatchEvent( new Event( 'input', { bubbles: true } ) ); }, value );
	}

	/** Read shared feedback and busy state while leaving the native save untouched. */
	async function feedback() {
		return page.$eval( '.logical-forms-general-save[type=submit]', ( button ) => ( {
			label: button.textContent,
			disabled: button.disabled,
			busy: button.getAttribute( 'aria-busy' ),
			formBusy: button.form.getAttribute( 'aria-busy' ),
			status: button.form.querySelector( '[data-general-save-state]' ).textContent,
			spinner: getComputedStyle( button.querySelector( '.logical-forms-general-save-spinner' ) ).display,
			error: button.form.dataset.hasError,
			saved: button.form.dataset.saved,
		} ) );
	}

	/** Follow the existing native submit and redirect; invalid drafts rerender normally. */
	async function save() {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( '.logical-forms-general-save[type=submit]' ) ] );
	}

	try {
		for ( const section of [ 'general', 'appearance', 'confirmations', 'notifications' ] ) {
			await go( base + '&section=' + section );
			if ( section === 'confirmations' || section === 'notifications' ) {
				check( ! await page.$( '[data-general-save-state]' ) && ! await page.$( '.logical-forms-general-save-spinner' ), section + ' list Add action stays outside Save feedback' );
				await go( await page.$eval( '.logical-forms-action-title h2 a', ( node ) => node.href ) );
			}
			const editorUrl = page.url();
			const input = section === 'general' ? '[name=title]' : ( section === 'appearance' ? '[name="settings[font_size]"]' : '[name=name]' );
			const original = await page.$eval( input, ( node ) => node.value );
			const changed = section === 'appearance' ? '15' : section + ' feedback ' + Date.now();
			let state = await feedback();
			check( state.status === '' && state.label === 'Save changes' && ! state.disabled && state.spinner === 'none', section + ' clean editor has quiet feedback and enabled Save' );
			await edit( input, changed );
			check( ( await feedback() ).status === 'Unsaved changes', section + ' edits show Unsaved changes' );
			await edit( input, original );
			check( ( await feedback() ).status === '', section + ' reverted changes return to a quiet header' );
			await edit( input, changed );
			await page.$eval( '.logical-forms-general-save[type=submit]', ( button ) => button.form.addEventListener( 'logicalforms:settings.save.before', ( event ) => event.preventDefault(), { once: true } ) );
			await page.click( '.logical-forms-general-save[type=submit]' );
			state = await feedback();
			check( ! state.disabled && ! state.busy && state.label === 'Save changes', section + ' save.before veto leaves the button usable' );
			await page.$eval( '.logical-forms-general-save[type=submit]', ( button ) => button.form.addEventListener( 'submit', ( event ) => event.preventDefault(), { once: true } ) );
			await page.click( '.logical-forms-general-save[type=submit]' );
			await page.evaluate( () => new Promise( ( resolve ) => window.setTimeout( resolve, 0 ) ) );
			check( ! ( await feedback() ).disabled, section + ' later native submit cancellation does not enter busy state' );

			await page.emulateMediaFeatures( [ { name: 'prefers-reduced-motion', value: 'reduce' } ] );
			// Observe the accepted native submit in-page; do not pause its network request.
			// window.name carries only this fixture's UI booleans/labels across its redirect.
			await page.$eval( '.logical-forms-general-save[type=submit]', ( button ) => button.form.addEventListener( 'submit', () => {
				queueMicrotask( () => {
					const form = button.form;
					const spinner = getComputedStyle( button.querySelector( '.logical-forms-general-save-spinner' ) );
					window.name = JSON.stringify( {
						disabled: button.disabled, busy: button.getAttribute( 'aria-busy' ), formBusy: form.getAttribute( 'aria-busy' ),
						label: button.textContent, status: form.querySelector( '[data-general-save-state]' ).textContent,
						spinner: spinner.display, animation: spinner.animationName,
						complete: form.querySelector( '[name=complete]' ).value, nonce: Boolean( form.querySelector( '[name=nonce]' ).value ),
					} );
				} );
			}, { once: true } ) );
			await save();
			const submitted = await page.evaluate( () => { const state = JSON.parse( window.name ); window.name = ''; return state; } );
			check( submitted.disabled && submitted.busy === 'true' && submitted.formBusy === 'true' && submitted.spinner !== 'none' && submitted.label === 'Saving…' && submitted.status === 'Saving…', section + ' accepted Save shows spinner, Saving and busy/disabled state' );
			check( submitted.complete === '1' && submitted.nonce, section + ' retains its protected complete native controls' );
			check( submitted.animation === 'none', section + ' reduced motion keeps a static saving indicator' );
			await page.emulateMediaFeatures( [] );
			state = await feedback();
			check( state.saved === 'true' && state.status === 'Changes saved' && ! state.disabled && state.label === 'Save changes', section + ' receipt-verified success restores Save and shows Changes saved' );
			check( await page.$eval( input, ( node, value ) => node.value === value, changed ), section + ' edited value persists through the original save path' );
			await page.waitForFunction( () => document.querySelector( '[data-general-save-state]' ).textContent === '' );
			check( ! ( await feedback() ).disabled, section + ' success feedback expires without disabling Save' );

			// An incomplete held version must fail on PHP without committing the edited value.
			await edit( input, section === 'appearance' ? '16' : 'Rejected draft ' + section );
			await edit( '[name=version]', '0' );
			await save();
			state = await feedback();
			check( state.error === 'true' && state.status === 'Unsaved changes' && ! state.disabled && state.label === 'Save changes' && state.spinner === 'none', section + ' PHP rejection retains an editable draft with unsaved feedback' );
			await go( editorUrl );
			check( await page.$eval( input, ( node, value ) => node.value === value, changed ), section + ' rejected draft does not overwrite saved configuration' );
			await page.setJavaScriptEnabled( false );
			await go( editorUrl );
			const nativeValue = section === 'appearance' ? '17' : 'Native ' + section;
			await edit( input, nativeValue );
			await save();
			state = await feedback();
			check( state.saved === 'true' && state.status === 'Changes saved' && ! state.disabled && state.label === 'Save changes', section + ' no-JS native Save returns its verified success and enabled control' );
			await page.setJavaScriptEnabled( true );
		}

		for ( const area of [ 'confirmations', 'notifications' ] ) {
			await go( base + '&section=' + area + ( area === 'confirmations' ? '&confirmation=new' : '&notification=new' ) );
			await page.$eval( '.logical-forms-general-save[type=submit]', ( button ) => {
				button.form.noValidate = true;
				button.form.addEventListener( 'logicalforms:settings.action.before_add', ( event ) => { button.dataset.vetoed = 'true'; event.preventDefault(); }, { once: true } );
			} );
			await page.click( '.logical-forms-general-save[type=submit]' );
			check( await page.$eval( '.logical-forms-general-save[type=submit]', ( button ) => button.dataset.vetoed === 'true' ) && ! ( await feedback() ).disabled && ( await feedback() ).label === 'Save changes', area + ' before_add veto retains the original button state' );
		}
		check( errors.length === 0, 'No product JavaScript errors during shared Save acceptance' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message || null }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) { throw failure; }
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
