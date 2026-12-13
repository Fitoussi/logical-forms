/** Verify body-mounted pickers follow their own form's current Appearance accent. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const esbuild = require( 'esbuild' );
const root = path.resolve( __dirname, '../..' );
const source = esbuild.buildSync( {
	entryPoints: [ path.join( root, 'assets/js/temporal-picker.js' ) ],
	bundle: true,
	write: false,
	format: 'iife',
	target: [ 'es2017' ],
} ).outputFiles[ 0 ].text;
const scripts = [
	[ 'source', source ],
	[ 'compiled', fs.readFileSync( path.join( root, 'build/js/temporal-picker.min.js' ), 'utf8' ) ],
];

/**
 * Give each synthetic form an explicit accent without writing any WordPress data.
 *
 * @param {string} id Distinct form instance.
 * @param {string} accent Current resolved Appearance accent.
 * @return {string} Native picker control markup.
 */
function formMarkup( id, accent ) {
	return `<form data-logical-form="${id}" style="--logical-forms-accent:${accent}">
		<div class="logical-forms-field" data-field-id="1" id="field-${id}">
			<input value="2026-11-26" data-temporal-default="2026-11-26" data-temporal-type="date" data-temporal-format="Y-m-d" data-temporal-enhanced="true">
		</div>
	</form>`;
}

for ( const [ label, script ] of scripts ) {
	const dom = new JSDOM( formMarkup( '1', '#176b67' ) + formMarkup( '2', '#cb4827' ) + formMarkup( '3', '#cb4827' ), {
		url: 'https://example.invalid/',
		runScripts: 'outside-only',
		pretendToBeVisual: true,
	} );
	const { window } = dom;
	const forms = [ ...window.document.querySelectorAll( 'form' ) ];
	let externalOpens = 0;
	window.logicalFormsValidation = { defaults: {}, forms: {} };

	for ( const form of forms ) {
		window.logicalFormsValidation.forms[ form.dataset.logicalForm ] = { 1: {} };
	}

	window.document.addEventListener( 'logicalforms:datepicker:before-init', event => {
		event.detail.options.onOpen = () => externalOpens++;
	} );

	try {
		window.eval( script );
		const pickers = forms.map( form => form.querySelector( 'input' )._flatpickr );
		assert.ok( pickers.every( picker => picker.calendarContainer.parentElement === window.document.body ), label + ': use real body-mounted Flatpickr calendars' );
		assert.deepEqual( pickers.map( picker => picker.calendarContainer.style.getPropertyValue( '--logical-forms-accent' ) ), [ '#176b67', '#cb4827', '#cb4827' ], label + ': default and explicit/repeated accents remain isolated' );
		pickers[ 1 ].open();
		assert.equal( externalOpens, 1, label + ': existing onOpen hook remains installed' );
		pickers[ 1 ].close();
		forms[ 1 ].style.setProperty( '--logical-forms-accent', '#365f7d' );
		pickers[ 1 ].open();
		assert.equal( pickers[ 1 ].calendarContainer.style.getPropertyValue( '--logical-forms-accent' ), '#365f7d', label + ': live Appearance edits refresh on opening' );
		assert.equal( pickers[ 2 ].calendarContainer.style.getPropertyValue( '--logical-forms-accent' ), '#cb4827', label + ': another embed retains its own accent' );
		assert.equal( forms[ 1 ].querySelector( 'input' ).value, '2026-11-26', label + ': accent changes preserve the date value' );
		for ( const picker of pickers ) {
			picker.destroy();
		}

		assert.equal( window.document.querySelectorAll( '.logical-forms-picker' ).length, 0, label + ': normal destruction removes the popups' );
		console.log( label + ': picker accent isolation, live refresh, external hooks, values and cleanup passed.' );
	} finally {
		dom.window.close();
	}
}
