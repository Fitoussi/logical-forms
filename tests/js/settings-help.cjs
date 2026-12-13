/** Exercise help interaction and the shared boolean reader with real PHP markup. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const dom = new JSDOM( fs.readFileSync( fixturePath( '.cache/settings-help/controls.html' ), 'utf8' ), {
	url: 'https://logical-forms.test/wp-admin/',
	runScripts: 'outside-only',
	pretendToBeVisual: true,
} );
const { window } = dom;
const { document } = window;
const bundle = buildSync( {
	entryPoints: [ 'src/Admin/Dashboard/UI/assets/js/_help.js' ],
	bundle: true,
	write: false,
	format: 'iife',
	globalName: 'HelpProbe',
} );
window.eval( bundle.outputFiles[ 0 ].text );
window.eval( wordpressJQuery() );
window.eval( fs.readFileSync( 'build/js/setting-controls.min.js', 'utf8' ) );
const root = document.querySelector( '[data-settings-owner]' );
const help = root.querySelector( '[data-settings-tooltip]' );
const trigger = help.querySelector( 'summary' );
const control = root.querySelector( '[data-setting-control=toggle]' );
let changes = 0;
let checks = 0;
root.addEventListener( 'input', () => changes++ );
root.addEventListener( 'change', () => changes++ );

/** Compare one observable outcome, counting only successful checks. */
function check( actual, expected, message ) {
	assert.equal( actual, expected, message );
	checks++;
}

/** Dispatch a bubbling mouse event with an explicit previous/next hover target. */
function mouse( target, type, relatedTarget = null ) {
	target.dispatchEvent( new window.MouseEvent( type, { bubbles: true, relatedTarget } ) );
}

( async () => {
	trigger.click();
	check( help.open, true, 'Native help activation works without the help script' );
	trigger.click();
	check( help.open, false, 'Native help can close without the help script' );
	window.HelpProbe.mountHelp( root );
	check( help.open, false, 'Help initially collapsed' );
	mouse( trigger, 'mouseover' );
	check( help.open, true, 'Hover reveals help' );
	mouse( trigger, 'mouseout', help.lastElementChild );
	check( help.open, true, 'Crossing into help text keeps it visible' );
	mouse( help.lastElementChild, 'mouseout', root );
	check( help.open, false, 'Leaving unpinned hover closes it' );
	trigger.focus();
	check( help.open, true, 'Keyboard focus reveals help' );
	trigger.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	check( help.open, false, 'Escape dismisses without moving focus' );
	check( document.activeElement, trigger, 'Help dismissal preserves keyboard focus' );
	mouse( trigger, 'mouseover' );
	check( help.open, false, 'Dismissed help does not immediately reappear' );
	control.focus();
	await Promise.resolve();
	trigger.focus();
	check( help.open, true, 'Returning keyboard focus reopens help even when the pointer stayed' );
	trigger.dispatchEvent( new window.KeyboardEvent( 'keydown', { key: 'Escape', bubbles: true } ) );
	trigger.click();
	check( help.open, true, 'Click or tap pins the help open after dismissal' );
	mouse( trigger, 'mouseout', root );
	control.focus();
	await Promise.resolve();
	check( help.open, true, 'Pinned help survives hover/focus departure' );
	root.dispatchEvent( new window.Event( 'pointerdown', { bubbles: true } ) );
	check( help.open, false, 'Outside click dismisses pinned help' );
	trigger.click();
	trigger.click();
	check( help.open, false, 'Second activation closes help' );
	check( changes, 0, 'Help interactions do not edit the settings draft' );
	check( window.logicalFormsSettingControls.read( control ), true, 'Shared reader returns native checked boolean' );
	window.logicalFormsSettingControls.write( control, false );
	check( control.checked, false, 'Undo/remount writer restores false' );
	check( window.logicalFormsSettingControls.read( control ), false, 'Shared reader returns native unchecked boolean' );
	control.click();
	check( window.logicalFormsSettingControls.read( control ), true, 'Native switch activation updates the same input' );
	check( new window.FormData( document.createElement( 'form' ) ).has( 'settings[feature]' ), false, 'Unrelated forms remain isolated' );
	const form = document.createElement( 'form' );
	root.append( form );
	form.append( control.closest( '.logical-forms-settings-field' ) );
	check( new window.FormData( form ).getAll( 'settings[feature]' ).join( ',' ), '0,1', 'Checked native POST retains hidden/checked ordering' );
	control.checked = false;
	check( new window.FormData( form ).getAll( 'settings[feature]' ).join( ',' ), '0', 'Unchecked native POST retains false transport' );
	const inserted = help.cloneNode( true );
	inserted.open = false;
	root.append( inserted );
	inserted.querySelector( 'summary' ).click();
	check( inserted.open, true, 'Delegation supports newly inserted panels' );
	help.querySelector( 'summary' ).click();
	check( inserted.open, false, 'Only one help panel remains open per owner' );
	const nested = root.cloneNode( false );
	nested.dataset.settingsOwner = 'other-instance';
	const nestedHelp = help.cloneNode( true );
	nestedHelp.open = false;
	nested.append( nestedHelp );
	root.append( nested );
	mouse( nestedHelp.querySelector( 'summary' ), 'mouseover' );
	check( nestedHelp.open, false, 'Owner delegation excludes nested Settings instances' );
	console.log( checks + ' settings help/switch JS checks passed.' );
	dom.window.close();
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
