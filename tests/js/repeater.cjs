/** Exercise row identity, native defaults, bounds and cancelable removal using PHP markup. */
const fs = require( 'node:fs' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const dom = new JSDOM(
	fs.readFileSync( fixturePath( '.cache/repeater/initial.html' ), 'utf8' ),
	{
		url: 'http://logical-forms.test/',
		runScripts: 'outside-only',
		pretendToBeVisual: true,
	}
);
const { window } = dom;
const { document } = window;
const bundle = buildSync( {
	entryPoints: [ 'assets/js/_repeater.js' ],
	bundle: true,
	write: false,
	format: 'iife',
	globalName: 'RepeaterProbe',
} );
window.eval( bundle.outputFiles[ 0 ].text );
const form = document.querySelector( 'form' );
const repeater = form.querySelector( '[data-repeater]' );
const body = repeater.querySelector( '[data-repeater-rows]' );
const add = repeater.querySelector( '[data-repeater-add]' );
const events = [];
let enhanced = 0;
for ( const name of [ 'row_added', 'row_removing', 'row_removed' ] ) {
	form.addEventListener( 'logicalforms:repeater.' + name, ( event ) => {
		events.push( { name, path: event.detail.rowPath } );
	} );
}
window.RepeaterProbe.enhanceRepeaters( form, () => enhanced++ );
assert.equal( body.children.length, 1 );
assert.equal( body.querySelector( '[data-repeater-remove]' ).disabled, true );
body.querySelector( 'input:not([type=hidden])' ).value = 'Preserved original';
add.click();
assert.equal( enhanced, 1 );
assert.equal( body.children.length, 2 );
const second = body.children[ 1 ];
assert.equal( second.dataset.repeaterRow, '2' );
assert.equal(
	document.activeElement,
	second.querySelector( 'input:not([type=hidden])' )
);
assert.equal( second.querySelector( '[data-repeater-identity]' ).value, '2' );
assert.ok( second.querySelector( '[name*="[2]"]' ) );
assert.equal(
	body.querySelector( 'input:not([type=hidden])' ).value,
	'Preserved original'
);
const ids = Array.from( body.querySelectorAll( '[id]' ), ( node ) => node.id );
assert.equal( new Set( ids ).size, ids.length );
for ( const label of second.querySelectorAll( 'label[for]' ) ) {
	assert.ok(
		Array.from( second.querySelectorAll( '[id]' ) ).some(
			( input ) => input.id === label.htmlFor
		)
	);
}
const cancel = ( event ) => event.preventDefault();
form.addEventListener( 'logicalforms:repeater.row_removing', cancel );
second.querySelector( '[data-repeater-remove]' ).click();
assert.equal( body.children.length, 2 );
form.removeEventListener( 'logicalforms:repeater.row_removing', cancel );
second.querySelector( '[data-repeater-remove]' ).click();
assert.equal( body.children.length, 1 );
add.click();
assert.equal( body.children[ 1 ].dataset.repeaterRow, '3' );
const retained = body.children[ 1 ];
retained.querySelector( 'input:not([type=hidden])' ).value =
	'Retained later row';
add.click();
assert.deepEqual(
	Array.from( body.children, ( row ) => row.dataset.repeaterRow ),
	[ '1', '4', '3' ]
);
assert.equal( body.children[ 2 ], retained );
assert.equal(
	retained.querySelector( 'input:not([type=hidden])' ).value,
	'Retained later row'
);
assert.equal(
	body.children[ 1 ].querySelector( '[data-repeater-remove]' ).disabled,
	false
);
const middle = body.children[ 1 ];
middle.querySelector( '[data-repeater-remove]' ).click();
assert.deepEqual(
	Array.from( body.children, ( row ) => row.dataset.repeaterRow ),
	[ '1', '3' ]
);
assert.equal( document.activeElement, add );
while ( ! add.disabled ) add.click();
assert.equal( body.children.length, 10 );
assert.ok(
	Array.from( body.querySelectorAll( '[data-repeater-add]' ) ).every(
		( button ) => button.disabled
	)
);
add.click();
assert.equal( body.children.length, 10 );
assert.ok(
	events.some(
		( event ) => event.name === 'row_removed' && event.path.endsWith( '/2' )
	)
);
console.log(
	'Repeater JS identity, bounds, preservation, label references, focus and lifecycle checks passed.'
);

// Use PHP-authored metadata and markup to exercise live condition/widget integration.
const metadata = JSON.parse(
	fs.readFileSync( fixturePath( '.cache/repeater/conditions.json' ), 'utf8' )
);
const integrated = new JSDOM(
	fs.readFileSync( fixturePath( '.cache/repeater/conditions.html' ), 'utf8' ),
	{
		url: 'http://logical-forms.test/',
		runScripts: 'outside-only',
		pretendToBeVisual: true,
	}
);
const live = integrated.window;
const liveForm = live.document.querySelector( 'form' );
live.logicalFormsConditions = {
	[ metadata.form_id ]: { fields: metadata.fields, rows: [] },
};
live.logicalFormsValidation = {
	defaults: metadata.defaults,
	forms: { [ metadata.form_id ]: metadata.validation },
};
const temporal = buildSync( {
	entryPoints: [ 'assets/js/_temporal-input.js' ],
	bundle: true,
	write: false,
	format: 'iife',
	globalName: 'TemporalProbe',
} );
live.eval( temporal.outputFiles[ 0 ].text );
live.eval( bundle.outputFiles[ 0 ].text );
live.TemporalProbe.enhanceTemporalInputs( liveForm );
live.RepeaterProbe.enhanceRepeaters( liveForm, () =>
	live.TemporalProbe.enhanceTemporalInputs( liveForm )
);
const conditionBundle = buildSync( {
	entryPoints: [ 'assets/js/conditional-logic.js' ],
	bundle: true,
	write: false,
	format: 'iife',
} );
live.eval( conditionBundle.outputFiles[ 0 ].text );
live.document.dispatchEvent( new live.Event( 'DOMContentLoaded' ) );
const source = liveForm.querySelector(
	'[name="logical_forms[fields][' + metadata.source + ']"]'
);
const group = liveForm.querySelector( '[data-repeater]' );
const groupField = group.closest( '.logical-forms-field' );
const liveBody = group.querySelector( '[data-repeater-rows]' );
assert.ok( groupField.classList.contains( 'logical-forms-condition-hidden' ) );
source.value = 'yes';
source.dispatchEvent( new live.Event( 'input', { bubbles: true } ) );
assert.ok(
	! groupField.classList.contains( 'logical-forms-condition-hidden' )
);
group.querySelector( '[data-repeater-add]' ).click();
const addedRow = liveBody.lastElementChild;
const temporalInputs = Array.from(
	addedRow.querySelectorAll( '[data-temporal-type]' )
);
assert.equal( temporalInputs.length, 2 );
assert.ok( temporalInputs.every( ( input ) => input.logicalFormsTemporal ) );
const rowText = addedRow.querySelector(
	'input[type=text]:not([data-temporal-type])'
);
rowText.value = 'Clear only content';
source.value = 'no';
source.dispatchEvent( new live.Event( 'input', { bubbles: true } ) );
assert.equal( rowText.value, '' );
assert.equal( addedRow.querySelector( '[data-repeater-identity]' ).value, '2' );
source.value = 'yes';
source.dispatchEvent( new live.Event( 'input', { bubbles: true } ) );
assert.equal( rowText.disabled, false );
assert.equal( rowText.required, true );
addedRow.querySelector( '[data-repeater-remove]' ).click();
assert.ok( ! liveForm.contains( addedRow ) );
assert.ok(
	temporalInputs.every( ( input ) =>
		input.logicalFormsTemporal.validate( true )
	)
);
console.log(
	'Repeater conditional clearing, identity recovery and added/removed temporal enhancement checks passed.'
);

const editorBundle = buildSync( {
	entryPoints: [ 'assets/js/_conditions-editor.js' ],
	bundle: true,
	write: false,
	format: 'iife',
	globalName: 'EditorProbe',
} );
live.eval( editorBundle.outputFiles[ 0 ].text );
const sources = live.EditorProbe.builderConditionSources(
	{
		fields: {
			1: { type: 'repeater', settings: {} },
			2: { type: 'text', settings: {} },
			3: { type: 'text', settings: {} },
		},
		layout: { rows: [], groups: { 1: { rows: [ { fields: [ '2' ] } ] } } },
	},
	{ text: { label: 'Text' }, repeater: { label: 'Repeater' } },
	new Map( [ [ '1', { conditionInputs: {} } ] ] )
);
assert.deepEqual( Object.keys( sources ), [ '3' ] );
console.log(
	'Builder rule sources exclude collection parents and repeated children.'
);

// Stub transport only: use production feedback against the real PHP-rendered row.
live.eval(
	wordpressJQuery()
);
live.CSS = { escape: ( value ) => value };
live.logicalFormsSubmission = {
	url: '/test/',
	failed: 'Unexpected transport failure',
};
liveForm.dataset.submissionMethod = 'ajax';
live.jQuery.ajax = async () => ( {
	accepted: false,
	errors: {
		1: {
			message: 'Check repeating rows',
			rows: { 1: { 2: { message: 'Server-only rejection' } } },
		},
	},
} );
const submissionBundle = buildSync( {
	entryPoints: [ 'assets/js/_submission.js' ],
	bundle: true,
	write: false,
	format: 'iife',
	globalName: 'SubmissionProbe',
} );
live.eval( submissionBundle.outputFiles[ 0 ].text );
live.SubmissionProbe.enhanceSubmission( liveForm );
liveForm.logicalFormsSubmission
	.request( 'next' )
	.then( () => {
		const firstText = liveBody.firstElementChild.querySelector(
			'[data-field-id="2"]'
		);
		const quantity = liveBody.firstElementChild.querySelector(
			'[data-field-id="3"] input'
		);
		assert.equal(
			firstText.querySelector( '.logical-forms-field-error' ).textContent,
			'Server-only rejection'
		);
		assert.equal(
			firstText.querySelector( 'input' ).getAttribute( 'aria-invalid' ),
			'true'
		);
		assert.notEqual( quantity.getAttribute( 'aria-invalid' ), 'true' );
		console.log(
			'AJAX feedback targets the exact repeated row/child without marking siblings invalid.'
		);
	} )
	.catch( ( error ) => {
		console.error( error );
		process.exitCode = 1;
	} );
