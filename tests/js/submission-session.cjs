/** Exercise the real submission adapter's permission-error and recovery boundary. */
const assert = require( 'node:assert/strict' );
const path = require( 'node:path' );
const { test } = require( 'node:test' );
const { JSDOM } = require( 'jsdom' );
const { wordpressJQuery } = require( '../support/js-fixtures.cjs' );

const source = require( 'esbuild' ).buildSync( {
	stdin: {
		contents: "import { enhanceSubmission } from './_submission.js'; window.enhanceSubmission = enhanceSubmission;",
		resolveDir: path.resolve( __dirname, '../../assets/js' ),
	},
	bundle: true,
	write: false,
} ).outputFiles[0].text;
const jquery = wordpressJQuery();
const sessionMessage = 'Your form session could not be verified. Refresh this page. Check cookies and HTTPS.';
const genericMessage = 'The request could not be completed. Please try again.';

/**
 * Mount the real adapter with only the HTTP response controlled.
 * @param {Object} failure jQuery-compatible rejected transport.
 * @return {Object} Owned DOM, form, requests and event observations.
 */
function fixture( failure ) {
	const dom = new JSDOM( `<form data-logical-form="21" data-submission-method="ajax" data-processing-label="Working">
		<div data-submission-feedback></div>
		<input name="logical_forms[token]" value="original-token">
		<input name="logical_forms[attempt]" value="original-attempt">
		<input name="logical_forms[fields][1]" value="Keep entered answers">
		<button name="logical_forms[intent]" value="next">Next</button>
		<button name="logical_forms[intent]" value="submit" disabled>Submit</button>
	</form>`, { runScripts: 'outside-only', url: 'https://example.test/inquiry/' } );
	const { window } = dom;
	window.eval( jquery );
	window.logicalFormsSubmission = {
		url: '/wp-json/logical-forms/v1/forms/',
		nonce: 'fixture-nonce',
		failed: genericMessage,
		sessionFailed: sessionMessage,
	};
	const requests = [];
	window.jQuery.ajax = async ( options ) => {
		requests.push( options );
		throw failure;
	};
	const form = window.document.querySelector( 'form' );
	const events = [];
	for ( const type of [ 'logicalforms:submission.response', 'logicalforms:submission.error' ] ) {
		form.addEventListener( type, () => events.push( type ) );
	}
	window.eval( source );
	window.enhanceSubmission( form );
	return { dom, window, form, requests, events };
}

for ( const code of [ 'logical_forms_submission_token', 'rest_cookie_invalid_nonce' ] ) {
	for ( const intent of [ 'next', 'submit' ] ) {
		test( code + ' on ' + intent + ' retains the form and shows actionable plain text', async () => {
			const state = fixture( { status: 403, responseJSON: { code, message: '<img src=x onerror=alert(1)>', error_html: '<script>bad()</script>' } } );
			try {
				const { form, window, requests, events } = state;
				assert.equal( await form.logicalFormsSubmission.request( intent ), false );
				const alert = form.querySelector( '[role="alert"]' );
				assert.equal( alert.textContent, sessionMessage );
				assert.equal( window.document.activeElement, alert );
				assert.equal( form.querySelector( 'img,script' ), null );
				assert.equal( form.querySelector( '[name="logical_forms[fields][1]"]' ).value, 'Keep entered answers' );
				assert.equal( form.querySelector( '[name="logical_forms[token]"]' ).value, 'original-token' );
				assert.equal( form.querySelector( '[name="logical_forms[attempt]"]' ).value, 'original-attempt' );
				assert.equal( form.hasAttribute( 'aria-busy' ), false );
				assert.equal( form.querySelector( '[value="next"]' ).disabled, false );
				assert.equal( form.querySelector( '[value="next"]' ).textContent, 'Next' );
				assert.equal( form.querySelector( '[value="submit"]' ).disabled, true );
				assert.equal( requests.length, 1 );
				assert.equal( requests[0].data.get( 'logical_forms[intent]' ), intent );
				assert.deepEqual( events, [ 'logicalforms:submission.error' ] );
				await new Promise( ( resolve ) => setImmediate( resolve ) );
				assert.equal( requests.length, 1, 'No automatic retry or credential replacement' );
			} finally {
				state.dom.window.close();
			}
		} );
	}
}

for ( const failure of [
	{ status: 500, responseJSON: { code: 'unknown_error', message: 'Private diagnostic' } },
	{ status: 0 },
	{ status: 403, responseJSON: '<html>Proxy error</html>' },
] ) {
	test( 'Unknown or unreadable transport failures retain generic guidance: ' + failure.status, async () => {
		const state = fixture( failure );
		try {
			await state.form.logicalFormsSubmission.request( 'next' );
			assert.equal( state.form.querySelector( '[role="alert"]' ).textContent, genericMessage );
			assert.equal( state.requests.length, 1 );
		} finally {
			state.dom.window.close();
		}
	} );
}

test( 'A recognized permission error cannot claim acceptance or provide confirmation HTML', async () => {
	const state = fixture( { status: 403, responseJSON: {
		code: 'logical_forms_submission_token', accepted: true, confirmation_html: '<p id="unsafe-confirmation">Accepted</p>',
	} } );
	try {
		assert.equal( await state.form.logicalFormsSubmission.request( 'submit' ), false );
		assert.equal( state.window.document.querySelector( '#unsafe-confirmation' ), null );
		assert.equal( state.form.querySelector( '[role="alert"]' ).textContent, sessionMessage );
	} finally {
		state.dom.window.close();
	}
} );

test( 'Known session failures safely fall back when localized recovery guidance is unavailable', async () => {
	const state = fixture( { status: 403, responseJSON: { code: 'logical_forms_submission_token' } } );
	try {
		delete state.window.logicalFormsSubmission.sessionFailed;
		await state.form.logicalFormsSubmission.request( 'next' );
		assert.equal( state.form.querySelector( '[role="alert"]' ).textContent, genericMessage );
	} finally {
		state.dom.window.close();
	}
} );

test( 'A later explicit user retry can navigate normally without losing the original attempt', async () => {
	const state = fixture( { status: 403, responseJSON: { code: 'logical_forms_submission_token' } } );
	try {
		await state.form.logicalFormsSubmission.request( 'next' );
		state.window.jQuery.ajax = async ( options ) => {
			state.requests.push( options );
			return { accepted: false, navigated: true, message: 'Step saved.' };
		};
		assert.equal( await state.form.logicalFormsSubmission.request( 'next' ), true );
		assert.equal( state.requests.length, 2 );
		assert.equal( state.requests[1].data.get( 'logical_forms[attempt]' ), 'original-attempt' );
		assert.equal( state.form.querySelector( '[role="alert"]' ).textContent, 'Step saved.' );
	} finally {
		state.dom.window.close();
	}
} );
