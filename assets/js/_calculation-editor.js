import { mountMergeTags } from './_merge-tags.js';

/**
 * Bind the Number field's modal to the builder's normal draft controls.
 *
 * @param {HTMLElement} options Field settings container.
 * @param {Object} config Editor configuration.
 * @param {Array} config.sources Eligible Number fields with IDs and labels.
 * @param {Function} config.validate Validate the latest draft on the server.
 * @param {Object} config.strings Localized status and validation messages.
 * @return {Object} Modal lifecycle.
 */
export function mountCalculationEditor( options, { sources, validate, strings } ) {
	const host = options.querySelector( '[data-calculation-editor]' );
	const trigger = host.querySelector( '[data-calculation-open]' );
	const status = host.querySelector( '[data-calculation-status]' );
	const dialog = host.querySelector( '[data-calculation-dialog]' );
	const settings = host.querySelector( '[data-calculation-settings]' );
	const formula = host.querySelector( '[data-setting-key="formula"]' );
	const feedback = host.querySelector( '[data-calculation-feedback]' );
	const feedbackText = feedback.querySelector( 'p' );
	const saveError = feedbackText.textContent;
	const validateButton = host.querySelector( '[data-calculation-validate]' );
	const results = host.querySelector( '[data-calculation-fields]' );
	const lifetime = new AbortController();
	let request;

	for ( const { id, label } of sources ) {
		const button = document.createElement( 'button' );
		const name = document.createElement( 'span' );
		const reference = document.createElement( 'code' );
		button.type = 'button';
		button.dataset.mergeValue = '{field:' + id + '}';
		name.textContent = label;
		reference.textContent = '#' + id;
		button.append( name, reference );
		results.append( button );
	}

	const capture = () => [ formula.selectionStart, formula.selectionEnd ];
	const insert = ( token, [ start, end ] = capture() ) => {
		formula.focus();
		formula.setRangeText( token, start, end, 'end' );
		formula.dispatchEvent( new Event( 'input', { bubbles: true } ) );
	};
	const picker = mountMergeTags( host.querySelector( '[data-calculation-picker]' ), {
		capture,
		insert,
		signal: lifetime.signal,
	} );
	const showFeedback = ( message, type = '' ) => {
		feedback.className = type ? 'logical-forms-notice logical-forms-notice--' + type : '';
		feedbackText.textContent = message;
	};
	const resetValidation = () => {
		request?.abort();
		request = null;
		const message = formula.getAttribute( 'aria-invalid' ) === 'true' ? saveError : '';
		showFeedback( message, message ? 'error' : '' );
		validateButton.disabled = false;
	};
	const open = () => dialog.showModal();
	const close = () => dialog.close();
	trigger.addEventListener( 'click', open );
	host.querySelector( '[data-calculation-close]' ).addEventListener( 'click', close );
	host.querySelector( '[data-calculation-done]' ).addEventListener( 'click', close );
	dialog.addEventListener( 'close', () => {
		picker.close();
		resetValidation();
		trigger.focus();
	} );

	for ( const button of host.querySelectorAll( '[data-calculation-operator]' ) ) {
		button.addEventListener( 'click', () => insert( button.dataset.calculationOperator ) );
	}

	validateButton.addEventListener( 'click', async () => {
		const pending = new AbortController();
		request = pending;
		validateButton.disabled = true;
		showFeedback( strings.calculationChecking );

		try {
			await validate( pending.signal );

			if ( request === pending ) {
				showFeedback( strings.calculationValid, 'success' );
			}
		} catch ( error ) {
			if ( request === pending ) {
				showFeedback( error.message || strings.calculationFailed, 'error' );
			}
		} finally {
			if ( request === pending ) {
				request = null;
				validateButton.disabled = false;
			}
		}
	} );

	return {
		update( enabled ) {
			resetValidation();
			status.textContent = enabled ? strings.enabled : strings.disabled;
			status.dataset.enabled = String( enabled );
			settings.hidden = ! enabled;

			for ( const key of [ 'default', 'step', 'prefill_source', 'prefill_parameter', 'prefill_user_property' ] ) {
				const control = options.querySelector( '[data-setting-key="' + key + '"]' );
				if ( control ) {
					control.disabled = enabled;
				}
			}
		},
		focusError() {
			const invalid = dialog.querySelector( '[aria-invalid=true]' );

			if ( invalid && ! invalid.closest( '[hidden]' ) ) {
				open();
				invalid.focus();
				return true;
			}

			return false;
		},
		destroy() {
			resetValidation();
			lifetime.abort();
		},
	};
}
