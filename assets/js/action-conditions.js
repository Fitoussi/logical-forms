import { mountConditions } from './_conditions-editor.js';

/**
 * Connect the shared rule editor to the action form's existing native Save.
 * Rules stay local until Save; no field visibility effects are persisted here.
 */
window.jQuery( function ( $ ) {
	const config = window.logicalFormsActionConditions;
	$( '[data-action-conditions]' ).each( function () {
		const root = this;
		const $value = $( root ).find( 'input[name="conditional_logic"]' );
		let group = JSON.parse( $value.val() );
		const form = root.closest( 'form' );
		const context = {
			target: 'action',
			actionId: Number( form.dataset.actionId ),
			formId: Number( form.dataset.formId ),
			area: form.hasAttribute( 'data-notification-settings' )
				? 'notifications'
				: 'confirmations',
		};
		mountConditions( $( root ).find( '[data-conditions-editor]' )[ 0 ], {
			fieldId: 0,
			context,
			sources: function () {
				return config.sources;
			},
			operators: config.operators,
			text: { ...config.strings, disabled: config.strings.always },
			getGroup: function () {
				return { ...group, action: 'show' };
			},
			change: function ( candidate ) {
				const detail = {
					enabled: candidate.enabled,
					relation: candidate.relation,
					rules: candidate.rules,
				};
				const event = new CustomEvent(
					'logicalforms:action.conditions.before_change',
					{
						bubbles: true,
						cancelable: true,
						detail: { ...context, conditions: detail },
					}
				);
				if ( ! root.dispatchEvent( event ) ) {
					return false;
				}
				group = detail;
				$value.val( JSON.stringify( group ) ).trigger( 'change' );
				root.dispatchEvent(
					new CustomEvent( 'logicalforms:action.conditions.change', {
						bubbles: true,
						detail: {
							...context,
							conditions: structuredClone( group ),
						},
					} )
				);
				return true;
			},
		} );
	} );
} );
