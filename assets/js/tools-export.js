for ( const selectAll of document.querySelectorAll( '[data-export-forms-select-all]' ) ) {
	const form = selectAll.form;
	const choices = Array.from( form.querySelectorAll( 'input[name="form_ids[]"]:enabled' ) );

	if ( ! choices.length ) {
		continue;
	}

	/**
	 * Reflect the current selection in the native checkbox.
	 * @return {void}
	 */
	function updateSelection() {
		const selected = choices.filter( ( choice ) => choice.checked ).length;
		selectAll.checked = selected === choices.length;
		selectAll.indeterminate = selected > 0 && ! selectAll.checked;
	}

	form.addEventListener( 'change', ( event ) => {
		if ( event.target === selectAll ) {
			choices.forEach( ( choice ) => {
				choice.checked = selectAll.checked;
			} );
		}

		updateSelection();
	} );
	window.addEventListener( 'pageshow', updateSelection );
	updateSelection();
	selectAll.closest( 'p' ).hidden = false;
}

for ( const columns of document.querySelectorAll( '[data-export-columns]' ) ) {
	columns.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( 'button[name="selection"]' );

		if ( ! button ) {
			return;
		}

		event.preventDefault();
		columns.querySelectorAll( 'input[name="columns[]"]:enabled' ).forEach( ( column ) => {
			column.checked = button.value === 'all';
		} );
	} );
}
