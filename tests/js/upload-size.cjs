/** Verify precise native labels, real builder edits/Undo and uploader byte boundaries. */
const fs = require( 'node:fs' );
const path = require( 'node:path' );
const assert = require( 'node:assert/strict' );
const { JSDOM } = require( 'jsdom' );
const { buildSync } = require( 'esbuild' );
const { fixturePath, wordpressJQuery } = require( '../support/js-fixtures.cjs' );
const directory = process.env.LFORMS_UPLOAD_SIZE_FIXTURE_ROOT || fixturePath( '.cache/upload-size' );
const fixtures = JSON.parse( fs.readFileSync( path.join( directory, 'upload-size.json' ), 'utf8' ) );
let checks = 0;

/** Compare observable UI behavior against the WordPress-generated fixtures. */
function check( actual, expected, message ) {
	assert.deepEqual( actual, expected, message );
	checks++;
}

/** Compile the actual source module so source and production entry points are exercised. */
function bundle( entryPoint, globalName ) {
	return buildSync( {
		entryPoints: [ entryPoint ],
		bundle: true,
		write: false,
		format: 'iife',
		globalName,
	} ).outputFiles[ 0 ].text;
}

/** Dispatch a real picker drop with a controlled, exact file byte count. */
function drop( window, zone, bytes ) {
	const event = new window.Event( 'drop', { cancelable: true } );
	Object.defineProperty( event, 'dataTransfer', {
		value: {
			types: [ 'Files' ],
			files: [ new window.File( [ new Uint8Array( bytes ) ], 'boundary.png' ) ],
		},
	} );
	zone.dispatchEvent( event );
}

