/** Exercise built Image Choices editing, preview, history and visitor validation. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const directory = fixturePath( '.cache/image-choices' ) + '/';
let checks = 0;

/** Compare observable results and count completed checks. */
function check( actual, expected, label ) {
	assert.deepEqual( actual, expected, label );
	checks++;
}

/** Load the actual WordPress jQuery and shim unimplemented dialog methods. */
function prepare( window ) {
	window.structuredClone = structuredClone;
	window.eval( wordpressJQuery() );
	window.HTMLElement.prototype.scrollIntoView = function () {};
	window.HTMLDialogElement.prototype.showModal = function () { this.open = true; };
	window.HTMLDialogElement.prototype.close = function () {
		this.open = false;
		this.dispatchEvent( new window.Event( 'close' ) );
	};
}

( async () => {
	const dom = new JSDOM( fs.readFileSync( directory + 'frontend.html', 'utf8' ), {
		url: 'https://logical-forms.test/', runScripts: 'outside-only', pretendToBeVisual: true,
	} );
	const window = dom.window;
	prepare( window );
	window.eval( fs.readFileSync( directory + 'frontend-config.js', 'utf8' ) );
	window.eval( buildSync( {
		entryPoints: [ 'assets/js/_validation.js' ], write: false, bundle: true,
		format: 'iife', globalName: 'ImageValidation',
	} ).outputFiles[ 0 ].text );
	const form = window.document.querySelector( 'form.logical-forms' );
	window.ImageValidation.enhanceFieldValidation( form );
	const groups = form.querySelectorAll( '.logical-forms-image-choices' );
	const radio = groups[ 0 ].querySelectorAll( 'input' );
	const boxes = groups[ 1 ].querySelectorAll( 'input' );
	check( radio[ 0 ].name, 'logical_forms[fields][1][]', 'Single mode uses native list transport' );
	radio[ 1 ].click();
	check( radio[ 0 ].checked, false, 'Native radios allow one selected image' );
	check( radio[ 1 ].checked, true, 'Card radio selection updates normally' );
	boxes[ 1 ].checked = false;
	boxes[ 1 ].dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check( boxes[ 0 ].getAttribute( 'aria-invalid' ), null, 'Initial editing stays quiet' );
	let event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check( event.defaultPrevented, true, 'Multiple image count rejects incomplete submission' );
	check( boxes[ 0 ].getAttribute( 'aria-invalid' ), 'true', 'Count error is associated with native controls' );
	boxes[ 1 ].checked = true;
	boxes[ 1 ].dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check( boxes[ 0 ].getAttribute( 'aria-invalid' ), null, 'Correction clears submitted feedback' );
	radio[ 1 ].checked = false;
	radio[ 1 ].dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check( event.defaultPrevented, true, 'Required single image group rejects an empty selection' );
	dom.window.close();

	const editor = new JSDOM( fs.readFileSync( directory + 'builder.html', 'utf8' ), {
		url: 'https://logical-forms.test/wp-admin/', runScripts: 'outside-only', pretendToBeVisual: true,
	} );
	const browser = editor.window;
	prepare( browser );
	let requests = 0;
	browser.fetch = function () { requests++; throw new Error( 'Unexpected REST request' ); };
	browser.eval( fs.readFileSync( directory + 'config.js', 'utf8' ) );
	browser.eval( fs.readFileSync( 'build/js/setting-controls.min.js', 'utf8' ) );
	browser.eval( fs.readFileSync( 'build/js/form-builder.min.js', 'utf8' ) );
	const root = browser.document.querySelector( '[data-form-builder]' );
	const api = root.logicalFormsBuilder;
	check( root.dataset.dragMounted, 'true', 'Actual production builder mounts the PHP templates' );
	api.selectField( 1 );
	const options = root.querySelector( '[data-builder-options]' );
	check( options.querySelectorAll( '[data-choice-image-choose]' ).length, 3, 'Only image-field choice rows receive media controls' );
	check( options.querySelector( '[data-choice-default]' ).type, 'radio', 'Single defaults use radio controls' );
	options.querySelector( '[data-choice-manage]' ).click();
	check( options.querySelector( '[data-choice-dialog]' ).open, true, 'Manage choices opens the existing PHP-owned dialog' );
	const choices = api.getForm().definition.fields[ 1 ].settings.choices;
	const mediaId = choices[ 0 ].image_id;
	const initialImages = root.querySelectorAll( '[data-drag-key="1"] img[data-choice-image-id]' ).length;
	options.querySelector( '[data-choice-image-remove]' ).click();
	check( api.getForm().definition.fields[ 1 ].settings.choices[ 0 ].image_id, 0, 'Removing media updates the local draft' );
	check( root.querySelectorAll( '[data-drag-key="1"] img[data-choice-image-id]' ).length, initialImages - 1, 'Local preview removes just the changed image' );
	root.querySelector( '[data-drag-undo]' ).click();
	await api.whenIdle();
	check( api.getForm().definition.fields[ 1 ].settings.choices[ 0 ].image_id, mediaId, 'Undo restores image metadata' );
	check( root.querySelectorAll( '[data-drag-key="1"] img[data-choice-image-id]' ).length, initialImages, 'Undo restores preview images without REST' );
	api.selectField( 1 );
	const mode = options.querySelector( '[data-setting-key=selection_mode]' );
	mode.value = 'multiple';
	mode.dispatchEvent( new browser.Event( 'input', { bubbles: true } ) );
	check( options.querySelector( '[data-choice-default]' ).type, 'checkbox', 'Switching modes updates default controls locally' );
	check( root.querySelector( '[data-drag-key="1"] .logical-forms-image-choice input' ).type, 'checkbox', 'Preview switches to multiple selection locally' );
	check( options.querySelector( '[data-setting-key=min_selections]' ).closest( '.logical-forms-settings-field' ).hidden, false, 'Multiple mode reveals the existing selection limits' );
	check( api.setChoices( 1, choices, [ '0', 'orange' ] ), true, 'Public builder choice API accepts multiple defaults' );
	const singleMode = options.querySelector( '[data-setting-key=selection_mode]' );
	singleMode.value = 'single';
	singleMode.dispatchEvent( new browser.Event( 'input', { bubbles: true } ) );
	check( Array.from( api.getForm().definition.fields[ 1 ].settings.defaults ), [ '0' ], 'Explicit single-mode selection retains the first default' );
	check( api.setChoices( 1, choices, [ '0', 'orange' ] ), false, 'Single-mode builder API rejects multiple defaults' );
	check( requests, 0, 'Standard image settings and history issue no REST requests' );
	api.selectField( 2 );
	check( root.querySelectorAll( '[data-drag-key="2"] .logical-forms-image-choice-label' ).length, 3, 'Hidden image captions remain present for accessible naming' );
	editor.window.close();
	fs.writeFileSync( directory + 'js-results.json', JSON.stringify( { checks }, null, 2 ) );
	console.log( checks + ' Image Choices JS checks passed.' );
} )().catch( function ( error ) {
	console.error( error );
	process.exitCode = 1;
} );
