import Sortable from 'sortablejs';
import { choiceImageSource, rememberChoiceImage } from './_choice-images.js';

/**
 * Plan insertion without rewriting existing choices or their saved values.
 *
 * Existing rows are copied. Incoming rows are appended once per exact value;
 * duplicates are returned separately so the editor can explain skipped rows.
 *
 * @param {Object[]} existing Current choices.
 * @param {Object[]} incoming Choices proposed for insertion.
 * @return {Object} Combined choices, added rows and skipped duplicates.
 */
export function appendChoices( existing, incoming ) {
	const values = new Set(
		existing.map( function ( choice ) {
			return choice.value;
		} )
	);
	const added = [];
	const skipped = [];

	for ( const choice of incoming ) {
		if ( values.has( choice.value ) ) {
			skipped.push( choice );
			continue;
		}

		added.push( { ...choice } );
		values.add( choice.value );
	}

	const choices = existing.map( function ( choice ) {
		return { ...choice };
	} );

	return {
		choices: [ ...choices, ...added ],
		added,
		skipped,
	};
}

/**
 * Check the native draft shape without rejecting incomplete label/value text.
 *
 * Save owns full server validation. Draft defaults must reference current values,
 * remain unique and contain at most one value for single-selection fields.
 *
 * @param {Object[]} choices Candidate choice rows.
 * @param {string[]} defaults Candidate default values.
 * @param {boolean} [multiple=false] Whether several defaults are allowed.
 * @return {boolean} Whether the builder can accept the native draft shape.
 */
export function choiceShape( choices, defaults, multiple = false ) {
	return (
		Array.isArray( choices ) &&
		choices.every( function ( choice ) {
			return (
				choice &&
				typeof choice === 'object' &&
				! Array.isArray( choice ) &&
				Object.keys( choice ).length === ( 'image_id' in choice ? 3 : 2 ) &&
				( ! ( 'image_id' in choice ) || ( Number.isSafeInteger( choice.image_id ) && choice.image_id >= 0 ) ) &&
				typeof choice.label === 'string' &&
				typeof choice.value === 'string'
			);
		} ) &&
		Array.isArray( defaults ) &&
		( multiple || defaults.length <= 1 ) &&
		defaults.every( function ( value ) {
			return (
				typeof value === 'string' &&
				choices.some( function ( choice ) {
					return choice.value === value;
				} )
			);
		} ) &&
		new Set( defaults ).size === defaults.length
	);
}

/**
 * Parse one choice per line, splitting the first optional Label || value pair.
 *
 * Empty values fall back to the label. Additional separators belong to the value;
 * duplicate handling stays in appendChoices, shared with preset insertion.
 *
 * @param {string} content Bulk editor contents.
 * @return {Object[]} Label/value pairs in their entered order.
 */
export function parseBulkChoices( content ) {
	const choices = [];

	for ( const line of content.split( /\r?\n/ ) ) {
		const separator = line.indexOf( '||' );
		const label = ( separator < 0 ? line : line.slice( 0, separator ) ).trim();
		const value = separator < 0 ? label : line.slice( separator + 2 ).trim() || label;

		if ( label ) {
			choices.push( { label, value } );
		}
	}

	return choices;
}

/**
 * Mount the shared choice editor against the builder's current draft.
 *
 * The change callback owns state, history and cancelable builder hooks. This
 * editor reads live controls and submits proposed transitions to that callback.
 *
 * @param {HTMLElement} host Container supplied by the settings renderer.
 * @param {Object} options Editor configuration.
 * @param {number} options.fieldId Numeric field ID.
 * @param {Function} options.getSettings Read current draft settings.
 * @param {Function} options.change Accept or reject a choice transition.
 * @param {Object} options.presets Insertion-only preset catalogues.
 * @param {Object} options.text Translated editor strings.
 * @param {boolean} [options.multiple=false] Use checkbox default selectors.
 * @return {Function} Cleanup callback for Sortable, handlers and PHP-owned dialogs.
 */
