/*! IMask (MIT); dependency notice: build/licenses/imask.txt. */
import IMask from 'imask';
import { validMask, preservesMaskInput } from './_input-mask.js';

const mounted = new WeakMap();

/**
 * Enhance only the supplied form subtree, retaining native controls and values.
 * Initialization never repairs a rejected server candidate into another value.
 *
 * @param {Document|HTMLElement} root Rendered form or containing document.
 * @return {void}
 */
export function initializeMasks( root = document ) {
	const $ = window.jQuery;
	const inputs = $( root )
		.find( 'input[data-input-mask]' )
		.add( $( root ).filter( 'input[data-input-mask]' ) )
		.filter( function () {
			return this.closest( '.logical-forms' );
		} );
	for ( const input of inputs ) {
		if ( mounted.has( input ) || input.disabled || input.readOnly ) continue;
		const compiled = JSON.parse( input.dataset.inputMask );
		const form = input.closest( 'form' );
		const events = new AbortController();
		const options = {
			mask: compiled.mask,
			definitions: { 9: /[0-9]/, a: /[a-zA-Z]/, '*': /[a-zA-Z0-9]/ },
			lazy: true,
		};
		let instance = null;
		let forwarding = false;
		let pending = false;

		/**
		 * Destroy only the vendor listeners; the owning adapter stays available.
		 *
		 * @return {void}
		 */
		function detach() {
			instance?.destroy();
			instance = null;
		}

		/**
		 * Announce a corrected presentation through existing native validation/hooks.
		 *
		 * @return {void}
		 */
		function notify() {
			forwarding = true;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			forwarding = false;
		}

		/**
		 * Publish vendor changes after its input transaction finishes, including Undo.
		 * Reentering the vendor input handler inside accept corrupts its edit state.
		 *
		 * @return {void}
		 */
		function accepted() {
			if ( pending ) return;
			pending = true;
			queueMicrotask( function () {
				pending = false;
				if ( ! events.signal.aborted ) notify();
			} );
		}

		/**
		 * Attach after a valid initial value, reset or correction of raw invalid input.
		 *
		 * @return {void}
		 */
		function attach() {
			if ( instance || ! validMask( compiled, input.value ) ) return;
			instance = IMask( input, options );
			instance.on( 'accept', accepted );
		}

		/**
		 * Apply a bulk candidate without allowing vendor filtering to lose its data.
		 * Partial edits stay visible and are checked by the submit-first validator.
		 *
		 * @param {string} candidate Full candidate after the edit.
		 * @return {void}
		 */
		function bulk( candidate ) {
			const model = IMask.createMask( options );
			model.resolve( candidate );
			if ( preservesMaskInput( compiled, candidate, model.value ) ) {
				if ( instance ) instance.value = model.value;
				else input.value = model.value;
				attach();
			} else {
				detach();
				input.value = candidate;
			}
			notify();
		}

		/**
		 * Preserve the current selection when replacing it with clipboard content.
		 *
		 * @param {ClipboardEvent} event Native paste.
		 * @return {void}
		 */
		function paste( event ) {
			if ( ! event.clipboardData ) return;
			event.preventDefault();
			event.stopImmediatePropagation();
			const start = input.selectionStart ?? input.value.length;
			const end = input.selectionEnd ?? start;
			bulk(
				input.value.slice( 0, start ) +
					event.clipboardData.getData( 'text' ) +
					input.value.slice( end )
			);
		}

		/**
		 * Check autofill/drop/programmatic bulk updates before vendor input listeners.
		 * Ordinary keystrokes/deletion keep the library's caret-aware behavior.
		 *
		 * @param {InputEvent} event Native control change.
		 * @return {void}
		 */
		function changed( event ) {
			if ( forwarding || event.isComposing ) return;
			if ( ! instance ) {
				attach();
				return;
			}
			if (
				! event.inputType ||
				/insertFrom|insertReplacement/.test( event.inputType )
			) {
				event.stopImmediatePropagation();
				bulk( input.value );
			}
		}

		/**
		 * Restore a native reset/conditional clear without retaining stale mask state.
		 *
		 * @return {void}
		 */
		function sync() {
			detach();
			attach();
		}

		/**
		 * Remove all widget and owner listeners when an extension discards this field.
		 *
		 * @return {void}
		 */
		function destroy() {
			detach();
			events.abort();
			mounted.delete( input );
		}

		input.addEventListener( 'paste', paste, {
			capture: true,
			signal: events.signal,
		} );
		input.addEventListener( 'input', changed, {
			capture: true,
			signal: events.signal,
		} );
		input.addEventListener( 'logicalforms:input-mask:destroy', destroy, {
			signal: events.signal,
		} );
		form?.addEventListener( 'reset', () => queueMicrotask( sync ), {
			signal: events.signal,
		} );
		form?.addEventListener(
			'logicalforms:field.visibility_changed',
			( event ) => {
				if (
					event.detail.fieldId ===
					Number( input.closest( '[data-field-id]' ).dataset.fieldId )
				)
					sync();
			},
			{ signal: events.signal }
		);
		mounted.set( input, { sync, destroy } );
		attach();
	}
}

initializeMasks();
document.addEventListener( 'logicalforms:input-mask:initialize', ( event ) =>
	initializeMasks( event.target )
);
