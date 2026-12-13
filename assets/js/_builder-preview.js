import { updateAddressPreview } from './_address-preview.js';
import { normalizeUrl } from './_url.js';
import { formatUsPhone } from './_phone.js';
import { formatTemporal } from './_temporal.js';
import { updateTemporalPreview } from './_temporal-preview.js';
import { updateContentPreview } from './_content-editor.js';
import { updateBasicFieldPreview } from './_basic-fields.js';
import { maskExample } from './_input-mask.js';
import { choiceImageSource, rememberChoiceImage } from './_choice-images.js';
import { formatFileSize } from './_file-size.js';

/**
 * Update an inert builder preview from the current draft settings.
 *
 * PHP supplies the initial markup. Only settings that differ from that markup's
 * baseline replace standard attributes, preserving unrelated provider output.
 * The owning builder disables controls and removes their submission names.
 *
 * @param {HTMLElement} preview Root of the cloned PHP preview.
 * @param {Object} field Current configured field, including type and settings.
 * @param {Object} [baseline={}] Settings used to produce the cached PHP markup.
 * @param {Object} [strings={}] Translated builder labels.
 * @return {void}
 */
export function updateFieldPreview( preview, field, baseline = {}, strings = {} ) {
	const $ = window.jQuery;
	const $preview = $( preview );
	const settings = field.settings;
	const rich = preview.querySelector( '[data-preview-rich-text]' );
	if ( rich && settings.default !== baseline.default ) updateContentPreview( rich, settings.default || '' );
	const upload = preview.querySelector( '[data-upload-field]' );
	if ( upload ) {
		const input = upload.querySelector( '[data-upload-input]' );
		const select = upload.querySelector( '[data-upload-select]' );
		input.multiple = settings.multiple === true;
		select.textContent = settings.multiple
			? select.dataset.multipleLabel
			: select.dataset.singleLabel;
		input.accept = ( settings.allowed_types || [] )
			.map( ( type ) => '.' + type )
			.join( ',' );
		upload.querySelector( '[data-upload-instructions]' ).textContent =
			settings.instructions || '';
		if ( settingChanged( 'max_size' ) || settingChanged( 'allowed_types' ) ) {
			const limits = upload.querySelector( '.logical-forms-upload-limits' );
			const format = JSON.parse( limits.dataset.uploadSizeFormat );
			const configuredBytes = Math.floor( Number( settings.max_size ) * 1048576 );
			const maxBytes = Math.min( configuredBytes, Number( limits.dataset.uploadWordpressMaxBytes ) );

			upload.dataset.maxBytes = String( maxBytes );
			limits.textContent = ( settings.allowed_types || [] ).join( ', ' ) +
				' · ' + formatFileSize( maxBytes, format );
		}
	}
	const pageTitle = preview.querySelector( '[data-preview-page-title]' );
	if ( pageTitle ) $( pageTitle ).text( settings.label );
	const maskHint = preview.querySelector( '[data-preview-mask-example]' );
	if ( maskHint && settings.input_mask !== baseline.input_mask ) {
		maskHint.hidden = ! settings.input_mask;
		maskHint.textContent = maskHint.dataset.maskExampleTemplate.replace(
			'%s',
			maskExample( settings.input_mask )
		);
	}
	const validationField = preview.querySelector( '[data-validation]' );
	if ( validationField ) {
		const validation = JSON.parse( validationField.dataset.validation );
		for ( const key of [
			'min_length',
			'min_selections',
			'max_selections',
			'max_length',
			'required_message',
			'invalid_message',
		] ) {
			if ( settingChanged( key ) ) validation[ key ] = settings[ key ];
		}
		validationField.dataset.validation = JSON.stringify( validation );
	}
	const nameGroup = $preview.find( '.logical-forms-name-inputs' )[ 0 ];
	const addressGroup = $preview.find( '.logical-forms-address-inputs' )[ 0 ];

	/**
	 * Check whether a setting differs from the cached PHP preview's baseline.
	 *
	 * Compare native arrays/objects as well as scalar values. An unrelated edit
	 * must not overwrite an attribute that a PHP provider filtered.
	 *
	 * @param {string} key Setting key to compare.
	 * @return {boolean} Whether the current draft differs from the baseline.
	 */
	function settingChanged( key ) {
		return JSON.stringify( settings[ key ] ) !== JSON.stringify( baseline[ key ] );
	}

	const content = preview.querySelector( '[data-preview-content]' );
	if ( content && settingChanged( 'content' ) ) {
		updateContentPreview( content, settings.content || '' );
	}
	if ( updateBasicFieldPreview( preview, field, baseline, strings ) ) {
		return;
	}

	if ( addressGroup ) {
		if (
			settingChanged( 'inputs' ) ||
			settingChanged( 'allowed_countries' ) ||
			settingChanged( 'enhanced_country' )
		) {
			updateAddressPreview( addressGroup, preview, settings, baseline );
		}
	} else if (
		nameGroup &&
		Array.isArray( settings.inputs ) &&
		settingChanged( 'inputs' )
	) {
		const $nameGroup = $( nameGroup );
		const originalRows = new Map();
		const previousInputs = new Map();
		const prototypeRow = nameGroup.firstElementChild;
		const autocomplete = {
			first: 'given-name',
			middle: 'additional-name',
			last: 'family-name',
		};

		for ( const row of nameGroup.children ) {
			const input = $( row ).find( '[data-name-input]' )[ 0 ];
			originalRows.set( input?.dataset.nameInput, row );
		}

		for ( const input of baseline.inputs || [] ) {
			previousInputs.set( input.key, input );
		}

		$nameGroup.empty();

		// Reuse each part's PHP markup; newly enabled parts use a sibling scaffold.
		for ( const part of settings.inputs ) {
			if ( ! part.enabled ) {
				continue;
			}

			const originalRow = originalRows.get( part.key );
			const row =
				originalRow?.cloneNode( true ) ||
				prototypeRow?.cloneNode( true ) ||
				document.createElement( 'div' );
			const $row = $( row );
			const $input = $(
				$row.find( 'input' )[ 0 ] || document.createElement( 'input' )
			);
			const $label = $(
				$row.find( 'label' )[ 0 ] || document.createElement( 'label' )
			);
			const inputId = preview.id + '-' + part.key;
			const previousInput = previousInputs.get( part.key );

			$row.addClass( 'logical-forms-name-input' );
			$label.attr( 'for', inputId ).text( part.label );

			if ( part.required ) {
				const $marker = $( '<span>' );
				$marker.addClass( 'logical-forms-required' ).text( ' *' );
				$label.append( $marker );
			}

			$input.attr( {
				type: 'text',
				id: inputId,
				'data-name-input': part.key,
			} );
			$input.prop( 'required', part.required === true );

			if ( ! originalRow || part.placeholder !== previousInput?.placeholder ) {
				$input.prop( 'placeholder', part.placeholder );
			}

			if ( ! originalRow || part.default !== previousInput?.default ) {
				$input.prop( 'value', part.default );
			}

			$input.prop( 'autocomplete', autocomplete[ part.key ] || 'off' );

			const $description = $(
				$row.find( '.logical-forms-input-description' )[ 0 ] ||
					document.createElement( 'div' )
			);
			$description.attr( {
				class: 'logical-forms-input-description',
				id: inputId + '-description',
			} );
			$description.text( part.description );

			$row.empty().append( $label, $input );

			if ( part.description ) {
				$row.append( $description );
			}

			$nameGroup.append( $row );
		}
	} else if ( Array.isArray( settings.choices ) ) {
		const imageChoices = field.type === 'image_choices';
		const multiple = field.type === 'checkboxes' || field.type === 'multiselect' ||
			( imageChoices && settings.selection_mode === 'multiple' );
		for ( const image of $preview.find( 'img[data-choice-image-id]' ) ) {
			rememberChoiceImage( image.dataset.choiceImageId, image.getAttribute( 'src' ) );
		}
		const selectedValues = new Set( settings.defaults || [] );
		const select = $preview.is( 'select' ) ? preview : $preview.find( 'select' )[ 0 ];
		const group = $preview.find(
			'.logical-forms-radio-options,.logical-forms-checkbox-options,.logical-forms-image-choices'
		)[ 0 ];
		const previousChoices = new Map();
		const rebuildChoices =
			settingChanged( 'choices' ) ||
			settingChanged( 'defaults' ) ||
			settingChanged( 'placeholder' ) || settingChanged( 'selection_mode' );
		let clearButton = $preview.find( '[data-clear-choice]' )[ 0 ];

		for ( const choice of baseline.choices || [] ) {
			previousChoices.set( choice.value, choice );
		}

		if ( select && rebuildChoices ) {
			const $select = $( select );
			const originalOptions = new Map();

			for ( const option of select.options ) {
				originalOptions.set( option.value, option );
			}

			$select.empty();

			if ( ! multiple && settings.placeholder ) {
				const emptyOption =
					originalOptions.get( '' )?.cloneNode( true ) ||
					document.createElement( 'option' );
				$( emptyOption )
					.prop( 'value', '' )
					.text( settings.placeholder || '' );
				$select.append( emptyOption );
			}

			// Stable saved values identify reusable options, independently of labels.
			for ( const choice of settings.choices ) {
				const option =
					originalOptions.get( choice.value )?.cloneNode( true ) ||
					document.createElement( 'option' );
				const $option = $( option );
				$option.prop( 'value', choice.value );

				if (
					! originalOptions.has( choice.value ) ||
					choice.label !== previousChoices.get( choice.value )?.label
				) {
					$option.text( choice.label );
				}

				$option.prop( 'selected', selectedValues.has( choice.value ) );
				$select.append( $option );
			}

			if ( ! multiple ) {
				const defaultValue = settings.defaults?.[ 0 ];
				let selectedValue = settings.placeholder ? '' : settings.choices[ 0 ]?.value || '';

				if ( settings.choices.some( ( choice ) => choice.value === defaultValue ) ) {
					selectedValue = defaultValue;
				}

				$select.prop( 'value', selectedValue );
			}
		} else if ( group && rebuildChoices ) {
			const $group = $( group );
			const originalLabels = new Map();
			const more = $group.find( '[data-choice-more]' )[ 0 ];
			const limit = more
				? Number( more.dataset.choicePreviewLimit )
				: settings.choices.length;

			for ( const label of $group.find( 'label' ) ) {
				const input = $( label ).find( 'input' )[ 0 ];
				originalLabels.set( input?.value, label );
			}

			// Keep the PHP summary and its translated template while rebuilding rows.
			$( more ).detach();
			$group.empty();

			for ( const [ index, choice ] of settings.choices
				.slice( 0, limit )
				.entries() ) {
				const originalLabel = originalLabels.get( choice.value );
				const label =
					originalLabel?.cloneNode( true ) || document.createElement( 'label' );
				const $label = $( label );
				const $input = $(
					$label.find( 'input' )[ 0 ] || document.createElement( 'input' )
				);
				const $text = $(
					$label.find( 'span' )[ 0 ] || document.createElement( 'span' )
				);
				const inputId = preview.id + '-choice-' + index;

				$label.addClass( imageChoices ? 'logical-forms-image-choice' :
					multiple
						? 'logical-forms-checkbox-choice'
						: 'logical-forms-radio-choice'
				);
				$input.prop( {
					type: multiple ? 'checkbox' : 'radio',
					value: choice.value,
					id: inputId,
					checked: selectedValues.has( choice.value ),
					required: ! imageChoices && ! multiple && settings.required === true,
				} );
				$label.attr( 'for', inputId );

				if (
					! originalLabel ||
					choice.label !== previousChoices.get( choice.value )?.label
				) {
					$text.text( choice.label );
				}

				if ( ! originalLabel ) {
					$label.append( $input, $text );
				}
				if ( imageChoices ) {
					$text.addClass( 'logical-forms-image-choice-label' );
					const source = choiceImageSource( choice.image_id );
					const existingImage = $label.find( 'img.logical-forms-choice-image' );
					if ( Number( existingImage.attr( 'data-choice-image-id' ) ) !== Number( choice.image_id ) || ! existingImage.length ) {
						existingImage.remove();
						if ( source ) {
							$( '<img>' ).attr( { src: source, alt: '', class: 'logical-forms-choice-image', 'data-choice-image-id': choice.image_id } ).insertBefore( $text );
						}
					}
					$label.toggleClass( 'has-image', $label.find( 'img.logical-forms-choice-image' ).length > 0 );
				}

				$group.append( $label );
			}

			if ( more ) {
				const remaining = Math.max( 0, settings.choices.length - limit );
				$( more )
					.prop( 'hidden', remaining === 0 )
					.text( more.dataset.choiceMoreTemplate.replace( '%s', remaining ) );
				$group.append( more );
			}
		}

		if ( select ) {
			const $select = $( select );
			$select.prop( 'required', settings.required === true );

			if ( settings.enhanced ) {
				$select.attr( 'data-choice-enhanced', 'true' );
			} else {
				$select.removeAttr( 'data-choice-enhanced' );
			}
		}

		if ( group ) {
			// Required applies to a radio group, never to every checkbox option.
			$( group )
				.find( 'input' )
				.prop( 'required', ! imageChoices && ! multiple && settings.required === true );
			if ( imageChoices ) {
				$( group ).removeClass( 'logical-forms-image-cards-small logical-forms-image-cards-medium logical-forms-image-cards-large' )
					.addClass( 'logical-forms-image-cards-' + settings.image_size )
					.toggleClass( 'logical-forms-image-labels-hidden', settings.show_labels === false );
			}
		}

		const showClear =
			! settings.required &&
			( ( field.type === 'radio' && settings.show_clear_selection ) ||
				( imageChoices && ! multiple && settings.show_clear_selection ) ||
				( field.type === 'multiselect' && settings.show_clear_selection ) ||
				( field.type === 'select' && settings.show_clear_selection ) );

		if ( showClear ) {
			if ( ! clearButton ) {
				clearButton = document.createElement( 'button' );
				$( clearButton )
					.attr( {
						type: 'button',
						class: 'logical-forms-clear-choice',
						'data-clear-choice': '',
					} )
					.text( strings.clearSelection );
			}

			const clearContainer = group || select?.parentElement || preview;
			$( clearButton ).prop( 'hidden', false );
			$( clearContainer ).append( clearButton );
		} else {
			$( clearButton ).remove();
		}
	} else if ( field.type === 'password' ) {
		$preview.find( '.logical-forms-password-confirmation' ).prop( 'hidden', settings.purpose === 'current' || ! settings.confirmation );
		$preview.find( '[data-password-toggle]' ).prop( 'hidden', ! settings.show_password );
		$preview.find( 'input' ).prop( { value: '', required: settings.required === true } );
		$preview.find( '[data-password-primary]' ).prop( 'placeholder', settings.placeholder || '' );
	} else if ( field.type === 'date' || field.type === 'time' ) {
		updateTemporalPreview( preview, field );
	} else if ( ! nameGroup ) {
		const $repeated = $preview.find( '[data-email-confirmation]' );

		if ( field.type === 'email' && $repeated.length ) {
			$preview
				.find( '.logical-forms-email-confirmation' )
				.prop( 'hidden', ! settings.confirmation );
			if ( settingChanged( 'confirmation_label' ) ) {
				$preview
					.find( '.logical-forms-email-confirmation-label' )
					.text( settings.confirmation_label );
			}
			if ( settingChanged( 'confirmation_placeholder' ) ) {
				$repeated.prop( 'placeholder', settings.confirmation_placeholder );
			}
			$repeated.prop( {
				value: '',
				required: settings.required === true,
			} );
		}

		let $controls = $preview
			.find( 'input,textarea,select' )
			.not( '[data-email-confirmation]' );

		if ( $preview.is( 'input,textarea,select' ) ) {
			$controls = $preview.add( $controls );
		}

		// Standard settings also apply to custom fields using native controls.
		for ( const input of $controls ) {
			const $input = $( input );

			if ( field.type === 'phone' ) {
				if ( settingChanged( 'format' ) ) {
					$input.attr( 'data-phone-format', settings.format );
				}
				if ( settingChanged( 'format' ) || settingChanged( 'default' ) ) {
					$input.prop( 'value', settings.default );
				}
				if ( settings.format === 'us' ) {
					$input.prop( 'value', formatUsPhone( input.value ) );
				}
			}

			if ( 'placeholder' in settings && settingChanged( 'placeholder' ) ) {
				$input.prop( 'placeholder', settings.placeholder );
			}

			if (
				'default' in settings &&
				settingChanged( 'default' ) &&
				field.type !== 'phone' &&
				typeof settings.default === 'string'
			) {
				$input.prop(
					'value',
					input.hasAttribute( 'data-url-input' )
						? normalizeUrl( settings.default )
						: settings.default
				);
			}

			if ( input.hasAttribute( 'data-temporal-type' ) ) {
				const type = field.type;
				for ( const key of [ 'format', 'min', 'max', 'interval', 'enhanced' ] ) {
					if ( settingChanged( key ) ) {
						$input.attr(
							'data-temporal-' + key,
							String( settings[ key ] ?? '' )
						);
					}
				}
				if ( settingChanged( 'default' ) || settingChanged( 'format' ) ) {
					$input.prop(
						'value',
						formatTemporal( type, settings.default || '', settings.format )
					);
				}
			}

			if ( settingChanged( 'required' ) ) {
				$input.prop( 'required', settings.required === true );
			}

			if ( 'autocomplete' in settings && settingChanged( 'autocomplete' ) ) {
				if ( settings.autocomplete ) {
					$input.attr( 'autocomplete', settings.autocomplete );
				} else {
					$input.removeAttr( 'autocomplete' );
				}
			}

			if (
				input.tagName === 'TEXTAREA' &&
				'rows' in settings &&
				settingChanged( 'rows' ) &&
				Number.isInteger( settings.rows ) &&
				settings.rows > 0
			) {
				$input.prop( 'rows', settings.rows );
			}

			if ( field.type === 'number' ) {
				if ( settingChanged( 'calculation_enabled' ) ) {
					$input.prop( 'readOnly', settings.calculation_enabled === true );
					$input.prop( 'value', settings.calculation_enabled ? '' : settings.default );
				}
				for ( const key of [ 'min', 'max', 'step' ] ) {
					if ( ! settingChanged( key ) && ! settingChanged( 'calculation_enabled' ) ) {
						continue;
					}

					if ( settings[ key ] === '' ) {
						$input.removeAttr( key );
					} else {
						$input.attr( key, key === 'step' && settings.calculation_enabled ? 'any' : settings[ key ] );
					}
				}

				if ( settingChanged( 'default' ) ) {
					$input.attr( 'data-number-default', settings.default );
				}
			}
		}
	}
}
