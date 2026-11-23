/**
 * Resolve choice settings for presentation without changing the saved manual list.
 *
 * @param {Object} settings Draft field settings.
 * @param {Object} catalog Choices keyed by WordPress taxonomy.
 * @return {Object} Effective settings for the canvas and rule picker.
 */
export function effectiveChoiceSettings( settings, catalog ) {
	if ( settings.choice_source !== 'taxonomy' ) return settings;

	const excluded = new Set( settings.choice_excluded_terms );
	const choices = Object.hasOwn( catalog, settings.choice_taxonomy ) ? catalog[ settings.choice_taxonomy ] : [];
	return {
		...settings,
		choices: choices.filter( ( choice ) => ! excluded.has( choice.value ) ),
		defaults: [],
	};
}
