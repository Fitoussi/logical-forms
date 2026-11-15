import { fieldValidationOptions } from './_validation-config.js';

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
	dropzone.addEventListener( 'dragover', ( event ) => {
		if ( ! event.dataTransfer.types.includes( 'Files' ) ) return;
		event.preventDefault();
		if ( ! input.disabled ) dropzone.classList.add( 'is-dragging' );
	} );
	dropzone.addEventListener( 'dragleave', () =>
		dropzone.classList.remove( 'is-dragging' )
	);
	dropzone.addEventListener( 'drop', ( event ) => {
		dropzone.classList.remove( 'is-dragging' );
		if ( ! event.dataTransfer.types.includes( 'Files' ) ) return;
		event.preventDefault();
		if ( ! input.disabled ) choose( event.dataTransfer.files );
	} );
}

for ( const container of document.querySelectorAll( '[data-upload-native]' ) ) {
	const dropzone = container.querySelector( '[data-upload-dropzone]' );
	const input = dropzone.querySelector( 'input[type="file"]' );
	const selection = container.querySelector( '[data-upload-selection]' );

	/** Keep the filenames visible while the native input covers the picker. */
	function showSelection() {
		selection.textContent = Array.from( input.files, ( file ) => file.name ).join( ', ' );
	}

	bindDropzone( dropzone, input, ( files ) => {
		if ( ! files.length ) return;
		if ( input.multiple || files.length === 1 ) {
			input.files = files;
		} else {
			const single = new DataTransfer();
			single.items.add( files[ 0 ] );
			input.files = single.files;
		}
		input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} );
	input.addEventListener( 'change', showSelection );
	showSelection();
	container.classList.add( 'is-enhanced' );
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
		return values;
	}

	for ( const container of form.querySelectorAll( '[data-upload-field]' ) ) {
		const field = container.closest( '[data-field-id]' );
		const input = container.querySelector( '[data-upload-input]' );
		const dropzone = container.querySelector( '[data-upload-dropzone]' );
		const list = container.querySelector( '[data-upload-list]' );
		const feedback = container.querySelector( '[data-upload-feedback]' );
		const rules = fieldValidationOptions( form, field );
		const failedMessage =
			rules.upload_failed_message || configuration.failed;
		const records = new Set();
		const url =
			configuration.url +
			form.dataset.logicalForm +
			'/fields/' +
			field.dataset.fieldId +
			'/uploads';
		input.removeAttribute( 'name' );
		container.classList.add( 'is-enhanced' );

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

		/** Keep native Required checks aligned with completed staged selections. */
		function update() {
			const complete = [ ...records ].some(
				( record ) => record.status === 'complete'
			);
			input.required = rules.required && ! complete;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}

		/**
		 * Delete a staged reference without exposing arbitrary attachment deletion.
		 *
		 * @param {Object} record Owned staged or failed row.
		 * @return {Promise<void>} Resolved after removal or visible failure.
		 */
		async function remove( record ) {
			record.request?.abort();
			if ( record.descriptor ) {
				try {
					const response = await fetch(
						url + '/' + record.descriptor.id,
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
							} ),
						}
					);
					if ( ! response.ok )
									throw new Error( failedMessage );
				} catch ( error ) {
					feedback.textContent = error.message;
					return;
				}
			}
			record.removed = true;
			record.row.remove();
			records.delete( record );
			feedback.textContent = '';
			update();
			emit( 'removed', record );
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
			hidden.name =
				'logical_forms[uploads][' + field.dataset.fieldId + '][]';
			hidden.value = String( record.descriptor.id );
			hidden.dataset.uploadReference = '';
			record.row.append( hidden );
		}

		/**
		 * Stage one file; PHP deduplicates uncertain explicit retries.
		 *
		 * @param {Object} record Selected File, progress and row actions.
		 * @return {void}
		 */
		function upload( record ) {
			record.status = 'pending';
			record.retry.hidden = true;
			record.row.classList.remove( 'has-error' );
			record.progress.hidden = false;
			record.progress.value = 0;
			record.row.setAttribute( 'aria-busy', 'true' );
			feedback.textContent = '';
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
				feedback.textContent = message;
				emit( 'failed', record, { message } );
			}
			request.addEventListener( 'error', () =>
				fail( failedMessage )
			);
			request.addEventListener( 'load', () => {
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
					record.status = 'complete';
					record.progress.value = 100;
					record.row.removeAttribute( 'aria-busy' );
					reference( record );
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
				descriptor: { id: Number( row.dataset.uploadId ) },
			};
			row.querySelector( 'input[type=hidden]' ).dataset.uploadReference =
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
		 * Queue selections, keeping obvious errors beside the chooser.
		 *
		 * @param {FileList|File[]} files Native chooser/drop selection.
		 * @return {void}
		 */
		function choose( files ) {
			const extensions = input.accept
				.split( ',' )
				.map( ( value ) => value.trim().replace( /^\./, '' ) );
			for ( const file of files ) {
				const extension = file.name.split( '.' ).pop().toLowerCase();
				if (
					records.size >= Number( container.dataset.limit ) ||
					! file.size ||
					file.size > Number( container.dataset.maxBytes ) ||
					! extensions.includes( extension )
				) {
					feedback.textContent =
						records.size >= Number( container.dataset.limit )
							? rules.upload_count_message || configuration.limits
							: rules.upload_limits_message || configuration.limits;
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
				const record = { row, file, progress, status: 'pending' };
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
		bindDropzone( dropzone, input, choose );

		/**
		 * Gate navigation/submission until active files have completed references.
		 *
		 * @return {boolean} Whether every selected active file is ready.
		 */
		function valid() {
			if ( input.disabled ) return true;
			if (
				[ ...records ].some(
					( record ) => record.status !== 'complete'
				)
			) {
				feedback.textContent = configuration.pending;
				return false;
			}
			return true;
		}
		widgets.push( { container, input, valid } );
		form.addEventListener( 'reset', () => {
			for ( const record of [ ...records ] ) remove( record );
		} );
		form.addEventListener( 'logicalforms:field.visibility_changed', () => {
			if ( input.disabled ) {
				for ( const record of [ ...records ] ) remove( record );
			}
		} );
		update();
	}

	form.addEventListener(
		'submit',
		( event ) => {
			for ( const widget of widgets ) {
				if ( ! widget.valid() ) {
					event.preventDefault();
					widget.input.focus();
				}
			}
		},
		true
	);
	form.addEventListener( 'logicalforms:validate', ( event ) => {
		for ( const widget of widgets ) {
			if (
				event.detail.scope.contains( widget.container ) &&
				! widget.valid()
			)
				event.detail.invalid.push( widget.input );
		}
	} );
}
