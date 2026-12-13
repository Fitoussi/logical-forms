/**
 * Publish shared lifecycle events around the two native action list surfaces.
 * The PHP receipt proves successful writes; clicks alone never announce success.
 */
export function mountActionList( area ) {
	for ( const form of document.querySelectorAll(
		'[data-notification-operation]'
	) ) {
		form.addEventListener( 'submit', function ( event ) {
			if ( form.dataset.notificationOperation !== 'delete' ) {
				return;
			}
			const detail = {
				formId: Number( form.dataset.formId ),
				actionId: Number( form.dataset.actionId ),
				area,
			};
			if (
				! form.dispatchEvent(
					new CustomEvent(
						'logicalforms:settings.action.before_remove',
						{ bubbles: true, cancelable: true, detail }
					)
				)
			) {
				event.preventDefault();
			}
		} );
	}
	for ( const root of document.querySelectorAll(
		'[data-action-receipt],[data-notification-receipt]'
	) ) {
		const result = JSON.parse(
			root.dataset.actionReceipt || root.dataset.notificationReceipt
		);
		if ( ! result.operation ) {
			continue;
		}
		root.dispatchEvent(
			new CustomEvent( 'logicalforms:settings.saved', {
				bubbles: true,
				detail: result,
			} )
		);
		const after = { add: 'after_add', delete: 'after_remove' }[
			result.operation
		];
		if ( after ) {
			root.dispatchEvent(
				new CustomEvent( 'logicalforms:settings.action.' + after, {
					bubbles: true,
					detail: result,
				} )
			);
		}
	}
}
