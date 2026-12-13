/**
 * Parse a calendar date or wall-clock time without timezone conversion.
 *
 * PHP field parsers use the same grammar. Null means invalid, not an empty value.
 *
 * @param {string} type Date or time.
 * @param {*} raw Candidate value.
 * @param {string} format Explicit configured display format.
 * @return {string|null} Canonical value, blank or invalid.
 */
export function canonicalTemporal( type, raw, format ) {
	if ( raw && typeof raw === 'object' && ! Array.isArray( raw ) ) {
		const keys = type === 'date' ? [ 'year', 'month', 'day' ] : [ 'hour', 'minute', 'period' ];
		if (
			Object.keys( raw ).some( ( key ) => ! keys.includes( key ) ) ||
			Object.values( raw ).some( ( part ) => typeof part !== 'string' )
		)
			return null;
		if ( ! Object.values( raw ).join( '' ) ) return '';
		if ( type === 'date' ) {
			if ( ! /^[0-9]{1,4}$/.test( raw.year || '' ) ) return null;
			raw = raw.year.padStart( 4, '0' ) + '-' + ( raw.month || '' ) + '-' + ( raw.day || '' );
		} else {
			if (
				! /^[0-9]{1,2}$/.test( raw.hour || '' ) ||
				! /^[0-9]{1,2}$/.test( raw.minute || '' )
			)
				return null;
			if ( format === 'g:i A' && ! /^(AM|PM)$/i.test( raw.period || '' ) ) return null;
			if ( format !== 'g:i A' && raw.period ) return null;
			raw =
				raw.hour +
				':' +
				raw.minute.padStart( 2, '0' ) +
				( format === 'g:i A' ? ' ' + raw.period : '' );
		}
	}
	if ( typeof raw !== 'string' ) {
		return null;
	}
	const value = raw.replace( /^[\x00\x09\x0a\x0b\x0d ]+|[\x00\x09\x0a\x0b\x0d ]+$/g, '' );
	if ( ! value ) {
		return '';
	}
	if ( type === 'date' ) {
		let parts = value.match( /^([0-9]{4})-([0-9]{1,2})-([0-9]{1,2})$/ );
		let year, month, day;
		if ( parts ) {
			[ year, month, day ] = parts.slice( 1 ).map( Number );
		} else if (
			( format === 'm/d/Y' || format === 'd/m/Y' ) &&
			( parts = value.match( /^([0-9]{1,2})\/([0-9]{1,2})\/([0-9]{4})$/ ) )
		) {
			year = Number( parts[ 3 ] );
			month = Number( parts[ format === 'm/d/Y' ? 1 : 2 ] );
			day = Number( parts[ format === 'm/d/Y' ? 2 : 1 ] );
		} else {
			return null;
		}
		const leap = year % 4 === 0 && ( year % 100 !== 0 || year % 400 === 0 );
		const days = [ 31, leap ? 29 : 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31 ];
		if ( year < 1 || month < 1 || month > 12 || day < 1 || day > days[ month - 1 ] ) {
			return null;
		}
		return [
			String( year ).padStart( 4, '0' ),
			String( month ).padStart( 2, '0' ),
			String( day ).padStart( 2, '0' ),
		].join( '-' );
	}
	let parts = value.match( /^([0-9]{1,2}):([0-9]{2})$/ );
	let hour, minute;
	if ( parts ) {
		hour = Number( parts[ 1 ] );
		minute = Number( parts[ 2 ] );
	} else if (
		format === 'g:i A' &&
		( parts = value.match( /^([0-9]{1,2}):([0-9]{2})[ ]*([AP]M)$/i ) ) &&
		Number( parts[ 1 ] ) >= 1 &&
		Number( parts[ 1 ] ) <= 12
	) {
		hour = ( Number( parts[ 1 ] ) % 12 ) + ( parts[ 3 ].toUpperCase() === 'PM' ? 12 : 0 );
		minute = Number( parts[ 2 ] );
	} else {
		return null;
	}
	return hour <= 23 && minute <= 59
		? String( hour ).padStart( 2, '0' ) + ':' + String( minute ).padStart( 2, '0' )
		: null;
}

