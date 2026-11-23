import { normalizeUrl } from './_url.js';
import { enhanceUsPhones } from './_phone.js';
import { enhanceEmailConfirmation } from './_email-confirmation.js';
import { enhanceTemporalInputs } from './_temporal-input.js';
import { enhanceSliders, enhanceRatings } from './_basic-fields.js';
import { enhanceFieldValidation } from './_validation.js';
import { enhancePages } from './_pages.js';
import { enhanceSubmission } from './_submission.js';
import { enhanceRepeaters } from './_repeater.js';
import { enhancePasswords } from './_password.js';

for ( const root of document.querySelectorAll(
	'.logical-forms[data-logical-form]'
) ) {
	enhanceTemporalInputs( root );
	enhanceSliders( root );
	enhanceRatings( root );
}

/**
 * Progressive feedback for native POSTs; validation and acceptance stay on PHP.
 */
for ( const form of document.querySelectorAll(
	'form.logical-forms[data-processing-label], form.logical-forms[data-entry-edit]'
) ) {
	const entryEdit = form.hasAttribute( 'data-entry-edit' );
	enhanceUsPhones( form );
	if ( ! entryEdit ) {
		enhancePasswords( form );
		enhanceEmailConfirmation( form );
		enhanceFieldValidation( form );
	} else if ( form.enctype === 'multipart/form-data' ) {
		// PHP can truncate a multipart request at its file count limit.
		form.addEventListener( 'formdata', function ( event ) {
			let selected = 0;
			for ( const [ name, value ] of event.formData ) {
				if (
					name.startsWith( 'logical_forms[edit_uploads]' ) &&
					value instanceof File &&
					value.name
				) {
					selected++;
				}
			}
			event.formData.set( 'logical_forms[upload_count]', String( selected ) );
		} );
	}
	enhanceRepeaters( form, function ( row ) {
		enhanceTemporalInputs( form );
		enhanceRatings( row );
		for ( const clear of row.querySelectorAll( '[data-clear-choice]' ) ) {
			clear.hidden = false;
		}
		row.dispatchEvent(
			new CustomEvent( 'logicalforms:input-mask:initialize', {
				bubbles: true,
			} )
		);
		row.dispatchEvent(
			new CustomEvent( 'logicalforms:temporal:initialize', {
				bubbles: true,
			} )
		);
		row.dispatchEvent(
			new CustomEvent( 'logicalforms:choice-select:initialize', {
				bubbles: true,
			} )
		);
	} );
	/**
	 * Keep a visible choice label if its media file fails after PHP rendering.
	 *
	 * @param {HTMLImageElement} image Failed card image.
	 * @return {void}
	 */
	function revealImageChoiceLabel( image ) {
		if ( ! image.matches( '.logical-forms-choice-image' ) ) return;
		image
			.closest( '.logical-forms-image-choice' )
			?.classList.remove( 'has-image' );
		image.remove();
	}
	form.addEventListener(
		'error',
		function ( event ) {
			if ( event.target instanceof HTMLImageElement )
				revealImageChoiceLabel( event.target );
		},
		true
	);
	for ( const image of form.querySelectorAll(
		'.logical-forms-choice-image'
	) ) {
		if ( image.complete && ! image.naturalWidth )
			revealImageChoiceLabel( image );
	}
	// Scheme feedback is progressive; native/no-JS POSTs use the same PHP policy.
	form.addEventListener( 'change', ( event ) => {
		const input = event.target;
		if ( input.matches( 'input[data-url-input]' ) ) {
			input.value = normalizeUrl( input.value );
		}
	} );
	// A rejected POST is a current value, not a new native step base or reset default.
	for ( const input of form.querySelectorAll(
		'input[type="number"][data-number-default]'
	) ) {
		const value = input.value;
		input.defaultValue = input.dataset.numberDefault;
		input.value = value;
		if ( input.hasAttribute( 'data-number-reset' ) ) {
			// Keep the configured native step base while resetting to this render's prefill.
			form.addEventListener( 'reset', () =>
				queueMicrotask( () => {
					input.value = input.dataset.numberReset;
				} )
			);
		}
	}


	for ( const clear of form.querySelectorAll( '[data-clear-choice]' ) ) {
		clear.hidden = false;
	}

	/**
	 * Keep opted-in clear controls quiet until their native field has a value.
	 *
	 * @return {void}
	 */
	function updateChoiceClearControls() {
		for ( const clear of form.querySelectorAll( '[data-clear-choice]' ) ) {
			const field = clear.closest( '.logical-forms-field' );
			const select = field.querySelector( 'select' );
			clear.hidden = select
				? ! Array.from( select.selectedOptions ).some(
						( option ) => option.value !== ''
				  )
				: ! field.querySelector( 'input[type=radio]:checked' );
		}
	}

	updateChoiceClearControls();
	form.addEventListener(
		'logicalforms:repeater.row_added',
		updateChoiceClearControls
	);
	form.addEventListener( 'change', updateChoiceClearControls );
	form.addEventListener( 'reset', () =>
		queueMicrotask( updateChoiceClearControls )
	);
	form.addEventListener( 'click', ( event ) => {
		const clear = event.target.closest( '[data-clear-choice]' );

		if ( ! clear ) {
			return;
		}

		const field = clear.closest( '.logical-forms-field' );

		if ( ! field ) {
			return;
		}

		const select = field.querySelector( 'select' );

		if ( select ) {
			if ( select.tomselect ) {
				select.tomselect.clear();
				select.tomselect.focus();
				return;
			}

			for ( const option of select.options ) {
				option.selected = false;
			}

			if ( ! select.multiple ) {
				select.value = '';
			}
			select.dispatchEvent( new Event( 'change', { bubbles: true } ) );
			select.focus();
			return;
		}

		const inputs = [ ...field.querySelectorAll( 'input[type="radio"]' ) ];

		for ( const input of inputs ) {
			input.checked = false;
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		inputs[ 0 ]?.focus();
	} );
}

// Validators are registered first; pagination coordinates their scoped checks.
for ( const root of document.querySelectorAll(
	'.logical-forms[data-pagination]'
) ) {
	enhancePages( root );
}

for ( const form of document.querySelectorAll(
	'form.logical-forms:not([data-entry-edit])'
) ) {
	enhanceSubmission( form );
}
