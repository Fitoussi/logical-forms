/** Native Entries commands remain usable with JavaScript disabled. */
( () => {
	const $ = window.jQuery;
	document.querySelectorAll( '[data-entries-root]' ).forEach( ( root ) => {
		/**
		 * Dispatch the existing native extension event and retain cancellation semantics.
		 *
		 * @param {string} name Existing event, setting or panel name.
		 * @param {Object} detail Event payload.
		 * @param {boolean} [cancelable] Whether subscribers may veto the native event.
		 * @return {boolean}
		 */
		const emit = ( name, detail, cancelable = false ) =>
			root.dispatchEvent(
				new CustomEvent( `logicalforms:${ name }`, { bubbles: true, cancelable, detail } )
			);
		root.querySelectorAll( '[data-entry-command]' ).forEach( ( form ) => {
			form.addEventListener( 'submit', ( event ) => {
				const single =
					event.submitter?.name === 'single'
						? event.submitter.value.split( ':' )[ 0 ]
						: null;
				const primary = form.querySelector( '[name=command]' )?.value;
				const operation =
					single ||
					( primary && primary !== '-1'
						? primary
						: form.querySelector( '[name=command2]' )?.value );
				const ids = single
					? [ Number( event.submitter.value.split( ':' )[ 1 ] ) ]
					: Array.from( form.querySelectorAll( '[name="selected[]"]:checked' ), ( el ) =>
							Number( el.value.split( ':' )[ 0 ] )
					  );

				if ( ! emit( 'entry.action.before', { operation, ids }, true ) ) {
					event.preventDefault();
				}
			} );
		} );
		$( root )
			.find( '[data-hide-empty]' )
			.on( 'change', ( event ) => {
				$( root ).find( '[data-empty-value]' ).prop( 'hidden', event.target.checked );
			} );
		const feedback = root.querySelector( '[data-entry-result]' );

		if ( feedback ) {
			const result = JSON.parse( feedback.dataset.entryResult );

			if ( result.succeeded?.length ) {
				emit( 'entry.action.succeeded', {
					operation: result.operation,
					ids: result.succeeded,
				} );
			}

			if ( result.failures?.length ) {
				emit( 'entry.action.failed', {
					operation: result.operation,
					failures: result.failures,
				} );
			}
		}
		root.querySelectorAll( '[data-action-run-command]' ).forEach( ( form ) =>
			form.addEventListener( 'submit', ( event ) => {
				const data = new FormData( form );

				if (
					! emit(
						'action.run.before',
						{
							operation: data.get( 'operation' ),
							runId: Number( data.get( 'run_id' ) ),
							entryId: Number( data.get( 'entry_id' ) ),
						},
						true
					)
				) {
					event.preventDefault();
				}
			} )
		);
		const runResult = root.querySelector( '[data-action-run-result]' );

		if ( runResult ) {
			const result = JSON.parse( runResult.dataset.actionRunResult );
			emit( result.failed ? 'action.run.failed' : 'action.run.succeeded', result );
		}
		emit( 'entries.ready', { entryId: Number( root.dataset.entryId ) || null } );

		if ( Number( root.dataset.entryId ) ) {
			emit( 'entry.opened', { entryId: Number( root.dataset.entryId ) } );
		}
	} );
} )();
