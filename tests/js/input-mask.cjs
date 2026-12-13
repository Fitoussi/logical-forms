/** Verify PHP/browser parity and production mask editing without database writes. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
const cache = fixturePath( '.cache/input-mask' );
require( 'esbuild' ).buildSync( {
	entryPoints: [ path.join( root, 'assets/js/_input-mask.js' ) ],
	outfile: path.join( cache, 'model.cjs' ),
	platform: 'node',
	format: 'cjs',
	bundle: true,
} );
const { validMask, maskExample, preservesMaskInput } = require(
	path.join( cache, 'model.cjs' )
);
let checks = 0;

/** Fail with a meaningful contract name rather than only a generic assertion. */
function check( actual, expected, message ) {
	assert.deepEqual( actual, expected, message );
	checks++;
}

for ( const [ options, value, valid ] of JSON.parse(
	fs.readFileSync( path.join( cache, 'vectors.json' ) )
) ) {
	check( validMask( options.input_mask, value ), valid, 'PHP/JS parity: ' + value );
	check(
		maskExample( options.input_mask.mask ),
		options.input_mask.example,
		'Local escaped example parity'
	);
}
const dom = new JSDOM( fs.readFileSync( path.join( cache, 'frontend.html' ), 'utf8' ), {
	url: 'https://logical-forms.test/',
	runScripts: 'outside-only',
	pretendToBeVisual: true,
} );
const { window } = dom;
window.logicalFormsValidation = JSON.parse(
	fs.readFileSync( path.join( cache, 'validation.json' ) )
);
window.eval( wordpressJQuery() );
// Isolate the real shared validator from unrelated browser-only selector features.
const validation = require( 'esbuild' ).buildSync( {
	stdin: {
		contents:
			"import { enhanceFieldValidation } from './assets/js/_validation.js'; enhanceFieldValidation(document.querySelector('form'));",
		resolveDir: root,
	},
	bundle: true,
	write: false,
	format: 'iife',
} );
window.eval( validation.outputFiles[ 0 ].text );
window.eval( fs.readFileSync( path.join( root, 'build/js/input-mask.min.js' ), 'utf8' ) );
const form = window.document.querySelector( 'form' );
const [ ssn, zip, product ] = form.querySelectorAll( 'input' );

/** Submit without navigation, returning whether the browser validator accepted. */
function submit() {
	const event = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	form.dispatchEvent( event );
	return ! event.defaultPrevented;
}

/** Simulate the clipboard boundary with the same candidate a real paste provides. */
function paste( input, text ) {
	input.focus();
	input.setSelectionRange( 0, input.value.length );
	const event = new window.Event( 'paste', { bubbles: true, cancelable: true } );
	Object.defineProperty( event, 'clipboardData', { value: { getData: () => text } } );
	input.dispatchEvent( event );
}

