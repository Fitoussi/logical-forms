/** Exercise actual PHP dropdown markup, builder updates and conditional rules. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const directory = process.env.LFORMS_DROPDOWN_FIXTURE_ROOT || fixturePath( '.cache/dropdown-default' );
let checks = 0;

/** Compare observable browser behavior. */
function check( actual, expected, message ) {
	assert.deepEqual( actual, expected, message );
	checks++;
}

/** Load source modules or the exact production bundle selected by the caller. */
function script( name ) {
	if ( process.env.LFORMS_DROPDOWN_BUILT ) {
		return fs.readFileSync( 'build/js/' + name + '.min.js', 'utf8' );
	}

	return buildSync( {
		entryPoints: [ 'assets/js/' + name + '.js' ],
		bundle: true,
		write: false,
		format: 'iife',
	} ).outputFiles[ 0 ].text;
}

( async () => {
	assert( directory, 'Generate native dropdown fixtures first.' );
	const fixtures = JSON.parse( fs.readFileSync( path.join( directory, 'dropdown.json' ), 'utf8' ) );

	for ( const [ key, fixture ] of Object.entries( fixtures ) ) {
		if ( ! fixture.html ) {
			continue;
		}

		const dom = new JSDOM(
			'<form class="logical-forms" data-entry-edit>' + fixture.html + '</form>',
			{ runScripts: 'outside-only', pretendToBeVisual: true }
		);
		const { window } = dom;
		const form = window.document.querySelector( 'form' );
		const select = form.querySelector( 'select' );
		check( select.value, fixture.expected, key + ': native initial selection matches PHP' );
		check( new window.FormData( form ).get( select.name ), fixture.expected, key + ': no-JS submission carries the actual choice value' );
		// Lifecycle/enhancement checks run in the actual browser harness: JSDOM
		// incorrectly reports both options selected for this native single select.
		dom.window.close();
	}

	const dom = new JSDOM( '<body></body>', { runScripts: 'outside-only', pretendToBeVisual: true } );
	const { window } = dom;
	window.eval( wordpressJQuery() );
	window.eval( buildSync( {
		entryPoints: [ 'assets/js/_builder-preview.js' ],
		bundle: true,
		write: false,
		format: 'iife',
		globalName: 'BuilderPreview',
	} ).outputFiles[ 0 ].text );
	const fixture = fixtures[ 'none-first-native' ];
	const preview = window.document.createElement( 'div' );
	preview.innerHTML = fixture.builder_html;
	window.document.body.append( preview );
	const settings = JSON.parse( JSON.stringify( fixture.settings ) );
	const select = preview.querySelector( 'select' );
	const update = () => window.BuilderPreview.updateFieldPreview( preview, { type: 'select', settings } );
	update();
	check( select.options.length, 2, 'Builder: no generated empty option when placeholder is blank' );
	check( select.value, '0', 'Builder: first choice is automatic without configured defaults' );
	settings.placeholder = 'Choose';
	update();
	check( select.options.length, 3, 'Builder: adding placeholder inserts its empty option' );
	check( select.value, '', 'Builder: a configured placeholder starts unselected' );
	settings.defaults = [ 'second' ];
	update();
	check( select.value, 'second', 'Builder: explicit default takes priority over placeholder' );
	settings.placeholder = '';
	update();
	check( select.value, 'second', 'Builder: removing placeholder preserves an explicit default' );
	settings.defaults = [];
	settings.choices.reverse();
	update();
	check( select.value, 'second', 'Builder: reordering updates the automatic first choice' );
	settings.choices = [];
	update();
	check( select.options.length, 0, 'Builder: no choices does not invent an option' );

	const form = window.document.createElement( 'form' );
	form.className = 'logical-forms';
	form.dataset.logicalForm = 'dropdown';
	form.dataset.conditions = 'true';
	form.innerHTML = fixtures.condition_html;
	window.document.body.append( form );
	window.logicalFormsConditions = { dropdown: { fields: fixtures.conditions, order: [ 1, 2, 3 ] } };
	window.eval( script( 'conditional-logic' ) );
	window.document.dispatchEvent( new window.Event( 'DOMContentLoaded' ) );
	const dependent = form.querySelector( '[data-field-id="2"]' );
	const source = form.querySelector( 'select' );
	check( dependent.classList.contains( 'logical-forms-condition-hidden' ), false, 'Browser conditions see the same automatic first choice as PHP' );
	source.value = 'second';
	source.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check( dependent.classList.contains( 'logical-forms-condition-hidden' ), true, 'Browser conditions react to a later choice' );
	source.value = '0';
	source.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	check( dependent.classList.contains( 'logical-forms-condition-hidden' ), false, 'Browser conditions react when returning to the first choice' );
	dom.window.close();
	console.log( checks + ' dropdown DOM checks passed.' );
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
