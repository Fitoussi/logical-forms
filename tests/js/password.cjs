/** Verify PHP/native WordPress scores and request-only Password interactions. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { JSDOM } = require( 'jsdom' );
const { fixturePath, wordpressJQuery, writeTestResult } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
const target = fixturePath( '.cache/password/module.cjs' );
require( 'esbuild' ).buildSync( { entryPoints: [ path.join( root, 'assets/js/_password.js' ) ], outfile: target, platform: 'node', format: 'cjs', bundle: true } );
const { enhancePasswords, passwordProblem, passwordScore } = require( target );
const fixture = JSON.parse( fs.readFileSync( fixturePath( '.cache/password/fixture.json' ) ) );
const wordpress = process.env.LFORMS_JS_WORDPRESS_PATH || path.resolve( root, '../../..' );
const dom = new JSDOM( '<form>' + fixture.html + '</form>', { runScripts: 'dangerously' } );
const window = dom.window;
global.window = window;
window.wp = {};
window.eval( wordpressJQuery() );
window.eval( fs.readFileSync( path.join( wordpress, 'wp-includes/js/dist/hooks.min.js' ), 'utf8' ) );
window.eval( fs.readFileSync( path.join( wordpress, 'wp-includes/js/dist/i18n.min.js' ), 'utf8' ) );
window.eval( fs.readFileSync( path.join( wordpress, 'wp-includes/js/zxcvbn.min.js' ), 'utf8' ) );
window.eval( fs.readFileSync( path.join( wordpress, 'wp-admin/js/password-strength-meter.js' ), 'utf8' ) );
const form = window.document.querySelector( 'form' );
const primary = form.querySelector( '[data-password-primary]' );
const repeated = form.querySelector( '[data-password-confirmation]' );
const rules = JSON.parse( primary.dataset.passwordRules );
let checks = 0;

for ( const vector of fixture.vectors ) {
	assert.equal( passwordScore( vector.value ), vector.score );
	checks++;
}
assert.ok( passwordProblem( 'Password123!', 'Password123!', rules ) );
assert.equal( passwordProblem( 'correct horse battery staple', 'correct horse battery staple', rules ), '' );
assert.ok( passwordProblem( 'correct horse battery staple', 'different', rules ) );
assert.equal( passwordProblem( 'x', null, { ...rules, minimum: -1 } ), '' );
checks += 4;
enhancePasswords( form );
primary.value = 'correct horse battery staple';
repeated.value = primary.value;
primary.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
assert.equal( form.querySelector( '[data-password-meter]' ).textContent, 'Strong' );
const button = form.querySelector( '[data-password-toggle]' );
button.click();
assert.ok( primary.type === 'text' && repeated.type === 'text' && button.getAttribute( 'aria-label' ) === 'Hide password' );
assert.ok( button.querySelector( '.logical-forms-icon-hidden' ) );
form.dispatchEvent( new window.CustomEvent( 'logicalforms:submission.response', { detail: { response: { navigated: true } } } ) );
assert.ok( primary.value && repeated.value );
form.dispatchEvent( new window.CustomEvent( 'logicalforms:submission.response', { detail: { response: { accepted: false, navigated: false } } } ) );
assert.ok( ! primary.value && ! repeated.value && primary.type === 'password' && repeated.type === 'password' );
assert.ok( button.querySelector( '.logical-forms-icon-preview' ) && form.querySelector( '[data-password-meter]' ).hidden );
assert.ok( ! primary.defaultValue && ! repeated.defaultValue );
checks += 7;

// A required pair must leave the submission when its condition stops matching.
form.dataset.logicalForm = '1';
form.dataset.conditions = '';
form.insertAdjacentHTML( 'afterbegin', '<div class="logical-forms-field" data-field-id="1"><input name="logical_forms[fields][1]" value="yes"></div>' );
const source = form.querySelector( '[data-field-id="1"] input' );
primary.required = true;
repeated.required = true;
window.structuredClone = structuredClone;
window.logicalFormsConditions = {
	1: {
		order: [ 1, 2 ],
		fields: {
			1: { inputs: { '': { type: 'text', normalization: 'text' } } },
			2: {
				logic: {
					enabled: true,
					action: 'show',
					relation: 'all',
					rules: [ { field: 1, input: '', operator: 'is', value: 'yes' } ],
				},
			},
		},
	},
};
window.eval( fs.readFileSync( path.join( root, 'build/js/conditional-logic.min.js' ), 'utf8' ) );
window.document.dispatchEvent( new window.Event( 'DOMContentLoaded' ) );
assert.equal( form.logicalFormsConditions.getVisibility()[ 2 ], true );
primary.value = repeated.value = 'correct horse battery staple';
primary.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
button.click();
source.value = 'no';
source.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
assert.equal( form.logicalFormsConditions.getVisibility()[ 2 ], false );
const submitted = new window.FormData( form );
for ( const input of [ primary, repeated ] ) {
	assert.ok( input.disabled && ! input.required && ! input.value );
	assert.equal( submitted.has( input.name ), false );
}
source.value = 'yes';
source.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
for ( const input of [ primary, repeated ] ) {
	assert.ok( ! input.disabled && input.required && ! input.value && input.type === 'password' );
}
assert.equal( button.getAttribute( 'aria-pressed' ), 'false' );
assert.ok( form.querySelector( '[data-password-meter]' ).hidden );
checks += 10;
writeTestResult( 'artifacts/password/javascript.json', JSON.stringify( { passed: checks } ) );
console.log( checks + ' Password scoring/privacy checks passed.' );
dom.window.close();
