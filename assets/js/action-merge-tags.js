import { mountMergeTags } from './_merge-tags.js';

const mounted = new WeakMap();

/** Mount the shared picker on a native or dynamically inserted action field. */
function mountPicker( picker ) {
	if ( mounted.has( picker ) ) return;

	const target = document.getElementById( picker.dataset.editorId );
	if ( ! target ) return;

	const controller = new AbortController();
	mounted.set( picker, controller );
	const rich = target.tagName === 'TEXTAREA';
	const editor = () => rich ? window.tinymce?.get( target.id ) : null;
	const tools = rich ? target.closest( '.wp-editor-wrap' )?.querySelector( '.wp-editor-tools' ) : null;

	if ( tools && ! tools.querySelector( '.wp-media-buttons' ) ) {
		tools.prepend( picker );
	}

	mountMergeTags( picker, {
		signal: controller.signal,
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

for ( const picker of document.querySelectorAll( '[data-action-merge-field] [data-merge-tags]' ) ) mountPicker( picker );

document.addEventListener( 'logicalforms:action-merge-tags.mount', ( event ) => {
	if ( ! event.target.matches( '[data-action-merge-field]' ) ) return;

	for ( const picker of event.target.querySelectorAll( '[data-merge-tags]' ) ) mountPicker( picker );
} );

document.addEventListener( 'logicalforms:action-merge-tags.unmount', ( event ) => {
	if ( ! event.target.matches( '[data-action-merge-field]' ) ) return;

	for ( const picker of event.target.querySelectorAll( '[data-merge-tags]' ) ) {
		mounted.get( picker )?.abort();
		mounted.delete( picker );
	}
} );
