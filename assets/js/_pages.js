/**
 * Enhance saved page ranges without replacing controls or submitting entries.
 *
 * Navigation only changes page visibility. Conditional logic independently owns
 * applicability, clearing values and disabling excluded controls.
 *
 * @param {HTMLElement} root One rendered form or private preview.
 * @return {void}
 */
export function enhancePages( root ) {
	if ( ! root.hasAttribute( 'data-pagination' ) || root.logicalFormsPages )
		return;
	const $ = window.jQuery;
	const settings = JSON.parse( root.dataset.pagination );
	const pages = Array.from( root.querySelectorAll( '[data-logical-page]' ) );
	const finalActions = root.querySelector( '.logical-forms-actions' );
	const progress = root.querySelector( '[data-page-progress]' );
	const reviewReturn = root.querySelector( '[name="logical_forms[review_return]"]' );
	let current =
		pages[ Number( root.dataset.currentPage || 1 ) - 1 ] || pages[ 0 ];
	let eligible = pages.slice();
	let eligibleSignature = '';
	let submittingNavigation = false;
	const ownerEdit = root.hasAttribute( 'data-entry-edit' );
	const nextGroups = JSON.parse(
		JSON.stringify(
			window.logicalFormsConditions?.[ root.dataset.conditionKey || root.dataset.logicalForm ]
				?.pages || {}
		)
	);
	const nextLogic = new Map(
		pages.map( ( page ) => [
			page,
			nextGroups[ page.dataset.logicalPage ] || { enabled: false },
		] )
	);
	const nextVisibility = new Map();

	/**
	 * Evaluate navigation without altering field applicability, values or validation.
	 *
	 * @param {HTMLElement} page Page whose Next button is being evaluated.
	 * @return {boolean} Whether its navigation condition allows advancing.
	 */
	function canAdvance( page = current ) {
		const group = nextLogic.get( page );
		if ( ! group?.enabled ) return true;
		if ( ! root.logicalFormsConditions ) return false;
		const match = root.logicalFormsConditions.matches( group );
		return group.action === 'show' ? match : ! match;
	}

	/**
	 * Ask the owner route to render a review from the current draft.
	 * @param {string} selector Native navigation submitter.
	 * @return {boolean} Whether the browser submitted the navigation request.
	 */
	function submitOwnerNavigation( selector ) {
		const button = current.querySelector( selector );
		if ( ! button ) return false;
		submittingNavigation = true;
		try {
			root.requestSubmit( button );
		} finally {
			submittingNavigation = false;
		}
		return true;
	}

	/**
	 * Publish instance-scoped lifecycle events, allowing navigation to be vetoed.
	 *
	 * @param {string} name Page lifecycle suffix.
	 * @param {Object} detail Additional public context.
	 * @param {boolean} cancelable Whether listeners may veto this operation.
	 * @return {boolean} Whether the operation may proceed.
	 */
	function emit( name, detail = {}, cancelable = false ) {
		const eventName =
			name === 'ready' || name === 'evaluated'
				? 'pages.' + name
				: 'page.' + name;
		return root.dispatchEvent(
			new CustomEvent( 'logicalforms:' + eventName, {
				bubbles: true,
				cancelable,
				detail: {
					formId: Number( root.dataset.logicalForm ),
					element: root,
					pageId: Number( current.dataset.logicalPage ),
					pageElement: current,
					position: eligible.indexOf( current ) + 1,
					total: eligible.length,
					...detail,
				},
			} )
		);
	}

	/**
	 * Synchronize navigation and accessible progress using eligible pages only.
	 *
	 * @return {void}
	 */
	function display() {
		const position = eligible.indexOf( current );
		const pageControl = root.querySelector(
			'[name="logical_forms[page]"]'
		);
		if ( pageControl )
			pageControl.value = String( pages.indexOf( current ) + 1 );
		const returnPage = pages[ Number( reviewReturn?.value ) - 1 ];
		const canReturn =
			eligible.includes( returnPage ) &&
			pages.indexOf( returnPage ) > pages.indexOf( current );
		for ( const page of pages ) {
			page.hidden = page !== current;
			const navigation = page.querySelector( '[data-page-navigation]' );
			navigation.hidden = page !== current;
			navigation.querySelector( '[data-page-previous]' ).hidden =
				position === 0;
			const nextVisible =
				eligible.includes( page ) &&
				eligible.indexOf( page ) < eligible.length - 1 &&
				canAdvance( page );
			navigation.querySelector( '[data-page-next]' ).hidden =
				! nextVisible;
			const returnButton = navigation.querySelector( '[data-review-return]' );
			if ( returnButton ) returnButton.hidden = page !== current || ! canReturn;
			if ( nextVisibility.get( page ) !== nextVisible ) {
				nextVisibility.set( page, nextVisible );
				emit( 'next_visibility_changed', {
					pageId: Number( page.dataset.logicalPage ),
					pageElement: page,
					visible: nextVisible,
				} );
			}
		}
		// Move the existing Submit node; never clone it or alter its name/settings.
		if ( finalActions ) {
			finalActions.hidden = position !== eligible.length - 1;
			const navigation = current.querySelector( '[data-page-navigation]' );
			// A field change on blur can refresh conditions during a Submit click.
			if ( finalActions.parentElement !== navigation )
				navigation.append( finalActions );
		}
		if ( progress ) {
			for ( const summary of root.querySelectorAll(
				'.logical-forms-errors'
			) ) {
				const groups = Array.from(
					summary.querySelectorAll( '[data-error-page]' )
				);
				for ( const group of groups )
					group.hidden = ! eligible.includes(
						pages[ Number( group.dataset.errorPage ) - 1 ]
					);
				if ( groups.length )
					summary.hidden =
						groups.every( ( group ) => group.hidden ) &&
						! summary.querySelector( '[data-error-general]' );
			}
			progress.hidden = settings.progress === 'none';
			for ( const step of progress.querySelectorAll(
				'[data-page-step]'
			) ) {
				const page = pages.find(
					( candidate ) =>
						candidate.dataset.logicalPage === step.dataset.pageStep
				);
				step.hidden = ! eligible.includes( page );
				const number = pages.indexOf( page ) + 1;
				step.classList.toggle(
					'has-errors',
					!! root.querySelector(
						'[data-error-page="' + number + '"]'
					)
				);
				if ( page === current )
					step.setAttribute( 'aria-current', 'step' );
				else step.removeAttribute( 'aria-current' );
			}
			const bar = progress.querySelector( 'progress' );
			if ( bar ) {
				bar.max = eligible.length;
				bar.value = position + 1;
			}
			const status = progress.querySelector( '[data-page-status]' );
			status.textContent = status.dataset.format
				.replace( '%1$d', position + 1 )
				.replace( '%2$d', eligible.length );
		}
	}

	/**
	 * Show one eligible page and notify widgets that its dimensions are available.
	 *
	 * @param {HTMLElement} page Destination page.
	 * @param {string} reason Next, previous, error, API or conditions.
	 * @param {boolean} focus Whether to move keyboard focus to the heading.
	 * @return {boolean} Whether navigation completed.
	 */
	function show( page, reason = 'api', focus = true ) {
		if ( ! eligible.includes( page ) ) return false;
		const previousPageId = Number( current.dataset.logicalPage );
		const detail = {
			previousPageId,
			pageId: Number( page.dataset.logicalPage ),
			reason,
		};
		if (
			reason !== 'error' &&
			reason !== 'conditions' &&
			! emit( 'beforeChange', detail, true )
		)
			return false;
		current = page;
		display();
		if ( focus )
			current.querySelector( '.logical-forms-page-title' )?.focus();
		// Widgets such as maps can now measure the revealed page in a layout frame.
		const shown = {
			...detail,
			pageElement: page,
			position: eligible.indexOf( page ) + 1,
			total: eligible.length,
		};
		requestAnimationFrame( () => emit( 'changed', shown ) );
		return true;
	}

	/**
	 * Run existing validators in a page or whole-form scope and reveal its error.
	 *
	 * @param {HTMLElement} scope Current page or complete form.
	 * @return {boolean} Whether all applicable values passed local validation.
	 */
	function validate( scope ) {
		const detail = { scope, invalid: [] };
		root.dispatchEvent(
			new CustomEvent( 'logicalforms:validate', { detail } )
		);
		// Include native constraints from extension fields using ordinary inputs.
		for ( const control of scope.querySelectorAll(
			'input,select,textarea'
		) ) {
			if ( control.closest( '[data-validation]' ) ) continue;
			if (
				! control.disabled &&
				control.willValidate &&
				! control.validity.valid
			)
				detail.invalid.push( control );
		}
		const invalid = detail.invalid
			.filter( Boolean )
			.sort( ( left, right ) =>
				left === right
					? 0
					: left.compareDocumentPosition( right ) &
					  Node.DOCUMENT_POSITION_FOLLOWING
					? -1
					: 1
			)[ 0 ];
		if ( ! invalid ) return true;
		show( invalid.closest( '[data-logical-page]' ), 'error', false );
		if ( invalid.tomselect ) invalid.tomselect.focus();
		else invalid.focus();
		emit( 'validationFailed', {
			fieldId: Number(
				invalid.closest( '[data-field-id]' )?.dataset.fieldId
			),
		} );
		return false;
	}

	/**
	 * Advance only after validating this page; Previous always retains input.
	 *
	 * @return {boolean|Promise<boolean>} Local result or server-backed transition.
	 */
	function next() {
		const destination = eligible[ eligible.indexOf( current ) + 1 ];
		if ( ! destination || ! canAdvance() || ! validate( current ) )
			return false;
		if ( ownerEdit && destination.querySelector( '[data-review-answers]' ) )
			return submitOwnerNavigation( '[data-page-next]' );
		// Local mode keeps Next entirely in this mounted form; PHP checks at Submit.
		if (
			root.logicalFormsSubmission &&
			( root.dataset.submissionMethod !== 'js' || destination.querySelector( '[data-review-answers]' ) )
		)
			return root.logicalFormsSubmission.request( 'next' );
		return show( destination, 'next' );
	}

	/**
	 * Recompute eligible pages after conditions, without conflating navigation.
	 *
	 * @return {void}
	 */
	function refresh() {
		const visibility = root.logicalFormsConditions?.getVisibility() || {};
		eligible = pages.filter( ( page ) => {
			const id = Number( page.dataset.logicalPage );
			if ( id && visibility[ id ] === false ) return false;
			if ( page.dataset.pageSubmitOnly === 'true' ) return true;
			return Array.from(
				page.querySelectorAll( '.logical-forms-field' )
			).some(
				( field ) =>
					! field.matches(
						'.logical-forms-field-page_break,[hidden],.logical-forms-visibility-hidden'
					) && ! field.closest( '.logical-forms-condition-hidden' )
			);
		} );
		if ( ! eligible.length ) eligible = [ pages[ 0 ] ];
		if ( ! eligible.includes( current ) ) {
			const index = pages.indexOf( current );
			show(
				eligible.find( ( page ) => pages.indexOf( page ) > index ) ||
					eligible.at( -1 ),
				'conditions',
				root.contains( document.activeElement )
			);
		} else display();
		const signature = eligible
			.map( ( page ) => page.dataset.logicalPage )
			.join( ',' );
		if ( signature !== eligibleSignature ) {
			eligibleSignature = signature;
			emit( 'evaluated', {
				pageIds: root.logicalFormsPages.getEligiblePages(),
			} );
		}
	}

	/**
	 * Permit API navigation forward only after all intervening pages validate.
	 *
	 * @param {number} id Stable destination page ID.
	 * @return {boolean} Whether the eligible destination was reached.
	 */
	async function goTo( id ) {
		const target = eligible.find(
			( page ) => Number( page.dataset.logicalPage ) === Number( id )
		);
		if ( ! target ) return false;
		while ( eligible.indexOf( current ) < eligible.indexOf( target ) ) {
			const start = current;
			if ( ! ( await next() ) ) return false;
			if ( ownerEdit && start === current ) return true;
		}
		if (
			root.logicalFormsSubmission &&
			target !== current &&
			( root.dataset.submissionMethod === 'reload' || target.querySelector( '[data-review-answers]' ) )
		)
			return root.logicalFormsSubmission.request(
				'previous',
				pages.indexOf( target ) + 1
			);
		return show( target, 'api' );
	}

	root.logicalFormsPages = {
		next,
		goTo,
		validate,
		applyResponse: ( number, numbers, reason = 'server' ) => {
			eligible = pages.filter( ( page, index ) =>
				numbers.includes( index + 1 )
			);
			if ( ! eligible.length ) eligible = [ pages[ 0 ] ];
			return show( pages[ number - 1 ], reason );
		},
		canAdvance: ( id = Number( current.dataset.logicalPage ) ) => {
			const page = pages.find(
				( item ) => Number( item.dataset.logicalPage ) === Number( id )
			);
			return !! page && canAdvance( page );
		},
		getPages: () =>
			pages.map( ( page, index ) => ( {
				id: Number( page.dataset.logicalPage ),
				number: index + 1,
				title: page.dataset.pageTitle,
				eligible: eligible.includes( page ),
				element: page,
			} ) ),
		getFieldPage: ( id ) => {
			const page = root
				.querySelector( '[data-field-id="' + Number( id ) + '"]' )
				?.closest( '[data-logical-page]' );
			return page ? Number( page.dataset.logicalPage ) : null;
		},
		previous: () => {
			const destination = eligible[ eligible.indexOf( current ) - 1 ];
			if ( ownerEdit && destination?.querySelector( '[data-review-answers]' ) )
				return submitOwnerNavigation( '[data-page-previous]' );
			if (
				root.logicalFormsSubmission &&
				( root.dataset.submissionMethod === 'reload' || destination?.querySelector( '[data-review-answers]' ) )
			)
				return root.logicalFormsSubmission.request( 'previous' );
			return show( destination, 'previous' );
		},
		getCurrentPage: () => Number( current.dataset.logicalPage ),
		getEligiblePages: () =>
			eligible.map( ( page ) => Number( page.dataset.logicalPage ) ),
		revealField: ( id ) =>
			show(
				root
					.querySelector( '[data-field-id="' + Number( id ) + '"]' )
					?.closest( '[data-logical-page]' ),
				'api'
			),
		refresh,
	};
	$( root ).on(
		'click',
		'[data-page-next],[data-page-previous],[data-review-return]',
		function ( event ) {
			event.preventDefault();
			if ( this.hasAttribute( 'data-page-next' ) ) next();
			else if ( this.hasAttribute( 'data-review-return' ) ) {
			if ( validate( current ) ) {
				if ( ownerEdit ) submitOwnerNavigation( '[data-review-return]' );
				else root.logicalFormsSubmission?.request( 'return_review' );
			}
			} else root.logicalFormsPages.previous();
		}
	);
	$( root ).on(
		'click',
		'.logical-forms-errors a,.logical-forms-errors [data-error-target]',
		function ( event ) {
			const exact = Array.from( root.querySelectorAll( '[id]' ) ).find(
				( element ) =>
					element.id === this.dataset.errorTarget ||
					'#' + element.id === this.getAttribute( 'href' )
			);
			const field = root.querySelector(
				'[data-field-id="' + Number( this.dataset.errorField ) + '"]'
			);
			const target =
				exact ||
				field?.querySelector(
					'input:not([type=hidden]):not(:disabled),select:not(:disabled),textarea:not(:disabled)'
				);
			if ( target ) {
				event.preventDefault();
				show( target.closest( '[data-logical-page]' ), 'error', false );
				if ( target.tomselect ) target.tomselect.focus();
				else if ( window.tinymce?.get( target.id ) )
					window.tinymce.get( target.id ).focus();
				else target.focus();
			}
		}
	);
	root.addEventListener(
		'submit',
		( event ) => {
		if ( submittingNavigation || event.submitter?.name === 'logical_forms[edit_review_step]' || ( ownerEdit && event.submitter?.name === 'logical_forms[review_page]' ) )
				return;
			if ( event.submitter?.value === 'previous' ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				root.logicalFormsPages.previous();
				return;
			}
			if ( eligible.indexOf( current ) < eligible.length - 1 ) {
				event.preventDefault();
				event.stopImmediatePropagation();
				next();
			} else if ( ! validate( root ) ) event.preventDefault();
		},
		true
	);
	root.addEventListener( 'logicalforms:conditions.evaluated', refresh );
	root.addEventListener( 'reset', () =>
		queueMicrotask( () => {
			refresh();
			show( eligible[ 0 ], 'reset', false );
		} )
	);
	refresh();
	const firstError = root.querySelector(
		'.logical-forms-field-error,.logical-forms-input-error'
	);
	if ( firstError && ! root.dataset.currentPage )
		show( firstError.closest( '[data-logical-page]' ), 'error', false );
	emit( 'ready' );
}
