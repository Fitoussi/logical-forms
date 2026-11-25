import { fieldValidationOptions } from './_validation-config.js';
import { prepareAttempt } from './_attempt.js';

/**
 * Format native byte counts without theme or upload-library markup.
 *
 * @param {number} bytes File size from the browser.
 * @return {string} Compact size for the file row.
 */
function fileSize( bytes ) {
	let value = bytes;
	let unit = 'B';
	if ( bytes >= 1048576 ) {
		value = bytes / 1048576;
		unit = 'MB';
	} else if ( bytes >= 1024 ) {
		value = bytes / 1024;
		unit = 'KB';
	}
	return (
		new Intl.NumberFormat( document.documentElement.lang || undefined, {
			maximumFractionDigits: 1,
		} ).format( value ) +
		' ' +
		unit
	);
}

/**
 * Handle file drops on the picker shared by submissions and entry edits.
 *
 * @param {HTMLElement} dropzone Picker surrounding the native file input.
 * @param {HTMLInputElement} input File input associated with the picker.
 * @param {Function} choose Handler for the dropped files.
 * @return {void}
 */
function bindDropzone( dropzone, input, choose ) {
	const canChoose = () => ! input.disabled && input.getAttribute( 'aria-disabled' ) !== 'true';
	dropzone.addEventListener( 'dragover', ( event ) => {
		if ( ! event.dataTransfer.types.includes( 'Files' ) ) return;
		event.preventDefault();
		if ( canChoose() ) dropzone.classList.add( 'is-dragging' );
	} );
	dropzone.addEventListener( 'dragleave', () =>
		dropzone.classList.remove( 'is-dragging' )
	);
	dropzone.addEventListener( 'drop', ( event ) => {
		dropzone.classList.remove( 'is-dragging' );
		if ( ! event.dataTransfer.types.includes( 'Files' ) ) return;
		event.preventDefault();
		if ( canChoose() ) choose( event.dataTransfer.files );
	} );
}

/**
 * Enhance native file controls with browser-bound REST staging and progress.
 *
 * Files remain separate from entry acceptance. Every widget is scoped to its
 * actual form, including repeated copies with the same saved form/field IDs.
 */
