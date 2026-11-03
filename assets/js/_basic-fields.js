import { updateContentPreview } from './_content-editor.js';

/**
 * Synchronize a native slider's readable value without creating another value.
 *
 * @param {HTMLElement} root Owning frontend form or Preview root.
 * @return {void}
 */
export function enhanceSliders( root ) {
	/**
	 * Refresh outputs after pointer, keyboard, conditional or reset changes.
	 *
	 * @return {void}
	 */
	function refresh() {
		for ( const input of root.querySelectorAll( '[data-slider-input]' ) ) {
			const output = input
				.closest( '.logical-forms-slider' )
				?.querySelector( '[data-slider-value]' );
			if ( output ) {
				output.hidden = false;
				output.value = input.value;
			}
		}
	}

	root.addEventListener( 'input', refresh );
	root.addEventListener( 'change', refresh );
	root.addEventListener( 'reset', () => queueMicrotask( refresh ) );
	root.addEventListener( 'logicalforms:field.visibility_changed', refresh );
	root.addEventListener( 'logicalforms:repeater.row_added', refresh );
	refresh();
}

/**
 * Clear a Rating when its selected star is activated again, including Space.
 *
 * Remember the committed input before native click activation checks its target.
 * Label clicks forward to that input; handle only the input event, once. Hover
 * remains CSS-only, and native arrow-key selection keeps its ordinary behavior.
 *
 * @param {HTMLElement} root Owning frontend form or saved Preview root.
 * @return {void}
 */
export function enhanceRatings( root ) {
	for ( const group of root.querySelectorAll( '.logical-forms-rating' ) ) {
		if ( group.logicalFormsRating ) continue;
		const events = new AbortController();
		const owner = root.closest( 'form' ) || root;
		group.logicalFormsRating = { destroy: () => events.abort() };
		let selected = group.querySelector( 'input:checked' );

		/**
		 * Follow native selection, reset and conditional clearing in this group.
		 *
		 * @return {void}
		 */
		function refresh() {
			selected = group.querySelector( 'input:checked' );
		}

		group.addEventListener( 'click', ( event ) => {
			const input = event.target;
			if (
				! input.matches( 'input[type=radio]' ) ||
				input.disabled ||
				input !== selected
			) {
				return;
			}
			input.checked = false;
			input.dispatchEvent( new Event( 'input', { bubbles: true } ) );
			input.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		} );
		group.addEventListener( 'change', refresh );
		group.addEventListener( 'keydown', ( event ) => {
			const input = event.target;
			if (
				event.key !== ' ' ||
				! input.matches( 'input[type=radio]' ) ||
				input.disabled
			) {
				return;
			}
			// Native radios do nothing on Space when checked; Rating allows clearing.
			event.preventDefault();
			if ( ! event.repeat ) input.click();
		} );
		owner.addEventListener( 'reset', () => queueMicrotask( refresh ), {
			signal: events.signal,
		} );
		owner.addEventListener(
			'logicalforms:field.visibility_changed',
			refresh,
			{
				signal: events.signal,
			}
		);
	}
}

/**
 * Hydrate PHP preview markup for simple presentation, agreement and numeric fields.
 *
 * @param {HTMLElement} preview Inert PHP preview clone.
 * @param {Object} field Current configured field.
 * @param {Object} baseline Settings used to produce the PHP markup.
 * @param {Object} strings Translated builder strings.
 * @return {boolean} Whether this provider was handled here.
 */
export function updateBasicFieldPreview( preview, field, baseline, strings ) {
	const $ = window.jQuery;
	const settings = field.settings;
	if ( field.type === 'section' ) {
		$( preview )
			.find( '.logical-forms-section-heading' )
			.text( settings.label )
			.prop( 'hidden', ! settings.label );
		$( preview )
			.find( '.logical-forms-section-description' )
			.text( settings.help );
		$( preview )
			.find( '.logical-forms-section-divider' )
			.prop( 'hidden', ! settings.divider );
		return true;
	}
	if ( field.type === 'consent' ) {
		const agreement = preview.querySelector( '[data-consent-agreement]' );
		const description = preview.querySelector( '[data-consent-description]' );
		if ( agreement && settings.agreement !== baseline.agreement ) {
			updateContentPreview( agreement, settings.agreement );
		}
		if ( description && settings.help !== baseline.help ) {
			updateContentPreview( description, settings.help || '' );
		}
		$( preview )
			.find( 'input[type=checkbox]' )
			.prop( { checked: false, required: settings.required === true } );
		return true;
	}
	if ( field.type === 'slider' ) {
		const input = preview.querySelector( '[data-slider-input]' );
		if ( input ) {
			for ( const key of [ 'min', 'max', 'step' ] ) {
				if ( settings[ key ] !== baseline[ key ] )
					$( input ).attr( key, settings[ key ] );
			}
			input.value = settings.default;
			$( preview ).find( '[data-slider-value]' ).text( input.value );
		}
		return true;
	}
	if ( field.type !== 'rating' ) return false;

	const group = preview.querySelector( '.logical-forms-rating' );
	if ( group && settings.scale !== baseline.scale ) {
		const prototype = group.firstElementChild.cloneNode( true );
		const caption = group.dataset.ratingCaption;
		const scale = Number( settings.scale );
		$( group ).empty();
		for ( let value = 1; value <= scale; value++ ) {
			const row = prototype.cloneNode( true );
			const input = row.querySelector( 'input' );
			input.value = String( value );
			input.checked = false;
			input.id = preview.id + '-rating-' + value;
			row.htmlFor = input.id;
			$( row )
				.find( '.logical-forms-rating-caption' )
				.text(
					caption.replace( '%1$d', value ).replace( '%2$d', scale )
				);
			group.appendChild( row );
		}
		group.dataset.ratingScale = settings.scale;
	}
	$( group )
		.find( 'input' )
		.prop( 'required', settings.required === true );
	return true;
}