( async () => {
	check(
		form.querySelectorAll( '.logical-forms-field-error' ).length,
		0,
		'Initial editing is quiet'
	);
	paste( ssn, '001020003' );
	check(
		ssn.value,
		'001-02-0003',
		'Raw SSN paste formats without dropping leading zeros'
	);
	check( submit(), true, 'Complete SSN and optional blank fields submit' );
	paste( zip, '01234-56' );
	check( zip.value, '01234-56', 'Incomplete optional suffix remains visible' );
	check( submit(), false, 'Partial optional suffix blocks submission' );
	paste( zip, '012345678' );
	check( zip.value, '01234-5678', 'Raw ZIP+4 paste formats' );
	check( submit(), true, 'Complete optional suffix submits' );
	paste( ssn, '0010200034' );
	check( ssn.value, '0010200034', 'Oversized paste is not truncated' );
	check( submit(), false, 'Oversized paste remains invalid' );
	paste( ssn, '001-02-0003' );
	check( ssn.value, '001-02-0003', 'Valid paste recovers detached mask' );
	paste( product, 'AB12x34' );
	check( product.value, 'AB12x34', 'Incompatible paste is not silently repaired' );
	check( submit(), false, 'Incompatible paste blocks submission' );
	paste( product, 'aB0012' );
	check( product.value, 'aB-0012', 'Raw product code preserves case and zeros' );
	check( submit(), true, 'Corrected candidate clears browser errors' );
	product.value = 'CD5678';
	product.dispatchEvent(
		new window.InputEvent( 'input', {
			bubbles: true,
			inputType: 'insertReplacementText',
		} )
	);
	check( product.value, 'CD-5678', 'Autofill formats before application listeners' );
	const compiled = JSON.parse( ssn.dataset.inputMask );
	check(
		preservesMaskInput( compiled, '00x1020003', '001-02-0003' ),
		false,
		'Bulk comparison detects dropped characters'
	);
	form.reset();
	await new Promise( setImmediate );
	check(
		[ ssn.value, zip.value, product.value ],
		[ '', '', '' ],
		'Reset clears widget state and native values'
	);
	check(
		form.querySelectorAll( '.logical-forms-field-error' ).length,
		0,
		'Reset clears revealed errors'
	);
	paste( ssn, '001020003' );
	check( ssn.value, '001-02-0003', 'Mask continues after reset' );
	ssn.dispatchEvent( new window.Event( 'logicalforms:input-mask:destroy' ) );
	ssn.value = '';
	paste( ssn, '001020003' );
	check( ssn.value, '', 'Destroyed adapter no longer intercepts clipboard events' );
	form.dispatchEvent(
		new window.Event( 'logicalforms:input-mask:initialize', { bubbles: true } )
	);
	paste( ssn, '001020003' );
	check(
		ssn.value,
		'001-02-0003',
		'Scoped initialization can remount discarded widget'
	);
	const fields = {};
	for ( const [ index, control ] of [ ssn, zip, product ].entries() ) {
		const id = index + 1;
		control.closest( '.logical-forms-field' ).dataset.fieldId = id;
		fields[ id ] = {
			visibility: 'visible',
			inputs: { '': { type: 'text', normalization: 'text' } },
			logic: { enabled: false },
		};
	}
	fields[ 3 ].logic = {
		enabled: true,
		action: 'show',
		relation: 'all',
		rules: [ { field: 2, input: '', operator: 'is', value: '01234' } ],
	};
	form.dataset.conditions = '';
	window.logicalFormsConditions = {
		[ form.dataset.logicalForm ]: { fields, rows: [] },
	};
	window.eval(
		fs.readFileSync( path.join( root, 'build/js/conditional-logic.min.js' ), 'utf8' )
	);
	window.document.dispatchEvent( new window.Event( 'DOMContentLoaded' ) );
	check( product.disabled, true, 'Inactive masked field is disabled' );
	paste( zip, '01234' );
	await new Promise( setImmediate );
	check( product.disabled, false, 'Formatted source activates its dependent field' );
	// Model individual native input edits, including the moment an optional tail starts.
	for ( const character of '56' ) {
		zip.dispatchEvent(
			new window.KeyboardEvent( 'keydown', { key: character, bubbles: true } )
		);
		zip.value += character;
		zip.setSelectionRange( zip.value.length, zip.value.length );
		zip.dispatchEvent(
			new window.InputEvent( 'input', {
				bubbles: true,
				inputType: 'insertText',
				data: character,
			} )
		);
		await new Promise( setImmediate );
	}
	check( zip.value, '01234-56', 'Typed suffix remains formatted and incomplete' );
	check(
		product.disabled,
		true,
		'Invalid partial edits still reach conditional logic'
	);
	check( product.value, '', 'Conditional hiding clears masked values' );
	const settings = window.document.createElement( 'div' );
	settings.innerHTML = fs.readFileSync( path.join( cache, 'settings.html' ), 'utf8' );
	window.document.body.append( settings );
	window.eval(
		fs.readFileSync( path.join( root, 'build/js/setting-controls.min.js' ), 'utf8' )
	);
	const expression = settings.querySelector( '[data-setting-key="input_mask"]' );
	const selector = settings.querySelector( '[data-mask-preset]' );
	const custom = settings.querySelector( '[data-mask-custom]' );
	const limits = Array.from( settings.querySelectorAll( '[data-mask-limits]' ) );
	const adapter = window.logicalFormsSettingControls;
	check(
		limits.every( ( row ) => row.hidden ),
		true,
		'Saved mask hides character limits'
	);
	selector.value = '';
	selector.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check( expression.value, '', 'None clears the sole persisted mask setting' );
	check(
		limits.every( ( row ) => ! row.hidden ),
		true,
		'None reveals retained limits'
	);
	check( custom.hidden, true, 'None keeps the custom pattern box hidden' );
	selector.value = '__custom';
	selector.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check( custom.hidden, false, 'Custom reveals the pattern box' );
	expression.value = '99/99';
	expression.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
	check(
		limits.every( ( row ) => row.hidden ),
		true,
		'Local custom edits hide dormant limits'
	);
	adapter.write( expression, '999-99-9999' );
	check( selector.value, '999-99-9999', 'Undo/remount restores a matching preset' );
	check( custom.hidden, true, 'Preset restoration hides the custom box' );
	adapter.write( expression, '99/99' );
	check( selector.value, '__custom', 'Undo/remount restores a custom expression' );
	check( custom.hidden, false, 'Restored custom expression remains editable' );
	console.log( checks + ' JS mask checks passed.' );
	dom.window.close();
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
