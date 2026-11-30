/** Verify direct starter submitters using the actual PHP chooser and browser POST controls. */
const assert = require( 'node:assert/strict' );
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const { execFileSync } = require( 'node:child_process' );
const { JSDOM } = require( 'jsdom' );
const { wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const root = path.resolve( __dirname, '../..' );
const markup = execFileSync( process.env.PHP_BINARY || 'php', [ path.join( root, 'tests/support/new-form-markup.php' ) ], { encoding: 'utf8' } );
const source = fs.readFileSync( path.join( root, process.env.NEW_FORM_SCRIPT || 'assets/js/new-form.js' ), 'utf8' );
let checks = 0;

/** Count meaningful chooser and submission assertions. */
function check( passed, label ) {
	assert.ok( passed, label );
	checks++;
}

/** Open the real PHP-rendered chooser with optional progressive enhancement. */
function fixture( scripted = true ) {
	const dom = new JSDOM( markup, { runScripts: 'outside-only', url: 'https://example.invalid/wp-admin/' } );
	const { window } = dom;

	if ( scripted ) {
		window.eval( wordpressJQuery() );
		window.eval( source );
	}

	return { dom, window, document: window.document, form: window.document.querySelector( '[data-new-form]' ) };
}

{
	const { dom, window, document, form } = fixture( false );
	check( document.querySelectorAll( 'input[type="radio"]' ).length === 0, 'No separate radio selection is required.' );
	check( form.querySelectorAll( 'button[type="submit"]' ).length === 3, 'Each PHP card has one explicit create action.' );
	check( form.querySelector( '[value="contact"]' ).name === 'template', 'The contact action is a native named submitter without JavaScript.' );
	check( form.querySelector( '[value="blank"]' ).name === 'template', 'Blank is a native named submitter without JavaScript.' );
	check( form.querySelector( '[data-template-filters]' ).hidden, 'No-JS browsing retains the full catalog.' );
	check( !form.querySelector( '[data-template-selection]' ), 'There is no distant selection/confirmation step.' );
	dom.window.close();
}

{
	const { dom, window, document, form } = fixture();
	const title = form.querySelector( '[name="title"]' );
	const search = form.querySelector( '[data-template-search]' );
	title.value = 'My support form';
	search.value = 'feedback';
	search.dispatchEvent( new window.Event( 'input', { bubbles: true } ) );
	check( form.querySelector( '[data-template-card="contact"]' ).hidden, 'Search filters actual cards.' );
	check( !form.querySelector( '[data-template-card="blank"]' ).hidden, 'Blank stays available.' );
	check( title.value === 'My support form', 'Browsing preserves the entered name.' );
	const enter = new window.KeyboardEvent( 'keydown', { key: 'Enter', bubbles: true, cancelable: true } );
	search.dispatchEvent( enter );
	check( enter.defaultPrevented, 'Enter in search does not submit.' );
	let submitted = 0;
	form.addEventListener( 'submit', ( event ) => { submitted++; event.preventDefault(); } );
	form.querySelector( '[data-template-card="feedback"]' ).click();
	check( submitted === 0, 'Clicking a card does not create a form.' );
	form.querySelector( '[data-template-category="business"]' ).click();
	check( submitted === 0, 'Category browsing does not create a form.' );
	dom.window.close();
}

for ( const starter of [ 'blank', 'contact', 'feedback' ] ) {
	const { dom, window, form } = fixture();
	const title = form.querySelector( '[name="title"]' );
	const button = form.querySelector( '[value="' + starter + '"]' );
	title.value = starter === 'blank' ? '' : 'Custom name';
	let payload;
	form.addEventListener( 'submit', ( event ) => {
		payload = new window.FormData( form, event.submitter );
		event.preventDefault();
	} );
	button.click();
	check( payload && payload.getAll( 'template' ).length === 1 && payload.get( 'template' ) === starter, 'Busy controls preserve exactly the clicked starter: ' + starter );
	check( payload.get( 'title' ) === title.value, 'The entered name or blank fallback is submitted: ' + starter );
	check( payload.get( 'lforms_create_nonce' ) === 'fixture-only-nonce', 'Native nonce control stays present: ' + starter );
	check( button.textContent === 'Creating…' && button.dataset.creating === 'true', 'Only the chosen action displays progress: ' + starter );
	check( Array.from( form.querySelectorAll( '[data-template-create]' ) ).every( item => item.disabled ), 'Repeated card clicks are blocked while submitting: ' + starter );
	const duplicate = new window.Event( 'submit', { bubbles: true, cancelable: true } );
	Object.defineProperty( duplicate, 'submitter', { value: button } );
	form.dispatchEvent( duplicate );
	check( duplicate.defaultPrevented && form.querySelectorAll( '[data-template-submit]' ).length === 1, 'Repeated submit events do not append another starter: ' + starter );
	window.dispatchEvent( new window.Event( 'pageshow' ) );
	check( !button.disabled && !form.querySelector( '[data-template-submit]' ) && !form.hasAttribute( 'aria-busy' ), 'Back navigation restores clean usable controls: ' + starter );
	check( form.querySelector( '[value="blank"]' ).textContent === 'Create blank form' && form.querySelector( '[value="contact"]' ).textContent === 'Use starter', 'Distinct action labels are restored: ' + starter );
	dom.window.close();
}

console.log( checks + ' direct starter and native POST assertions passed.' );