( async () => {
	const formatter = bundle( 'assets/js/_file-size.js', 'FileSize' );
	const previewScript = bundle( 'assets/js/_builder-preview.js', 'BuilderPreview' );
	const uploadScripts = [
		bundle( 'assets/js/file-upload.js' ),
		fs.readFileSync( 'build/js/file-upload.min.js', 'utf8' ),
	];

	for ( const [ key, fixture ] of Object.entries( fixtures ) ) {
		const dom = new JSDOM( fixture.builder_html, { runScripts: 'outside-only' } );
		const { window } = dom;
		window.eval( wordpressJQuery() );
		window.eval( formatter );
		window.eval( previewScript );
		const preview = window.document.body;
		const upload = preview.querySelector( '[data-upload-field]' );
		const limits = preview.querySelector( '.logical-forms-upload-limits' );
		const format = JSON.parse( limits.dataset.uploadSizeFormat );
		const settings = structuredClone( fixture.settings );
		const baseline = structuredClone( fixture.settings );
		const update = () => window.BuilderPreview.updateFieldPreview( preview, { type: 'file_upload', settings }, baseline );
		check( window.FileSize.formatFileSize( fixture.expected, format ), fixture.label, key + ': JS/PHP precision and locale parity' );
		check( Number( limits.dataset.uploadWordpressMaxBytes ), fixture.cap, key + ': native WordPress cap reaches the inert preview' );
		settings.allowed_types = [ 'png' ];
		update();
		check( limits.textContent, 'png · ' + fixture.label, key + ': type edits preserve the effective limit' );
		check( Number( upload.dataset.maxBytes ), fixture.expected, key + ': type edits preserve exact byte enforcement' );
		settings.max_size = '0.25';
		update();
		check( Number( upload.dataset.maxBytes ), Math.min( 262144, fixture.cap ), key + ': lowering the draft limit uses the field/WordPress minimum' );
		settings.max_size = '128';
		update();
		check( Number( upload.dataset.maxBytes ), fixture.cap, key + ': raising the draft cannot exceed the WordPress cap' );
		check( settings.max_size, '128', key + ': presentation does not rewrite the authored setting' );
		settings.max_size = baseline.max_size;
		update();
		check( limits.textContent, 'png · ' + fixture.label, key + ': restoring settings restores the original effective label' );
		dom.window.close();

		for ( const script of uploadScripts ) {
			for ( const owner of [ false, true ] ) {
				const page = new JSDOM(
					'<form class="logical-forms" data-logical-form="1" ' + ( owner ? 'data-entry-edit' : '' ) + '>' +
					'<input name="lforms_edit_nonce" value="qa"><div data-field-id="1">' +
					( owner ? fixture.owner_html : fixture.html ) + '</div></form>',
					{ runScripts: 'outside-only', url: 'https://example.test/' }
				);
				const browser = page.window;
				let requests = 0;
				browser.logicalFormsUploads = { url: '/uploads/', limits: 'Too large', failed: 'Failed', retry: 'Retry', remove: 'Remove' };
				browser.logicalFormsValidation = { defaults: {}, forms: { 1: { 1: {} } } };
				browser.XMLHttpRequest = class extends browser.EventTarget {
					constructor() {
						super();
						this.upload = new browser.EventTarget();
					}
					open() {}
					send() { requests++; }
					abort() {}
				};
				if ( owner ) {
					browser.document.querySelector( '[data-upload-field]' ).dataset.uploadOwnerUrl = '/owner-uploads/';
				}
				browser.eval( script );
				const zone = browser.document.querySelector( '[data-upload-dropzone]' );
				drop( browser, zone, fixture.expected + 1 );
				check( requests, 0, key + ': one byte over the limit never starts a request' );
				drop( browser, zone, fixture.expected );
				check( requests, fixture.expected ? 1 : 0, key + ': exact boundary is accepted, while a zero cap remains closed' );
				if ( fixture.expected ) {
					check( browser.document.querySelector( '.logical-forms-upload-size' ).textContent, fixture.label, key + ': live file row uses the PHP precision and locale' );
				}
				page.window.close();
			}
		}

		if ( fixture.editor_html ) {
			const editor = new JSDOM( fixture.editor_html, { runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://example.test/wp-admin/' } );
			const browser = editor.window;
			browser.structuredClone = structuredClone;
			browser.HTMLElement.prototype.scrollIntoView = function () {};
			browser.eval( wordpressJQuery() );
			browser.eval( fixture.editor_config );
			browser.eval( fs.readFileSync( 'build/js/setting-controls.min.js', 'utf8' ) );
			browser.eval( fs.readFileSync( 'build/js/form-builder.min.js', 'utf8' ) );
			const root = browser.document.querySelector( '[data-form-builder]' );
			check( root.dataset.dragMounted, 'true', key + ': actual production builder mounts' );
			root.logicalFormsBuilder.selectField( 1 );
			check( root.querySelector( '[data-builder-options]' ).textContent.includes( 'WordPress upload limit: ' ), true, key + ': the cap explanation is visible in field options' );
			const control = root.querySelector( '[data-builder-options] [data-setting-key=max_size]' );
			control.value = '0.25';
			control.dispatchEvent( new browser.Event( 'input', { bubbles: true } ) );
			check( root.querySelector( '[data-drag-board] .logical-forms-upload-limits' ).textContent.endsWith( fixture.lower_label ), true, key + ': actual builder redraw shows the lower field limit' );
			root.querySelector( '[data-drag-undo]' ).click();
			await root.logicalFormsBuilder.whenIdle();
			check( root.querySelector( '[data-drag-board] .logical-forms-upload-limits' ).textContent.endsWith( fixture.label ), true, key + ': native Undo restores the WordPress-capped display' );
			check( root.logicalFormsBuilder.getForm().definition.fields[ 1 ].settings.max_size, fixture.settings.max_size, key + ': Undo preserves the original authored setting' );
			editor.window.close();
		}
	}
	console.log( checks + ' upload-size source/built boundary, locale, preview and Undo checks passed.' );
} )().catch( ( error ) => {
	console.error( error );
	process.exitCode = 1;
} );
