/**
 * Filter local starters and preserve each native card submission during progress.
 */
( function ( $ ) {
	'use strict';

	$( '[data-new-form]' ).each( function () {
		const $form = $( this );
		const $buttons = $form.find( '[data-template-create]' );
		const $cards = $form.find( '[data-template-card]' );
		const $search = $form.find( '[data-template-search]' );
		const $categories = $form.find( '[data-template-category]' );
		let category = 'all';
		let creatingForm = false;
		let clickedButton = null;

		$buttons.each( function () {
			$( this ).data( 'idle-label', $( this ).text() );
		} );

		/**
		 * Filter existing PHP cards locally; Blank remains an available starting point.
		 * Browsing and filtering never change the entered name or create records.
		 */
		function filterTemplates() {
			const query = $search.val().trim().toLocaleLowerCase();
			let matches = 0;

			$cards.each( function () {
				const $card = $( this );
				const blank = $card.attr( 'data-template-card' ) === 'blank';
				const matchesCategory = category === 'all' || $card.attr( 'data-category' ) === category;
				const matchesSearch = $card.find( '.logical-forms-form-template-content' ).text().toLocaleLowerCase().includes( query );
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
		 * Apply one category without submitting the form.
		 */
		function chooseCategory() {
			category = $( this ).attr( 'data-template-category' );
			filterTemplates();
		}

		/**
		 * Enter in the search box filters locally instead of creating a form.
		 *
		 * @param {jQuery.Event} event Search keyboard event.
		 */
		function searchKeydown( event ) {
			if ( event.key === 'Enter' ) {
				event.preventDefault();
			}
		}

		/**
		 * Retain the clicked submitter for browsers without SubmitEvent.submitter.
		 */
		function rememberSubmitter() {
			clickedButton = this;
		}

		/**
		 * Show native-submit progress after browser validation has passed.
		 *
		 * @param {jQuery.Event} event Native submission event.
		 */
		function creating( event ) {
			if ( creatingForm ) {
				event.preventDefault();
				return;
			}

			if ( event.isDefaultPrevented() ) {
				return;
			}

			const nativeSubmitter = event.originalEvent && event.originalEvent.submitter;
			const submitter = nativeSubmitter || clickedButton || $buttons.get( 0 );
			const $button = $( submitter );

			// Disabled submit buttons are omitted from native POST data.
			$( '<input>', { type: 'hidden', name: 'template', value: $button.val(), 'data-template-submit': '' } ).appendTo( $form );
			creatingForm = true;
			$buttons.prop( 'disabled', true );
			$button.attr( 'data-creating', 'true' ).text( $button.attr( 'data-creating-label' ) );
			$form.attr( 'aria-busy', 'true' );
		}

		/**
		 * Restore controls when returning through browser history.
		 */
		function restoreButton() {
			$buttons.each( function () {
				const $button = $( this );
				$button.prop( 'disabled', false ).removeAttr( 'data-creating' ).text( $button.data( 'idle-label' ) );
			} );
			$form.find( '[data-template-submit]' ).remove();
			$form.removeAttr( 'aria-busy' );
			creatingForm = false;
			clickedButton = null;
		}

		$search.on( 'input search', filterTemplates );
		$search.on( 'keydown', searchKeydown );
		$categories.on( 'click', chooseCategory );
		$form.on( 'click', '[data-template-create]', rememberSubmitter );
		$form.on( 'submit', creating );
		$( window ).on( 'pageshow', restoreButton );
		$form.find( '[data-template-filters]' ).prop( 'hidden', false );
		filterTemplates();
	} );
} )( window.jQuery );
