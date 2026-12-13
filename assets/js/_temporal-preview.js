import { formatTemporal, splitTemporal } from './_temporal.js';

/**
 * Rebuild inert Date/Time controls locally from PHP's translated metadata.
 *
 * The builder removes IDs/names and disables controls after this update. Saved
 * preview and public forms continue to use the PHP renderer and active widgets.
 *
 * @param {HTMLElement} preview Cloned server preview.
 * @param {Object} field Current type and settings.
 * @return {void}
 */
export function updateTemporalPreview( preview, field ) {
	const $ = window.jQuery;
	const source = preview.querySelector( '[data-temporal-type]' );
	const container = preview.querySelector( '.logical-forms-control' );
	if ( ! source || ! container ) return;
	const settings = field.settings;
	const type = field.type;
	const labels = JSON.parse( source.dataset.temporalLabels );
	const parts = splitTemporal( type, settings.default || '', settings.format );
	const separate = settings.input_style !== 'picker';
	const metadata = { ...source.dataset };
	metadata.temporalFormat = settings.format;
	metadata.temporalMin = settings.min;
	metadata.temporalMax = settings.max;
	metadata.temporalInterval = settings.interval || '';
	metadata.temporalDefault = formatTemporal( type, settings.default || '', settings.format );
	metadata.temporalEnhanced = separate ? 'false' : 'true';
	const control = document.createElement( separate ? 'div' : 'input' );
	Object.assign( control.dataset, metadata );
	if ( ! separate ) {
		delete control.dataset.temporalParts;
		$( control ).prop( {
			type: 'text',
			value: metadata.temporalDefault,
			placeholder: settings.placeholder,
			required: settings.required,
		} );
	} else {
		control.className = 'logical-forms-temporal-parts';
		control.dataset.temporalParts = type;
		control.dataset.temporalRequired = String( settings.required );
		let firstYear, lastYear;
		let useYearInput = false;
		if ( type === 'date' ) {
			firstYear = Number(
				settings.min?.slice( 0, 4 ) || ( settings.max ? 1 : metadata.temporalYearStart )
			);
			lastYear = Number(
				settings.max?.slice( 0, 4 ) || ( settings.min ? 9999 : metadata.temporalYearEnd )
			);
			useYearInput = lastYear - firstYear + 1 > Number( metadata.temporalYearLimit );
		}
		let order = type === 'date' ? [ 'year', 'month', 'day' ] : [ 'hour', 'minute' ];
		if ( type === 'date' && settings.format === 'm/d/Y' ) order = [ 'month', 'day', 'year' ];
		if ( type === 'date' && settings.format === 'd/m/Y' ) order = [ 'day', 'month', 'year' ];
		if ( type === 'time' && settings.format === 'g:i A' ) order.push( 'period' );
		for ( const key of order ) {
			const row = document.createElement( 'div' );
			const yearInput = key === 'year' && useYearInput;
			const select = ( type === 'date' && ! yearInput ) || key === 'period';
			const input = document.createElement( select ? 'select' : 'input' );
			input.dataset.temporalPart = key;
			input.setAttribute( 'aria-label', labels[ key ] );
			if ( select ) {
				input.add( new Option( settings[ key + '_placeholder' ], '' ) );
				if ( key === 'period' ) {
					for ( const period of [ 'AM', 'PM' ] )
						input.add( new Option( period, period ) );
				} else {
					const start = key === 'year' ? firstYear : 1;
					let end = key === 'month' ? 12 : 31;
					if ( key === 'year' ) end = lastYear;
					for ( let number = start; number <= end; number++ )
						input.add( new Option( String( number ), String( number ) ) );
					if (
						parts[ key ] &&
						( Number( parts[ key ] ) < start || Number( parts[ key ] ) > end )
					)
						input.add( new Option( parts[ key ], parts[ key ] ) );
				}
			} else {
				$( input ).prop( {
					type: yearInput ? 'text' : 'number',
					placeholder: settings[ key + '_placeholder' ],
				} );
				if ( yearInput ) input.inputMode = 'numeric';
			}
			$( input )
				.val( parts[ key ] || '' )
				.prop( 'required', settings.required );
			row.append( input );
			if ( type === 'time' && settings[ key + '_label' ] ) {
				const caption = document.createElement( 'div' );
				caption.className = 'logical-forms-temporal-sub-label';
				$( caption ).text( settings[ key + '_label' ] );
				row.append( caption );
			}
			control.append( row );
		}
	}
	$( container ).empty().append( control );
}

/**
 * Show component prompts/captions only for the active native layout; retain values.
 *
 * @param {HTMLElement} options Current field settings panel.
 * @param {Object} field Current configured draft field.
 * @return {void}
 */
export function updateTemporalSettings( options, field ) {
	if ( field.type !== 'date' && field.type !== 'time' ) return;
	const separate = field.settings.input_style !== 'picker';
	for ( const key of [
		'year_placeholder',
		'month_placeholder',
		'day_placeholder',
		'hour_placeholder',
		'minute_placeholder',
		'period_placeholder',
		'hour_label',
		'minute_label',
		'period_label',
		'sub_label_position',
		'placeholder',
	] ) {
		const control = options.querySelector( '[data-setting-key="' + key + '"]' );
		if ( ! control ) continue;
		const show =
			key === 'placeholder'
				? ! separate
				: separate && ( ! key.startsWith( 'period_' ) || field.settings.format === 'g:i A' );
		control.closest( '.logical-forms-settings-field' ).hidden = ! show;
		const row = control.closest( '[data-component-setting-row]' );
		if ( row ) row.hidden = ! show;
	}
	for ( const collection of options.querySelectorAll( '[data-component-settings]' ) ) {
		const rows = Array.from( collection.querySelectorAll( '[data-component-setting-row]' ) );
		collection.hidden = rows.every( ( row ) => row.hidden );
		if ( field.type !== 'date' ) continue;
		// Move the existing PHP-rendered controls when the Date format changes.
		let order = [ 'year', 'month', 'day' ];
		if ( field.settings.format === 'm/d/Y' ) order = [ 'month', 'day', 'year' ];
		if ( field.settings.format === 'd/m/Y' ) order = [ 'day', 'month', 'year' ];
		for ( const part of order ) {
			const row = rows.find( ( item ) => item.dataset.componentSettingRow === part + '_placeholder' );
			if ( row ) collection.append( row );
		}
	}
}
