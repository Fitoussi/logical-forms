/**
 * Place new validation feedback using the owning PHP-rendered field layout.
 * Values, focus and accessibility associations remain with the caller.
 *
 * @param {HTMLElement} field Actual field root, scoped to one form instance.
 * @param {HTMLElement} error Existing or newly created error message.
 * @return {void}
 */
export function placeFieldError( field, error ) {
	const control = field.querySelector( ':scope > .logical-forms-control' );
	let target = error;

	// Paired inputs share one grid cell for feedback; stack their messages inside it.
	if ( control?.querySelector( '.logical-forms-email-confirmation,.logical-forms-password-confirmation' ) ) {
		let group = field.querySelector( ':scope > .logical-forms-field-errors' );

		if ( ! group ) {
			group = document.createElement( 'div' );
			group.className = 'logical-forms-field-errors';
		}

		for ( const existing of field.querySelectorAll( ':scope > .logical-forms-field-error,:scope > .logical-forms-input-error' ) ) {
			group.append( existing );
		}

		group.append( error );
		target = group;
	}

	if ( control && field.classList.contains( 'logical-forms-validation-above' ) ) {
		window.jQuery( target ).insertBefore( control );
	} else {
		window.jQuery( field ).append( target );
	}
}

/**
 * Reflect field overrides and form defaults in a cloned inert builder preview.
 * Move existing PHP nodes; component editors may have rebuilt native rows first.
 *
 * @param {HTMLElement} preview Cloned PHP field markup.
 * @param {Object} settings Current draft field settings.
 * @param {Object} formSettings Current form-owned defaults.
 * @return {void}
 */
export function updateFieldTextLayout( preview, settings, formSettings = {} ) {
	const $ = window.jQuery;
	const positions = {};
	for ( const kind of [ 'description', 'validation', 'sub_label' ] ) {
		const key = kind + '_position';
		const value = settings[ key ] && settings[ key ] !== 'inherit'
			? settings[ key ] : formSettings[ key ];
		positions[ kind ] = value === 'below' ? 'below' : 'above';
		const prefix = 'logical-forms-' + kind.replace( '_', '-' ) + '-';
		$( preview ).removeClass( prefix + 'above ' + prefix + 'below' )
			.addClass( prefix + positions[ kind ] );
	}
	for ( const input of preview.querySelectorAll(
		'[data-name-input],[data-address-input],[data-temporal-part]'
	) ) {
		const row = input.parentElement;
		const label = row.querySelector( ':scope > label,:scope > .logical-forms-temporal-sub-label' );
		const description = row.querySelector( ':scope > .logical-forms-input-description' );
		if ( label ) {
			positions.sub_label === 'above' ? $( label ).insertBefore( input ) : $( label ).insertAfter( input );
		}
		if ( description ) {
			positions.description === 'above' ? $( description ).insertBefore( input ) : $( row ).append( description );
		}
	}
}
