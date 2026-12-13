import { normalizeText, decimal } from './_conditions.js';
import { normalizeUrl } from './_url.js';
import { validMask } from './_input-mask.js';
import { fieldValidationOptions } from './_validation-config.js';
import { placeFieldError } from './_field-layout.js';
import { passwordProblem } from './_password.js';

/**
 * Count Unicode code points, treating a browser CRLF pair as one newline.
 *
 * @param {string} value Normalized text.
 * @return {number} Character count.
 */
function characterLength( value ) {
	return Array.from( value.replace( /\r\n/g, '\n' ) ).length;
}

/**
 * Count distinct selected values, preserving zero and optional empty selections.
 * Required controls emptiness; configured limits apply to nonempty selections.
 *
 * @param {Object} options Configured minimum, maximum and Required settings.
 * @param {string[]} values Values from enabled native controls.
 * @return {string} Count problem, or an empty string.
 */
export function selectionProblem( options, values ) {
	const count = new Set( values ).size;
	if ( ! count ) {
		return options.required ? 'required' : '';
	}
	if (
		options.min_selections !== '' &&
		options.min_selections !== undefined &&
		count < Number( options.min_selections )
	) {
		return 'min_selections';
	}
	if (
		options.max_selections !== '' &&
		options.max_selections !== undefined &&
		count > Number( options.max_selections )
	) {
		return 'max_selections';
	}
	return '';
}

/**
 * Apply the same normalized Unicode character bounds as Text::validate().
 * A CRLF posted by a browser counts as one newline; emoji count as code points.
 * Blank optional values remain the responsibility of the Required setting.
 *
 * @param {Object} options Configured field validation metadata.
 * @param {string} raw Native input value.
 * @return {string} Required/min/max problem, or an empty string.
 */
export function textProblem( options, raw ) {
	if (
		options.type === 'rich_text' &&
		new TextEncoder().encode( raw ).length > options.max_html_bytes
	) {
		return 'invalid';
	}
	const value = normalizeText( raw, options.normalization );
	if ( value === '' ) {
		return options.required ? 'required' : '';
	}
	if ( options.input_mask?.tokens?.length ) {
		// The mask owns length; retained character limits resume when it is removed.
		return '';
	}
	const length = characterLength( value );
	if (
		options.min_length !== '' &&
		options.min_length !== undefined &&
		length < Number( options.min_length )
	) {
		return 'min';
	}
	if (
		options.max_length !== '' &&
		options.max_length !== undefined &&
		length > Number( options.max_length )
	) {
		return 'max';
	}
	return '';
}

/**
 * Mirror the ordinary WordPress email syntax checks, without delivery checks.
 * Custom PHP is_email filters remain authoritative at submission time.
 *
 * @param {string} value Trimmed email candidate.
 * @return {boolean} Whether the core syntax is usable.
 */
