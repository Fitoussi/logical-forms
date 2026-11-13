import { mountMergeTags } from './_merge-tags.js';

for ( const picker of document.querySelectorAll( '[data-action-merge-field] [data-merge-tags]' ) ) {
	const target = document.getElementById( picker.dataset.editorId );
	const rich = target.tagName === 'TEXTAREA';
	const editor = () => rich ? window.tinymce?.get( target.id ) : null;
	const tools = rich ? target.closest( '.wp-editor-wrap' )?.querySelector( '.wp-editor-tools' ) : null;

	if ( tools && ! tools.querySelector( '.wp-media-buttons' ) ) {
		tools.prepend( picker );
	}

	mountMergeTags( picker, {
		editorField: rich ? target : undefined,
		capture: () => {
			const active = editor();

			if ( active && ! active.isHidden() ) {
				return { bookmark: active.selection.getBookmark( 2, true ) };
			}

			return { start: target.selectionStart, end: target.selectionEnd };
		},
		insert: ( tag, selection ) => {
			const active = editor();

			if ( selection?.bookmark && active && ! active.isHidden() ) {
				active.focus();
				active.selection.moveToBookmark( selection.bookmark );
				active.insertContent( tag );
				active.save();
			} else {
				target.focus();
				target.setRangeText(
					tag,
					selection?.start ?? target.value.length,
					selection?.end ?? target.value.length,
					'end'
				);
			}

			target.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		},
	} );
}
