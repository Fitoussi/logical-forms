/** Local thumbnail hints; only attachment IDs belong in saved choice settings. */
const imageSources = new Map();

/**
 * Remember a thumbnail supplied by WordPress or its Media Library.
 *
 * @param {number|string} id Attachment identity.
 * @param {string} url Image URL, never HTML.
 * @return {void}
 */
export function rememberChoiceImage( id, url ) {
	if ( Number( id ) > 0 && /^https?:\/\//i.test( url ) ) {
		imageSources.set( Number( id ), url );
	}
}

/**
 * Read a cached thumbnail without issuing a per-setting request.
 *
 * @param {number|string} id Attachment identity.
 * @return {string} Known URL or an empty fallback.
 */
export function choiceImageSource( id ) {
	return imageSources.get( Number( id ) ) || '';
}

/**
 * Update only image-specific option visibility on the current PHP settings panel.
 *
 * @param {HTMLElement} options Settings panel.
 * @param {Object} field Configured draft.
 * @return {void}
 */
export function updateImageChoiceSettings( options, field ) {
	if ( field.type !== 'image_choices' ) return;

	for ( const key of [ 'min_selections', 'max_selections' ] ) {
		const control = options.querySelector( '[data-setting-key="' + key + '"]' );
		if ( control ) {
			control.closest( '.logical-forms-settings-field' ).hidden = field.settings.selection_mode === 'single';
		}
	}
	const clearSetting = options.querySelector( '[data-setting-key="show_clear_selection"]' );
	if ( clearSetting ) {
		clearSetting.closest( '.logical-forms-settings-field' ).hidden = field.settings.selection_mode !== 'single';
	}
	for ( const control of options.querySelectorAll( '[data-choice-default]' ) ) {
		control.type = field.settings.selection_mode === 'single' ? 'radio' : 'checkbox';
		control.checked = field.settings.defaults.includes(
			control.closest( '[data-choice-row]' ).querySelector( '[data-choice-value]' ).value
		);
	}
}
