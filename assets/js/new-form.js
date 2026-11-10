/**
 * Suggest starter names locally while PHP owns selection, validation and creation.
 */
( function ( $ ) {
	'use strict';

	$( '[data-new-form]' ).each( function () {
		const $form = $( this );
		const $title = $form.find( '[name="title"]' );
		const $button = $form.find( 'button[type="submit"]' );
		const $cards = $form.find( '[data-template-card]' );
		const $search = $form.find( '[data-template-search]' );
		const $categories = $form.find( '[data-template-category]' );
		const buttonLabel = $button.text();
		let nameEdited = $title.val() !== '';
		let category = 'all';

		/**
		 * Filter existing PHP cards locally; Blank remains an available starting point.
		 * Selection is retained even when filtered, and identified beside Create form.
		 */
		function filterTemplates() {
			const query = $search.val().trim().toLocaleLowerCase();
			let matches = 0;

			$cards.each( function () {
				const $card = $( this );
				const blank = $card.attr( 'data-template-card' ) === 'blank';
				const matchesCategory = category === 'all' || $card.attr( 'data-category' ) === category;
				const matchesSearch = $card.text().toLocaleLowerCase().includes( query );
				const visible = blank || ( matchesCategory && matchesSearch );
				$card.prop( 'hidden', ! visible );

				if ( visible && ! blank ) {
					matches++;
				}
			} );

			$categories.each( function () {
				$( this ).attr( 'aria-pressed', $( this ).attr( 'data-template-category' ) === category ? 'true' : 'false' );
			} );
			$form.find( '[data-template-empty]' ).prop( 'hidden', matches !== 0 );
		}

		/**
		 * Apply one category without submitting or changing the chosen starter.
		 */
		function chooseCategory() {
			category = $( this ).attr( 'data-template-category' );
			filterTemplates();
		}

		/**
		 * Enter in the search box filters locally instead of creating the selected form.
		 *
		 * @param {jQuery.Event} event Search keyboard event.
		 */
		function searchKeydown( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
			}
		}

		/**
		 * Update only an untouched name; radio selection has no server side effects.
		 */
		function suggestName() {
			const $selected = $form.find( '[name="template"]:checked' );

			if ( $selected.length ) {
				$form.find( '[data-template-selection]' ).text( $selected.closest( '[data-template-card]' ).find( '.logical-forms-form-template-title' ).text() );
			}

			if ( ! nameEdited ) {
				$title.val( $selected.attr( 'data-suggested-name' ) || '' );
			}
		}

		/**
		 * Preserve every user edit, including clearing the suggested name.
		 */
		function retainName() {
			nameEdited = true;
		}

		/**
		 * Show native-submit progress after browser validation has passed.
		 *
		 * @param {jQuery.Event} event Native submission event.
		 */
		function creating( event ) {
			if ( ! event.isDefaultPrevented() ) {
				$button.prop( 'disabled', true ).text( $button.attr( 'data-creating-label' ) );
				$form.attr( 'aria-busy', 'true' );
			}
		}

		/**
		 * Restore controls when returning through browser history.
		 */
		function restoreButton() {
			$button.prop( 'disabled', false ).text( buttonLabel );
			$form.removeAttr( 'aria-busy' );
		}

		$title.on( 'input', retainName );
		$search.on( 'input search', filterTemplates );
		$search.on( 'keydown', searchKeydown );
		$categories.on( 'click', chooseCategory );
		$form.on( 'change', '[name="template"]', suggestName );
		$form.on( 'submit', creating );
		$( window ).on( 'pageshow', restoreButton );
		$form.find( '[data-template-filters]' ).prop( 'hidden', false );
		filterTemplates();
		suggestName();
	} );
} )( window.jQuery );
