import {
	temporalProblem,
	readTemporal,
	splitTemporal,
	canonicalTemporal,
} from './_temporal.js';
import { fieldValidationOptions } from './_validation-config.js';
import { placeFieldError } from './_field-layout.js';

/**
 * Attach progressive validation to one actual form, including plain text fallback.
 *
 * Inputs remain authoritative. Hidden fields defer failures to PHP because a
 * visitor cannot focus them; Internal fields have no public input at all.
 *
 * @param {HTMLElement} root Form or saved Preview.
 * @return {void}
 */
export function enhanceTemporalInputs( root ) {
	const inputs = [
		...root.querySelectorAll( '[data-temporal-type]' ),
	].filter( ( input ) => ! input.logicalFormsTemporal );
	if ( ! inputs.length ) return;
	for ( const input of inputs ) {
		const events = new AbortController();
		const parts = [ ...input.querySelectorAll( '[data-temporal-part]' ) ];
		const controls = parts.length ? parts : [ input ];
		const defaults = splitTemporal(
			input.dataset.temporalType,
			canonicalTemporal(
				input.dataset.temporalType,
				input.dataset.temporalDefault || '',
				input.dataset.temporalFormat
			) || '',
			input.dataset.temporalFormat
		);
		for ( const part of parts ) {
			const current = part.value;
			const value = defaults[ part.dataset.temporalPart ] || '';
			if ( part.tagName === 'SELECT' ) {
				for ( const option of part.options )
					option.defaultSelected = option.value === value;
			} else part.defaultValue = value;
			part.value = current;
		}
		if ( ! parts.length ) {
			const current = input.value;
			input.defaultValue = input.dataset.temporalDefault || '';
			input.value = current;
		}
		const field = input.closest( '.logical-forms-field' );
		const validation = fieldValidationOptions(
			field.closest( '[data-logical-form]' ),
			field
		);
		const errorId = field.id + '-error';
		let error = field.querySelector( '.logical-forms-field-error' );
		let revealed = !! error;

		/**
		 * Update owned feedback without changing typed content or unrelated errors.
		 *
		 * @param {boolean} [show=false] Reveal a new invalid value.
		 * @return {boolean} Whether the publicly editable value passes.
		 */
		function validate( show = false ) {
			if ( ! root.contains( input ) ) return true;
			// Conditional rendering can remove an owned error before this callback.
			if ( error && ! field.contains( error ) ) error = null;
			const applicable =
				! controls.every( ( control ) => control.disabled ) &&
				! field.hidden;
			const problem = applicable
				? temporalProblem(
						{
							...input.dataset,
							type: input.dataset.temporalType,
							format: input.dataset.temporalFormat,
							min: input.dataset.temporalMin,
							max: input.dataset.temporalMax,
							interval: input.dataset.temporalInterval,
							required: parts.length
								? input.dataset.temporalRequired === 'true'
								: input.required,
						},
						readTemporal( input )
				  )
				: '';
			const valid = problem === '';
			const messages = JSON.parse( input.dataset.temporalErrors || '{}' );
			const custom =
				problem === 'required'
					? validation.required_message
					: validation.invalid_message;
			const message =
				custom || messages[ problem ] || input.dataset.temporalError;
			revealed = revealed || show;
			for ( const control of controls )
				control.setCustomValidity( valid || ! revealed ? '' : message );
			if ( ! valid && revealed ) {
				if ( ! error ) {
					error = document.createElement( 'div' );
					error.id = errorId;
					error.className = 'logical-forms-field-error';
					error.setAttribute( 'role', 'alert' );
					placeFieldError( field, error );
				}
				error.textContent = message;
				for ( const control of controls )
					control.setAttribute( 'aria-invalid', 'true' );
				const ids = new Set(
					( input.getAttribute( 'aria-describedby' ) || '' )
						.split( ' ' )
						.filter( Boolean )
				);
				ids.add( error.id );
				input.setAttribute(
					'aria-describedby',
					[ ...ids ].join( ' ' )
				);
				for ( const control of controls )
					control.setAttribute(
						'aria-describedby',
						[
							...new Set( [
								...(
									control.getAttribute(
										'aria-describedby'
									) || ''
								)
									.split( ' ' )
									.filter( Boolean ),
								error.id,
							] ),
						].join( ' ' )
					);
			} else if ( valid && error ) {
				const ids = ( input.getAttribute( 'aria-describedby' ) || '' )
					.split( ' ' )
					.filter( ( id ) => id && id !== error.id );
				if ( ids.length )
					input.setAttribute( 'aria-describedby', ids.join( ' ' ) );
				else input.removeAttribute( 'aria-describedby' );
				for ( const control of controls )
					control.removeAttribute( 'aria-invalid' );
				for ( const control of controls ) {
					const descriptions = (
						control.getAttribute( 'aria-describedby' ) || ''
					)
						.split( ' ' )
						.filter( ( id ) => id && id !== error.id );
					if ( descriptions.length )
						control.setAttribute(
							'aria-describedby',
							descriptions.join( ' ' )
						);
					else control.removeAttribute( 'aria-describedby' );
				}
				error.remove();
				error = null;
				let removed = false;
				for ( const anchor of root.querySelectorAll(
					'.logical-forms-errors a'
				) ) {
					if (
						anchor.getAttribute( 'href' ) === '#' + input.id ||
						anchor.getAttribute( 'href' ) === '#' + field.id
					) {
						anchor.closest( 'li' )?.remove();
						removed = true;
					}
				}
				const summary = root.querySelector( '.logical-forms-errors' );
				if ( removed && summary && ! summary.querySelector( 'li' ) )
					summary.remove();
			}
			return valid;
		}

		input.logicalFormsTemporal = {
			validate,
			destroy: () => events.abort(),
		};
		input.addEventListener( 'input', () => validate() );
		input.addEventListener( 'change', () => validate() );
		input.addEventListener( 'focusout', () => validate() );
		input.addEventListener( 'keydown', ( event ) => {
			// A picker blurs its input on Enter, suppressing native implicit submit.
			// Submit the current typed text before that library blur changes focus.
			if (
				event.key === 'Enter' &&
				! event.isComposing &&
				event.target.form
			) {
				event.preventDefault();
				if ( ! event.repeat && validateAll() )
					event.target.form.requestSubmit();
			}
		} );
		root.addEventListener(
			'logicalforms:conditions.evaluated',
			() => validate(),
			{ signal: events.signal }
		);
		root.addEventListener(
			'reset',
			() =>
				queueMicrotask( () => {
					revealed = false;
					validate();
				} ),
			{ signal: events.signal }
		);
		validate();
	}
	// Entry edits validate the changed values through the protected save API.
	if ( root.logicalFormsTemporalValidation || root.hasAttribute( 'data-entry-edit' ) )
		return;
	root.logicalFormsTemporalValidation = true;
	/**
	 * Reveal errors only after a deliberate submission attempt.
	 *
	 * @return {boolean} Whether the current temporal values pass.
	 */
	function validateAll() {
		const invalid = Array.from(
			root.querySelectorAll( '[data-temporal-type]' )
		).filter(
			( input ) => ! input.logicalFormsTemporal.validate( true )
		)[ 0 ];
		if ( invalid )
			(
				invalid.querySelector( '[data-temporal-part]' ) || invalid
			).focus();
		return ! invalid;
	}
	root.addEventListener( 'logicalforms:validate', ( event ) => {
		for ( const input of root.querySelectorAll( '[data-temporal-type]' ) ) {
			if (
				event.detail.scope.contains( input ) &&
				! input.logicalFormsTemporal.validate( true )
			) {
				event.detail.invalid.push(
					input.querySelector( '[data-temporal-part]' ) || input
				);
			}
		}
	} );
	root.addEventListener( 'click', ( event ) => {
		if ( root.logicalFormsPages ) return;
		const button = event.target.closest( 'button,input' );
		if (
			button?.type === 'submit' &&
			button.form === root &&
			! validateAll()
		)
			event.preventDefault();
	} );
	root.addEventListener(
		'submit',
		( event ) => {
			if ( root.logicalFormsPages ) return;
			if ( ! validateAll() ) event.preventDefault();
		},
		true
	);
}