export function validEmail( value ) {
	const at = value.indexOf( '@', 1 );
	if ( value.length < 6 || at < 0 ) {
		return false;
	}
	const local = value.slice( 0, at );
	const domain = value.slice( at + 1 );
	if (
		! /^[a-z0-9!#$%&'*+\/=?^_`{|}~.-]+$/i.test( local ) ||
		/\.{2,}/.test( domain )
	) {
		return false;
	}
	if (
		domain.replace( /^[ \t\n\r\0\x0B.]+|[ \t\n\r\0\x0B.]+$/g, '' ) !==
		domain
	) {
		return false;
	}
	const labels = domain.split( '.' );
	return (
		labels.length >= 2 &&
		labels.every( ( label ) =>
			/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/i.test( label )
		)
	);
}

/**
 * Check the existing phone grammar while preserving prefixes and extensions.
 *
 * @param {string} value Trimmed presentation.
 * @param {string} format International or US policy.
 * @return {boolean} Whether the PHP phone policy accepts the syntax.
 */
export function validPhone( value, format ) {
	const parts = value.match(
		/^(\+?[0-9(][0-9() .\t-]*?)(?:[ \t]*(?:x|ext\.?)[ \t]*([0-9]+))?$/i
	);
	if ( ! parts ) {
		return false;
	}
	let digits = parts[ 1 ].replace( /[^0-9]/g, '' );
	if ( ! digits ) {
		return false;
	}
	if ( format !== 'us' ) {
		return true;
	}
	if (
		value.startsWith( '+' ) &&
		( digits.length !== 11 || ! digits.startsWith( '1' ) )
	) {
		return false;
	}
	if ( digits.length === 11 && digits.startsWith( '1' ) ) {
		digits = digits.slice( 1 );
	}
	return digits.length === 10;
}

/**
 * Check the HTTP(S)/ASCII-host policy after applying the existing URL shorthand.
 * Server filters and PHP's final URL validator remain authoritative.
 *
 * @param {string} value Current typed URL.
 * @return {boolean} Whether basic URL syntax is usable.
 */
export function validUrl( value ) {
	const normalized = normalizeUrl( value );
	if ( /[\x00-\x20\x7f]/.test( normalized ) ) {
		return false;
	}
	const authority = normalized.match( /^https?:\/\/([^/?#]+)/i )?.[ 1 ];
	if ( ! authority || /[^\x00-\x7f]/.test( authority ) ) {
		return false;
	}
	try {
		const url = new URL( normalized );
		return (
			( url.protocol === 'http:' || url.protocol === 'https:' ) &&
			!! url.hostname
		);
	} catch ( error ) {
		return false;
	}
}

/**
 * Mount submit-first shared feedback on one form, scoped independently of IDs.
 * Temporal fields and repeated-email comparisons retain their existing owners.
 * Native HTML constraints aid feedback; PHP still owns acceptance and hooks.
 *
 * @param {HTMLFormElement} form Actual form containing configured fields.
 * @return {void}
 */
export function enhanceFieldValidation( form ) {
	const $ = window.jQuery;
	const fields = [];
	const ownedValidity = new WeakMap();
	const mounted = new WeakSet();
	const retryCodes = new Set( [
		'logical_forms_required',
		'logical_forms_min_length',
		'logical_forms_max_length',
		'logical_forms_input_mask',
		'logical_forms_email_invalid',
		'logical_forms_phone_invalid',
		'logical_forms_url_invalid',
		'logical_forms_number_invalid',
		'logical_forms_number_min',
		'logical_forms_number_max',
		'logical_forms_number_step',
		'logical_forms_choice_invalid',
		'logical_forms_min_selections',
		'logical_forms_max_selections',
		'logical_forms_rich_text_invalid',
		'logical_forms_upload_invalid',
		'logical_forms_password_invalid',
	] );
	/** Discover newly added rows while retaining feedback for existing controls. */
	function scan() {
		for ( const field of form.querySelectorAll(
			'.logical-forms-field[data-validation]'
		) ) {
			if ( mounted.has( field ) ) continue;
			mounted.add( field );
			if ( field.querySelector( '[data-temporal-type]' ) ) {
				continue;
			}
			const options = fieldValidationOptions( form, field );
			const controls = Array.from(
				field.querySelectorAll( 'input,textarea,select' )
			).filter(
				( input ) =>
					input.closest( '.logical-forms-field' ) === field &&
					! input.matches( '[type=hidden],[data-email-confirmation],[data-password-confirmation]' )
			);
			if ( ! controls.length ) {
				continue;
			}
			const serverErrors = retryCodes.has(
				field.dataset.validationErrorCode
			)
				? Array.from(
						field.querySelectorAll( '.logical-forms-field-error' )
				  )
				: [];
			const record = {
				field,
				options,
				controls,
				errors: serverErrors,
				revealed: serverErrors.length > 0,
			};
			fields.push( record );
			$( controls ).add( field.querySelector( '[data-password-confirmation]' ) ).on( 'input change', () => {
				// Do not stop propagation when conditions need to read a partial edit.
				validate( record );
			} );
			validate( record );
		}
	}
	scan();
	form.addEventListener( 'logicalforms:repeater.row_added', scan );
	form.addEventListener( 'logicalforms:repeater.row_removed', function () {
		for ( let index = fields.length - 1; index >= 0; index-- ) {
			if ( ! form.contains( fields[ index ].field ) )
				fields.splice( index, 1 );
		}
	} );

	/**
	 * Update only this validator's accessibility associations and messages.
	 *
	 * @param {Object} record Field and owned feedback.
	 * @param {string} message Empty when the candidate is valid.
	 * @return {void}
	 */
	function feedback( record, message ) {
		const { field, controls } = record;
		if ( ! message ) {
			if ( ! record.errors.length ) {
				return;
			}
			for ( const error of record.errors ) {
				const targets = Array.from(
					field.querySelectorAll( '[aria-describedby]' )
				);
				for ( const target of targets ) {
					const ids = (
						target.getAttribute( 'aria-describedby' ) || ''
					)
						.split( ' ' )
						.filter( ( id ) => id && id !== error.id );
					if ( ids.length ) {
						target.setAttribute(
							'aria-describedby',
							ids.join( ' ' )
						);
					} else {
						target.removeAttribute( 'aria-describedby' );
					}
				}
				error.remove();
			}
			record.errors = [];
			for ( const control of controls ) {
				control.removeAttribute( 'aria-invalid' );
			}
			const targets = new Set( [
				field.id,
				...controls.map( ( control ) => control.id ),
			] );
			let removed = false;
			for ( const anchor of form.querySelectorAll(
				'.logical-forms-errors a'
			) ) {
				if (
					targets.has( anchor.getAttribute( 'href' )?.slice( 1 ) )
				) {
					anchor.closest( 'li' )?.remove();
					removed = true;
				}
			}
			const summary = form.querySelector( '.logical-forms-errors' );
			if ( removed && summary && ! summary.querySelector( 'li' ) ) {
				summary.remove();
			}
			return;
		}
		if ( ! record.errors.length ) {
			const error = $( '<div>', {
				class: 'logical-forms-field-error',
				role: 'alert',
				id: field.id + '-validation-error',
			} )[ 0 ];
			placeFieldError( field, error );
			record.errors.push( error );
		}
		$( record.errors[ 0 ] ).text( message );
		for ( const control of controls ) {
			const ids = new Set(
				( control.getAttribute( 'aria-describedby' ) || '' )
					.split( ' ' )
					.filter( Boolean )
			);
			ids.add( record.errors[ 0 ].id );
			$( control ).attr( {
				'aria-invalid': 'true',
				'aria-describedby': Array.from( ids ).join( ' ' ),
			} );
		}
	}

	/**
	 * Check one active field and reveal new feedback only after a submit attempt.
	 *
	 * @param {Object} record Configured field record.
	 * @param {boolean} reveal Whether a deliberate submission was attempted.
	 * @return {HTMLElement|undefined} Control to focus when validation fails.
	 */
	function validate( record, reveal = false ) {
		const { field, options, controls } = record;
		if ( ! form.contains( field ) ) return;
		for ( const control of controls ) {
			if ( ownedValidity.get( control ) === control.validationMessage ) {
				control.setCustomValidity( '' );
			}
			ownedValidity.delete( control );
		}
		// A condition may already have removed an error node. Do not reuse it.
		record.errors = record.errors.filter( ( error ) =>
			field.contains( error )
		);
		const active = controls.filter( ( control ) => ! control.disabled );
		let problem = '';
		let fallback = '';
		let invalidControl;
		const concealed =
			$( field )
				.parentsUntil( form )
				.addBack()
				.filter( '[hidden]:not([data-logical-page])' ).length > 0;
		if ( active.length && ! concealed ) {
			const primary = active[ 0 ];
			if ( options.type === 'password' ) {
				const confirmation = field.querySelector( '[data-password-confirmation]' );
				const rules = JSON.parse( primary.dataset.passwordRules );
				fallback = passwordProblem( primary.value, confirmation ? confirmation.value : null, rules );
				if ( fallback ) problem = 'password';
			}
			if (
				options.type === 'checkboxes' ||
				options.type === 'multiselect' ||
				options.type === 'image_choices'
			) {
				const values =
					options.type !== 'multiselect'
						? active
								.filter( ( input ) => input.checked )
								.map( ( input ) => input.value )
						: Array.from( primary.selectedOptions )
								.filter(
									( option ) =>
										! option.disabled &&
										! option.closest( 'optgroup[disabled]' )
								)
								.map( ( option ) => option.value );
				problem = selectionProblem( options, values );
			}
			if (
				options.type === 'rich_text' ||
				'min_length' in options ||
				'max_length' in options
			) {
				problem = textProblem( options, primary.value );
			}
			if (
				problem !== 'required' &&
				! validMask(
					options.input_mask,
					normalizeText( primary.value, options.normalization )
				)
			) {
				problem = 'mask';
			}
			for ( const control of active ) {
				if ( problem ) {
					break;
				}
				const value = normalizeText(
					control.value,
					options.normalization
				);
				if (
					control.validity.valueMissing ||
					( control.required &&
						! value &&
						! control.matches( '[type=checkbox],[type=radio]' ) )
				) {
					problem = 'required';
				} else if (
					value &&
					options.type === 'email' &&
					! validEmail( value )
				) {
					problem = 'invalid';
				} else if (
					value &&
					options.type === 'phone' &&
					! validPhone( value, options.format )
				) {
					problem = 'invalid';
				} else if (
					value &&
					options.type === 'url' &&
					! validUrl( value )
				) {
					problem = 'invalid';
				} else if (
					control.matches( '[type=number],[type=range]' ) &&
					value &&
					decimal( value ) === null
				) {
					problem = 'invalid';
				} else if (
					control.validity.rangeUnderflow &&
					options.number_min_message
				) {
					problem = 'number_min';
				} else if (
					control.validity.rangeOverflow &&
					options.number_max_message
				) {
					problem = 'number_max';
				} else if (
					control.validity.stepMismatch &&
					options.number_step_message
				) {
					problem = 'number_step';
				} else if (
					control.validity.badInput ||
					( control.validity.typeMismatch &&
						options.type !== 'url' ) ||
					control.validity.rangeOverflow ||
					control.validity.rangeUnderflow ||
					control.validity.stepMismatch ||
					control.validity.patternMismatch
				) {
					problem = 'invalid';
				}
				if ( problem ) {
					fallback = control.validationMessage;
				}
			}
			if ( ! problem && options.input_max_length ) {
				invalidControl = active.find( ( control ) =>
					control.matches( 'input[type=text]' ) &&
					characterLength(
						normalizeText( control.value, options.normalization )
					) > options.input_max_length
				);
				if ( invalidControl ) problem = 'input_max';
			}
		}
		if ( problem ) invalidControl ||= active[ 0 ];
		record.revealed = record.revealed || reveal;
		const custom =
			problem === 'required'
				? options.required_message
				: options.invalid_message;
		const message =
			custom ||
			options[ problem + '_message' ] ||
			( problem === 'invalid' && options.invalid_format_message ) ||
			fallback ||
			options.invalid_fallback;
		if ( record.revealed ) {
			feedback( record, problem ? message : '' );
			if ( problem ) {
				invalidControl.setCustomValidity( message );
				ownedValidity.set( invalidControl, message );
			}
		}
		return invalidControl;
	}
	// Pagination requests the same validation with a page or whole-form scope.
	form.addEventListener( 'logicalforms:validate', ( event ) => {
		for ( const record of fields ) {
			if ( ! event.detail.scope.contains( record.field ) ) continue;
			const invalid = validate( record, true );
			if ( invalid ) event.detail.invalid.push( invalid );
		}
	} );
	form.addEventListener(
		'submit',
		( event ) => {
			if ( form.logicalFormsPages ) return;
			let firstInvalid;
			for ( const record of fields ) {
				const invalid = validate( record, true );
				if ( ! firstInvalid ) firstInvalid = invalid;
			}
			if ( firstInvalid ) {
				event.preventDefault();
				if ( firstInvalid.tomselect ) {
					firstInvalid.tomselect.focus();
				} else {
					firstInvalid.focus();
				}
			}
		},
		true
	);
	form.addEventListener( 'logicalforms:conditions.evaluated', () => {
		for ( const record of fields ) {
			validate( record );
		}
	} );
	form.addEventListener( 'reset', () =>
		queueMicrotask( () => {
			for ( const record of fields ) {
				record.revealed = false;
				feedback( record, '' );
				validate( record );
			}
		} )
	);
}
