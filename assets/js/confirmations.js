import { mountMergeTags } from './_merge-tags.js';
import { mountActionList } from './_action-list.js';
import { createSaveFeedback } from './_settings-feedback.js';

mountActionList( 'confirmations' );

/** Native saves with a WordPress Visual/Code editor; server proofs remain authoritative. */
for ( const form of document.querySelectorAll( '[data-confirmation-settings]' ) ) {
	const $ = window.jQuery;
	const strings = JSON.parse( form.dataset.strings );
	const mode = form.querySelector( '[name="settings[mode]"]' );
	const message = form.querySelector( '[name="settings[message]"]' );

	if ( ! mode || ! message ) {
		continue;
	}
	const feedback = createSaveFeedback( form, strings );

	/**
	 * Find the WordPress visual editor associated with this message control.
	 *
	 * @return {Object|undefined}
	 */
	const editor = () => window.tinymce?.get( message.id );

	/**
	 * Save visible rich-editor content into its native form control.
	 *
	 * @return {void}
	 */
	const sync = () => {
		const active = editor();

		if ( active && ! active.isHidden() ) {
			active.save();
		}
	};

	/**
	 * Serialize the current editable values for dirty-state comparison.
	 *
	 * @return {string}
	 */
	const snapshot = () => JSON.stringify( Array.from( new FormData( form ).entries() ) );
	let baseline;
	let submitting = false;
	let editorStarted = false;
	let interacted = false;

	/**
	 * Check for server-reported errors or edits since the accepted baseline.
	 *
	 * @return {boolean}
	 */
	const changed = () => form.dataset.hasError === 'true' || snapshot() !== baseline;

	/**
	 * Dispatch the existing native extension event and retain cancellation semantics.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @param {Object} [detail] Event payload.
	 * @param {boolean} [cancelable] Whether subscribers may veto the native event.
	 * @return {boolean}
	 */
	const emit = ( name, detail = {}, cancelable = false ) =>
		form.dispatchEvent(
			new CustomEvent( 'logicalforms:settings.' + name, {
				bubbles: true,
				cancelable,
				detail: {
					formId: Number( form.dataset.formId ),
					actionId: Number( form.dataset.actionId ),
					area: 'confirmations',
					element: form,
					...detail,
				},
			} )
		);

	/**
	 * Refresh this surface’s current preview, visibility and edit feedback.
	 *
	 * @return {void}
	 */
	const update = () => {
		for ( const [ name, active ] of Object.entries( {
			format: mode.value === 'message',
			appearance: mode.value === 'message',
			message: mode.value === 'message',
			page_id: mode.value === 'page',
			url: mode.value === 'redirect',
			query_parameters: mode.value !== 'message',
		} ) ) {
			const field = form.querySelector( `[name="settings[${ name }]"]` );

			if ( field ) {
				const disabled = ! active;

				if ( field.tomselect && field.disabled !== disabled ) {
					if ( disabled ) {
						field.tomselect.disable();
					} else {
						field.tomselect.enable();
					}
				} else {
					field.disabled = disabled;
				}
				(
					field.closest( '[data-confirmation-query]' ) ||
					field.closest( '.logical-forms-settings-field' )
				).hidden = ! active;
			}
		}
		feedback.update( changed() );
	};
	update();
	baseline = snapshot();
	update();

	/**
	 * Synchronize one setting edit and publish the existing change event.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @return {void}
	 */
	const change = ( name ) => {
		interacted = true;
		sync();
		update();
		emit( 'change', { name, dirty: changed() } );
	};

	for ( const name of [ 'input', 'change' ] ) {
		$( form ).on( name, ( event ) => {
			if ( event.target.name ) {
				change( event.target.name );
			}
		} );
	}

	/**
	 * Bind only the matching rich-editor instance, retaining its initialization guards.
	 *
	 * @param {Object} active Matching rich-editor instance.
	 * @return {void}
	 */
	const bind = ( active ) => {
		if ( active.id !== message.id || active.logicalFormsBound ) {
			return;
		}
		active.logicalFormsBound = true;

		/**
		 * Capture the editor baseline once without overwriting user-interacted state.
		 *
		 * @return {void}
		 */
		const ready = () => {
			if ( editorStarted ) {
				return;
			}
			editorStarted = true;
			sync();

			if ( ! interacted && form.dataset.hasError !== 'true' ) {
				baseline = snapshot();
			}
			update();
		};
		active.on( 'init', ready );

		if ( active.initialized ) {
			ready();
		}
		active.on( 'input change Undo Redo SetContent', () => {
			if ( editorStarted ) {
				change( message.name );
			}
		} );
	};

	if ( editor() ) {
		bind( editor() );
	}
	window
		.jQuery?.( document )
		.on( 'tinymce-editor-init.lformsConfirmations', ( _, active ) => bind( active ) );
	const pickers = [ ...form.querySelectorAll( '[data-merge-tags]' ) ].map( ( root ) => {
		const target = document.getElementById( root.dataset.editorId );
		const rich = target === message;
		return mountMergeTags( root, {
			editorField: rich ? message : undefined,

			/**
			 * Capture the native selection or rich-editor bookmark before picker focus moves.
			 *
			 * @return {*}
			 */
			capture: () => {
				const active = editor();
				return rich && active && ! active.isHidden()
					? { visual: true, bookmark: active.selection.getBookmark( 2, true ) }
					: { start: target.selectionStart, end: target.selectionEnd };
			},

			/**
			 * Insert the chosen tag at the captured destination and publish the edit.
			 *
			 * @param {string} tag Trusted element name.
			 * @param {Object} selection Configuration supplied to this operation.
			 * @return {void}
			 */
			insert: ( tag, selection ) => {
				const active = editor();

				if ( selection?.visual && active && ! active.isHidden() ) {
					active.focus();
					active.selection.moveToBookmark( selection.bookmark );
					active.insertContent( tag );
					active.save();
				} else {
					target.focus();
					target.setSelectionRange(
						selection?.start ?? target.value.length,
						selection?.end ?? target.value.length
					);
					target.setRangeText( tag, target.selectionStart, target.selectionEnd, 'end' );
				}
				change( target.name );
			},
		} );
	} );
	$( mode ).on( 'change', () => pickers.forEach( ( picker ) => picker.close() ) );
	// Keep a native submit event so later listeners can cancel before the microtask.
	form.addEventListener( 'submit', ( event ) => {
		sync();

		if ( submitting || ! emit( 'save.before', {}, true ) || ( Number( form.dataset.actionId ) === 0 && ! emit( 'action.before_add', {}, true ) ) ) {
			event.preventDefault();
			return;
		}
		queueMicrotask( () => {
			if ( ! event.defaultPrevented ) {
				submitting = true;
				feedback.start( event, () => { submitting = false; } );
			}
		} );
	} );
	window.addEventListener( 'beforeunload', ( event ) => {
		sync();

		if ( changed() && ! submitting ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );
	window.addEventListener( 'pageshow', () => {
		submitting = false;
		feedback.reset();
		sync();
		update();
	} );
	emit( 'ready' );

	if ( form.dataset.saved === 'true' ) {
		emit( 'saved', { version: Number( form.querySelector( '[name=version]' ).value ) } );
	}

	if ( form.dataset.hasError === 'true' ) {
		emit( 'save.failed' );
	}
}
