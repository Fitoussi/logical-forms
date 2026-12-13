/*!
 * Progressive Date/Time picker using pinned Flatpickr (MIT).
 * The license is bundled in build/licenses/flatpickr.txt.
 */
import flatpickr from 'flatpickr';
import { canonicalTemporal, validTemporal } from './_temporal.js';
import { enhanceTemporalInputs } from './_temporal-input.js';

/**
 * Convert a canonical value to a local library-only Date, never stored as epoch.
 *
 * setFullYear avoids JavaScript's implicit 1900 offset for years below 100.
 *
 * @param {string} type Date or time.
 * @param {string} value Canonical nonblank value.
 * @return {Date} Picker representation of local calendar/clock components.
 */
function pickerDate( type, value ) {
	const date = new Date( 2000, 0, 1, 12, 0, 0, 0 );
	if ( type === 'date' ) {
		const [ year, month, day ] = value.split( '-' ).map( Number );
		date.setFullYear( year, month - 1, day );
	} else {
		const [ hour, minute ] = value.split( ':' ).map( Number );
		date.setHours( hour, minute, 0, 0 );
	}
	return date;
}

/**
 * Enhance affected controls once, preserving invalid text and native submission.
 *
 * @param {ParentNode} [root=document] New DOM subtree, or the initial document.
 * @return {void}
 */
