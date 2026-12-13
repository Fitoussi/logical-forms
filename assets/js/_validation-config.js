/**
 * Read detached validation settings for one field in one actual form instance.
 *
 * PHP localizes common translated defaults once and stores only field overrides.
 * Clone nested provider metadata so repeated copies cannot mutate each other.
 *
 * @param {HTMLElement} form Actual public form or saved Preview root.
 * @param {HTMLElement} field Rendered field wrapper with its numeric identity.
 * @return {Object} Independent validation metadata with shared defaults applied.
 */
export function fieldValidationOptions( form, field ) {
	const configuration = window.logicalFormsValidation;
	const options =
		configuration.forms[ form.dataset.logicalForm ][ field.dataset.fieldId ];
	return JSON.parse(
		JSON.stringify( { ...configuration.defaults, ...options } )
	);
}
