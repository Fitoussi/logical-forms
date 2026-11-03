/**
 * Enhance PHP textareas with the bundled WordPress editor.
 *
 * Keep the actual input identity and native fallback. A repeated form whose
 * predictable textarea ID already belongs to another editor keeps its textarea,
 * rather than binding a global TinyMCE instance to the wrong form.
 */
const records = [];

/**
 * Publish actual-root context throughout the editor lifecycle.
 *
 * @param {Object} record Form, field, textarea and editor ownership.
 * @param {string} name Lifecycle event suffix.
 * @return {void}
 */
function emit( record, name ) {
	record.form.dispatchEvent(
		new CustomEvent( 'logicalforms:editor.' + name, {
			bubbles: true,
			detail: {
				form: record.form,
				field: record.field,
				control: record.control,
				editor: record.editor,
			},
		} )
	);
}

/**
 * Copy visual changes into the sole submitted textarea before other consumers.
 *
 * @param {Object} record Mounted editor ownership.
 * @return {void}
 */
function synchronize( record ) {
	if ( ! record.ready || ! record.editor || record.editor.isHidden() ) return;
	const value = record.editor.getContent();
	if ( value === record.control.value ) return;
	record.control.value = value;
	record.control.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	emit( record, 'changed' );
}

window.jQuery( function () {
	for ( const form of document.querySelectorAll( 'form.logical-forms' ) ) {
		for ( const control of form.querySelectorAll(
			'textarea[data-rich-text]'
		) ) {
			const settings =
				window.logicalFormsRichText?.[ form.dataset.logicalForm ]?.[
					control.closest( '[data-field-id]' ).dataset.fieldId
				];
			if (
				! settings ||
				! window.wp?.editor ||
				document.getElementById( control.id ) !== control
			)
				continue;
			const record = {
				form,
				control,
				field: control.closest( '[data-field-id]' ),
				editor: null,
			};
			const configuration = JSON.parse( JSON.stringify( settings ) );
			// These identities belong to the native field and cannot be replaced by configuration.
			delete configuration.textarea_name;
			delete configuration.id;
			configuration.mediaButtons = false;
			configuration.tinymce =
				configuration.tinymce &&
				typeof configuration.tinymce === 'object'
					? configuration.tinymce
					: {};
			configuration.tinymce.setup = function ( editor ) {
				record.editor = editor;
				editor.on( 'init', function () {
					// Preserve the original fallback value until there is a real edit.
					record.ready = true;
					const label = record.field.querySelector(
						'.logical-forms-label'
					);
					if ( label )
						editor
							.getBody()
							.setAttribute(
								'aria-label',
								label.textContent.trim()
							);
					emit( record, 'ready' );
				} );
				editor.on(
					'input change keyup undo redo SetContent',
					function () {
						synchronize( record );
					}
				);
			};
			try {
				window.wp.editor.initialize( control.id, configuration );
				records.push( record );
			} catch ( error ) {
				// The original textarea is still the source of truth after failed enhancement.
				window.wp.editor.remove( control.id );
				control.hidden = false;
				control.style.display = '';
			}
		}
		form.addEventListener( 'reset', function () {
			queueMicrotask( function () {
				for ( const record of records.filter(
					( item ) => item.form === form
				) ) {
					record.editor?.setContent( record.control.value );
				}
			} );
		} );
		form.addEventListener(
			'logicalforms:conditions.evaluated',
			function () {
				for ( const record of records.filter(
					( item ) => item.form === form
				) ) {
					const editor = record.editor;
					if ( ! editor?.initialized ) continue;
					if (
						record.control.disabled &&
						record.control.value === ''
					)
						editor.setContent( '' );
					editor
						.getBody()
						.setAttribute(
							'contenteditable',
							record.control.disabled ? 'false' : 'true'
						);
				}
			}
		);
	}
} );

// Document capture precedes form-level validation and page navigation handlers.
document.addEventListener(
	'submit',
	function ( event ) {
		for ( const record of records )
			if ( record.form === event.target ) synchronize( record );
	},
	true
);
document.addEventListener(
	'logicalforms:validate',
	function ( event ) {
		for ( const record of records )
			if ( record.form === event.target ) synchronize( record );
	},
	true
);
window.addEventListener( 'pagehide', function () {
	for ( const record of records ) emit( record, 'destroyed' );
} );

document.addEventListener(
	'logicalforms:values.sync',
	function ( event ) {
		for ( const record of records )
			if ( record.form === event.target ) synchronize( record );
	},
	true
);
