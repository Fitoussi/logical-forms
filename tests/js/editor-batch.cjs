/** Verify PHP count vectors, submit-first feedback and real builder templates. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const directory = fixturePath( '.cache/editor-batch' ) + '/';
let checks = 0;

/** Compare an observable result and count successful assertions. */
function check( actual, expected, message ) {
	assert.deepEqual( actual, expected, message );
	checks++;
}

/** Load a bundled module without requiring an additional browser dependency. */
function bundle( entryPoint, globalName ) {
	return buildSync( {
		entryPoints: [ entryPoint ],
		write: false,
		bundle: true,
		format: 'iife',
		globalName,
	} ).outputFiles[ 0 ].text;
}

/** Supply the same jQuery and runtime scripts used by WordPress. */
function jquery( window ) {
	window.eval( wordpressJQuery() );
}

( async () => {
	const dom = new JSDOM( fs.readFileSync( directory + 'frontend.html', 'utf8' ), {
		runScripts: 'outside-only',
		pretendToBeVisual: true,
	} );
	const { window } = dom;
	jquery( window );
	window.eval( fs.readFileSync( directory + 'frontend-config.js', 'utf8' ) );
	window.eval( bundle( 'assets/js/_validation.js', 'ValidationProbe' ) );
	const codes = {
		'': '',
		required: 'logical_forms_required',
		min_selections: 'logical_forms_min_selections',
		max_selections: 'logical_forms_max_selections',
	};
	for ( const [ options, values, expected ] of JSON.parse(
		fs.readFileSync( directory + 'vectors.json' )
	) ) {
		if ( expected === 'logical_forms_choice_invalid' ) continue; // PHP owns membership; browser uses native choices.
		check(
			codes[ window.ValidationProbe.selectionProblem( options, values ) ],
			expected,
			'PHP/JS count parity'
		);
	}
	check(
		window.ValidationProbe.selectionProblem( { min_selections: '1' }, [ '0' ] ),
		'',
		'Zero counts as selected'
	);
	check(
		window.ValidationProbe.selectionProblem( { required: true }, [] ),
		'required',
		'Required owns an empty selection'
	);
	check(
		window.ValidationProbe.selectionProblem( { max_selections: '0' }, [ '0' ] ),
		'max_selections',
		'Zero maximum is respected'
	);
	const form = window.document.querySelector( 'form' );
	window.ValidationProbe.enhanceFieldValidation( form );
	const boxes = [ ...form.querySelectorAll( 'input[type=checkbox]' ) ];
	const select = form.querySelector( 'select[multiple]' );
	boxes[ 0 ].checked = true;
	boxes[ 0 ].dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check(
		form.querySelectorAll( '.logical-forms-field-error' ).length,
		0,
		'Partial selections stay quiet before submission'
	);
	let event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check( event.defaultPrevented, true, 'Under minimum blocks submission' );
	check(
		boxes[ 0 ].getAttribute( 'aria-invalid' ),
		'true',
		'Invalid checkbox group has feedback'
	);
	boxes[ 1 ].checked = true;
	boxes[ 1 ].dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check(
		boxes[ 0 ].getAttribute( 'aria-invalid' ),
		null,
		'Correction clears owned feedback and validity'
	);
	select.options[ 0 ].selected = true;
	select.options[ 1 ].selected = true;
	select.options[ 2 ].selected = true;
	select.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check(
		select.getAttribute( 'aria-invalid' ),
		'true',
		'Multi-select counts selected native options'
	);
	check(
		select.selectedOptions.length,
		3,
		'Validation does not discard excess selections'
	);
	select.options[ 2 ].selected = false;
	select.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check( event.defaultPrevented, false, 'Valid counts submit' );
	// JSDOM lacks CSS.escape; these fixture identities contain only safe characters.
	window.CSS = { escape: ( value ) => value };
	window.eval( fs.readFileSync( 'build/js/choice-select.min.js', 'utf8' ) );
	check( !! select.tomselect, true, 'Real Tom Select enhancement mounts' );
	select.tomselect.setValue( [ 'first', 'second', 'third' ] );
	event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check(
		event.defaultPrevented,
		true,
		'Enhanced Multi-select also rejects excess selections'
	);
	check(
		select.selectedOptions.length,
		3,
		'Tom Select does not silently truncate the selection'
	);
	select.tomselect.setValue( [ 'first', 'second' ] );
	event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check( event.defaultPrevented, false, 'Enhanced correction allows submission' );
	boxes.forEach( ( input ) => {
		input.disabled = true;
		input.checked = false;
	} );
	event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	check(
		event.defaultPrevented,
		false,
		'Inactive conditional controls do not validate'
	);
	form.reset();
	dom.window.close();

	const editor = new JSDOM( fs.readFileSync( directory + 'builder.html', 'utf8' ), {
		url: 'https://logical-forms.test/wp-admin/',
		runScripts: 'outside-only',
		pretendToBeVisual: true,
	} );
	const browser = editor.window;
	browser.structuredClone = structuredClone;
	jquery( browser );
	browser.HTMLElement.prototype.scrollIntoView = function () {};
	browser.eval( fs.readFileSync( directory + 'config.js', 'utf8' ) );
	browser.eval( fs.readFileSync( 'build/js/setting-controls.min.js', 'utf8' ) );
	browser.eval( fs.readFileSync( 'build/js/form-builder.min.js', 'utf8' ) );
	const root = browser.document.querySelector( '[data-form-builder]' );
	check(
		root.dataset.dragMounted,
		'true',
		'Real built builder mounts PHP templates and inline data'
	);
	const config = browser.logicalFormsBuilderConfig[ root.dataset.builderConfig ];
	check(
		Object.keys( config.rendered[ 1 ] ).sort().join( ',' ),
		'conditionInputs,token',
		'Per-field config has no duplicate settings or HTML'
	);
	check(
		root.querySelectorAll( '[data-drag-board] [data-drag-key]' ).length,
		4,
		'All saved field cards render'
	);
	root.logicalFormsBuilder.selectField( 1 );
	let control = root.querySelector( '[data-builder-options] [data-setting-key=label]' );
	const original = control.value;
	control.value = 'Quoted "label" & café';
	control.dispatchEvent( new browser.Event( 'input', { bubbles: true } ) );
	check(
		root.logicalFormsBuilder.getForm().definition.fields[ 1 ].settings.label,
		'Quoted "label" & café',
		'Settings remain local after config move'
	);
	root.querySelector( '[data-drag-undo]' ).click();
	await root.logicalFormsBuilder.whenIdle();
	check(
		root.logicalFormsBuilder.getForm().definition.fields[ 1 ].settings.label,
		original,
		'Undo restores the configured field'
	);
	root.logicalFormsBuilder.selectField( 1 );
	check(
		root.querySelectorAll( '[data-builder-options] [data-choices-editor]' ).length >
			0,
		true,
		'Nested choices templates survive inert HTML transport'
	);
	root.logicalFormsBuilder.selectField( 4 );
	check(
		root.querySelectorAll( '[data-builder-options] [data-name-input-row]' ).length,
		3,
		'PHP compound input rows remain available'
	);
	editor.window.close();
	console.log( checks + ' editor/selection JS checks passed.' );
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
