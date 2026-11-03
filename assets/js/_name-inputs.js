import { mountCompoundInputs } from './_compound-inputs.js';

/**
 * Mount Name's ordered editor while retaining its established DOM hooks.
 *
 * @param {HTMLInputElement} control Bound Name settings JSON control.
 * @return {Function} Editor cleanup callback.
 */
export function mountNameInputs( control ) {
	return mountCompoundInputs( control, 'name', true );
}