/**
 * Read either one text input or a set of native named temporal components.
 *
 * @param {HTMLElement} control Temporal input/group.
 * @return {string|Object} Raw candidate, retaining incomplete parts.
 */
export function readTemporal( control ) {
	if ( ! control.hasAttribute( 'data-temporal-parts' ) ) return control.value;
	const value = {};
	for ( const part of control.querySelectorAll( '[data-temporal-part]' ) ) {
		value[ part.dataset.temporalPart ] = part.validity.badInput ? '?' : part.value;
	}
	return value;
}

/**
 * Derive display components from one canonical value without a timezone.
 *
 * @param {string} type Date or time.
 * @param {string} value Canonical value/default.
 * @param {string} format Configured display order/clock.
 * @return {Object} Component values, or an empty map for blank/invalid defaults.
 */
export function splitTemporal( type, value, format ) {
	if ( ! value || canonicalTemporal( type, value, type === 'date' ? 'Y-m-d' : 'H:i' ) !== value )
		return {};
	if ( type === 'date' ) {
		const [ year, month, day ] = value.split( '-' );
		return {
			year: String( Number( year ) ),
			month: String( Number( month ) ),
			day: String( Number( day ) ),
		};
	}
	const hour = Number( value.slice( 0, 2 ) );
	return {
		hour: String( format === 'g:i A' ? hour % 12 || 12 : hour ),
		minute: value.slice( 3 ),
		period: format === 'g:i A' ? ( hour < 12 ? 'AM' : 'PM' ) : '',
	};
}

/**
 * Display historical canonical values without applying current field limits.
 *
 * @param {string} type Date or time.
 * @param {string} value Stored value.
 * @param {string} format Configured display format.
 * @return {string} Display text; invalid candidates remain unchanged.
 */
export function formatTemporal( type, value, format ) {
	const canonical = canonicalTemporal( type, value, type === 'date' ? 'Y-m-d' : 'H:i' );
	if ( ! canonical || canonical !== value ) {
		return value;
	}
	if ( type === 'date' ) {
		const [ year, month, day ] = value.split( '-' );
		if ( format === 'm/d/Y' ) return month + '/' + day + '/' + year;
		if ( format === 'd/m/Y' ) return day + '/' + month + '/' + year;
	} else if ( format === 'g:i A' ) {
		const hour = Number( value.slice( 0, 2 ) );
		return ( hour % 12 || 12 ) + value.slice( 2 ) + ( hour >= 12 ? ' PM' : ' AM' );
	}
	return value;
}

/**
 * Validate the canonical range and minute offset; never round supplied values.
 *
 * @param {Object} settings Type, format, bounds and optional minute interval.
 * @param {string} raw Current input.
 * @return {boolean} Whether syntax and configured constraints pass.
 */
export function validTemporal( settings, raw ) {
	return temporalProblem( settings, raw ) === '';
}

/**
 * Identify the violated rule without inventing unset constraints.
 *
 * @param {Object} settings Format, bounds, interval and Required flag.
 * @param {string|Object} raw Native text or component values.
 * @return {string} Failed rule key, or empty for a valid candidate.
 */
export function temporalProblem( settings, raw ) {
	const value = canonicalTemporal( settings.type, raw, settings.format );
	if ( value === null ) return 'invalid';
	if ( value === '' ) return settings.required ? 'required' : '';
	if ( settings.min && value < settings.min ) return 'min';
	if ( settings.max && value > settings.max ) return 'max';
	if ( settings.type === 'time' ) {
		const minutes = Number( value.slice( 0, 2 ) ) * 60 + Number( value.slice( 3 ) );
		const base = settings.min
			? Number( settings.min.slice( 0, 2 ) ) * 60 + Number( settings.min.slice( 3 ) )
			: 0;
		return ( minutes - base ) % Number( settings.interval || 30 ) === 0 ? '' : 'interval';
	}
	return '';
}
