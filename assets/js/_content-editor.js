/**
 * Mount one PHP-owned WordPress editor after its unsaved textarea is hydrated.
 * Other editor surfaces keep their existing page-owned lifecycle.
 *
 * @param {HTMLTextAreaElement} control Bound Content setting textarea.
 * @return {Function|undefined} Cleanup for this mounted builder panel.
 */
export function mountContentEditor( control ) {
	if ( ! control.hasAttribute( 'data-builder-editor' ) || ! window.wp?.editor ) {
		return;
	}
	const $ = window.jQuery;
	let removed = false;
	let lastContent;
	const $wrapper = $( control ).closest( '.wp-editor-wrap' );
	$wrapper.removeClass( 'html-active' ).addClass( 'tmce-active' );

	/**
	 * Copy actual visual edits, ignoring serialization changes caused by initialization.
	 *
	 * @param {Object} editor Mounted TinyMCE instance.
	 * @return {void}
	 */
	function synchronize( editor ) {
		if ( removed || lastContent === undefined ) {
			return;
		}
		const content = editor.getContent();
		if ( content !== lastContent ) {
			lastContent = content;
			control.value = content;
			control.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		}
	}

	// The cached PHP wrapper contains tabs/media controls; initialization owns JS only.
	window.wp.editor.initialize( control.id, {
		tinymce: {
			wpautop: true,
			height: 250,
			toolbar1:
				'formatselect,bold,italic,bullist,numlist,blockquote,alignleft,aligncenter,alignright,link,unlink,undo,redo',
			toolbar2: '',
			/** Bind local changes without requests or replacing the active iframe. */
			setup( editor ) {
				editor.on( 'init', () => {
					lastContent = editor.getContent();
				} );
				editor.on( 'input change keyup undo redo SetContent', () =>
					synchronize( editor )
				);
			},
		},
		quicktags: false,
	} );
	// Initializing both together would generate another wrapper inside PHP's one.
	window.wp.editor.initialize( control.id, {
		tinymce: false,
		quicktags: true,
	} );
	$wrapper.find( '.switch-html' ).text( control.dataset.editorCode );

	return function cleanup() {
		removed = true;
		window.wp.editor.remove( control.id );
	};
}

/**
 * Update an inert canvas fragment using the PHP provider's presentation policy.
 * Save/render sanitization in PHP remains authoritative; no shortcodes run here.
 *
 * @param {HTMLElement} host PHP-provided content preview body.
 * @param {string} content Current unsaved HTML.
 * @return {void}
 */
export function updateContentPreview( host, content ) {
	const allowed = JSON.parse( host.dataset.contentTags );
	const template = document.createElement( 'template' );
	template.innerHTML = window.wp?.editor?.autop
		? window.wp.editor.autop( content )
		: content;
	const removeContent = [ 'script', 'style', 'iframe', 'object', 'embed' ];
	const protocols = [ 'http:', 'https:', 'mailto:', 'tel:', 'ftp:', 'ftps:' ];

	for ( const node of [ ...template.content.querySelectorAll( '*' ) ].reverse() ) {
		const tag = node.tagName.toLowerCase();
		if ( ! Object.hasOwn( allowed, tag ) ) {
			if ( removeContent.includes( tag ) ) {
				node.remove();
			} else {
				node.replaceWith( ...node.childNodes );
			}
			continue;
		}
		for ( const attribute of [ ...node.attributes ] ) {
			const name = attribute.name.toLowerCase();
			const permitted =
				Object.hasOwn( allowed[ tag ], name ) ||
				( name.startsWith( 'data-' ) &&
					Object.hasOwn( allowed[ tag ], 'data-*' ) );
			let unsafe = name.startsWith( 'on' ) || ! permitted;
			if (
				[ 'href', 'src', 'cite', 'poster', 'action', 'srcset' ].includes( name )
			) {
				const value = attribute.value.replace( /[\u0000-\u0020]/g, '' );
				const scheme = value.match( /^[a-z][a-z0-9+.-]*:/i );
				unsafe =
					unsafe ||
					( scheme && ! protocols.includes( scheme[ 0 ].toLowerCase() ) );
			}
			if (
				name === 'style' &&
				/url\s*\(|expression\s*\(|@import|behavior|binding/i.test(
					attribute.value
				)
			) {
				unsafe = true;
			}
			if ( unsafe ) {
				node.removeAttribute( name );
			}
		}
	}
	host.replaceChildren( template.content );
	if ( ! host.textContent.trim() && ! host.querySelector( 'img,hr,video,audio' ) ) {
		host.textContent = host.dataset.contentEmpty || '';
	}
}
