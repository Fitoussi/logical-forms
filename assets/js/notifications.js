import { mountMergeTags } from './_merge-tags.js';
import { mountActionList } from './_action-list.js';
import { createSaveFeedback } from './_settings-feedback.js';

mountActionList( 'notifications' );

/** Enhance native forms; all commands retain server authorization and versions. */
for ( const form of document.querySelectorAll( '[data-notification-settings]' ) ) {
	const $ = window.jQuery;
	const strings = JSON.parse( form.dataset.strings );
	const feedback = createSaveFeedback( form, strings );
	const message = form.querySelector( '[name="settings[message]"]' );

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
					area: 'notifications',
					...detail,
				},
			} )
		);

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
		if ( editor() && ! editor().isHidden() ) {
			editor().save();
		}
	};

	/**
	 * Serialize the current editable values for dirty-state comparison.
	 *
	 * @return {string}
	 */
	const snapshot = () => JSON.stringify( [ ...new FormData( form ).entries() ] );
	let baseline = snapshot();
	let submitting = false;
	let interacted = false;
	let initialized = false;

	/**
	 * Check for server-reported errors or edits since the accepted baseline.
	 *
	 * @return {boolean}
	 */
	const changed = () => form.dataset.hasError === 'true' || snapshot() !== baseline;

	/**
	 * Refresh this surface’s current preview, visibility and edit feedback.
	 *
	 * @return {void}
	 */
	const update = () => {
		for ( const [ key, source ] of [
			[ 'to_emails', 'to_source' ],
			[ 'to_field_id', 'to_source' ],
			[ 'reply_email', 'reply_source' ],
			[ 'reply_field_id', 'reply_source' ],
		] ) {
			const field = form.querySelector( `[name="settings[${ key }]"]` );

			if ( field ) {
				field.closest( '.logical-forms-settings-field' ).hidden =
					form.querySelector( `[name="settings[${ source }]"]` ).value !==
					( key.endsWith( '_id' ) ? 'field' : 'static' );
			}
		}
		feedback.update( changed() );
	};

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

	for ( const event of [ 'input', 'change' ] ) {
		$( form ).on( event, ( e ) => {
			if ( e.target.name ) {
				change( e.target.name );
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
		if ( active.id !== message.id || active.logicalFormsNotifications ) {
			return;
		}
		active.logicalFormsNotifications = true;

		/**
		 * Capture the editor baseline once without overwriting user-interacted state.
		 *
		 * @return {void}
		 */
		const ready = () => {
			if ( initialized ) {
				return;
			}
			initialized = true;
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
			if ( initialized ) {
				change( message.name );
			}
		} );
	};

	if ( editor() ) {
		bind( editor() );
	}
	window
		.jQuery?.( document )
		.on( 'tinymce-editor-init.lformsNotifications', ( _, active ) => bind( active ) );

	for ( const picker of form.querySelectorAll( '[data-merge-tags]' ) ) {
		const target = document.getElementById( picker.dataset.editorId );
		const rich = target === message;
		mountMergeTags( picker, {
			editorField: rich ? message : undefined,

			/**
			 * Capture the native selection or rich-editor bookmark before picker focus moves.
			 *
			 * @return {*}
			 */
			capture: () =>
				rich && editor() && ! editor().isHidden()
					? { visual: true, bookmark: editor().selection.getBookmark( 2, true ) }
					: { start: target.selectionStart, end: target.selectionEnd },

			/**
			 * Insert the chosen tag at the captured destination and publish the edit.
			 *
			 * @param {string} tag Trusted element name.
			 * @param {Object} selection Configuration supplied to this operation.
			 * @return {void}
			 */
			insert: ( tag, selection ) => {
				if ( selection?.visual && editor() && ! editor().isHidden() ) {
					editor().focus();
					editor().selection.moveToBookmark( selection.bookmark );
					editor().insertContent( tag );
					editor().save();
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
	}
	// Observe native cancellation after all submit listeners finish.
	form.addEventListener( 'submit', ( event ) => {
		sync();

		if (
			submitting ||
			! emit( 'save.before', {}, true ) ||
			( Number( form.dataset.actionId ) === 0 && ! emit( 'action.before_add', {}, true ) )
		) {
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
	update();
	emit( 'ready' );

	if ( form.dataset.hasError === 'true' ) {
		emit( 'save.failed' );
	}
}