function initializePickers( root = document ) {
	for ( const input of root.querySelectorAll( 'input[data-temporal-enhanced="true"]' ) ) {
		const field = input.closest( '.logical-forms-field' );
		if ( input._flatpickr?.config || input.disabled || field.hidden ) continue;
		const form = input.closest( '[data-logical-form]' );
		enhanceTemporalInputs( form );
		const type = input.dataset.temporalType;
		const format = input.dataset.temporalFormat;
		const settings = {
			type,
			format,
			min: input.dataset.temporalMin,
			max: input.dataset.temporalMax,
			interval: input.dataset.temporalInterval,
		};
		const original = input.value;
		const events = new AbortController();
		let typedValue = original;
		input.addEventListener(
			'input',
			() => {
				typedValue = input.value;
			},
			{ signal: events.signal }
		);
		const canonical = canonicalTemporal( type, original, format );
		const initial =
			canonical && validTemporal( settings, original )
				? pickerDate( type, canonical )
				: undefined;
		const eventName = type === 'date' ? 'datepicker' : 'timepicker';
		const detail = {
			element: input,
			form,
			formId: Number( form.dataset.logicalForm ),
			fieldId: Number( field.dataset.fieldId ),
			options: JSON.parse( input.dataset.temporalOptions || '{}' ),
		};
		input.dispatchEvent(
			new CustomEvent( 'logicalforms:' + eventName + ':before-init', {
				bubbles: true,
				detail,
			} )
		);
		const changeHooks = detail.options.onChange
			? Array.isArray( detail.options.onChange )
				? detail.options.onChange
				: [ detail.options.onChange ]
			: [];
		const valueHooks = detail.options.onValueUpdate
			? Array.isArray( detail.options.onValueUpdate )
				? detail.options.onValueUpdate
				: [ detail.options.onValueUpdate ]
			: [];
		const destroyHooks = detail.options.onDestroy
			? Array.isArray( detail.options.onDestroy )
				? detail.options.onDestroy
				: [ detail.options.onDestroy ]
			: [];
		const options = {
			...detail.options,
			// Keep one typed named input and the provider's parsing/storage contract.
			mode: 'single',
			altInput: false,
			wrap: false,
			inline: false,
			allowInput: true,
			disableMobile: true,
			enableSeconds: false,
			enableTime: type === 'time',
			noCalendar: type === 'time',
			dateFormat: type === 'date' ? format : format === 'H:i' ? 'H:i' : 'h:i K',
			time_24hr: format === 'H:i',
			defaultDate: initial,
			// Arbitrary anchored intervals are validated, never silently rounded.
			minuteIncrement: 1,
			defaultHour: settings.min ? Number( settings.min.slice( 0, 2 ) ) : 0,
			defaultMinute: settings.min ? Number( settings.min.slice( 3 ) ) : 0,
			/**
			 * Translate provider syntax to library-only local calendar components.
			 *
			 * @param {string} value Typed, bound or initial input.
			 * @return {Date|undefined} Real calendar/clock components or invalid.
			 */
			parseDate( value ) {
				const parsed = canonicalTemporal( type, value, format );
				return parsed ? pickerDate( type, parsed ) : undefined;
			},
			onChange: [
				...changeHooks,
				function () {
					input.logicalFormsTemporal?.validate();
				},
			],
			onValueUpdate: [
				...valueHooks,
				function () {
					// Time's outside-click path also updates from its spinner controls.
					if ( typedValue !== null && ! validTemporal( settings, typedValue ) ) {
						input.value = typedValue;
					}
				},
			],
			onDestroy: [ ...destroyHooks, () => events.abort() ],
		};
		if ( type === 'date' ) {
			options.minDate = pickerDate( type, settings.min || '0001-01-01' );
			options.maxDate = pickerDate( type, settings.max || '9999-12-31' );
		} else {
			options.minTime = settings.min || undefined;
			options.maxTime = settings.max || undefined;
		}
		// The library must not parse/clear a rejected candidate during initialization.
		input.value = '';
		let picker;
		try {
			picker = flatpickr( input, options );
		} catch ( error ) {
			input._flatpickr?.destroy();
			events.abort();
			continue;
		} finally {
			input.value = original;
		}
		if ( ! picker?.setDate ) continue;
		picker.calendarContainer.classList.add( 'logical-forms-picker' );

		/**
		 * Give the body-mounted popup the owning form's current Appearance accent.
		 *
		 * Re-read when opening so the local Appearance preview also stays current.
		 *
		 * @return {void}
		 */
		function syncPickerAccent() {
			const accent = getComputedStyle( form )
				.getPropertyValue( '--logical-forms-accent' )
				.trim();
			picker.calendarContainer.style.setProperty( '--logical-forms-accent', accent );
		}

		syncPickerAccent();
		picker.config.onOpen.push( syncPickerAccent );

		for ( const eventName of [ 'pointerdown', 'input', 'keydown' ] ) {
			picker.calendarContainer.addEventListener(
				eventName,
				() => {
					typedValue = null;
				},
				{ capture: true, signal: events.signal }
			);
		}
		if ( type === 'time' ) {
			/**
			 * Step from the configured Minimum across hour boundaries exactly.
			 *
			 * Flatpickr's minute spinner wraps to zero rather than preserving the
			 * remainder. Handle its minute increment event and arrow keys locally.
			 *
			 * @param {Event} event Library increment or native keydown.
			 * @return {void}
			 */
			function stepMinutes( event ) {
				if ( event.target !== picker.minuteElement ) return;
				const delta =
					event.type === 'increment'
						? event.delta
						: event.key === 'ArrowUp'
						? 1
						: event.key === 'ArrowDown'
						? -1
						: 0;
				if ( ! delta ) return;
				event.preventDefault();
				event.stopPropagation();
				const value = canonicalTemporal( type, input.value, format );
				const base = settings.min
					? Number( settings.min.slice( 0, 2 ) ) * 60 + Number( settings.min.slice( 3 ) )
					: 0;
				const current = value
					? Number( value.slice( 0, 2 ) ) * 60 + Number( value.slice( 3 ) )
					: base;
				const step = Number( settings.interval );
				const offset = ( current - base ) / step;
				const next =
					base +
					( delta > 0 ? Math.floor( offset ) + 1 : Math.ceil( offset ) - 1 ) * step;
				if ( next < 0 || next >= 1440 ) return;
				const candidate =
					String( Math.floor( next / 60 ) ).padStart( 2, '0' ) +
					':' +
					String( next % 60 ).padStart( 2, '0' );
				if ( validTemporal( settings, candidate ) ) {
					typedValue = null;
					picker.setDate( pickerDate( type, candidate ), true );
				}
			}
			for ( const name of [ 'increment', 'keydown' ] ) {
				picker.calendarContainer.addEventListener( name, stepMinutes, {
					capture: true,
					signal: events.signal,
				} );
			}
		}
		const setDate = picker.setDate.bind( picker );

		/**
		 * Preserve invalid/off-step typed text on library blur/Enter processing.
		 *
		 * @param {*} value Typed string or library Date.
		 * @param {boolean} [change=false] Emit native change.
		 * @param {string} [pattern] Library format.
		 * @return {void}
		 */
		picker.setDate = function ( value, change = false, pattern ) {
			if ( typeof value === 'string' && ! validTemporal( settings, value ) ) {
				typedValue = value;
				input.value = value;
				input.logicalFormsTemporal?.validate();
				return;
			}
			typedValue = null;
			setDate( value, change, pattern );
		};
		form.addEventListener(
			'reset',
			() =>
				queueMicrotask( () => {
					const raw = input.value;
					picker.setDate( raw, false );
					input.value = raw;
				} ),
			{ signal: events.signal }
		);
		form.addEventListener(
			'logicalforms:field.visibility_changed',
			( event ) => {
				if ( event.detail.fieldId !== Number( field.dataset.fieldId ) ) return;
				const raw = input.value;
				if ( ! event.detail.visible ) picker.close();
				picker.setDate( raw, false );
				input.value = raw;
			},
			{ signal: events.signal }
		);
		input.dispatchEvent(
			new CustomEvent( 'logicalforms:' + eventName + ':ready', {
				bubbles: true,
				detail: { ...detail, instance: picker },
			} )
		);
	}
}

initializePickers();
document.addEventListener( 'logicalforms:temporal:initialize', ( event ) =>
	initializePickers( event.target )
);
