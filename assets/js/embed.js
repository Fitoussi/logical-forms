/**
 * Guide a saved form from its workspace to the WordPress page editor.
 */
( function ( $, apiFetch ) {
	'use strict';

	const template = document.querySelector( '[data-embed-template]' );

	if ( ! template ) {
		return;
	}

	// Mount outside the settings editor's form so each native POST owns its controls.
	const $dialog = $( template.content.firstElementChild.cloneNode( true ) );
	$dialog.appendTo( $( template ).closest( '.logical-forms-app' ) );
	const $builder = $( '[data-form-builder]' );
	const $existing = $dialog.find( '[data-embed-existing]' );
	const $page = $existing.find( '[name="page_id"]' );
	const $insert = $existing.find( '[data-embed-action] button' );
	const $status = $existing.find( '[data-embed-page-status]' );
	const $search = $existing.find( 'input[type="search"]' );
	let loaded = false;
	let request = 0;

	/**
	 * Open the chooser, keeping page actions behind the builder's save state.
	 */
	function openDialog() {
		const needsSave =
			$builder.find( '[data-builder-save-state]' ).attr( 'data-save-state' ) === 'unsaved' ||
			$builder.attr( 'data-builder-busy' ) === 'true' ||
			$( '[data-general-save-state][data-state="dirty"]' ).length > 0;

		$dialog.find( '[data-embed-unsaved]' ).prop( 'hidden', ! needsSave );
		$dialog.find( '[data-embed-page-options]' ).prop( 'hidden', needsSave );
		$dialog[ 0 ].showModal();
	}

	/**
	 * Keep Insert unavailable until the editor has a selected destination.
	 */
	function updateSelection() {
		$insert.prop( 'disabled', ! $page.val() || $page.prop( 'disabled' ) );
	}

	/**
	 * Find editable pages through WordPress's native collection endpoint.
	 * Search is bounded and fetched only when the page picker is used.
	 */
	async function loadPages() {
		const current = ++request;
		const query = new URLSearchParams( {
			context: 'edit',
			status: 'any',
			per_page: '20',
			orderby: 'title',
			order: 'asc',
			search: $search.val().trim(),
			_fields: 'id,title',
		} );
		const postsPage = Number( $dialog.attr( 'data-posts-page' ) );

		if ( postsPage ) {
			query.set( 'exclude', String( postsPage ) );
		}

		$page.prop( 'disabled', true ).find( 'option:not(:first)' ).remove();
		$status.text( $status.attr( 'data-loading' ) );
		updateSelection();

		try {
			const response = await apiFetch( {
				path: '/wp/v2/pages?' + query.toString(),
				parse: false,
			} );
			const pages = await response.json();

			if ( current !== request ) {
				return;
			}

			for ( const page of pages ) {
				const label = page.title.raw ? page.title.raw + ' (#' + page.id + ')' : '#' + page.id;
				$page.append( $( '<option>' ).val( page.id ).text( label ) );
			}

			loaded = true;
			$page.prop( 'disabled', ! pages.length );
			const more = Number( response.headers.get( 'X-WP-TotalPages' ) ) > 1;
			$status.text( pages.length ? ( more ? $status.attr( 'data-more' ) : '' ) : $status.attr( 'data-empty' ) );
		} catch ( error ) {
			if ( current === request ) {
				$status.text( $status.attr( 'data-error' ) );
			}
		}
	}

	/**
	 * Copy the saved form's shortcode with a manual fallback.
	 */
	async function copyShortcode() {
		const input = $dialog.find( '#logical-forms-embed-shortcode' )[ 0 ];
		const $feedback = $dialog.find( '[data-embed-copy-status]' );

		try {
			await navigator.clipboard.writeText( input.value );
			$feedback.text( $feedback.attr( 'data-copied' ) );
		} catch ( error ) {
			input.focus();
			input.select();
			$feedback.text( $feedback.attr( 'data-manual' ) );
		}
	}

	$( '[data-embed-open]' ).on( 'click', openDialog );
	$dialog.find( '[data-embed-copy]' ).on( 'click', copyShortcode );
	$page.on( 'change', updateSelection );
	$existing.on( 'toggle', function () {
		if ( this.open && ! loaded ) {
			loadPages();
		}
	} );
	$existing.find( '[data-embed-search-form]' ).on( 'submit', function ( event ) {
		event.preventDefault();
		loadPages();
	} );
	$dialog.find( '[data-embed-action]' ).on( 'submit', function () {
		$( this ).find( 'button[type="submit"]' ).prop( 'disabled', true );
	} );
	$( window ).on( 'pageshow', function () {
		$dialog.find( '[data-embed-action] button' ).prop( 'disabled', false );
		updateSelection();
	} );
} )( window.jQuery, window.wp.apiFetch );
