/** Verify local clear-selection settings updates in the real builder preview. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const dom = new JSDOM( '<body></body>', { runScripts: 'outside-only' } );
const window = dom.window;
window.eval(
	fs.readFileSync( '../../../wp-includes/js/jquery/jquery.js', 'utf8' )
);
window.eval(
	buildSync( {
		entryPoints: [ 'assets/js/_builder-preview.js' ],
		bundle: true,
		write: false,
		format: 'iife',
		globalName: 'BuilderPreview',
	} ).outputFiles[ 0 ].text
);
let checks = 0;

/** Assert the current preview's clear button count. */
function check( preview, expected, message ) {
	assert.equal(
		preview.querySelectorAll( '[data-clear-choice]' ).length,
		expected,
		message
	);
	checks++;
}

for ( const type of [ 'select', 'multiselect' ] ) {
	const preview = window.document.createElement( 'div' );
	preview.innerHTML =
		'<div class="logical-forms-control"><select><option value="">Choose</option><option value="first">First</option></select></div>';
	window.document.body.append( preview );
	const settings = {
		choices: [ { label: 'First', value: 'first' } ],
		defaults: [],
		required: false,
		enhanced: false,
		show_clear_selection: false,
	};
	const field = { type, settings };
	const update = () =>
		window.BuilderPreview.updateFieldPreview( preview, field, settings );
	update();
	check( preview, 0, type + ': off by default' );
	settings.show_clear_selection = true;
	update();
	check( preview, 1, type + ': enabling adds a local preview control' );
	settings.required = true;
	update();
	check( preview, 0, type + ': Required suppresses clearing locally' );
	settings.required = false;
	settings.enhanced = true;
	update();
	check( preview, 1, type + ': enhanced controls retain the preference' );
	settings.show_clear_selection = false;
	update();
	check( preview, 0, type + ': disabling removes the control' );
}

dom.window.close();
console.log( checks + ' local builder clear-selection checks passed.' );