for ( const form of document.querySelectorAll( 'form.logical-forms' ) ) {
	const configuration = window.logicalFormsUploads;
	if ( ! configuration ) continue;
	const ownerEdit = form.hasAttribute( 'data-entry-edit' );
	const widgets = [];

	/**
	 * Read signed context from this instance, not global form configuration.
	 *
	 * @return {Object} Native signed browser controls.
	 */
	function credentials() {
		const values = {};
		for ( const input of form.querySelectorAll(
			'input[name^="logical_forms["]'
		) ) {
			const name = input.name.match( /^logical_forms\[([^\]]+)\]$/ );
			if ( name ) values[ name[ 1 ] ] = input.value;
		}
		if ( ownerEdit ) {
			values.edit_nonce = form.elements.namedItem( 'lforms_edit_nonce' ).value;
		}
		return values;
	}

	for ( const container of form.querySelectorAll( '[data-upload-field]' ) ) {
		if ( ownerEdit && ! container.dataset.uploadOwnerUrl ) continue;
		const field = container.closest( '[data-field-id]' );
		const input = container.querySelector( '[data-upload-input]' );
		const dropzone = container.querySelector( '[data-upload-dropzone]' );
		const list = container.querySelector( '[data-upload-list]' );
		const feedback = container.querySelector( '[data-upload-feedback]' );
		const limitStatus = container.querySelector( '[data-upload-limit-status]' );
		const limit = Number( container.dataset.limit );
		const rules = fieldValidationOptions( form, field );
		const referenceName = 'logical_forms[' + ( ownerEdit ? 'edit_files' : 'uploads' ) + '][' + field.dataset.fieldId + '][]';
		const failedMessage =
			rules.upload_failed_message || configuration.failed;
		const records = new Set();
		const url =
			container.dataset.uploadOwnerUrl || configuration.url +
			form.dataset.logicalForm +
			'/fields/' +
			field.dataset.fieldId +
			'/uploads';
		for ( const picker of container.querySelectorAll( 'input[type="file"]' ) ) {
			picker.removeAttribute( 'name' );
		}
		container.classList.add( 'is-enhanced' );

		/**
		 * Keep upload status presentation separate from errors and transport state.
		 *
		 * @param {string} message Existing translated feedback, or an empty string.
		 * @param {string} state Feedback tone, independent of each file's status.
		 * @return {void}
		 */
		function showFeedback( message, state = 'error' ) {
			feedback.textContent = message;
			if ( message ) feedback.dataset.uploadState = state;
			else delete feedback.dataset.uploadState;
		}

		/** Keep the existing wait message red when a failed file still needs action. */
		function showPendingFeedback() {
			const failed = [ ...records ].some( ( record ) => record.status === 'failed' );
			showFeedback( configuration.pending, failed ? 'error' : 'pending' );
		}

		/**
		 * Notify extension listeners and ordinary field relationships.
		 *
		 * @param {string} name Event suffix.
		 * @param {Object|null} record Selected file row.
		 * @param {Object} extra Event-specific progress/error data.
		 * @return {void}
		 */
		function emit( name, record = null, extra = {} ) {
			form.dispatchEvent(
				new CustomEvent( 'logicalforms:upload.' + name, {
					bubbles: true,
					detail: {
						form,
						field,
						file: record?.descriptor || null,
						...extra,
					},
				} )
			);
		}

		/** Reflect completed files in native validation and the chooser state. */
		function update() {
			const completedCount = [ ...records ].filter(
				( record ) => record.status === 'complete'
				|| ( record.status === 'removing' && record.descriptor )
			).length;
			const full = completedCount >= limit;
			const message = full ? configuration.full : '';
			container.classList.toggle( 'is-at-limit', full );
			input.setAttribute( 'aria-disabled', String( full ) );
			if ( limitStatus.textContent !== message ) limitStatus.textContent = message;
			input.required = ! ownerEdit && rules.required && completedCount === 0;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}

		/**
		 * Delete a staged reference without exposing arbitrary attachment deletion.
		 *
		 * @param {Object} record Owned staged or failed row.
		 * @return {Promise<boolean>} Whether the row was removed.
		 */
		async function remove( record ) {
			if ( record.status === 'removing' ) return false;
			record.request?.abort();
			if ( record.descriptor && ! record.saved ) {
				const previousStatus = record.status;
				record.status = 'removing';
				try {
					const removal = new URL( url, document.baseURI );
					const route = removal.searchParams.get( 'rest_route' );
					const suffix = '/' + record.descriptor.id;
					if ( route ) {
						removal.searchParams.set( 'rest_route', route + suffix );
					} else {
						removal.pathname += suffix;
					}
					const response = await fetch(
						removal,
						{
							method: 'DELETE',
							headers: {
								'Content-Type': 'application/json',
								...( configuration.nonce
									? { 'X-WP-Nonce': configuration.nonce }
									: {} ),
							},
							body: JSON.stringify( {
								logical_forms: credentials(),
								reference: record.descriptor.reference || '',
							} ),
						}
					);
					if ( ! response.ok )
									throw new Error( failedMessage );
				} catch ( error ) {
					record.status = previousStatus;
					showFeedback( error.message );
					return false;
				}
			}
			record.removed = true;
			record.row.remove();
			records.delete( record );
			showFeedback( '' );
			update();
			emit( 'removed', record );
			return true;
		}

		/**
		 * Create a labeled, native action for one dynamic file row.
		 *
		 * @param {string} text Translated label.
		 * @param {Function} action Click handler.
		 * @return {HTMLButtonElement} Non-submitting control.
		 */
		function button( text, action ) {
			const control = document.createElement( 'button' );
			control.type = 'button';
			control.textContent = text;
			control.addEventListener( 'click', action );
			return control;
		}

		/**
		 * Use an X while retaining an explicit, filename-specific removal label.
		 *
		 * @param {Object} record Pending or preserved file row.
		 * @param {string} name Original filename.
		 * @return {HTMLButtonElement} Accessible removal action.
		 */
		function removeButton( record, name ) {
			const control = button( '×', () => remove( record ) );
			control.className = 'logical-forms-upload-remove';
			control.setAttribute(
				'aria-label',
				configuration.remove + ': ' + name
			);
			control.title = configuration.remove;
			return control;
		}

		/**
		 * Add a canonical staged reference using the agreed form transport.
		 *
		 * @param {Object} record Completed upload row.
		 * @return {void}
		 */
		function reference( record ) {
			const hidden = document.createElement( 'input' );
			hidden.type = 'hidden';
			hidden.name = referenceName;
			hidden.value = String( record.descriptor.id );
			hidden.dataset.uploadReference = '';
			record.row.append( hidden );
			if ( ! ownerEdit && record.descriptor.reference ) {
				const proof = document.createElement( 'input' );
				proof.type = 'hidden';
				proof.name = 'logical_forms[upload_proofs][' + record.descriptor.id + ']';
				proof.value = record.descriptor.reference;
				record.row.append( proof );
			}
		}

		/**
		 * Stage one file; PHP deduplicates uncertain explicit retries.
		 *
		 * @param {Object} record Selected File, progress and row actions.
		 * @return {void}
		 */
		async function upload( record ) {
			record.status = 'pending';
			record.retry.hidden = true;
			record.row.classList.remove( 'has-error' );
			record.progress.hidden = false;
			record.progress.value = 0;
			record.row.setAttribute( 'aria-busy', 'true' );
			showFeedback( '' );
			try {
				if ( form.hasAttribute( 'data-attempt-pending' ) ) await prepareAttempt( form );
			} catch {
				record.status = 'failed';
				record.row.removeAttribute( 'aria-busy' );
				record.retry.hidden = false;
				showFeedback( failedMessage );
				return;
			}
			if ( record.removed ) return;
			const body = new FormData();
			for ( const [ key, value ] of Object.entries( credentials() ) ) {
				body.append( 'logical_forms[' + key + ']', value );
			}
			body.append( 'file', record.file );
			const request = new XMLHttpRequest();
			record.request = request;
			request.open( 'POST', url );
			if ( configuration.nonce )
				request.setRequestHeader( 'X-WP-Nonce', configuration.nonce );
			request.upload.addEventListener( 'progress', ( event ) => {
				if ( event.lengthComputable )
					record.progress.value = Math.round(
						( event.loaded / event.total ) * 100
					);
				emit( 'progress', record, {
					loaded: event.loaded,
					total: event.total,
				} );
			} );
			/** Leave a failed row visible until the user retries or removes it. */
			function fail( message ) {
				if ( record.removed ) return;
				record.status = 'failed';
				record.row.removeAttribute( 'aria-busy' );
				record.row.classList.add( 'has-error' );
				record.progress.hidden = true;
				record.retry.hidden = false;
				showFeedback( message );
				emit( 'failed', record, { message } );
			}
			request.addEventListener( 'error', () =>
				fail( failedMessage )
			);
			request.addEventListener( 'load', async () => {
				let result;
				try {
					result = JSON.parse( request.responseText );
				} catch {
					result = {};
				}
				if (
					request.status < 200 ||
					request.status >= 300 ||
					! result.id
				) {
					fail( result.message || failedMessage );
					return;
				}
				if ( record.removed ) return;
				// Identical retries may resolve to an already-present attachment.
				const duplicate = [ ...records ].find(
					( other ) =>
						other !== record && other.descriptor?.id === result.id
				);
				if ( duplicate ) {
					record.row.remove();
					records.delete( record );
				} else {
					record.descriptor = result;
					if ( records.has( record.replaces ) ) {
						record.replaces.row.before( record.row );
						if ( ! await remove( record.replaces ) ) {
							fail( failedMessage );
							return;
						}
					}
					if ( record.removed ) return;
					record.status = 'complete';
					record.progress.value = 100;
					record.row.removeAttribute( 'aria-busy' );
					reference( record );
					if ( ownerEdit && input.multiple ) {
						record.row.append( replaceControl( record.file.name ) );
					}
				}
				update();
				emit( 'completed', record );
			} );
			request.send( body );
			emit( 'started', record );
		}

		/** Hydrate preserved PHP rows without creating duplicate hidden references. */
		for ( const row of list.querySelectorAll( '[data-upload-id]' ) ) {
			const record = {
				row,
				status: 'complete',
				descriptor: { id: Number( row.dataset.uploadId ), reference: row.querySelector( '[name^="logical_forms[upload_proofs]"]' )?.value || '' },
				saved: row.hasAttribute( 'data-upload-saved' ),
			};
			row.querySelector( '[name="' + referenceName + '"]' ).dataset.uploadReference =
				'';
			row.querySelector( '[data-upload-remove-native]' ).hidden = true;
			row.append(
				removeButton(
					record,
					row.querySelector( '.logical-forms-upload-name' )
						.textContent
				)
			);
			records.add( record );
		}

		/**
		 * Offer a native replacement picker for a new row in a multiple-file edit.
		 * @param {string} name Filename associated with the control.
		 * @return {HTMLLabelElement} Replacement control.
		 */
		function replaceControl( name ) {
			const label = document.createElement( 'label' );
			const picker = document.createElement( 'input' );
			picker.type = 'file';
			picker.accept = input.accept;
			picker.dataset.uploadReplace = '';
			picker.setAttribute( 'aria-label', configuration.replace + ': ' + name );
			label.append( configuration.replace, picker );
			return label;
		}

		/**
		 * Queue selections, keeping obvious errors beside the chooser.
		 *
		 * @param {FileList|File[]} files Native chooser/drop selection.
		 * @param {Object|null} replaces Existing row to replace in an owner edit.
		 * @return {void}
		 */
		function choose( files, replaces = null ) {
			if ( ! replaces && input.getAttribute( 'aria-disabled' ) === 'true' ) {
				input.value = '';
				return;
			}

			if ( replaces && [ ...records ].some( ( record ) => record.replaces === replaces ) ) {
				showPendingFeedback();
				return;
			}

			const extensions = input.accept
				.split( ',' )
				.map( ( value ) => value.trim().replace( /^\./, '' ) );
			for ( const file of files ) {
				const count = [ ...records ].filter( ( record ) => ! records.has( record.replaces ) ).length;
				const atLimit = ! replaces && count >= limit;
				const extension = file.name.split( '.' ).pop().toLowerCase();
				if (
					atLimit ||
					! file.size ||
					file.size > Number( container.dataset.maxBytes ) ||
					! extensions.includes( extension )
				) {
					showFeedback(
						atLimit
							? rules.upload_count_message || configuration.limits
							: rules.upload_limits_message || configuration.limits
					);
					continue;
				}
				const row = document.createElement( 'li' );
				row.className = 'logical-forms-upload-file';
				const details = document.createElement( 'div' );
				details.className = 'logical-forms-upload-details';
				const name = document.createElement( 'span' );
				name.className = 'logical-forms-upload-name';
				name.textContent = file.name;
				const size = document.createElement( 'span' );
				size.className = 'logical-forms-upload-size';
				size.textContent = fileSize( file.size );
				details.append( name, size );
				const progress = document.createElement( 'progress' );
				progress.max = 100;
				progress.value = 0;
				progress.setAttribute( 'aria-label', file.name );
				const record = { row, file, progress, replaces, status: 'pending' };
				record.retry = button( configuration.retry, () =>
					upload( record )
				);
				record.retry.className = 'logical-forms-upload-retry';
				row.append(
					details,
					progress,
					record.retry,
					removeButton( record, file.name )
				);
				list.append( row );
				records.add( record );
				upload( record );
			}
			input.value = '';
			update();
		}

		input.addEventListener( 'change', () => choose( input.files ) );
		input.addEventListener( 'click', ( event ) => {
			if ( input.getAttribute( 'aria-disabled' ) === 'true' ) event.preventDefault();
		} );
		bindDropzone( dropzone, input, choose );
		list.addEventListener( 'change', ( event ) => {
			const picker = event.target;
			if ( ! picker.matches( '[data-upload-replace]' ) ) return;
			const existing = [ ...records ].find( ( record ) => record.row.contains( picker ) );
			if ( existing ) choose( picker.files, existing );
			picker.value = '';
		} );

		/**
		 * Gate navigation/submission until active files have completed references.
		 *
		 * @return {HTMLElement|null} Control to focus while an upload blocks the save.
		 */
		function invalidControl() {
			if ( input.disabled ) return null;
			const record = [ ...records ].find( ( item ) => item.status !== 'complete' );
			if ( ! record ) return null;
			showPendingFeedback();
			return input;
		}
		widgets.push( { container, invalidControl } );
		form.addEventListener( 'reset', () => {
			for ( const record of [ ...records ] ) remove( record );
		} );
		form.addEventListener( 'logicalforms:field.visibility_changed', () => {
			if ( input.disabled && ! ownerEdit ) {
				for ( const record of [ ...records ] ) remove( record );
			}
		} );
		update();
	}

	form.addEventListener(
		'submit',
		( event ) => {
			for ( const widget of widgets ) {
				const control = widget.invalidControl();
				if ( control ) {
					event.preventDefault();
					control.focus();
				}
			}
		},
		true
	);
	form.addEventListener( 'logicalforms:validate', ( event ) => {
		for ( const widget of widgets ) {
			if ( ! event.detail.scope.contains( widget.container ) ) continue;
			const control = widget.invalidControl();
			if ( control ) event.detail.invalid.push( control );
		}
	} );
}
