/** Native Entries commands remain usable with JavaScript disabled. */
( () => {
	const $ = window.jQuery;
	document.querySelectorAll( '[data-entries-root]' ).forEach( ( root ) => {
		const $picker = $( root ).find( '.logical-forms-entry-form-picker' );

		/**
		 * Load the selected form through its native GET, clearing prior list filters.
		 *
		 * @return {void}
		 */
		function chooseForm() {
			this.form.requestSubmit();
		}

		$picker.find( 'select' ).on( 'change', chooseForm );

		const $filters = $( root ).find( '#logical-forms-entry-filter-form' );

		if ( $filters.length ) {
			const $field = $filters.find( '#entry-field' );
			const $match = $filters.find( '#entry-compare' );
			const $choice = $filters.find( '#entry-choice' );
			const $choiceField = $filters.find( '[name=choice_field]' );
			const $value = $filters.find( '#entry-search' );
			const $textControl = $filters.find( '[data-entry-text-control]' );
			const $choiceControl = $filters.find( '[data-entry-choice-control]' );
			const $label = $filters.find( '[data-entry-value-label]' );

			/**
			 * Show manual entry for text comparisons or an explicit Custom value choice.
			 *
			 * @return {void}
			 */
			function showValueInput() {
				const usesChoices = ! $choice.prop( 'disabled' );
				$textControl.prop( 'hidden', usesChoices && $choice.val() !== 'custom' );
				$label.text( usesChoices ? $label.attr( 'data-custom-label' ) : $label.attr( 'data-value-label' ) );
			}

			/**
			 * Clone PHP-rendered options when the field or comparison changes locally.
			 * Keep the current saved value, including historical values and the string zero.
			 *
			 * @return {void}
			 */
			function updateValueControl() {
				const template = root.querySelector( 'template[data-entry-choice-field="' + $field.val() + '"]' );
				const usesChoices = $match.val() === '=' && Boolean( template );
				const value = $value.val();
				$choice.prop( 'disabled', ! usesChoices );
				$choiceField.prop( 'disabled', ! usesChoices ).val( $field.val() );
				$choiceControl.prop( 'hidden', ! usesChoices );

				if ( usesChoices ) {
					$choice.empty().append( template.content.cloneNode( true ) );
					const known = $choice.find( 'option' ).filter( function () {
						return this.value === 'value:' + value;
					} ).length > 0;
					$choice.val( known ? 'value:' + value : ( value === '' ? '' : 'custom' ) );
				}

				showValueInput();
			}

			/**
			 * Mirror a selected identity into the canonical search input.
			 * Labels remain presentation; server requests continue to search saved values.
			 *
			 * @return {void}
			 */
			function selectValue() {
				const choice = $choice.val();

				if ( choice.startsWith( 'value:' ) ) {
					$value.val( choice.slice( 6 ) );
				} else if ( choice === '' ) {
					$value.val( '' );
				}

				showValueInput();
			}

			$field.add( $match ).on( 'change', updateValueControl );
			$choice.on( 'change', selectValue );
			updateValueControl();
		}

		/**
		 * Close list tool panels when leaving them; native details handles opening.
		 * Escape returns focus to the trigger for keyboard users.
		 *
		 * @param {Event} event Pointer or keyboard event.
		 * @return {void}
		 */
		function closeTools( event ) {
			const escape = event.type === 'keydown' && event.key === 'Escape';

			if ( event.type === 'keydown' && ! escape ) {
				return;
			}

			$( root ).find( '.logical-forms-entry-tool[open]' ).each( function () {
				if ( escape || ! this.contains( event.target ) ) {
					this.open = false;

					if ( escape ) {
						$( this ).children( 'summary' ).trigger( 'focus' );
					}
				}
			} );
		}

		$( document ).on( 'click keydown', closeTools );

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
				const confirmation = form.elements.confirm_delete;

				if ( operation === 'delete' && confirmation && ! confirmation.checked ) {
					event.preventDefault();
					window.alert( root.dataset.confirmDeleteMessage );
					confirmation.focus();
					return;
				}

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

		const openForm = root.querySelector( '[data-entry-mark-read]' );

		if ( openForm ) {
			/**
			 * Mark the entry read once its detail is visible in this tab.
			 *
			 * @return {void}
			 */
			function markRead() {
				if ( document.visibilityState !== 'visible' ) {
					return;
				}

				document.removeEventListener( 'visibilitychange', markRead );
				openForm.requestSubmit( openForm.querySelector( 'button' ) );
			}

			document.addEventListener( 'visibilitychange', markRead );
			markRead();
		}
	} );
} )();