export function mountChoices(
	host,
	{ fieldId, getSettings, change, presets, text, multiple = false }
) {
	const $ = window.jQuery;
	const $host = $( host );
	const defaultAttributes = JSON.parse( host.dataset.choiceDefaultAttributes || '{}' );
	const images = host.dataset.choiceImages === 'true';
	let mediaFrame = null;
	let mediaTarget = null;
	let disposed = false;
	let activeControl = null;

	for ( const [ id, url ] of Object.entries( JSON.parse( host.dataset.choiceImageSources || '{}' ) ) ) {
		rememberChoiceImage( id, url );
	}

	/**
	 * Create markup with plain text content and an optional CSS class.
	 *
	 * @param {string} tag Trusted element name.
	 * @param {string} [className=''] CSS classes.
	 * @param {string} [content] Plain text content.
	 * @return {HTMLElement} New native element.
	 */
	function createElement( tag, className = '', content ) {
		const element = document.createElement( tag );
		element.className = className;

		if ( content !== undefined ) {
			element.textContent = content;
		}

		return element;
	}

	/**
	 * Create a non-submitting editor button.
	 *
	 * @param {string} label Visible plain text.
	 * @param {Function} action Click handler.
	 * @return {HTMLButtonElement} Bound button.
	 */
	function createButton( label, action ) {
		const element = createElement( 'button', 'logical-forms-choice-button', label );
		element.type = 'button';
		$( element ).on( 'click', action );

		return element;
	}

	// PHP owns the fixed interface. Keep its filtered markup and bind behavior only.
	const panel = $host.find( '.logical-forms-choice-panel' )[ 0 ];
	$( panel ).toggleClass( 'has-images', images );
	const showValues = $host.find( '[data-choice-show-values]' )[ 0 ];
	const rows = $host.find( '[data-choice-rows]' )[ 0 ];
	const message = $host.find( '[data-choice-feedback]' )[ 0 ];
	const help = $host.find( '.logical-forms-choice-value-help' )[ 0 ];
	const clearDefaults = $host.find( '[data-choice-clear-defaults]' )[ 0 ];
	const editorDialog = $host.find( '[data-choice-dialog]' )[ 0 ];
	const manageButton = $host.find( '[data-choice-manage]' )[ 0 ];
	const choiceCount = $host.find( '[data-choice-count]' )[ 0 ];

	$( clearDefaults ).on( 'click.lformsChoices', function () {
		$( rows ).find( '[data-choice-default]' ).prop( 'checked', false );
		commit( 'defaults' );
	} );
	$( manageButton ).on( 'click.lformsChoices', function () {
		editorDialog.showModal();
	} );
	$host.find( '[data-choice-close],[data-choice-done]' ).on( 'click.lformsChoices', function () {
		editorDialog.close();
	} );
	$( editorDialog ).on( 'close.lformsChoices', function () {
		manageButton.focus();
	} );
	$( showValues ).on( 'change.lformsChoices', function () {
		$( panel ).toggleClass( 'has-values', showValues.checked );
		help.hidden = ! showValues.checked;
	} );

	/**
	 * Keep the compact sidebar summary in sync with accepted local choices.
	 *
	 * @return {void}
	 */
	function updateCount() {
		const total = currentSettings().choices.length;
		$( choiceCount ).text(
			( total === 1 ? text.countOne : text.countMany ).replace( '%s', total )
		);
	}

	/**
	 * Read current settings after the builder has accepted earlier transitions.
	 *
	 * @return {Object} Authoritative current draft settings.
	 */
	function currentSettings() {
		return getSettings();
	}

	/**
	 * Read rows in DOM order, retaining exact values including the string zero.
	 *
	 * @return {Object} Proposed choices and selected default values.
	 */
	function readRows() {
		const choices = [];
		const defaults = [];

		for ( const row of rows.children ) {
			const value = $( row ).find( '[data-choice-value]' )[ 0 ].value;
			const label = $( row ).find( '[data-choice-label]' )[ 0 ].value;
			const selected = $( row ).find( '[data-choice-default]' )[ 0 ];

			const choice = { label, value };
			if ( images ) choice.image_id = Number( row.dataset.choiceImageId || 0 );
			choices.push( choice );

			if ( selected.checked ) {
				defaults.push( value );
			}
		}

		return { choices, defaults };
	}

	/**
	 * Announce an editor result without changing the draft.
	 *
	 * @param {string} label Translated status message.
	 * @return {void}
	 */
	function notify( label ) {
		$( message ).text( label );
	}

	/**
	 * Submit a transition, restoring accepted rows if the builder cancels it.
	 *
	 * Consecutive edits in one control share an Undo step. Discrete actions pass
	 * no control and request a new history record.
	 *
	 * @param {string} operation Existing builder operation name.
	 * @param {HTMLElement|null} [control=null] Control responsible for the edit.
	 * @return {boolean} Whether the builder accepted this transition.
	 */
	function commit( operation, control = null ) {
		const current = readRows();

		if (
			! change(
				current.choices,
				current.defaults,
				operation,
				! control || activeControl !== control
			)
		) {
			renderRows();
			return false;
		}

		activeControl = control;
		updateCount();
		clearDefaults.disabled = ! current.defaults.length;

		return true;
	}

	/**
	 * Move an existing row by one position for Alt+Up/Down.
	 *
	 * @param {HTMLElement} row Row to move.
	 * @param {number} direction Negative for up, positive for down.
	 * @return {void}
	 */
	function moveRow( row, direction ) {
		const sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;

		if ( ! sibling ) {
			return;
		}

		// Move existing nodes so their current edits and listeners remain intact.
		if ( direction < 0 ) {
			rows.insertBefore( row, sibling );
		} else {
			rows.insertBefore( sibling, row );
		}

		if ( commit( 'reorder' ) ) {
			updateOrder();
			$( row ).find( '[data-choice-handle]' )[ 0 ].focus();
			notify( text.changed );
		}
	}

	/**
	 * Update accessible action names after edits, insertion or reordering.
	 *
	 * @return {void}
	 */
	function updateOrder() {
		Array.from( rows.children ).forEach( function ( row, index ) {
			const $row = $( row );
			const label = $row.find( '[data-choice-label]' )[ 0 ].value || String( index + 1 );

			$row.find( '[data-choice-handle]' ).attr(
				'aria-label',
				text.move + ' ' + ( index + 1 )
			);
			$row.find( '[data-choice-default]' ).attr( 'aria-label', text.default + ' ' + label );
			$row.find( '[data-choice-value]' ).attr( 'aria-label', text.value + ' ' + label );
			$row.find( '[data-choice-insert]' ).attr( 'aria-label', text.addAfter + ' ' + label );
			$row.find( '[data-choice-remove]' ).attr( 'aria-label', text.remove + ' ' + label );
		} );
	}

	/**
	 * Insert a row, preserving saved values unless it is a new automatic row.
	 *
	 * @param {Object} choice Choice label and value.
	 * @param {number} index Initial zero-based position for accessible labels.
	 * @param {string[]} defaults Currently selected default values.
	 * @param {boolean} [auto=false] Seed this new row's value from its label.
	 * @param {HTMLElement|null} [before=null] Row before which to insert.
	 * @return {HTMLElement} Inserted row.
	 */
	function addRow( choice, index, defaults, auto = false, before = null ) {
		const row = createElement( 'div', 'logical-forms-choice-row' );
		const primary = createElement( 'div', 'logical-forms-choice-primary' );
		const handle = createButton( '⠿', function () {} );
		const selected = createElement( 'input' );
		const label = createElement( 'input' );
		const value = createElement( 'input', 'logical-forms-choice-value' );
		const rowActions = createElement( 'span', 'logical-forms-choice-row-actions' );
		const booleanAttributes = [ 'disabled', 'readonly', 'required', 'multiple' ];

		row.dataset.choiceRow = '';
		row.dataset.autoValue = String( auto );
		handle.dataset.choiceHandle = '';
		handle.title = text.move;

		for ( const [ name, attributeValue ] of Object.entries( defaultAttributes ) ) {
			if ( booleanAttributes.includes( name ) ) {
				if ( attributeValue === true ) {
					selected.setAttribute( name, '' );
				}
			} else {
				selected.setAttribute( name, String( attributeValue ) );
			}
		}

		selected.type = multiple && ( ! images || currentSettings().selection_mode !== 'single' ) ? 'checkbox' : 'radio';
		selected.name = 'lforms-choice-default-' + fieldId;
		selected.checked = defaults.includes( choice.value );
		selected.dataset.choiceDefault = '';
		$( selected ).attr( 'aria-label', text.default + ' ' + ( index + 1 ) );

		label.type = 'text';
		label.value = choice.label;
		label.dataset.choiceLabel = '';
		label.placeholder = text.label;
		$( label ).attr( 'aria-label', text.label + ' ' + ( index + 1 ) );

		const insert = createButton( '+', function () {
			insertChoice( row.nextElementSibling );
		} );
		insert.dataset.choiceInsert = '';
		insert.title = text.addAfter;

		const remove = createButton( '−', function () {
			const nextRow = row.nextElementSibling || row.previousElementSibling;

			$( row ).remove();

			if ( commit( 'remove' ) ) {
				updateOrder();
				( $( nextRow ).find( '[data-choice-label]' )[ 0 ] || addChoice ).focus();
			}
		} );
		remove.dataset.choiceRemove = '';
		$( remove ).attr( 'aria-label', text.remove + ' ' + ( index + 1 ) );
		$( rowActions ).append( insert, remove );

		value.type = 'text';
		value.value = choice.value;
		value.dataset.choiceValue = '';
		$( value ).attr( 'aria-label', text.value + ' ' + ( index + 1 ) );

		$( primary ).append( handle, selected, label, value, rowActions );
		if ( images ) {
			row.dataset.choiceImageId = String( choice.image_id || 0 );
			const imageControls = createElement( 'div', 'logical-forms-choice-image-controls' );
			const thumbnail = createElement( 'img' );
			thumbnail.alt = '';
			thumbnail.hidden = true;
			const chooseImage = createButton( '', function () {
				if ( ! window.wp?.media ) return;
				mediaTarget = { row, updateImage, chooseImage };
				// Reuse one editor-owned frame; only the current row changes between opens.
				if ( ! mediaFrame ) {
					mediaFrame = window.wp.media( {
						title: text.image,
						button: { text: text.image },
						library: { type: 'image' },
						multiple: false,
					} );
					mediaFrame.on( 'select', function () {
						const attachment = mediaFrame.state().get( 'selection' ).first().toJSON();
						mediaTarget.row.dataset.choiceImageId = String( attachment.id );
						rememberChoiceImage( attachment.id, attachment.sizes?.medium?.url || attachment.url );
						mediaTarget.updateImage();
						commit( 'image' );
					} );
					mediaFrame.on( 'close', function () {
						if ( disposed ) return;
						editorDialog.showModal();
						mediaTarget.chooseImage.focus();
					} );
				}
				// WordPress media lives outside our native dialog; release its top layer first.
				editorDialog.close();
				mediaFrame.open();
				mediaFrame.state().get( 'selection' ).reset();
			} );
			chooseImage.dataset.choiceImageChoose = '';
			const imageIcon = createElement( 'span', 'logical-forms-icon logical-forms-icon-image' );
			imageIcon.setAttribute( 'aria-hidden', 'true' );
			$( chooseImage ).append( thumbnail, imageIcon );
			const removeImage = createButton( '', function () {
				row.dataset.choiceImageId = '0';
				updateImage();
				commit( 'image' );
				chooseImage.focus();
			} );
			removeImage.dataset.choiceImageRemove = '';
			removeImage.title = text.removeImage;
			removeImage.setAttribute( 'aria-label', text.removeImage );
			const removeIcon = createElement( 'span', 'logical-forms-icon logical-forms-icon-trash' );
			removeIcon.setAttribute( 'aria-hidden', 'true' );
			$( removeImage ).append( removeIcon );

			/**
			 * Update the thumbnail while retaining native controls and focus.
			 *
			 * @return {void}
			 */
			function updateImage() {
				const source = choiceImageSource( row.dataset.choiceImageId );
				thumbnail.hidden = ! source;
				if ( source ) thumbnail.src = source;
				else thumbnail.removeAttribute( 'src' );
				imageIcon.hidden = Boolean( source );
				chooseImage.title = source ? text.replaceImage : text.image;
				chooseImage.setAttribute( 'aria-label', chooseImage.title );
				removeImage.hidden = ! Number( row.dataset.choiceImageId );
			}
			updateImage();
			$( imageControls ).append( chooseImage, removeImage );
			$( rowActions ).before( imageControls );
		}
		$( row ).prepend( primary );
		rows.insertBefore( row, before );

		return row;
	}

	/**
	 * Rebuild rows from the accepted draft, leaving editor-wide controls intact.
	 *
	 * @return {void}
	 */
	function renderRows() {
		const current = currentSettings();
		$( rows ).empty();

		current.choices.forEach( function ( choice, index ) {
			addRow( choice, index, current.defaults );
		} );

		clearDefaults.disabled = ! current.defaults.length;
		updateCount();
		updateOrder();
	}

	/**
	 * Insert a blank automatic-value row and focus its label if accepted.
	 *
	 * @param {HTMLElement|null} [before=null] Optional insertion point.
	 * @return {void}
	 */
	function insertChoice( before = null ) {
		const index = before ? Array.from( rows.children ).indexOf( before ) : rows.children.length;
		const row = addRow( { label: '', value: '' }, index, [], true, before );

		if ( commit( 'add' ) ) {
			updateOrder();
			$( row ).find( '[data-choice-label]' )[ 0 ].focus();
		}
	}

	const addChoice = $host.find( '[data-choice-add]' )[ 0 ];
	const bulk = $host.find( '.logical-forms-choice-bulk' )[ 0 ];
	const bulkInput = $host.find( '[data-choice-bulk]' )[ 0 ];

	$( addChoice ).on( 'click.lformsChoices', function () {
		insertChoice();
	} );
	$host.find( '[data-choice-bulk-add]' ).on( 'click.lformsChoices', function () {
		const incoming = parseBulkChoices( bulkInput.value );
		const result = appendChoices( currentSettings().choices, incoming );

		if ( ! result.added.length ) {
			notify( text.duplicates );
			return;
		}

		if ( change( result.choices, currentSettings().defaults, 'bulk', true ) ) {
			renderRows();
			bulkInput.value = '';
			bulk.open = false;
			notify( text.added + ( result.skipped.length ? ' ' + text.duplicates : '' ) );
		}
	} );
	const presetDialog = $host.find( '[data-choice-preset-dialog]' )[ 0 ];
	const category = $host.find( '[data-choice-preset]' )[ 0 ];
	const search = $host.find( '[data-choice-preset-search]' )[ 0 ];
	const presetList = $host.find( '.logical-forms-choice-preset-list' )[ 0 ];
	const count = $host.find( '[data-choice-preset-count]' )[ 0 ];
	const presetFeedback = $host.find( '[data-choice-preset-feedback]' )[ 0 ];
	const empty = $host.find( '[data-choice-preset-empty]' )[ 0 ];
	const chosen = new Set();

	// Catalogue options and rows depend on the form-scoped preset data.
	$( category ).empty();

	for ( const [ key, preset ] of Object.entries( presets ) ) {
		const option = createElement( 'option', '', preset.label );
		option.value = key;
		$( category ).append( option );
	}

	/**
	 * Read the catalogue currently selected in the presets dialog.
	 *
	 * @return {Object[]} Available preset choices.
	 */
	function currentCatalogue() {
		return presets[ category.value ]?.choices || [];
	}

	/**
	 * Read rows not hidden by the current preset search.
	 *
	 * @return {HTMLElement[]} Visible preset rows.
	 */
	function visiblePresetRows() {
		return Array.from( presetList.children ).filter( function ( row ) {
			return ! row.hidden;
		} );
	}

	/**
	 * Display the selected count against the complete current catalogue.
	 *
	 * @return {void}
	 */
	function updatePresetCount() {
		$( count ).text( chosen.size + ' / ' + currentCatalogue().length );
	}

	/**
	 * Filter preset rows by their labels/values without changing selections.
	 *
	 * @return {void}
	 */
	function filterPresets() {
		const term = search.value.trim().toLocaleLowerCase();

		for ( const row of presetList.children ) {
			row.hidden = ! row.dataset.search.includes( term );
		}

		empty.hidden = visiblePresetRows().length !== 0;
	}

	/**
	 * Build the selected preset catalogue against the current accepted choices.
	 *
	 * Exact existing values are disabled. Matching normalized labels with other
	 * values start unchecked and require an explicit conflict resolution.
	 *
	 * @return {void}
	 */
	function populatePresets() {
		chosen.clear();
		$( presetList ).empty();
		search.value = '';
		$( presetFeedback ).text( '' );

		const current = currentSettings().choices;
		const values = new Set(
			current.map( function ( choice ) {
				return choice.value;
			} )
		);
		const labels = new Set(
			current.map( function ( choice ) {
				return choice.label.trim().normalize( 'NFKC' ).toLocaleLowerCase();
			} )
		);

		for ( const choice of currentCatalogue() ) {
			const row = createElement( 'label', 'logical-forms-choice-preset-row' );
			const input = createElement( 'input' );

			row.dataset.search = ( choice.label + ' ' + choice.value ).toLocaleLowerCase();
			input.type = 'checkbox';
			input.value = choice.value;
			input.disabled = values.has( choice.value );

			const conflict =
				! input.disabled &&
				labels.has( choice.label.trim().normalize( 'NFKC' ).toLocaleLowerCase() );

			input.checked = ! input.disabled && ! conflict;
			row.dataset.conflict = String( conflict );

			if ( input.checked ) {
				chosen.add( choice.value );
			}

			$( input ).on( 'change', function () {
				if ( input.checked ) {
					chosen.add( choice.value );
				} else {
					chosen.delete( choice.value );
				}

				updatePresetCount();
			} );

			const suffix = input.disabled
				? ' · ' + text.present
				: conflict
				? ' · ' + text.conflict
				: '';
			$( row ).append(
				input,
				createElement( 'span', '', choice.label ),
				createElement( 'code', '', choice.value + suffix )
			);
			$( presetList ).append( row );
		}

		updatePresetCount();
		filterPresets();
	}

	$host.find( '[data-choice-preset-all]' ).on( 'click.lformsChoices', function () {
		for ( const row of visiblePresetRows() ) {
			const input = $( row ).find( 'input' )[ 0 ];

			if ( ! input.disabled ) {
				input.checked = true;
				chosen.add( input.value );
			}
		}

		updatePresetCount();
	} );
	$host.find( '[data-choice-preset-none]' ).on( 'click.lformsChoices', function () {
		chosen.clear();
		$( presetList ).find( 'input' ).prop( 'checked', false );
		updatePresetCount();
	} );

	$host.find( '[data-choice-preset-add]' ).on( 'click.lformsChoices', function () {
		const selectedConflict = Array.from( presetList.children ).some( function ( row ) {
			return row.dataset.conflict === 'true' && $( row ).find( 'input' )[ 0 ].checked;
		} );

		if ( selectedConflict ) {
			$( presetFeedback ).text( text.conflictHelp );
			return;
		}

		const incoming = currentCatalogue().filter( function ( choice ) {
			return chosen.has( choice.value );
		} );
		const result = appendChoices( currentSettings().choices, incoming );

		if ( ! result.added.length ) {
			return;
		}

		if ( change( result.choices, currentSettings().defaults, 'preset', true ) ) {
			renderRows();
			presetDialog.close();
			notify( text.added );
		}
	} );
	const openPresets = $host.find( '[data-choice-presets]' )[ 0 ];
	openPresets.disabled = ! Object.keys( presets ).length;

	$( openPresets ).on( 'click.lformsChoices', function () {
		populatePresets();
		presetDialog.showModal();
	} );
	$host.find( '[data-choice-preset-close]' ).on( 'click.lformsChoices', function () {
		presetDialog.close();
	} );
	$( presetDialog ).on( 'close.lformsChoices', function () {
		openPresets.focus();
	} );
	$( category ).on( 'change.lformsChoices', populatePresets );
	$( search ).on( 'input.lformsChoices', filterPresets );

	// Delegation keeps the same handlers when accepted state replaces the rows.
	$( rows ).on( 'input.lformsChoices', function ( event ) {
		const input = event.target;
		const row = $( input ).closest( '[data-choice-row]' )[ 0 ];

		if ( ! row || $( input ).is( '[data-choice-default]' ) ) {
			return;
		}

		if ( $( input ).is( '[data-choice-value]' ) ) {
			row.dataset.autoValue = 'false';
		}

		// Automatic values belong only to new rows, until explicitly edited.
		if ( $( input ).is( '[data-choice-label]' ) && row.dataset.autoValue === 'true' ) {
			$( row ).find( '[data-choice-value]' )[ 0 ].value = input.value.trim();
		}

		commit( 'edit', input );
		updateOrder();
	} );
	$( rows ).on( 'change.lformsChoices', function ( event ) {
		if ( $( event.target ).is( '[data-choice-default]' ) ) {
			commit( 'defaults' );
		}
	} );
	$( rows ).on( 'keydown.lformsChoices', function ( event ) {
		const isHandle = $( event.target ).is( '[data-choice-handle]' );

		if (
			isHandle &&
			event.altKey &&
			( event.key === 'ArrowUp' || event.key === 'ArrowDown' )
		) {
			event.preventDefault();
			moveRow(
				$( event.target ).closest( '[data-choice-row]' )[ 0 ],
				event.key === 'ArrowUp' ? -1 : 1
			);
		}
	} );

	const sortable = new Sortable( rows, {
		handle: '[data-choice-handle]',
		draggable: '[data-choice-row]',
		ghostClass: 'logical-forms-choice-drop-placeholder',
		forceFallback: true,
		supportPointer: false,
		fallbackTolerance: 5,
		animation: 120,
		onStart: function () {
			host.dataset.choiceDragging = 'true';
		},
		onEnd: function () {
			host.dataset.choiceDragging = 'false';

			if ( commit( 'reorder' ) ) {
				updateOrder();
				notify( text.changed );
			}
		},
	} );

	renderRows();

	/**
	 * Release local handlers and close dialogs before the settings panel unmounts.
	 *
	 * @return {void}
	 */
	return function cleanup() {
		disposed = true;
		mediaFrame?.off();
		mediaFrame?.close();
		mediaFrame?.remove();
		sortable.destroy();
		// Unbind close handlers before closing a dialog in an unmounting panel.
		$host.find( '*' ).addBack().off( '.lformsChoices' );

		if ( presetDialog.open ) {
			presetDialog.close();
		}

		if ( editorDialog.open ) {
			editorDialog.close();
		}
	};
}
