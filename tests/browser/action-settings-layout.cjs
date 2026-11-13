/**
 * Native action settings and list commands on recorded disposable forms only.
 * Run entries-admin-fixtures setup/cookies first and cleanup after acceptance.
 */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const puppeteer = require( 'puppeteer-core' );
const root = path.resolve( __dirname, '../..' );
const fixture = JSON.parse( fs.readFileSync( path.join( root, '.cache/entries-admin-fixtures.json' ) ) );
const directory = path.join( root, '.cache/action-settings' );
const checks = [];
const errors = [];

/** Record observable behavior without logging credentials or owner data. */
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
	const base = 'https://gmwdev.local/wp-admin/admin.php?page=logical-forms-forms&form_id=' + fixture.forms[ 0 ] + '&view=settings&section=';
	let failure;
	await page.setCookie( ...fixture.cookies.administrator );
	await page.setViewport( { width: 1800, height: 1050 } );
	page.on( 'pageerror', ( error ) => errors.push( error.message ) );
	page.on( 'dialog', ( dialog ) => dialog.accept() );

	/** Load a native settings route and remove only unrelated WordPress tours. */
	async function go( url ) {
		await page.goto( url, { waitUntil: 'networkidle0' } );
		await page.evaluate( () => document.querySelectorAll( '.wp-pointer' ).forEach( ( node ) => node.remove() ) );
	}

	/** Edit through the existing field bindings; native controls remain authoritative. */
	async function edit( selector, value ) {
		await page.$eval( selector, ( node, text ) => {
			node.value = text;
			node.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			node.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}, value );
	}

	/** Follow the existing protected native POST/redirect without intercepting it. */
	async function submit( selector = '.logical-forms-general-save[type=submit]' ) {
		await Promise.all( [ page.waitForNavigation( { waitUntil: 'networkidle0' } ), page.click( selector ) ] );
	}

	/** Inspect only successful native controls, not unrelated provider markup. */
	async function payload() {
		return page.$eval( '[data-confirmation-settings], [data-notification-settings]', ( form ) => Object.fromEntries( new FormData( form ).entries() ) );
	}

	/** Insert the existing Entry ID tag, retaining the target's selection binding. */
	async function insertEntryTag( selector, prefix ) {
		await edit( selector, prefix );
		await page.$eval( selector, ( node ) => { node.focus(); node.setSelectionRange( node.value.length, node.value.length ); } );
		const picker = await page.$eval( selector, ( node ) => '[data-editor-id="' + node.id + '"]' );
		check( await page.$eval( selector, ( input ) => {
			const field = input.closest( '.logical-forms-action-merge-field' );
			const label = field.querySelector( 'label, .logical-forms-settings-label-row' ).getBoundingClientRect();
			const button = field.querySelector( '[data-merge-open]' ).getBoundingClientRect();
			const control = input.getBoundingClientRect();
			return Math.abs( control.top - label.bottom - 8 ) < 2 && Math.abs( button.top - control.top ) < 2 && button.left >= control.right;
		} ), 'Merge-tag button aligns with its input and preserves the standard label gap' );
		await page.click( picker + ' [data-merge-open]' );
		check( await page.$eval( picker + ' [data-merge-panel]', ( node ) => { const box = node.getBoundingClientRect(); return box.left >= 0 && box.right <= innerWidth; } ), 'Merge-tag picker stays inside the current viewport' );
		await page.click( picker + ' [data-merge-value="{entry_id}"]' );
		check( await page.$eval( selector, ( node, text ) => node.value === text + '{entry_id}', prefix ), 'Merge tag inserts into its unchanged native target' );
	}

	/** Exercise local rules through the existing modal and hidden predicate value. */
	async function conditions() {
		await page.click( '[data-condition-manage]' );
		await page.click( '[data-condition-key=enabled]' );
		await page.select( '[data-condition-key=source]', '[1,""]' );
		await edit( '[data-condition-key=value]', 'Ada' );
		await page.click( '[data-condition-done]' );
		check( await page.$eval( '[name=conditional_logic]', ( node ) => { const value = JSON.parse( node.value ); return value.enabled && value.rules[ 0 ].value === 'Ada'; } ), 'Condition modal still updates the native predicate locally' );
		check( await page.$eval( '[data-condition-manage]', ( node ) => document.activeElement === node ), 'Condition modal restores focus to the existing trigger' );
	}

	try {
		await go( base + 'confirmations' );
		check( await page.$eval( '.logical-forms-form-header-brand img', async ( image ) => {
			await image.decode();
			return image.naturalWidth === 1400 && new URL( image.src ).pathname.endsWith( '/logical-forms-full-charcoal.png' );
		} ), 'The form header uses the supplied Logical Forms logo' );
		const confirmationUrl = await page.$eval( '.logical-forms-action-title a', ( node ) => node.href );
		check( await page.$eval( '.logical-forms-action-row', ( node ) => Boolean( document.getElementById( node.getAttribute( 'aria-labelledby' ) ) ) && ! node.querySelector( '[data-notification-operation=delete]' ) ), 'Default confirmation card has a named heading and no Delete command' );
		await go( confirmationUrl );
		check( await page.$$eval( '.logical-forms-action-settings > section > h2', ( nodes ) => nodes.map( ( node ) => node.textContent ).join( '/' ) === 'Details/Response' ), 'Confirmation uses the reviewed Details/Response sections' );
		check( ! await page.$( '[data-condition-manage]' ) && await page.$eval( '[name=default_enabled]', ( node ) => node.disabled ), 'Default confirmation retains its protected enabled state and no rules' );
		const complete = await payload();
		check( complete.complete === '1' && complete._wpnonce && complete.enabled === '1', 'Confirmation retains completion, nonce and default enabled proof' );
		await page.select( '[name="settings[mode]"]', 'redirect' );
		await edit( '[name="settings[url]"]', 'https://example.test/receipt' );
		await insertEntryTag( '[name="settings[query_parameters]"]', 'reference=' );
		const redirect = await payload();
		check( redirect[ 'settings[url]' ] && ! Object.hasOwn( redirect, 'settings[page_id]' ) && ! Object.hasOwn( redirect, 'settings[message]' ), 'Redirect mode submits only its existing active destination controls' );
		await submit();
		check( await page.$eval( '[data-confirmation-settings]', ( node ) => node.dataset.saved === 'true' ), 'Redirect and query parameters save through native PHP validation' );
		await page.select( '[name="settings[mode]"]', 'page' );
		const pageField = '#logical-forms-confirmation-page_id';
		const [ previousPage, pageId ] = await page.$eval( pageField, ( node ) => Object.keys( node.tomselect.options ).slice( 0, 2 ) );

		for ( const id of [ previousPage, pageId ] ) {
			const option = '.ts-dropdown [data-selectable][data-value="' + id + '"]';
			await page.click( '.logical-forms-settings-field:has(' + pageField + ') .ts-control' );
			await page.waitForSelector( option, { visible: true } );
			await page.click( option );
			await page.evaluate( () => new Promise( ( resolve ) => requestAnimationFrame( () => requestAnimationFrame( resolve ) ) ) );
			check( await page.$eval( pageField, ( node, value ) => node.value === value && ! node.tomselect.isOpen, id ), 'Choosing a page closes the searchable dropdown after the first selection and replacements' );
		}

		await submit();
		check( await page.$eval( '[name="settings[page_id]"]', ( node, id ) => node.value === id, pageId ) && ( await payload() )[ 'settings[mode]' ] === 'page', 'Page mode retains its selected published destination' );
		await page.select( '[name="settings[mode]"]', 'message' );
		await page.evaluate( () => { const editor = tinymce.get( 'logical-forms-confirmation-message' ); editor.setContent( '<p>Thank you {entry_id}</p>' ); editor.save(); } );
		await submit();
		check( ( await payload() )[ 'settings[message]' ].includes( 'Thank you {entry_id}' ), 'Visual confirmation content still syncs into the saved message' );

		await go( base + 'confirmations&confirmation=new' );
		await edit( '[name=name]', 'QA conditional response' );
		await conditions();
		await submit();
		const alternativeId = await page.$eval( '[data-confirmation-settings]', ( node ) => node.dataset.actionId );
		check( Number( alternativeId ) > 0 && JSON.parse( ( await payload() ).conditional_logic ).enabled, 'New alternative saves its condition without changing its initial inactive state' );
		await go( base + 'confirmations' );
		const alternative = '[data-action-row="' + alternativeId + '"]';
		check( await page.$eval( alternative + ' .logical-forms-action-title > span', ( node ) => node.textContent.includes( 'Disabled' ) && node.textContent.includes( 'Conditional' ) ), 'Inactive card states Disabled without hiding its condition summary' );
		await submit( alternative + ' [data-notification-operation=toggle] button' );
		check( await page.$eval( alternative + ' [role=switch]', ( node ) => node.getAttribute( 'aria-checked' ) === 'true' ), 'Native list toggle enables only the selected alternative' );
		await go( await page.$eval( alternative + ' [data-notification-duplicate]', ( node ) => node.href ) );
		check( await page.$eval( '[data-confirmation-settings]', ( node ) => node.dataset.actionId === '0' ) && ! await page.$eval( '[name=enabled]', ( node ) => node.checked ) && JSON.parse( ( await payload() ).conditional_logic ).rules[ 0 ].value === 'Ada', 'Duplicate opens a disabled draft with the same conditions' );
		await edit( '[name=name]', 'QA copied response' );
		await submit();
		const copyId = await page.$eval( '[data-confirmation-settings]', ( node ) => node.dataset.actionId );
		await go( base + 'confirmations' );
		const copy = '[data-action-row="' + copyId + '"]';
		await submit( copy + ' [data-notification-operation=up] button' );
		check( await page.$eval( '.logical-forms-action-row', ( node, id ) => node.dataset.actionRow === id, copyId ), 'Native priority command still reorders confirmation alternatives' );
		await submit( copy + ' [data-notification-operation=down] button' );
		check( await page.$$eval( '[data-action-row]', ( nodes, ids ) => nodes.map( node => node.dataset.actionRow ).join( '/' ) === ids.join( '/' ), [ alternativeId, copyId, '1' ] ), 'Moving an alternative back down keeps the default last' );
		await page.evaluate( () => document.addEventListener( 'logicalforms:settings.action.before_remove', ( event ) => event.preventDefault(), { once: true } ) );
		await page.click( copy + ' [data-notification-operation=delete] button' );
		check( await page.$( copy ), 'Existing removal veto leaves the selected card in place' );
		await submit( copy + ' [data-notification-operation=delete] button' );
		check( ! await page.$( copy ) && await page.$( alternative ), 'Native Delete removes only the selected copied alternative' );

		await go( base + 'notifications&notification=new' );
		check( await page.$$eval( '.logical-forms-action-settings > section > h2', ( nodes ) => nodes.map( ( node ) => node.textContent ).join( '/' ) === 'Details/Recipients/Sender/Content' ), 'Notification sections follow Details/Recipients/Sender/Content' );
		check( ! await page.$( '.logical-forms-general-advanced' ) && await page.$eval( '[name="settings[bcc]"]', ( node ) => node.getBoundingClientRect().height > 0 && node.closest( 'section' ).querySelector( 'h2' ).textContent === 'Recipients' ), 'CC/BCC are visible under Recipients without Advanced' );
		await edit( '[name=name]', 'QA grouped notification' );
		check( await page.$eval( '[name="settings[to]"]', ( input ) => input.value === '{admin_email}' ), 'New notifications default to the administrator tag' );

		for ( const key of [ 'to', 'cc', 'bcc', 'reply_to', 'from_name', 'from_email' ] ) {
			const input = '[name="settings[' + key + ']"]';
			const picker = '[data-editor-id="logical-forms-notification-' + key + '"]';
			await edit( input, '' );
			await page.click( picker + ' [data-merge-open]' );
			await page.click( picker + ' [data-merge-value="{field:1}"]' );
			check( await page.$eval( input, ( node ) => node.value === '{field:1}' ), key + ' picker inserts a Text field tag' );
		}

		await edit( '[name="settings[to]"]', 'recipient@example.test' );
		await edit( '[name="settings[cc]"]', 'copy@example.test' );
		await edit( '[name="settings[bcc]"]', 'blind@example.test' );
		await edit( '[name="settings[from_name]"]', 'QA sender' );
		await edit( '[name="settings[from_email]"]', '{admin_email}' );
		await edit( '[name="settings[reply_to]"]', '{field:2}' );
		check( await page.$$eval( '#logical-forms-notification-sender + div input[name]', ( inputs ) =>
			inputs.map( ( input ) => input.name ).join( '/' ) === 'settings[reply_to]/settings[from_name]/settings[from_email]'
		), 'Reply-To appears first in Sender' );
		await insertEntryTag( '[name="settings[subject]"]', 'Receipt ' );
		await conditions();
		await submit();
		const notificationUrl = page.url();
		const notification = await payload();
		check( notification[ 'settings[to]' ] === 'recipient@example.test' && notification[ 'settings[cc]' ] === 'copy@example.test' && notification[ 'settings[bcc]' ] === 'blind@example.test', 'Native notification Save preserves all recipient values' );
		check( notification[ 'settings[from_name]' ] === 'QA sender' && notification[ 'settings[from_email]' ] === '{admin_email}' && notification[ 'settings[reply_to]' ] === '{field:2}' && notification[ 'settings[subject]' ] === 'Receipt {entry_id}', 'Native Save preserves sender, field reference and subject merge tag' );
		await edit( '[name="settings[bcc]"]', 'not-an-email' );
		await submit();
		check( await page.$eval( '[data-notification-settings]', ( node ) => node.dataset.hasError === 'true' ) && await page.$eval( '[name="settings[bcc]"]', ( node ) => node.value === 'not-an-email' && node.getBoundingClientRect().height > 0 ), 'PHP rejection retains the invalid BCC draft in the visible Recipients section' );
		await go( notificationUrl );
		check( ( await payload() )[ 'settings[bcc]' ] === 'blind@example.test', 'Rejected notification draft does not overwrite the saved recipient' );
		await page.setViewport( { width: 390, height: 950 } );
		await insertEntryTag( '[name="settings[subject]"]', 'Mobile ' );
		check( await page.evaluate( () => document.documentElement.scrollWidth <= innerWidth ), 'Open mobile merge picker does not widen the page' );
		await page.screenshot( { path: path.join( directory, 'notification-mobile.png' ), fullPage: true } );

		await page.setJavaScriptEnabled( false );
		await go( notificationUrl );
		const native = await payload();
		const keys = [ 'to', 'cc', 'bcc', 'reply_to', 'from_name', 'from_email', 'subject', 'message' ];
		check( keys.every( ( key ) => Object.hasOwn( native, 'settings[' + key + ']' ) ), 'No-JS notification retains every native provider control' );
		check( await page.$( 'noscript details' ), 'No-JS copyable merge tags remain available' );
		await edit( '[name="settings[cc]"]', 'native-copy@example.test' );
		await submit();
		check( ( await payload() )[ 'settings[cc]' ] === 'native-copy@example.test' && JSON.parse( ( await payload() ).conditional_logic ).enabled, 'No-JS Save retains edited recipients and existing conditions' );
		for ( const mode of [ 'page', 'redirect', 'message' ] ) {
			await go( confirmationUrl );
			await page.select( '[name="settings[mode]"]', mode );
			await edit( '[name="settings[url]"]', 'https://example.test/native' );
			await page.select( '[name="settings[page_id]"]', pageId );
			await edit( '[name="settings[message]"]', '<p>Native confirmation</p>' );
			await submit();
			check( await page.$eval( '[data-confirmation-settings]', ( node ) => node.dataset.saved === 'true' ) && ( await payload() )[ 'settings[mode]' ] === mode, 'No-JS ' + mode + ' confirmation saves through the existing PHP mode selection' );
		}
		check( errors.length === 0, 'No product JavaScript errors in action workflow acceptance' );
	} catch ( error ) {
		failure = error;
		await page.screenshot( { path: path.join( directory, 'failure.png' ), fullPage: true } );
	} finally {
		fs.writeFileSync( path.join( directory, 'browser.json' ), JSON.stringify( { checks, errors, failure: failure?.message }, null, 2 ) );
		await browser.close();
	}
	if ( failure ) {
		throw failure;
	}
} )().catch( ( error ) => { console.error( error ); process.exitCode = 1; } );
