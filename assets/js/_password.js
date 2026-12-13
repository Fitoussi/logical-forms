/**
 * Apply the configured strength threshold without changing the actual password.
 *
 * @param {string} value Current password.
 * @param {string|null} confirmation Confirmation, or null when disabled.
 * @param {Object} rules PHP-declared requirements and messages.
 * @return {string} First failure message, or an empty string.
 */
export function passwordProblem( value, confirmation, rules ) {
	if ( value && rules.minimum >= 0 ) {
		const score = passwordScore( value );
		// A blocked or still-loading meter must not replace authoritative PHP checks.
		if ( score >= 0 && score < rules.minimum ) return rules.strength_message;
	}
	return confirmation !== null && value !== confirmation ? rules.match_message : '';
}

/**
 * Use WordPress's bundled estimator, limiting scoring cost on very long inputs.
 *
 * @param {string} value Current unmodified password.
 * @return {number} Native score, or -1 while the estimator is unavailable.
 */
export function passwordScore( value ) {
	const candidate = Array.from( value ).slice( 0, 100 ).join( '' );
	return window.wp?.passwordStrength?.meter( candidate, [], '' ) ?? -1;
}

/**
 * Enhance visibility and erase credentials after rejected or interrupted requests.
 *
 * @param {HTMLFormElement} form Actual rendered form instance.
 * @return {void}
 */
export function enhancePasswords( form ) {
	const inputs = Array.from( form.querySelectorAll( '[data-password-primary],[data-password-confirmation]' ) );
	if ( ! inputs.length ) return;

	/** Keep the decorative icon and accessible action label in agreement. */
	function labelToggle( button, visible ) {
		const label = visible ? button.dataset.hideLabel : button.dataset.showLabel;
		button.setAttribute( 'aria-pressed', String( visible ) );
		button.setAttribute( 'aria-label', label );
		button.title = label;
		const icon = button.querySelector( '.logical-forms-icon' );
		icon.classList.toggle( 'logical-forms-icon-hidden', visible );
		icon.classList.toggle( 'logical-forms-icon-preview', ! visible );
	}
	for ( const input of inputs ) {
		// Even a successful native page transition must not become a reset default.
		const current = input.value;
		input.defaultValue = '';
		input.value = current;
	}
	for ( const primary of form.querySelectorAll( '[data-password-primary]' ) ) {
		const field = primary.closest( '.logical-forms-field' );
		const meter = field.querySelector( '[data-password-meter]' );
		const rules = JSON.parse( primary.dataset.passwordRules );
		let attempts = 0;

		/** Update the live indicator without retaining or transmitting the value. */
		function update() {
			meter.hidden = ! primary.value || rules.minimum < 0 || primary.disabled;
			if ( meter.hidden ) return;
			const score = passwordScore( primary.value );
			meter.textContent = score < 0 ? rules.checking : rules.labels[ score ];
			meter.dataset.passwordScore = String( score );
			if ( score < 0 && attempts++ < 40 ) setTimeout( update, 250 );
		}
		primary.addEventListener( 'input', update );
		primary.addEventListener( 'change', update );
		update();
	}
	for ( const button of form.querySelectorAll( '[data-password-toggle]' ) ) {
		button.hidden = button.dataset.passwordToggleEnabled !== 'true';
		button.addEventListener( 'click', () => {
			const field = button.closest( '.logical-forms-field' );
			const primary = field.querySelector( '[data-password-primary]' );
			const visible = primary.type === 'password';
			for ( const input of field.querySelectorAll( '[data-password-primary],[data-password-confirmation]' ) ) {
				input.type = visible ? 'text' : 'password';
			}
			labelToggle( button, visible );
		} );
	}

	/** Erase both inputs and restore masking without storing a copy anywhere. */
	function clear( scope = form ) {
		for ( const input of scope.querySelectorAll( '[data-password-primary],[data-password-confirmation]' ) ) {
			input.value = '';
			input.type = 'password';
			input.setCustomValidity( '' );
		}
		for ( const button of scope.querySelectorAll( '[data-password-toggle]' ) ) {
			labelToggle( button, false );
		}
		for ( const meter of scope.querySelectorAll( '[data-password-meter]' ) ) {
			meter.hidden = true;
			meter.textContent = '';
		}
	}
	form.addEventListener( 'logicalforms:field.visibility_changed', ( event ) => {
		if ( event.detail.visible ) return;
		const field = form.querySelector( '[data-field-id="' + event.detail.fieldId + '"]' );
		if ( field?.querySelector( '[data-password-primary]' ) ) clear( field );
	} );
	form.addEventListener( 'logicalforms:submission.response', ( event ) => {
		if ( ! event.detail.response.accepted && ! event.detail.response.navigated ) {
			clear();
		}
	} );
	form.addEventListener( 'logicalforms:submission.error', () => clear() );
	form.addEventListener( 'reset', () => clear() );
}
