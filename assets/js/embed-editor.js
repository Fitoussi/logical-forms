/**
 * Insert a Shortcode block into WordPress's unsaved editor state.
 */
( function ( wp, config ) {
	'use strict';

	/**
	 * Detect this form in the editor's current content, including autosaved edits.
	 *
	 * @param {string} content Current serialized content.
	 * @return {boolean} Whether this form is already present.
	 */
	function hasForm( content ) {
		let index = 0;
		let match = wp.shortcode.next( 'logical_forms', content, index );

		while ( match ) {
			const id = match.shortcode.get( 'id' );

			if ( /^\d+$/.test( id ) && Number( id ) === Number( config.formId ) ) {
				return true;
			}

			index = match.index + match.content.length;
			match = wp.shortcode.next( 'logical_forms', content, index );
		}

		return false;
	}

	/**
	 * Consume the editor URL handoff and let the native editor handle saving.
	 */
	function insertShortcode() {
		const editor = wp.data.select( 'core/editor' );
		const settings = editor.getEditorSettings();
		const allowed = settings.allowedBlockTypes;
		const notices = wp.data.dispatch( 'core/notices' );
		const url = new URL( window.location.href );

		url.searchParams.delete( 'lforms_embed' );
		url.searchParams.delete( 'lforms_embed_nonce' );
		window.history.replaceState( window.history.state, '', url );

		if ( hasForm( editor.getEditedPostContent() ) ) {
			notices.createInfoNotice( config.exists );
			return;
		}

		if ( settings.templateLock || allowed === false || ( Array.isArray( allowed ) && ! allowed.includes( 'core/shortcode' ) ) ) {
			notices.createWarningNotice( config.blocked );
			return;
		}

		const block = wp.blocks.createBlock( 'core/shortcode', { text: config.shortcode } );
		// Use the page's blocks. The canvas can also contain theme template blocks.
		wp.data.dispatch( 'core/editor' ).resetEditorBlocks( [ ...editor.getEditorBlocks(), block ] );
		notices.createSuccessNotice( config.added );
	}

	wp.domReady( function () {
		/**
		 * Wait until the editor loads the selected page before appending to it.
		 */
		function ready() {
			const editor = wp.data.select( 'core/editor' );
			return Number( editor.getCurrentPostId() ) === Number( config.pageId ) && typeof editor.getCurrentPostAttribute( 'content' ) === 'string';
		}

		if ( ready() ) {
			window.requestAnimationFrame( insertShortcode );
			return;
		}

		const unsubscribe = wp.data.subscribe( function () {
			if ( ready() ) {
				unsubscribe();
				window.requestAnimationFrame( insertShortcode );
			}
		} );
	} );
} )( window.wp, window.logicalFormsEmbed );
