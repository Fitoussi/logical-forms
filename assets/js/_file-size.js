/**
 * Format file bytes with the same precision and localized units as WordPress.
 *
 * PHP supplies its current number separators and translated unit symbols. Keep
 * this presentation separate from the exact byte limits used for validation.
 *
 * @param {number} bytes Actual file size or effective upload limit.
 * @param {Object} [format={}] Native WordPress size formatting metadata.
 * @return {string} Human-readable size with two decimal places.
 */
export function formatFileSize( bytes, format = {} ) {
	const units = format.units || [ 'B', 'KB', 'MB', 'GB' ];
	let value = bytes;
	let index = 0;

	while ( value >= 1024 && index < units.length - 1 ) {
		value /= 1024;
		index++;
	}

	const [ whole, fraction ] = value.toFixed( 2 ).split( '.' );
	const grouped = whole.replace( /\B(?=(\d{3})+(?!\d))/g, () => format.thousands ?? ',' );

	return grouped + ( format.decimal ?? '.' ) + fraction + ' ' + units[ index ];
}
