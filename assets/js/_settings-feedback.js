/**
 * Share header feedback without owning validation, submission or lifecycle events.
 * Each editor calls this only after its own save guards accept the native submit.
 *
 * @param {HTMLFormElement} form Page-owned native settings form.
 * @param {Object} strings Translated saved, unsaved and saving labels.
 * @param {HTMLButtonElement} [button] The Save button when it is outside the form.
 * @param {HTMLElement} [status] The status element when it is outside the form.
 * @return {Object} Display-only update, start and reset methods.
 */
export function createSaveFeedback(
	form,
	strings,
	button = form.querySelector( '.logical-forms-general-save[type=submit]' ),
	status = form.querySelector( '[data-general-save-state]' )
) {
	const label = button.querySelector( '[data-general-save-label]' );
	const initialLabel = label.textContent;
	const initialDisabled = button.disabled;
	let saved = form.dataset.saved === 'true';
	let dirty = form.dataset.hasError === 'true';
	let saving = false;
	let pendingSave;

	/**
	 * Show the editor's current dirty state, or briefly its verified save receipt.
	 * Keep in-progress feedback stable if an editor publishes a late change event.
	 *
	 * @param {boolean} changed Page-owned dirty/error result.
	 * @return {void}
	 */
	function update( changed ) {
		dirty = changed;

		if ( saving ) {
			return;
		}

		status.textContent = dirty ? strings.unsaved : ( saved ? strings.saved : '' );
		status.dataset.state = dirty ? 'dirty' : 'saved';
	}

	/**
	 * Paint busy feedback before native navigation can suspend the old document.
	 * A browser may flush microtasks between submit listeners; roll back if a later
	 * listener cancels, without changing the editor's native submission path.
	 *
	 * @param {SubmitEvent} event The original native submit event.
	 * @param {Function} [canceled] Restore the editor's flag if a later listener vetoed.
	 * @return {void}
	 */
	function start( event, canceled ) {
		saving = true;
		// A named submitter must stay enabled so its command reaches PHP.
		if ( ! button.name ) {
			button.disabled = true;
		}
		button.setAttribute( 'aria-busy', 'true' );
		form.setAttribute( 'aria-busy', 'true' );
		label.textContent = strings.saving;
		status.textContent = strings.saving;
		status.dataset.state = 'saving';
		pendingSave = window.setTimeout( () => {
			pendingSave = undefined;

			if ( event.defaultPrevented ) {
				canceled?.();
				reset();
			}
		}, 0 );
	}

	/**
	 * Restore the original button on pageshow, including back/forward-cache returns.
	 *
	 * @return {void}
	 */
	function reset() {
		window.clearTimeout( pendingSave );
		saving = false;
		button.disabled = initialDisabled;
		button.removeAttribute( 'aria-busy' );
		form.removeAttribute( 'aria-busy' );
		label.textContent = initialLabel;
		update( dirty );
	}

	if ( saved ) {
		// Only the server-verified data-saved flag can start success feedback.
		window.setTimeout( () => {
			saved = false;
			update( dirty );
		}, 3000 );
	}

	return { update, start, reset };
}
