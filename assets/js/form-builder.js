import Sortable from 'sortablejs';
import { mountChoices, choiceShape } from './_builder-choices.js';
import { effectiveChoiceSettings } from './_choice-source.js';
import { updateImageChoiceSettings } from './_choice-images.js';
import { updateFieldPreview } from './_builder-preview.js';
import { updateFieldTextLayout } from './_field-layout.js';
import { updateTemporalSettings } from './_temporal-preview.js';
import { conditionDependents, conditionOrder, emptyConditions } from './_conditions.js';
import {
	mountConditions,
	builderConditionSources,
} from './_conditions-editor.js';
import {
	emptyDocument,
	allRows,
	fieldParent,
	fieldOrder,
	groupRows,
	fieldRow,
	instanceLimit,
} from './_builder-state.js';

import {
	rowSpans,
	placeGrid,
	removeGridField,
	resizeField,
	resizeBounds,
} from './_builder-grid.js';

/**
 * Sortable owns activation, scrolling and drag cleanup. Our
 * adapter resolves four-sided row placement and commits the same pure operations
 * used by click and keyboard shortcuts. No intermediate DOM order is serialized.
 */
for ( const root of document.querySelectorAll( '[data-form-builder]' ) ) {
	if ( root.dataset.dragMounted === 'true' ) {
		continue;
	}

	const $ = window.jQuery;
	const $root = $( root );

	const {
		types,
		strings,
		form,
		endpoint,
		calculationEndpoint,
		nonce,
		settingsDefaults = {},
		rendered = {},
		choicePresets = {},
		choiceStrings = {},
		taxonomyChoices = {},
		conditionStrings = {},
		conditionOperators = {},
	} = window.logicalFormsBuilderConfig[ root.dataset.builderConfig ];
	const place = placeGrid;
	const removeField = removeGridField;
	let resizing = null;
	const board = root.querySelector( '[data-drag-board]' );
	const palette = root.querySelector( '[data-drag-palette]' );
	const indicator = root.querySelector( '[data-drag-indicator]' );
	const dragPreview = root.querySelector( '[data-drag-preview]' );
	const status = root.querySelector( '[data-drag-status]' );
	const fieldMessage = root.querySelector( '[data-builder-field-message]' );
	const fieldMessageText = fieldMessage.querySelector( 'p' );
	const scroller = root.querySelector( '[data-drag-scroller]' );
	document.documentElement.classList.add( 'logical-forms-builder-document' );

	/**
	 * Prepare a local draft with default settings and string field identities.
	 *
	 * @param {*} value Native value or configuration to process.
	 * @return {Object}
	 */
	const normalize = ( value ) => ( {
		...value,
		settings: { ...settingsDefaults, ...value.settings },
		fields: Object.fromEntries(
			Object.entries( value.fields ).map( ( [ id, field ] ) => [
				id,
				{
					...field,
					settings: {
						...types[ field.type ]?.settings,
						...field.settings,
					},
				},
			] )
		),
		layout: {
			groups: Object.fromEntries(
				Object.entries( value.layout.groups || {} ).map(
					( [ id, group ] ) => [
						id,
						{
							rows: group.rows.map( ( row ) => ( {
								...row,
								fields: row.fields.map( String ),
							} ) ),
						},
					]
				)
			),
			rows: value.layout.rows.map( ( row ) => ( {
				...row,
				fields: row.fields.map( String ),
			} ) ),
		},
	} );
	let state = normalize( form.definition );
	let savedDefinition = state;
	let version = form?.version;
	let saving = false;
	let savedNoticeTimer = null;
	let savedFieldIds = new Set( Object.keys( form?.definition.fields || {} ) );
	const removalApprovals = new Map();
	let pending = 0;
	let queue = Promise.resolve();
	const renderCache = new Map();

	// PHP markup stays in inert templates; field settings have one configuration copy.
	for ( const [ id, metadata ] of Object.entries( rendered ) ) {
		const field = form.definition.fields[ id ];
		const preview = root.querySelector(
			`[data-builder-field-preview="${ id }"]`
		);
		const settings = root.querySelector(
			`[data-builder-field-options="${ id }"]`
		);
		renderCache.set( id, {
			...metadata,
			field_id: Number( id ),
			field,
			preview: preview.innerHTML,
			options: settings.innerHTML,
			previewSettings: field.settings,
		} );
	}
	const fieldTokens = Object.fromEntries(
		Object.entries( rendered ).map( ( [ id, value ] ) => [
			id,
			value.token,
		] )
	);
	const revisions = new Map();
	let events = [];
	let builder;

	/**
	 * Copy native draft data without retaining mutable references.
	 *
	 * @param {*} value Native value or configuration to process.
	 * @return {*}
	 */
	const copy = ( value ) => JSON.parse( JSON.stringify( value ) );

	/**
	 * Copy the draft for transport, converting layout field references to numbers.
	 *
	 * @param {*} value Native value or configuration to process.
	 * @return {Object}
	 */
	const wire = ( value ) => ( {
		...copy( value ),
		layout: {
			groups: Object.fromEntries(
				Object.entries( value.layout.groups || {} ).map(
					( [ id, group ] ) => [
						id,
						{
							rows: group.rows.map( ( row ) => ( {
								...row,
								fields: row.fields.map( Number ),
							} ) ),
						},
					]
				)
			),
			rows: value.layout.rows.map( ( row ) => ( {
				...row,
				fields: row.fields.map( Number ),
			} ) ),
		},
	} );

	/**
	 * Dispatch the existing native extension event and retain cancellation semantics.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @param {Object} [detail] Event payload.
	 * @param {boolean} [cancelable] Whether subscribers may veto the native event.
	 * @return {boolean}
	 */
	const emit = ( name, detail = {}, cancelable = false ) =>
		root.dispatchEvent(
			new CustomEvent( 'logicalforms:' + name, {
				bubbles: true,
				cancelable,
				detail: { builder, formId: form?.id || null, ...detail },
			} )
		);
	let editingControl = null;
	let choicesCleanup = null;
	let conditionsCleanup = null;
	let calculationEditor = null;
	let nextConditionsCleanup = null;
	let errors = {};
	let settingsErrors = {};
	let selectedSubmit = false;
	let selectedPagination = false;
	const paginationDefaults = Object.fromEntries(
		Array.from(
			root
				.querySelector( '[data-builder-pagination-template]' )
				?.content.querySelectorAll( '[data-pagination-setting]' ) || []
		).map( ( control ) => [
			control.dataset.paginationSetting,
			control.type === 'checkbox' ? control.checked : control.value,
		] )
	);

	/**
	 * Derive page membership from Page Breaks and reviews in the draft.
	 *
	 * @param {Object} document Current or proposed builder draft.
	 * @return {Object} Field-ID to page-boundary ID map.
	 */
	function pageMembership( document ) {
		const result = {};
		let page = 0;
		let started = false;
		for ( const row of document.layout.rows ) {
			for ( const id of row.fields ) {
				const type = document.fields[ id ]?.type;
				if ( type === 'page_break' ) {
					page = Number( id );
					started = false;
				} else {
					if ( types[ type ]?.review_step && started )
						page = Number( id );
					started = true;
				}
				result[ id ] = page;
				if ( document.layout.groups?.[ id ] ) {
					for ( const child of fieldOrder( document, id ) )
						result[ child ] = page;
				}
			}
		}
		return result;
	}

	/**
	 * Read stable page IDs in draft order, including pages created by reviews.
	 *
	 * @param {Object} document Draft configuration.
	 * @param {Object} membership Derived page membership.
	 * @return {number[]} Page boundary IDs.
	 */
	function orderedPages( document, membership ) {
		const ids = document.layout.rows.flatMap( ( row ) => row.fields );
		return [ ...new Set( [ 0, ...ids.map( ( id ) => membership[ id ] ) ] ) ];
	}

	/**
	 * Offer only public answer fields within the selected review's draft range.
	 *
	 * @param {Object} field Selected review configuration.
	 * @return {void}
	 */
	function updateReviewExclusions( field ) {
		const control = options.querySelector( '[data-setting-control="review_excluded_fields"]' );
		if ( ! control ) return;
		let candidates = [];
		for ( const id of fieldOrder( state ) ) {
			if ( String( id ) === selectedKey ) break;
			const source = state.fields[ id ];
			const type = types[ source.type ];
			const parent = state.fields[ fieldParent( state, id ) ];
			if ( type?.review_step && field.settings.review_scope === 'since_previous' ) {
				candidates = [];
			} else if (
				type && ! type.display_only && ! type.sensitive && source.type !== 'hidden' &&
				! parent?.settings.disabled && ! source.settings.disabled &&
				( source.settings.visibility ?? 'visible' ) === 'visible'
			) {
				candidates.push( { value: String( id ), text: describe( id ) } );
			}
		}

		const excluded = field.settings.excluded_fields || [];
		const active = new Set( candidates.map( ( candidate ) => candidate.value ) );
		control.logicalFormsDormantExclusions = excluded.filter( ( id ) => ! active.has( id ) );
		if ( control.tomselect ) {
			control.tomselect.clear( true );
			control.tomselect.clearOptions();
			control.tomselect.addOptions( candidates );
			control.tomselect.setValue( excluded.filter( ( id ) => active.has( id ) ), true );
		} else {
			control.replaceChildren( ...candidates.map( ( { value, text } ) =>
				new Option( text, value, false, excluded.includes( value ) )
			) );
		}
	}

	/**
	 * Show choice controls for the active source and update the list after a taxonomy change.
	 *
	 * @param {Object} field Selected field configuration.
	 * @param {boolean} refresh Whether the taxonomy options need to be populated.
	 * @return {void}
	 */
	function updateTaxonomyChoiceSettings( field, refresh ) {
		const taxonomy = options.querySelector( '[data-setting-key="choice_taxonomy"]' );
		const control = options.querySelector( '[data-setting-key="choice_excluded_terms"]' );
		if ( ! taxonomy || ! control ) return;

		const dynamic = field.settings.choice_source === 'taxonomy';
		const manual = options.querySelector( '[data-choices-editor]' );
		if ( manual ) manual.hidden = dynamic;
		taxonomy.closest( '.logical-forms-settings-field' ).hidden = ! dynamic;
		control.closest( '.logical-forms-settings-field' ).hidden = ! dynamic || ! taxonomy.value;

		if ( ! refresh ) return;

		const terms = Object.hasOwn( taxonomyChoices, taxonomy.value ) ? taxonomyChoices[ taxonomy.value ] : [];
		const candidates = terms.map( ( { value, label } ) => ( { value, text: label } ) );
		const available = new Set( candidates.map( ( option ) => option.value ) );
		const selected = field.settings.choice_excluded_terms || [];
		control.logicalFormsDormantExclusions = selected.filter( ( id ) => ! available.has( id ) );
		if ( control.tomselect ) {
			control.tomselect.clear( true );
			control.tomselect.clearOptions();
			control.tomselect.addOptions( candidates );
			control.tomselect.setValue( selected.filter( ( id ) => available.has( id ) ), true );
		} else {
			control.replaceChildren( ...candidates.map( ( { value, text } ) =>
				new Option( text, value, false, selected.includes( value ) )
			) );
		}
	}

	/**
	 * Describe draft dependencies for the rule picker and validation.
	 *
	 * @param {Object} document Current or proposed builder draft.
	 * @param {Object} membership Field-ID to page-boundary ID map.
	 * @return {Object} ID-keyed field manifest.
	 */
	function conditionGraph( document, membership ) {
		return Object.fromEntries(
			Object.entries( document.fields ).map( ( [ id, field ] ) => {
				const internal = field.settings.visibility === 'internal';
				return [
					id,
					{
						page_id: internal || Number( id ) === membership[ id ] ? 0 : membership[ id ],
						logic: internal ? emptyConditions() : field.conditional_logic || emptyConditions(),
						group_id: internal ? null : fieldParent( document, id ),
					},
				];
			} )
		);
	}

	const buttonKeys = [
		'submit_label',
		'processing_label',
		'button_alignment',
		'button_class',
		'button_span',
		'submit_button_logic',
	];

	/**
	 * Project only the form-owned submit-button settings from a draft.
	 *
	 * @param {Object} document Current form draft.
	 * @return {Object}
	 */
	const buttonSettings = ( document ) =>
		Object.fromEntries(
			buttonKeys.map( ( key ) => [ key, document.settings?.[ key ] ] )
		);
	const title = root.querySelector( '[data-builder-title]' );
	const saveButton = root.querySelector( '[data-builder-save]' );
	const notice = root.querySelector( '[data-builder-notice]' );
	const noticeText = notice.querySelector( 'p' );
	const options = root.querySelector( '[data-builder-options]' );
	const addTab = root.querySelector( '[data-builder-add-tab]' );
	const optionsTab = root.querySelector( '[data-builder-options-tab]' );

	/**
	 * Serialize the current editable values for dirty-state comparison.
	 *
	 * @return {string}
	 */
	const snapshot = () =>
		JSON.stringify( { title: title?.value || '', definition: state } );
	let savedSnapshot = snapshot();

	/**
	 * Compare the current draft against the last saved state.
	 *
	 * @return {boolean}
	 */
	const dirty = () => snapshot() !== savedSnapshot;

	/**
	 * Refresh busy flags, save availability and the saved-state label.
	 *
	 * @return {void}
	 */
	const updateSaveState = () => {
		const unsaved = dirty();

		if ( unsaved && savedNoticeTimer ) {
			clearTimeout( savedNoticeTimer );
			savedNoticeTimer = null;
		}
		root.dataset.builderBusy = String(
			saving || !! resizing || pending > 0
		);
		palette.setAttribute( 'aria-busy', String( pending > 0 ) );
		saveButton.disabled = saving || resizing || pending > 0;
		saveButton.setAttribute( 'aria-busy', String( saving ) );
		$( saveButton )
			.find( '[data-builder-save-spinner]' )
			.prop( 'hidden', ! saving );
		$( saveButton )
			.find( '[data-builder-save-label]' )
			.text( saving ? strings.saving : strings.save );
		$root
			.find( '[data-builder-save-state]' )
			.prop( 'hidden', saving || ( ! unsaved && ! savedNoticeTimer ) )
			.attr( 'data-save-state', unsaved ? 'unsaved' : 'saved' )
			.text( unsaved ? strings.unsaved : strings.changesSaved );
	};

	/**
	 * Switch between the palette and options for the selected component.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @return {void}
	 */
	const showPanel = ( name ) => {
		const editing =
			name === 'options' &&
			( !! state.fields[ selectedKey ] ||
				selectedSubmit ||
				selectedPagination );
		$root.find( '[data-builder-add-panel]' ).prop( 'hidden', editing );
		$root
			.find( '[data-builder-options-panel]' )
			.prop( 'hidden', ! editing );
		$( addTab ).attr( 'aria-selected', String( ! editing ) );
		$( optionsTab ).attr( 'aria-selected', String( editing ) );
	};

	/**
	 * Restore one open settings group, including extension groups in PHP order.
	 * Server feedback takes precedence over the previously selected group. Nested
	 * component disclosures are independent and are deliberately excluded here.
	 *
	 * @return {void}
	 */
	function mountSettingsGroups() {
		const groups = Array.from(
			options.querySelectorAll( 'details[data-setting-group]' )
		);
		const invalidGroup = groups.find( ( section ) =>
			section.querySelector( '[aria-invalid=true]' )
		);
		if ( invalidGroup ) {
			openSettingsGroup = invalidGroup.dataset.settingGroup;
		} else if (
			openSettingsGroup &&
			! groups.some(
				( section ) =>
					section.dataset.settingGroup === openSettingsGroup
			)
		) {
			openSettingsGroup =
				groups.find(
					( section ) => section.dataset.settingGroup === 'general'
				)?.dataset.settingGroup ||
				groups[ 0 ]?.dataset.settingGroup ||
				null;
		}
		for ( const section of groups ) {
			section.open = section.dataset.settingGroup === openSettingsGroup;
			section.addEventListener( 'toggle', () => {
				// Native toggle events may arrive after a different group has opened.
				if ( section.open ) {
					openSettingsGroup = section.dataset.settingGroup;
					for ( const sibling of groups ) {
						if ( sibling !== section ) sibling.open = false;
					}
				} else if (
					openSettingsGroup === section.dataset.settingGroup
				) {
					openSettingsGroup = null;
				}
			} );
		}
	}

	/**
	 * Unmount prior option widgets and render the selected field or submit settings.
	 *
	 * @return {void}
	 */
	function renderOptions() {
		const previousGroups = options.querySelectorAll(
			'details[data-setting-group]'
		);
		if ( previousGroups.length ) {
			openSettingsGroup =
				Array.from( previousGroups ).find( ( section ) => section.open )
					?.dataset.settingGroup || null;
		}
		editingControl = null;
		choicesCleanup?.();
		choicesCleanup = null;
		conditionsCleanup?.();
		conditionsCleanup = null;
		calculationEditor?.destroy();
		calculationEditor = null;
		nextConditionsCleanup?.();
		nextConditionsCleanup = null;
		emit( 'options.unmount', { element: options } );
		options.replaceChildren();
		const field = state.fields[ selectedKey ];
		optionsTab.textContent = selectedSubmit
			? strings.buttonOptions
			: strings.fieldOptions;
		optionsTab.disabled =
			! field && ! selectedSubmit && ! selectedPagination;

		if ( selectedPagination ) {
			optionsTab.textContent = strings.pagination;
			root.querySelector( '[data-builder-field-heading]' ).textContent =
				strings.pagination;
			options.append(
				root
					.querySelector( '[data-builder-pagination-template]' )
					.content.cloneNode( true )
			);
			const values = {
				...paginationDefaults,
				...state.settings.pagination,
			};
			for ( const control of options.querySelectorAll(
				'[data-pagination-setting]'
			) ) {
				const value = values[ control.dataset.paginationSetting ];
				if ( control.type === 'checkbox' ) control.checked = value;
				else control.value = value;
			}
			emit( 'options.rendered', {
				component: 'pagination',
				settings: copy( values ),
				element: options,
			} );
			return;
		}

		if ( selectedSubmit ) {
			root.querySelector( '[data-builder-field-heading]' ).textContent =
				strings.submitButton;
			options.append(
				root
					.querySelector( '[data-builder-submit-template]' )
					.content.cloneNode( true )
			);

			for ( const control of options.querySelectorAll(
				'[data-button-setting]'
			) ) {
				const key = control.dataset.buttonSetting;
				control.value = state.settings[ key ];

				if ( settingsErrors[ key ] ) {
					const error = element(
						'p',
						'logical-forms-builder-option-error',
						settingsErrors[ key ]
					);
					error.id = control.id + '-error';
					control.setAttribute( 'aria-invalid', 'true' );
					control.setAttribute( 'aria-describedby', error.id );
					control.closest( '.logical-forms-settings-field' ).append( error );
				}
			}
			conditionsCleanup = mountConditions(
				options.querySelector( '[data-condition-target="submit"]' ),
				{
					fieldId: 0,
					targetLabel: () => strings.submitButton,
					getGroup: () => copy( state.settings.submit_button_logic ),
					sources: () => builderConditionSources( state, types, renderCache, taxonomyChoices ),
					operators: conditionOperators,
					text: conditionStrings,
					error: settingsErrors.submit_button_logic,
					change( group ) {
						const next = normalize( copy( state ) );
						next.settings.submit_button_logic = copy( group );
						if ( ! remember( next, 'settings' ) ) return false;
						render( false );
						return true;
					},
				}
			);
			emit( 'options.rendered', {
				component: 'submit',
				settings: copy( buttonSettings( state ) ),
				element: options,
			} );
			return;
		}

		if ( ! field ) {
			showPanel( 'add' );
			return;
		}
		const heading = root.querySelector( '[data-builder-field-heading]' );
		const headingIcon = element(
			'span',
			'logical-forms-icon ' + ( types[ field.type ]?.icon || '' )
		);
		headingIcon.setAttribute( 'aria-hidden', 'true' );
		heading.replaceChildren(
			headingIcon,
			element(
				'span',
				'',
				`${
					types[ field.type ]?.label || field.type
				} · #${ selectedKey }`
			)
		);
		const template = document.createElement( 'template' );

		template.innerHTML = renderCache.get( selectedKey )?.options || '';

		if (
			! template.content.childElementCount ||
			! types[ field.type ]?.editable
		) {
			options.append(
				element(
					'p',
					'',
					types[ field.type ] ? strings.editorMissing : field.type === 'repeater' ? strings.missingRepeater : strings.missing
				)
			);
			if ( field.type === 'repeater' ) {
				const label = element( 'label', '', strings.disableField );
				const toggle = element( 'input' );
				toggle.type = 'checkbox';
				toggle.dataset.settingKey = 'disabled';
				toggle.checked = field.settings.disabled === true;
				label.prepend( toggle, ' ' );
				options.append( label );
			}
			return;
		}

		const fragment = template.content.cloneNode( true );

		for ( const node of fragment.querySelectorAll( '*' ) ) {
			for ( const attr of [
				'id',
				'for',
				'aria-describedby',
				'aria-labelledby',
				'aria-controls',
				'name',
				'data-field-key',
			] ) {
				if ( node.hasAttribute( attr ) ) {
					node.setAttribute(
						attr,
						node
							.getAttribute( attr )
							.replaceAll( 'selected', selectedKey )
					);
				}
			}
		}

		for ( const control of fragment.querySelectorAll(
			'[data-setting-key]'
		) ) {
			const value = field.settings[ control.dataset.settingKey ];
			window.logicalFormsSettingControls.write( control, value );
			const message =
				errors[ selectedKey ]?.settings?.[ control.dataset.settingKey ];

			if ( message ) {
				const feedback = control.closest( '.logical-forms-calculation-formula' )
					?.querySelector( '[data-calculation-feedback]' );
				const error = feedback || element(
					'p',
					'logical-forms-builder-option-error',
					message
				);
				error.id = control.id + '-error';
				control.setAttribute( 'aria-invalid', 'true' );
				control.setAttribute(
					'aria-describedby',
					[
						control.getAttribute( 'aria-describedby' ) || '',
						error.id,
					]
						.join( ' ' )
						.trim()
				);
				if ( feedback ) {
					feedback.querySelector( 'p' ).textContent = message;
				} else {
					control.closest( '.logical-forms-settings-field' ).append( error );
				}
			}
		}
		for ( const row of fragment.querySelectorAll( '[data-locked-option]' ) ) {
			const enabled = field.settings[ row.dataset.lockedOption ] === true;
			const badge = row.querySelector( '[data-locked-option-badge]' );
			const status = row.querySelector( '[data-locked-option-status]' );
			row.querySelector( 'label > span' ).append( badge, status );
			row.querySelector( 'input[type="checkbox"]' ).checked = enabled;
			status.hidden = ! enabled;
		}
		const savedCalculation = fragment.querySelector( '.logical-forms-calculation-editor [data-locked-option-saved]' );
		if ( savedCalculation ) {
			savedCalculation.hidden = ! ( field.settings.calculation_enabled || field.settings.formula );
		}
		options.append( fragment );
		updateReviewExclusions( field );
		updateTaxonomyChoiceSettings( field, true );
		updateTemporalSettings( options, field );
		updateImageChoiceSettings( options, field );
		updatePrefillSettings( field );
		if ( options.querySelector( '[data-calculation-editor]' ) ) {
			calculationEditor = window.logicalFormsCalculationEditor?.mount( options, {
				sources: calculationSources(),
				validate: validateCalculation,
				strings: { ...conditionStrings, ...strings },
			} );
			calculationEditor?.update( field.settings.calculation_enabled === true );
		}
		updateLabelHint( field );

		mountSettingsGroups();
		window.logicalFormsSettingControls.mount( options );
		const choicesHost = options.querySelector( '[data-choices-editor]' );

		if ( choicesHost && Array.isArray( field.settings.choices ) ) {
			choicesCleanup = mountChoices( choicesHost, {
				fieldId: Number( selectedKey ),
				getSettings: () => copy( state.fields[ selectedKey ].settings ),
				presets: choicePresets,
				text: choiceStrings,
				multiple: types[ field.type ]?.value_type === 'string_list',

				/**
				 * Synchronize one setting edit and publish the existing change event.
				 *
				 * @param {Array<Object>} choices Proposed choice rows.
				 * @param {Array<string>} defaults Proposed selected values.
				 * @param {string} operation Existing operation name.
				 * @param {boolean} record Whether to create a history entry.
				 * @return {void}
				 */
				change: ( choices, defaults, operation, record ) =>
					setChoices(
						selectedKey,
						choices,
						defaults,
						'settings',
						operation,
						record,
						false
					),
			} );
		}
		const conditionsHost = options.querySelector(
			'[data-condition-target="field"]'
		);
		if ( conditionsHost ) {
			conditionsHost.hidden = field.settings.visibility === 'internal';
		}

		if ( conditionsHost ) {
			conditionsCleanup = mountConditions( conditionsHost, {
				fieldId: Number( selectedKey ),
				targetLabel: field.type === 'page_break' ? null : () => describe( selectedKey ),
				section: field.type === 'section',
				getGroup: () =>
					copy(
						state.fields[ selectedKey ].conditional_logic ||
							emptyConditions()
					),
				sources: () => {
					const sources = builderConditionSources(
						state,
						types,
						renderCache,
						taxonomyChoices,
						selectedKey
					);
					const membership = pageMembership( state );
					const graph = conditionGraph( state, membership );
					for ( const id of conditionDependents( graph, selectedKey ) ) {
						if ( sources[ id ] ) {
							sources[ id ].disabledReason =
								graph[ id ].group_id === selectedKey
									? conditionStrings.childNote
									: conditionStrings.cycleNote;
						}
					}
					if ( field.type !== 'page_break' ) return sources;
					const order = orderedPages( state, membership );
					return Object.fromEntries(
						Object.entries( sources ).filter(
							( [ id ] ) =>
								order.indexOf( membership[ id ] ) <
								order.indexOf( Number( selectedKey ) )
						)
					);
				},
				operators: conditionOperators,
				text: conditionStrings,
				change: ( group, reportCycle ) =>
					setConditionalLogic( selectedKey, group, 'settings', reportCycle ),
			} );
		}
		if ( field.type === 'page_break' )
			mountNextConditions( Number( selectedKey ) );

		emit( 'options.rendered', {
			fieldId: Number( selectedKey ),
			field: copy( field ),
			element: options,
		} );

		if ( errors[ selectedKey ]?.message ) {
			options.prepend(
				element(
					'p',
					'logical-forms-builder-option-error',
					errors[ selectedKey ].message
				)
			);
		}
	}

	/**
	 * Bind the shared rule modal to the Next button before one Page Break.
	 *
	 * @param {number} pageId Page Break identity.
	 * @return {void}
	 */
	function mountNextConditions( pageId ) {
		const host = options.querySelector( '[data-condition-target="next"]' );
		if ( ! host ) return;
		const getGroup = () =>
			copy( state.fields[ pageId ].settings.next_button_logic );
		nextConditionsCleanup = mountConditions( host, {
			fieldId: pageId,
			getGroup,
			sources() {
				const sources = builderConditionSources(
					state,
					types,
					renderCache,
					taxonomyChoices
				);
				const membership = pageMembership( state );
				const order = orderedPages( state, membership );
				return Object.fromEntries(
					Object.entries( sources ).filter(
						( [ id ] ) =>
							order.indexOf( membership[ id ] ) <
							order.indexOf( pageId )
					)
				);
			},
			operators: conditionOperators,
			text: conditionStrings,
			change( group ) {
				const next = normalize( copy( state ) );
				next.fields[ pageId ].settings.next_button_logic = group;
				if ( ! remember( next, 'settings' ) ) return false;
				const control = options.querySelector(
					'[data-setting-key="next_button_logic"]'
				);
				control.value = JSON.stringify( group );
				render( false );
				const pages = orderedPages( state, pageMembership( state ) );
				emit( 'next_button_logic.updated', {
					fieldId: pageId,
					pageId: pages[ pages.indexOf( pageId ) - 1 ],
					group: copy( group ),
				} );
				return true;
			},
		} );
	}

	let openSettingsGroup = 'general';
	let history = [];
	let rowSortables = [];
	let drag = null;
	let ignoreClickUntil = 0;
	let selectedKey = null;
	let sequence = 0;
	let nextDemoId =
		Math.max(
			0,
			...Object.keys( state.fields )
				.map( Number )
				.filter( Number.isFinite )
		) + 1;
	let feedbackTimer;
	const issued = new Set( [
		...Object.keys( state.fields ),
		...state.layout.rows.map( ( row ) => row.id ),
	] );

	/**
	 * Allocate a local identity without reusing an issued field or row key.
	 *
	 * @param {string} prefix Local identity prefix.
	 * @return {string}
	 */
	const identify = ( prefix ) => {
		if ( prefix === 'f' ) {
			return String( nextDemoId++ );
		}

		let key;
		do {
			key =
				prefix +
				'_' +
				Array.from(
					crypto.getRandomValues( new Uint32Array( 2 ) ),
					( n ) => n.toString( 36 )
				).join( '' ) +
				( ++sequence ).toString( 36 );
		} while ( issued.has( key ) );
		issued.add( key );
		return key;
	};

	/**
	 * Update builder feedback and optionally show its timed visible notice.
	 *
	 * @param {string} text Plain text feedback or content.
	 * @param {boolean} [visible] Whether feedback is shown temporarily.
	 * @return {void}
	 */
	const announce = ( text, visible = false ) => {
		clearTimeout( feedbackTimer );
		status.textContent = text;
		status.classList.toggle( 'is-visible', visible );

		if ( visible ) {
			feedbackTimer = setTimeout(
				() => status.classList.remove( 'is-visible' ),
				4500
			);
		}
	};

	/**
	 * Keep field-operation feedback visible beside the palette and options.
	 *
	 * @param {string} text Translated operation explanation.
	 * @param {boolean} [error] Whether the operation was rejected.
	 * @return {void}
	 */
	function showFieldMessage( text, error = false ) {
		fieldMessageText.textContent = text;
		fieldMessage.hidden = ! text;
		fieldMessage.classList.toggle( 'logical-forms-notice--error', error );
		fieldMessage.classList.toggle( 'logical-forms-notice--info', ! error );
		fieldMessage.setAttribute( 'role', error ? 'alert' : 'status' );
		if ( text ) fieldMessage.scrollIntoView( { block: 'nearest' } );
	}

	/**
	 * Explain a shared type limit before allocating IDs or changing local history.
	 *
	 * @param {Object} document Candidate draft.
	 * @param {string[]} [additions] Types about to be added or copied.
	 * @return {string} Limit message, or empty when the operation is allowed.
	 */
	function checkInstanceLimit( document, additions = [] ) {
		const exceeded = instanceLimit( document, types, additions );
		if ( ! exceeded ) return '';
		const label = types[ exceeded.type ].label;
		const message =
			exceeded.maximum === 1
				? strings.instanceLimitOne.replace( '%s', label )
				: strings.instanceLimitMany
						.replace( '%1$d', String( exceeded.maximum ) )
						.replace( '%2$s', label );
		showFieldMessage( message, true );
		const card = board.querySelector(
			`[data-drag-key="${ exceeded.fieldId }"]`
		);
		if ( card ) {
			card.classList.add( 'is-limit-highlight' );
			card.scrollIntoView( { block: 'nearest' } );
			setTimeout(
				() => card.classList.remove( 'is-limit-highlight' ),
				4500
			);
		}
		return message;
	}

	/**
	 * Describe field additions, removals, updates, moves and width changes.
	 *
	 * @param {Object} previous Previous accepted draft.
	 * @param {Object} next Proposed next draft.
	 * @return {Array}
	 */
	const changes = ( previous, next ) => {
		const output = [];

		/**
		 * Read one field’s current row width for transition comparison.
		 *
		 * @param {Object} document Current form draft.
		 * @param {string|number} id Field identity.
		 * @return {number|null}
		 */
		const spanOf = ( document, id ) => {
			const row = fieldRow( document, id );
			return row ? rowSpans( row )[ id ] : null;
		};

		/**
		 * Locate a field’s row and column within a draft.
		 *
		 * @param {Object} document Current form draft.
		 * @param {string|number} id Field identity.
		 * @return {Object|undefined}
		 */
		const position = ( document, id ) =>
			allRows( document )
				.flatMap( ( row, index ) =>
					row.fields.map( ( key, column ) => ( {
						key,
						row: row.id,
						index,
						column,
						groupId: fieldParent( document, key ),
						order: fieldOrder( document ).indexOf( key ),
					} ) )
				)
				.find( ( item ) => item.key === id );

		for ( const id of new Set( [
			...Object.keys( previous.fields ),
			...Object.keys( next.fields ),
		] ) ) {
			const before = previous.fields[ id ];
			const after = next.fields[ id ];
			const data = {
				fieldId: Number( id ),
				field: copy( after || before ),
				previous: before ? copy( before ) : null,
				groupId: fieldParent( after ? next : previous, id ),
			};

			if ( ! before ) {
				output.push( [ 'added', data ] );
			} else if ( ! after ) {
				output.push( [ 'removed', data ] );
			} else {
				if ( spanOf( previous, id ) !== spanOf( next, id ) ) {
					output.push( [
						'resized',
						{
							...data,
							previousSpan: spanOf( previous, id ),
							span: spanOf( next, id ),
						},
					] );
				}

				if ( JSON.stringify( before ) !== JSON.stringify( after ) ) {
					output.push( [ 'updated', data ] );
				}

				if (
					JSON.stringify( position( previous, id ) ) !==
					JSON.stringify( position( next, id ) )
				) {
					output.push( [
						'moved',
						{
							...data,
							from: position( previous, id ),
							to: position( next, id ),
						},
					] );
				}
			}
		}

		return output;
	};

	/**
	 * Run cancelable hooks before accepting a draft and recording its history/events.
	 *
	 * @param {Object} next Proposed next draft.
	 * @param {Object|string} [source] Operation source or drag source.
	 * @param {boolean} [record] Whether to create a history entry.
	 * @param {string} [choiceOperation] Existing choice operation name.
	 * @param {Function} [reportCycle] Report a circular dependency inside the rule dialog.
	 * @return {boolean}
	 */
	const remember = (
		next,
		source = 'user',
		record = true,
		choiceOperation = 'replace',
		reportCycle
	) => {
		showFieldMessage( '' );
		if ( checkInstanceLimit( next ) ) return false;
		// Containers are dependencies even though display-only fields are not rule sources.
		const membership = pageMembership( next );
		const pageOrder = orderedPages( next, membership );
		for ( const [ id, field ] of Object.entries( next.fields ) ) {
			if ( ! types[ field.type ] && savedDefinition.fields[ id ] ) {
				const parent = fieldParent( savedDefinition, id );
				const savedSpan = rowSpans( fieldRow( savedDefinition, id ) )[ id ];
				const savedChildren = fieldOrder( savedDefinition, id );

				if (
					fieldParent( next, id ) !== parent ||
					fieldOrder( next, id ).some( ( child ) => ! savedChildren.includes( child ) ) ||
					( savedSpan === 12 && rowSpans( fieldRow( next, id ) )[ id ] !== 12 )
				) {
					showFieldMessage( strings.missingPlacement, true );
					return false;
				}
			}

			if ( types[ field.type ]?.review_step && fieldParent( next, id ) !== null ) {
				showFieldMessage( strings.reviewPlacement, true );
				return false;
			}

			if ( field.type === 'captcha' ) {
				const parent = fieldParent( next, id );
				const pageId = membership[ id ];
				if (
					Number( pageId ) !== pageOrder[ pageOrder.length - 1 ] ||
					field.conditional_logic?.enabled ||
					next.fields[ pageId ]?.conditional_logic?.enabled ||
					( parent !== null &&
						next.fields[ parent ]?.conditional_logic?.enabled )
				) {
					showFieldMessage( strings.captchaPlacement, true );
					return false;
				}
			}
			if (
				field.type === 'page_break' &&
				fieldParent( next, id ) !== null
			) {
				announce( strings.pageBreakOutside, true );
				return false;
			}
			if (
				field.type === 'page_break' &&
				field.conditional_logic?.enabled &&
				field.conditional_logic.rules.some(
					( rule ) =>
						membership[ rule.field ] !== undefined &&
						pageOrder.indexOf( membership[ rule.field ] ) >=
							pageOrder.indexOf( Number( id ) )
				)
			) {
				announce( strings.pageEarlierSource, true );
				return false;
			}
		}
		const navigationGroups = [
			...Object.entries( next.fields )
				.filter( ( [ , field ] ) => field.type === 'page_break' )
				.map( ( [ id, field ] ) => [
					Number( id ),
					field.settings.next_button_logic,
				] ),
		];
		for ( const [ pageId, group ] of navigationGroups ) {
			if (
				group?.enabled &&
				group.rules.some(
					( rule ) =>
						membership[ rule.field ] !== undefined &&
						pageOrder.indexOf( membership[ rule.field ] ) >=
							pageOrder.indexOf( pageId )
				)
			) {
				announce( strings.nextEarlierSource, true );
				return false;
			}
		}
		try {
			conditionOrder( conditionGraph( next, membership ) );
		} catch ( error ) {
			if ( reportCycle ) {
				reportCycle( conditionStrings.circular );
			} else {
				announce( error.message, true );
			}
			return false;
		}
		const removedGroups = Object.keys( state.layout.groups || {} )
			.filter( ( id ) => ! next.fields[ id ] )
			.map( ( id ) => ( {
				groupId: Number( id ),
				fieldIds: [ id, ...fieldOrder( state, id ) ].map( Number ),
				source,
			} ) );
		for ( const data of removedGroups ) {
			if ( ! emit( 'group.before_remove', data, true ) ) return false;
		}
		const difference = changes( state, next );
		const previousButton = buttonSettings( state );
		const nextButton = buttonSettings( next );
		const buttonChanged =
			JSON.stringify( previousButton ) !== JSON.stringify( nextButton );

		if (
			buttonChanged &&
			! emit(
				'submit.before_update',
				{
					previous: copy( previousButton ),
					settings: copy( nextButton ),
					source,
				},
				true
			)
		) {
			return false;
		}

		for ( const [ action, data ] of difference ) {
			if (
				! emit(
					'field.before_' +
						{
							added: 'add',
							removed: 'remove',
							updated: 'update',
							moved: 'move',
							resized: 'resize',
						}[ action ],
					{ ...data, source },
					true
				)
			) {
				return false;
			}
		}

		const choiceChanges = difference.filter(
			( [ action, data ] ) =>
				action === 'updated' &&
				JSON.stringify( [
					data.previous.settings.choices,
					data.previous.settings.defaults,
				] ) !==
					JSON.stringify( [
						data.field.settings.choices,
						data.field.settings.defaults,
					] )
		);
		const conditionChanges = difference.filter(
			( [ action, data ] ) =>
				action === 'updated' &&
				JSON.stringify( data.previous.conditional_logic ) !==
					JSON.stringify( data.field.conditional_logic )
		);

		for ( const [ , data ] of conditionChanges ) {
			if (
				! emit(
					'conditions.before_change',
					{
						...data,
						source,
						previous: data.previous.conditional_logic,
						group: data.field.conditional_logic,
					},
					true
				)
			)
				return false;
		}

		for ( const [ , data ] of choiceChanges ) {
			if (
				! emit(
					'choices.before_change',
					{ ...data, source, operation: choiceOperation },
					true
				)
			) {
				return false;
			}
		}

		if ( record ) {
			history.push( state );

			if ( history.length > 30 ) {
				history.shift();
			}
		}
		state = next;
		for ( const data of removedGroups )
			events.push( [ 'group.removed', data ] );
		for ( const [ , data ] of conditionChanges ) {
			events.push( [
				'conditions.changed',
				{
					...data,
					source,
					previous: data.previous.conditional_logic,
					group: data.field.conditional_logic,
				},
			] );
		}

		for ( const id of removalApprovals.keys() ) {
			if ( state.fields[ id ] ) {
				removalApprovals.delete( id );
			}
		}

		if ( buttonChanged ) {
			events.push( [
				'submit.updated',
				{
					previous: copy( previousButton ),
					settings: copy( nextButton ),
					source,
				},
			] );
		}
		events.push(
			...difference.map( ( [ action, data ] ) => [
				'field.' + action,
				{ ...data, source },
			] )
		);
		events.push(
			...choiceChanges.map( ( [ , data ] ) => [
				'choices.changed',
				{ ...data, source, operation: choiceOperation },
			] )
		);
		updateSaveState();
		return true;
	};

	/**
	 * Accept a valid choice/default draft through the shared history and hook path.
	 *
	 * @param {string|number} id Field identity.
	 * @param {Array<Object>} choices Proposed choice rows.
	 * @param {Array<string>} defaults Proposed selected values.
	 * @param {Object|string} [source] Operation source or drag source.
	 * @param {string} [operation] Existing operation name.
	 * @param {boolean} [record] Whether to create a history entry.
	 * @param {boolean} [optionsUpdate] Whether to rebuild the options panel.
	 * @return {boolean}
	 */
	const setChoices = (
		id,
		choices,
		defaults,
		source = 'api',
		operation = 'replace',
		record = true,
		optionsUpdate = true
	) => {
		id = String( id );

		if (
			saving ||
			resizing ||
			! state.fields[ id ] ||
			! Array.isArray( state.fields[ id ].settings.choices ) ||
			! choiceShape(
				choices,
				defaults,
				types[ state.fields[ id ].type ]?.value_type ===
					'string_list' &&
					( state.fields[ id ].type !== 'image_choices' ||
						state.fields[ id ].settings.selection_mode !==
							'single' )
			)
		) {
			return false;
		}

		const next = normalize( state );
		next.fields[ id ] = {
			...state.fields[ id ],
			settings: {
				...state.fields[ id ].settings,
				choices: copy( choices ),
				defaults: copy( defaults ),
			},
		};

		if ( ! remember( next, source, record, operation ) ) {
			return false;
		}
		delete errors[ id ];
		notice.hidden = true;
		render( optionsUpdate );
		return true;
	};

	/**
	 * Create an element with classes and optional plain text content.
	 *
	 * @param {string} tag Trusted element name.
	 * @param {string} className CSS classes.
	 * @param {string} text Plain text feedback or content.
	 * @return {HTMLElement}
	 */
	const element = ( tag, className, text ) => {
		const node = document.createElement( tag );
		node.className = className;

		if ( text !== undefined ) {
			node.textContent = text;
		}

		return node;
	};

	/**
	 * Create a decorative icon using the shared CSS class contract.
	 *
	 * @param {string} name Existing event, setting or panel name.
	 * @return {HTMLElement}
	 */
	const icon = ( name ) => {
		const node = element(
			'span',
			'logical-forms-icon logical-forms-icon-' + name
		);
		node.setAttribute( 'aria-hidden', 'true' );
		return node;
	};

	/**
	 * Read the configured label used in builder controls and feedback.
	 *
	 * @param {string|number} key Field or setting identity.
	 * @return {string}
	 */
	const describe = ( key ) => {
		const field = state.fields[ key ];
		return (
			field.settings.admin_label?.trim() ||
			field.settings.label?.trim() ||
			`${ types[ field.type ]?.label || field.type } #${ key }`
		);
	};

	/**
	 * Offer label guidance without making an empty label a validation failure.
	 * PHP owns the hint markup; local edits only update its visibility.
	 *
	 * @param {Object} field Current configured field.
	 * @return {void}
	 */
	function updateLabelHint( field ) {
		const visible =
			! field.settings.visibility ||
			field.settings.visibility === 'visible';
		window
			.jQuery( options )
			.find( '[data-empty-label-hint]' )
			.prop( 'hidden', ! visible || !! field.settings.label?.trim() );
	}

	/**
	 * Show only the active PHP-rendered population controls; keep dormant values.
	 * No visitor lookup or server refresh belongs to the builder draft.
	 *
	 * @param {Object} field Current configured field.
	 * @return {void}
	 */
	function updatePrefillSettings( field ) {
		const source = field.settings.prefill_source || 'none';
		window
			.jQuery( options )
			.find( '[data-prefill-setting]' )
			.each( function () {
				const key = this.dataset.prefillSetting;
				const show =
					key === 'prefill_source' ||
					( key === 'prefill_parameter'
						? source === 'parameter'
						: source === 'current_user' );
				this.hidden =
					field.settings.visibility === 'internal' || ! show;
			} );
	}

	/**
	 * List eligible Number sources in the draft's display order.
	 *
	 * @return {Array} Source IDs and labels.
	 */
	function calculationSources() {
		const membership = pageMembership( state );
		const order = fieldOrder( state );
		const pages = orderedPages( state, membership );
		const position = pages.indexOf( membership[ selectedKey ] );
		const sources = [];
		const targetParent = fieldParent( state, selectedKey );
		const targetRepeater = state.fields[ targetParent ]?.type === 'repeater' ? targetParent : null;

		for ( const id of order ) {
			const source = state.fields[ id ];
			const parent = fieldParent( state, id );
			const repeater = state.fields[ parent ]?.type === 'repeater' ? parent : null;

			if ( Number( id ) !== Number( selectedKey ) && source.type === 'number' &&
				source.settings.visibility !== 'internal' &&
				( targetRepeater === null || repeater === null || targetRepeater === repeater ) &&
				pages.indexOf( membership[ id ] ) <= position
			) {
				let label = source.settings.label || types.number.label;

				if ( repeater !== null && targetRepeater === null ) {
					label += ' — ' + strings.calculationSumRows;
				}

				sources.push( { id, label } );
			}
		}

		return sources;
	}

	/**
	 * Check the selected formula and its direct references in the current draft.
	 *
	 * @param {AbortSignal} signal Cancel when the draft changes or the editor closes.
	 * @return {Promise<void>}
	 */
	async function validateCalculation( signal ) {
		const id = Number( selectedKey );
		const response = await fetch( calculationEndpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce,
			},
			body: JSON.stringify( { version, field_id: id, definition: wire( state ) } ),
			signal,
		} );
		const result = await response.json();

		if ( ! response.ok || result.valid !== true ) {
			const field = result.data?.fields?.[ id ];
			throw new Error(
				field?.settings?.formula || result.message || strings.calculationFailed
			);
		}
	}

	/**
	 * Select a field and optionally open its settings without changing saved data.
	 *
	 * @param {string|number} key Field or setting identity.
	 * @param {boolean} [open] Whether to open the selected options.
	 * @return {void}
	 */
	const select = ( key, open = true ) => {
		const wasSubmit = selectedSubmit || selectedPagination;
		selectedSubmit = false;
		selectedPagination = false;
		selectedKey = state.fields[ key ] ? key : null;

		if ( open || wasSubmit ) {
			renderOptions();
		}

		if ( open ) {
			showPanel( selectedKey ? 'options' : 'add' );
		}
		emit( 'field.selected', {
			fieldId: selectedKey ? Number( selectedKey ) : null,
			field: selectedKey ? copy( state.fields[ selectedKey ] ) : null,
		} );
		board
			.querySelector( '[data-builder-submit]' )
			?.classList.remove( 'is-selected' );

		for ( const card of board.querySelectorAll( '[data-drag-key]' ) ) {
			card.classList.toggle(
				'is-selected',
				card.dataset.dragKey === key
			);
		}
	};

	/**
	 * Select the form-owned submit component when the draft contains fields.
	 *
	 * @return {boolean}
	 */
	const selectSubmit = () => {
		if ( ! Object.keys( state.fields ).length ) {
			return false;
		}
		select( null, false );
		selectedSubmit = true;
		renderOptions();
		showPanel( 'options' );
		board
			.querySelector( '[data-builder-submit]' )
			?.classList.add( 'is-selected' );
		emit( 'submit.selected', {
			settings: copy( buttonSettings( state ) ),
		} );
		return true;
	};

	/**
	 * Hide the placement guide and clear invalid-drop styling.
	 *
	 * @return {void}
	 */
	const hideIndicator = () => {
		indicator.hidden = true;
		board.classList.remove( 'is-drop-invalid' );
		dragPreview.classList.remove( 'is-invalid' );
	};

	/**
	 * Commit a completed model operation, render it and optionally focus the field.
	 *
	 * @param {Object} result Completed model operation.
	 * @param {string} message Translated feedback text.
	 * @param {boolean} [focus] Whether to restore field focus.
	 * @param {Object|string} [source] Operation source or drag source.
	 * @return {boolean}
	 */
	const finishChange = (
		result,
		message,
		focus = false,
		source = 'user'
	) => {
		if ( ! result.changed ) {
			announce(
				result.error ? strings[ result.error ] : strings.unchanged
			);
			return false;
		}

		if ( ! remember( result.document, source ) ) {
			return false;
		}
		selectedKey = result.key || selectedKey;
		render();
		announce( message );

		if ( focus && result.key ) {
			board
				.querySelector( `[data-drag-key="${ result.key }"]` )
				?.focus( { preventScroll: true } );
		}

		return true;
	};

	/**
	 * Post the current unsaved context to the protected field creation/render route.
	 *
	 * @param {string} path Relative builder endpoint path.
	 * @param {Object} body Native request payload.
	 * @return {Promise<Object>}
	 */
	const requestField = async ( path, body ) => {
		const response = await fetch( endpoint + '/builder/' + path, {
			method: 'POST',
			credentials: 'same-origin',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce,
			},
			body: JSON.stringify( {
				version,
				title: title?.value || form.title,
				definition: wire( state ),
				...body,
			} ),
		} );
		const value = await response.json();

		if ( ! response.ok ) {
			throw new Error( value.message || strings.failed );
		}

		return value;
	};

	/**
	 * Serialize asynchronous commands and update pending/error feedback.
	 *
	 * @param {Function} action Queued asynchronous operation.
	 * @return {Promise<*>}
	 */
	const command = ( action ) => {
		// Advance one shared queue; request failures must not block later commands.
		pending++;
		updateSaveState();
		const run = queue.then( action );
		queue = run
			.catch( ( error ) => {
				noticeText.textContent = error.message || strings.failed;
				notice.hidden = false;
				emit( 'request.failed', { message: error.message } );
			} )
			.finally( () => {
				pending--;
				updateSaveState();
			} );
		return run;
	};
	// Confirm locally before removing a field; only Save erases stored values.

	/**
	 * Confirm draft removal before history changes; stored values are removed only on Save.
	 *
	 * @param {Function} nextDocument Callback producing the proposed draft.
	 * @param {Object|string} [source] Operation source or drag source.
	 * @param {boolean} [record] Whether to create a history entry.
	 * @return {Promise<boolean>}
	 */
	const removeCommand = ( nextDocument, source = 'remove', record = true ) =>
		command( async () => {
			if ( saving || resizing || drag ) {
				return false;
			}

			const next = nextDocument();

			if ( ! next || next === state ) {
				return false;
			}

			const removed = Object.keys( state.fields ).filter(
				( id ) => ! next.fields[ id ]
			);

			const dependents = Object.entries( next.fields ).filter( ( [ id, field ] ) =>
				field.type === 'number' && field.settings.calculation_enabled &&
				window.logicalFormsCalculationEditor?.sources( field.settings.formula )?.some( ( fieldId ) => removed.includes( String( fieldId ) ) )
			);

			if ( dependents.length ) {
				const labels = dependents.map( ( [ id, field ] ) => field.settings.label || '#' + id );
				announce( strings.calcDependent + ' ' + labels.join( ', ' ), true );
				return false;
			}

			if (
				removed.length &&
				! window.confirm(
					removed.some( ( id ) => state.layout.groups?.[ id ] )
						? strings.confirmGroupDelete
						: removed.length === 1
						? strings.confirmFieldDelete
						: strings.confirmFieldsDelete
				)
			) {
				announce( strings.removalCancelled, true );
				emit( 'field.remove_cancelled', {
					fieldIds: removed.map( Number ),
					source,
					reason: 'field_deletion',
				} );
				return false;
			}

			if ( ! remember( next, source, record ) ) {
				return false;
			}

			for ( const id of removed ) {
				removalApprovals.set( id, { dataConfirmed: true } );
			}

			if ( ! record ) {
				history.pop();
			}
			render();
			announce(
				source === 'clear'
					? strings.cleared
					: source === 'undo'
					? strings.undone
					: strings.removed
			);
			return true;
		} );

	/**
	 * Normalize a beside-field target to the builder’s string identity convention.
	 *
	 * @param {Object} target Requested placement or destination.
	 * @return {Object}
	 */
	const placement = ( target ) => ( {
		...target,
		...( target?.kind === 'beside'
			? { field: String( target.field ) }
			: {} ),
		...( target?.group != null ? { group: String( target.group ) } : {} ),
	} );

	/**
	 * Change applicability locally using the same cancellation/history path as settings.
	 *
	 * @param {string|number} id Field identity.
	 * @param {Object} group Complete conditional group; PHP validates on Save.
	 * @param {string} source Event source.
	 * @param {Function} [reportCycle] Report a circular dependency inside the rule dialog.
	 * @return {boolean} Whether the draft accepted this change.
	 */
	function setConditionalLogic( id, group, source = 'api', reportCycle ) {
		id = String( id );
		if (
			saving ||
			resizing ||
			! state.fields[ id ] ||
			! group ||
			typeof group.enabled !== 'boolean' ||
			! Array.isArray( group.rules )
		)
			return false;
		const next = normalize( copy( state ) );
		next.fields[ id ].conditional_logic = copy( group );
		if ( ! remember( next, source, true, 'replace', reportCycle ) ) return false;
		render( source !== 'settings' );
		return true;
	}

	/**
	 * Validate placement, allocate/render through REST and commit the resulting field.
	 *
	 * @param {string} type Registered field or control type.
	 * @param {Object} [target] Requested placement or destination.
	 * @param {Object|null} [settings] Proposed native settings.
	 * @param {Object|string} [source] Operation source or drag source.
	 * @param {string|null} [original] Original field identity when duplicating.
	 * @return {Promise<number|boolean>}
	 */
	const createField = (
		type,
		target = { kind: 'row', before: null },
		settings = null,
		source = 'click',
		original = null
	) =>
		command( async () => {
			target = placement( target );
			showFieldMessage( '' );

			if (
				saving ||
				resizing ||
				! types[ type ] ||
				( original && ! state.fields[ original ] )
			) {
				return false;
			}

			const limitMessage = checkInstanceLimit( state, [ type ] );
			if ( limitMessage ) throw new Error( limitMessage );
			// A new challenge belongs at the final boundary, regardless of its drag target.
			if (
				type === 'captcha' &&
				[ 'row', 'beside' ].includes( target.kind )
			) {
				target = { kind: 'row', before: null };
			}

			if (
				! emit(
					'field.before_create',
					{
						type,
						source,
						sourceFieldId: original ? Number( original ) : null,
					},
					true
				)
			) {
				return false;
			}
			// Validate placement before reserving an ID; recheck after the asynchronous render.
			const sourceSpan = original
				? rowSpans( fieldRow( state, original ) )[ original ]
				: undefined;
			const trial = place(
				state,
				{ type, span: sourceSpan },
				target,
				types,
				( prefix ) =>
					prefix === 'f' ? '__pending__' : identify( prefix )
			);

			if ( ! trial.changed ) {
				announce( strings[ trial.error ] || strings.unchanged );
				return false;
			}

			const value = await requestField( 'fields', {
				field: {
					type,
					settings: settings || types[ type ].settings,
					conditional_logic: original
						? copy( state.fields[ original ].conditional_logic )
						: emptyConditions(),
				},
			} );

			const id = String( value.field_id );

			if (
				! Number.isSafeInteger( value.field_id ) ||
				value.field_id < 1 ||
				state.fields[ id ]
			) {
				throw new Error( 'Invalid server field identity.' );
			}
			fieldTokens[ id ] = value.token;

			renderCache.set( id, {
				...value,
				previewSettings: value.field.settings,
			} );

			const result = place(
				state,
				{ type, span: sourceSpan },
				target,
				types,
				( prefix ) => ( prefix === 'f' ? id : identify( prefix ) )
			);

			if ( result.changed ) {
				result.document.fields[ id ] = value.field;
			}

			if (
				! finishChange(
					result,
					original ? strings.duplicated : strings.added,
					true,
					source
				)
			) {
				return false;
			}
			select( id, source === 'duplicate' || source === 'api' );

			if ( original ) {
				emit( 'field.duplicated', {
					fieldId: Number( id ),
					sourceFieldId: Number( original ),
					field: copy( value.field ),
					source,
				} );
			}
			board
				.querySelector( `[data-drag-key="${ id }"]` )
				?.scrollIntoView( { block: 'nearest' } );
			if ( type === 'captcha' )
				showFieldMessage( strings.captchaAddedLast );
			return value.field_id;
		} );

	/**
	 * Create a palette field and keep request failures in the shared notice path.
	 *
	 * @param {string} type Registered field or control type.
	 * @return {Promise<*>}
	 */
	const append = ( type ) => createField( type ).catch( () => {} );

	/**
	 * Explicitly refresh PHP markup, ignoring replies for an obsolete draft or revision.
	 *
	 * @param {string|number} id Field identity.
	 * @return {Promise<boolean>}
	 */
	const refresh = ( id ) => {
		// A refresh belongs to this exact draft and revision, never a newer local edit.
		if ( resizing || ! state.fields[ id ] ) {
			return Promise.resolve( false );
		}

		const field = copy( state.fields[ id ] );
		const fingerprint = JSON.stringify( field );
		const revision = ( revisions.get( id ) || 0 ) + 1;
		revisions.set( id, revision );
		return command( async () => {
			if (
				! state.fields[ id ] ||
				JSON.stringify( state.fields[ id ] ) !== fingerprint
			) {
				return false;
			}
			try {
				const value = await requestField( 'render', {
					field_id: Number( id ),
					field,
					token: fieldTokens[ id ],
				} );

				if (
					revisions.get( id ) !== revision ||
					! state.fields[ id ] ||
					JSON.stringify( state.fields[ id ] ) !== fingerprint
				) {
					return false;
				}
				renderCache.set( id, {
					...value,
					previewSettings: field.settings,
				} );
				const active = options.contains( document.activeElement )
					? document.activeElement
					: null;
				const focus = active
					? {
							key: active.dataset.settingKey,
							start: active.selectionStart,
							end: active.selectionEnd,
					  }
					: null;
				// Keep Name's live nested editor even when a checkbox click leaves no focus.
				const liveEditor =
					options.querySelector(
						'[data-name-inputs-editor],[data-address-inputs-editor]'
					) || active?.closest( '[data-choices-editor]' );
				render( false );

				if (
					id === selectedKey &&
					! options.querySelector( 'dialog[open]' ) &&
					! liveEditor
				) {
					renderOptions();
					const control =
						focus &&
						[
							...options.querySelectorAll( '[data-setting-key]' ),
						].find(
							( node ) => node.dataset.settingKey === focus.key
						);

					if ( control ) {
						control.focus( { preventScroll: true } );

						if (
							typeof focus.start === 'number' &&
							control.setSelectionRange
						) {
							control.setSelectionRange( focus.start, focus.end );
						}
						editingControl = control;
					}
				}

				return true;
			} catch ( error ) {
				if (
					revisions.get( id ) === revision &&
					state.fields[ id ] &&
					JSON.stringify( state.fields[ id ] ) === fingerprint
				) {
					noticeText.textContent = error.message;
					notice.hidden = false;
					emit( 'render.failed', {
						fieldId: Number( id ),
						message: error.message,
					} );
				}

				return false;
			}
		} );
	};

	/**
	 * Allocate a complete independent group before committing one local Undo step.
	 * Core condition references inside the copy follow the new field IDs.
	 *
	 * @param {string} key Original Section identity.
	 * @return {Promise<number|boolean>} New Section identity or a veto.
	 */
	const duplicateGroup = ( key ) =>
		command( async () => {
			if ( saving || resizing || ! state.layout.groups?.[ key ] )
				return false;
			showFieldMessage( '' );
			const original = copy( state );
			const ids = [ key, ...fieldOrder( original, key ) ];
			const limitMessage = checkInstanceLimit(
				original,
				ids.map( ( id ) => original.fields[ id ].type )
			);
			if ( limitMessage ) throw new Error( limitMessage );
			const mapping = {};
			const renderedFields = new Map();
			for ( const id of ids ) {
				const field = original.fields[ id ];
				if (
					! emit(
						'field.before_create',
						{
							type: field.type,
							source: 'duplicate',
							sourceFieldId: Number( id ),
						},
						true
					)
				)
					return false;
				// ID reservations are durable; a failed copy leaves gaps, never partial fields.
				const value = await requestField( 'fields', { field } );
				mapping[ id ] = value.field_id;
				renderedFields.set( String( value.field_id ), value );
			}
			// A local edit during allocation must not be overwritten by an older snapshot.
			if ( JSON.stringify( state ) !== JSON.stringify( original ) )
				throw new Error( strings.unchanged );
			const next = copy( original );
			const newKey = String( mapping[ key ] );
			for ( const id of ids ) {
				let field = copy( original.fields[ id ] );
				for ( const rule of field.conditional_logic?.rules || [] ) {
					if ( mapping[ rule.field ] )
						rule.field = mapping[ rule.field ];
				}
				field = window.wp.hooks.applyFilters(
					'logical_forms.group_duplicate_field',
					field,
					Number( id ),
					mapping,
					builder
				);
				next.fields[ mapping[ id ] ] = field;
			}
			next.layout.groups[ newKey ] = {
				rows: original.layout.groups[ key ].rows.map( ( row ) => ( {
					id: identify( 'r' ),
					fields: row.fields.map( ( id ) => String( mapping[ id ] ) ),
					spans: Object.fromEntries(
						row.fields.map( ( id ) => [
							mapping[ id ],
							rowSpans( row )[ id ],
						] )
					),
				} ) ),
			};
			const index = next.layout.rows.findIndex( ( row ) =>
				row.fields.includes( key )
			);
			next.layout.rows.splice( index + 1, 0, {
				id: identify( 'r' ),
				fields: [ newKey ],
				spans: { [ newKey ]: 12 },
			} );
			for ( const id of ids ) {
				const newId = String( mapping[ id ] );
				const value = await requestField( 'render', {
					field_id: Number( newId ),
					field: next.fields[ newId ],
					token: renderedFields.get( newId ).token,
					definition: wire( next ),
				} );
				next.fields[ newId ] = value.field;
				renderedFields.set( newId, value );
			}
			if ( JSON.stringify( state ) !== JSON.stringify( original ) )
				throw new Error( strings.unchanged );
			if ( ! remember( next, 'duplicate' ) ) return false;
			for ( const [ id, value ] of renderedFields ) {
				fieldTokens[ id ] = value.token;
				renderCache.set( id, {
					...value,
					previewSettings: value.field.settings,
				} );
			}
			for ( const id of ids )
				events.push( [
					'field.duplicated',
					{
						fieldId: mapping[ id ],
						sourceFieldId: Number( id ),
						groupId: Number( newKey ),
						fieldIdMap: copy( mapping ),
					},
				] );
			render();
			select( newKey );
			return Number( newKey );
		} );

	/**
	 * Copy into a new row after the original, retaining Section membership.
	 *
	 * @param {string|number} key Field or setting identity.
	 * @return {Promise<number|boolean>}
	 */
	const duplicateFieldCommand = ( key ) => {
		const field = state.fields[ key ];
		const row = fieldRow( state, key );

		if ( ! field || ! row ) {
			return Promise.resolve( false );
		}

		if ( state.layout.groups?.[ key ] )
			return duplicateGroup( String( key ) );
		const parent = fieldParent( state, key );
		const rows = groupRows( state, parent );
		const index = rows.indexOf( row );
		const target = {
			kind: 'row',
			before: rows[ index + 1 ]?.id || null,
			group: parent,
		};
		return createField(
			field.type,
			target,
			copy( field.settings ),
			'duplicate',
			key
		);
	};

	/**
	 * Read client coordinates from mouse, pointer or touch input.
	 *
	 * @param {Event|Object} event Native browser or library event.
	 * @return {Object|null}
	 */
	const coords = ( event ) => {
		const point =
			event.changedTouches?.[ 0 ] || event.touches?.[ 0 ] || event;
		return Number.isFinite( point.clientX )
			? { x: point.clientX, y: point.clientY }
			: null;
	};

	/**
	 * Resolve a canvas point to a row insertion or neighboring-field slot.
	 *
	 * @param {Object|null} point Current client coordinates.
	 * @return {Object|null}
	 */
	function targetAt( point ) {
		if ( ! point ) {
			return null;
		}

		const rect = board.getBoundingClientRect();
		const viewport = scroller.getBoundingClientRect();

		if (
			point.x < Math.max( rect.left, viewport.left ) ||
			point.x > Math.min( rect.right, viewport.right ) ||
			point.y < Math.max( rect.top, viewport.top ) ||
			point.y > Math.min( rect.bottom, viewport.bottom )
		) {
			return null;
		}

		const sourceType =
			drag?.source.type || state.fields[ drag?.source.field ]?.type;
		let host = board;
		if ( ! types[ sourceType ]?.full_row ) {
			for ( const childHost of board.querySelectorAll(
				'[data-drag-group]'
			) ) {
				if ( childHost.dataset.dragGroup === drag?.source.field )
					continue;
				const bounds = childHost.getBoundingClientRect();
				if (
					point.x >= bounds.left &&
					point.x <= bounds.right &&
					point.y >= bounds.top &&
					point.y <= bounds.bottom
				)
					host = childHost;
			}
		}
		const parent = host.dataset.dragGroup || null;
		const rows = [ ...host.querySelectorAll( ':scope > [data-drag-row]' ) ];
		for ( const [ index, row ] of rows.entries() ) {
			const bounds = row.getBoundingClientRect();
			if ( point.y < bounds.top + 16 )
				return {
					kind: 'row',
					before: row.dataset.dragRow,
					group: parent,
				};
			if ( point.y > bounds.bottom - 16 ) continue;
			const cards = [
				...row.querySelectorAll( ':scope > [data-drag-key]' ),
			];
			if (
				types[ sourceType ]?.full_row ||
				cards.some(
					( card ) =>
						types[ state.fields[ card.dataset.dragKey ].type ]
							?.full_row
				)
			) {
				return {
					kind: 'row',
					before:
						point.y < bounds.top + bounds.height / 2
							? row.dataset.dragRow
							: rows[ index + 1 ]?.dataset.dragRow || null,
					group: parent,
				};
			}
			const slot = cards.findIndex( ( item ) => {
				const bounds = item.getBoundingClientRect();
				return point.x < bounds.left + bounds.width / 2;
			} );
			return slot < 0
				? {
						kind: 'beside',
						field: cards.at( -1 ).dataset.dragKey,
						side: 'right',
				  }
				: {
						kind: 'beside',
						field: cards[ slot ].dataset.dragKey,
						side: 'left',
				  };
		}
		return { kind: 'row', before: null, group: parent };
	}

	/**
	 * Display the placement guide and full-row feedback for a resolved target.
	 *
	 * @param {Object} target Requested placement or destination.
	 * @return {void}
	 */
	function indicate( target ) {
		hideIndicator();

		if ( ! target ) {
			return;
		}

		const host = target.group
			? board.querySelector( `[data-drag-group="${ target.group }"]` )
			: board;
		const bounds = host.getBoundingClientRect();
		let box;
		let invalid = false;
		let vertical = false;

		if ( target.kind === 'row' ) {
			const row = target.before
				? board.querySelector( `[data-drag-row="${ target.before }"]` )
				: null;
			const last = [
				...host.querySelectorAll( ':scope > [data-drag-row]' ),
			].at( -1 );
			const y = row
				? row.getBoundingClientRect().top - 8
				: last
				? last.getBoundingClientRect().bottom + 8
				: bounds.top + 42;
			box = {
				x: bounds.left + 12,
				y,
				width: bounds.width - 24,
				height: 3,
			};
		} else {
			const card = board.querySelector(
				`[data-drag-key="${ target.field }"]`
			);
			const rect = card.getBoundingClientRect();
			const row = fieldRow( state, target.field );
			invalid =
				row.fields.length -
					( drag?.source.field &&
					row.fields.includes( drag.source.field )
						? 1
						: 0 ) >=
				4;
			const siblings = [
				...card.parentElement.querySelectorAll(
					':scope > [data-drag-key]'
				),
			];
			const slot =
				siblings.indexOf( card ) + ( target.side === 'right' ? 1 : 0 );
			const left =
				slot > 0
					? siblings[ slot - 1 ].getBoundingClientRect().right
					: rect.left;
			const right =
				slot < siblings.length
					? siblings[ slot ].getBoundingClientRect().left
					: rect.right;
			box = {
				x: ( left + right ) / 2 - 1.5,
				y: rect.top,
				width: 3,
				height: rect.height,
			};
			vertical = true;
		}
		indicator.classList.toggle( 'is-vertical', vertical );
		indicator.classList.toggle( 'is-invalid', invalid );
		board.classList.toggle( 'is-drop-invalid', invalid );
		Object.assign( indicator.style, {
			left: box.x + 'px',
			top: box.y + 'px',
			width: box.width + 'px',
			height: box.height + 'px',
		} );
		dragPreview.classList.toggle( 'is-invalid', invalid );
		indicator.firstElementChild.hidden = invalid;
		indicator.firstElementChild.textContent =
			target.kind === 'row' ? strings.newRow : strings.inRow;
		indicator.firstElementChild.style.left =
			vertical && box.x > innerWidth - 150 ? '-110px' : '8px';
		indicator.hidden = false;
	}

	/**
	 * Position the compact preview beside the pointer and inside the viewport.
	 *
	 * @param {Object|null} point Current client coordinates.
	 * @return {void}
	 */
	function positionDragPreview( point ) {
		if ( ! point ) {
			return;
		}

		dragPreview.hidden = false;
		const { offsetWidth: width, offsetHeight: height } = dragPreview;
		const gap = 12;
		const right = point.x + gap;
		const below = point.y + gap;
		const x = right + width + gap <= innerWidth
			? right
			: Math.max( gap, point.x - width - gap );
		const y = below + height + gap <= innerHeight
			? below
			: Math.max( gap, point.y - height - gap );
		dragPreview.style.transform = `translate3d(${ x }px, ${ y }px, 0)`;
	}

	/**
	 * Update the active drag target without committing intermediate geometry.
	 *
	 * @param {Event|Object} event Native browser or library event.
	 * @return {void}
	 */
	function track( event ) {
		if ( drag && event.type === 'touchcancel' ) {
			drag.cancelled = true;
			hideIndicator();
		}

		if ( ! drag || drag.cancelled ) {
			return;
		}
		drag.point = coords( event ) || drag.point;
		positionDragPreview( drag.point );
		drag.target = targetAt( drag.point );
		indicate( drag.target );
	}

	/**
	 * Build the existing palette/field drag configuration and completion callbacks.
	 *
	 * @param {Object|string} source Operation source or drag source.
	 * @return {Object}
	 */
	const sortableOptions = ( source ) => ( {
		group: {
			name: 'logical-forms-builder',
			pull: source === 'palette' ? 'clone' : true,
			put: false,
		},
		sort: false,
		draggable:
			source === 'palette' ? '[data-drag-type]' : '[data-drag-key]',
		handle: source === 'palette' ? undefined : '[data-drag-heading]',
		preventOnFilter: false,

		/**
		 * Reserve touch dragging of fields for the grip so headings can scroll.
		 *
		 * @param {Event} event Native start event.
		 * @return {boolean} Whether to skip the drag.
		 */
		filter( event ) {
			return source === 'field' && event.type === 'touchstart' &&
				! event.target.closest( '[data-drag-handle]' );
		},

		forceFallback: true,
		supportPointer: false,
		fallbackOnBody: true,
		fallbackTolerance: 5,
		delayOnTouchOnly: true,
		delay: 180,
		touchStartThreshold: 5,
		scrollSensitivity: 65,
		scrollSpeed: 12,
		ghostClass: 'logical-forms-drag-source',
		chosenClass: 'logical-forms-drag-chosen',
		fallbackClass: 'logical-forms-drag-fallback',

		/**
		 * Initialize the active drag using the library’s source element.
		 *
		 * @param {Event|Object} event Native browser or library event.
		 * @return {void}
		 */
		onStart( event ) {
			drag = {
				source:
					source === 'palette'
						? { type: event.item.dataset.dragType }
						: { field: event.item.dataset.dragKey },
				target: null,
				point: null,
				cancelled: false,
			};

			// Sortable still owns the gesture. Its hidden clone needs no field markup.
			Sortable.ghost?.replaceChildren();
			const field = state.fields[ drag.source.field ];
			const type = types[ field?.type || drag.source.type ];
			const label = field
				? field.settings.label?.trim() || describe( drag.source.field )
				: type.label;
			const previewIcon = element(
				'span',
				'logical-forms-icon ' + ( type?.icon || 'logical-forms-icon-drag' )
			);
			dragPreview.replaceChildren( previewIcon, element( 'span', '', label ) );
			positionDragPreview( coords( event.originalEvent ) );

			if ( source === 'field' ) {
				select( event.item.dataset.dragKey, false );
			}
			root.classList.add( 'is-dragging' );
			root.dataset.dragActive = 'true';
			announce( strings.outside );
		},

		/**
		 * Complete the drag after library cleanup, committing only valid placement.
		 *
		 * @return {void}
		 */
		onEnd() {
			const finished = drag;
			drag = null;
			dragPreview.hidden = true;
			root.classList.remove( 'is-dragging' );
			root.dataset.dragActive = 'false';
			hideIndicator();
			ignoreClickUntil = performance.now() + 350;
			// Wait until Sortable has removed its fallback clone and reset its globals.
			requestAnimationFrame( () => {
				if ( ! finished || finished.cancelled ) {
					renderOptions();
					return announce( strings.cancelled );
				}

				if ( finished.source.type ) {
					createField(
						finished.source.type,
						finished.target,
						null,
						'drag'
					).catch( () => {} );
				} else {
					finishChange(
						place(
							state,
							finished.source,
							finished.target,
							types,
							identify
						),
						strings.moved,
						false,
						'drag'
					);
				}
			} );
		},
	} );
	const paletteGroups = [
		...palette.querySelectorAll( '[data-drag-palette-items]' ),
	];
	const categoryState = new Map();

	// Category disclosure is a local preference, never saved in the form document.
	try {
		for ( const [ key, open ] of Object.entries(
			JSON.parse(
				sessionStorage.getItem( 'logicalForms.builderCategories' ) ||
					'{}'
			)
		) ) {
			categoryState.set( key, open === true );
		}
	} catch {
		// Restricted storage must not prevent form editing.
	}

	for ( const group of palette.querySelectorAll( '[data-field-category]' ) ) {
		group.open = categoryState.get( group.dataset.fieldCategory ) !== false;
		group.addEventListener( 'toggle', () => {
			if ( root.querySelector( '[data-drag-search]' ).value.trim() ) {
				return;
			}
			categoryState.set( group.dataset.fieldCategory, group.open );
			try {
				sessionStorage.setItem(
					'logicalForms.builderCategories',
					JSON.stringify( Object.fromEntries( categoryState ) )
				);
			} catch {
				// The in-memory preference still works without browser storage.
			}
		} );
	}

	const paletteSortables = (
		paletteGroups.length ? paletteGroups : [ palette ]
	).map( ( group ) => new Sortable( group, sortableOptions( 'palette' ) ) );
	// Register the empty canvas too, so Sortable handles drag-over/click cleanup
	// consistently before any rows exist. Placement still goes through our model.
	const boardSortable = new Sortable( board, {
		group: { name: 'logical-forms-builder', put: false },
		sort: false,
		draggable: '[data-drag-placeholder]',
	} );
	root.dataset.sortableVersion = Sortable.version;

	/**
	 * Rebuild inert canvas previews, reattach drag widgets and publish render events.
	 *
	 * @param {boolean} [updateOptions] Whether to rebuild the options panel.
	 * @return {void}
	 */
	function render( updateOptions = true ) {
		// Rebuilding the board briefly removes its height. Keep the canvas viewport
		// independent of local settings edits and the browser's scroll anchoring.
		const scrollTop = scroller.scrollTop;
		const scrollLeft = scroller.scrollLeft;

		for ( const sortable of rowSortables ) {
			sortable.destroy();
		}
		rowSortables = [];

		for ( const card of board.querySelectorAll( '[data-drag-key]' ) ) {
			emit( 'field.unmount', {
				fieldId: Number( card.dataset.dragKey ),
				element: card,
			} );
		}

		const previousSubmit = board.querySelector( '[data-builder-submit]' );

		if ( previousSubmit ) {
			emit( 'submit.unmount', { element: previousSubmit } );
		}
		board.replaceChildren();

		/**
		 * Render rows into the canvas or a PHP-provided Section child container.
		 *
		 * @param {Array<Object>} rows Rows in this collection.
		 * @param {HTMLElement} host Parent canvas or Section container.
		 * @return {void}
		 */
		function renderRows( rows, host ) {
			for ( const [ index, row ] of rows.entries() ) {
				const rowElement = element( 'div', 'logical-forms-drag-row' );
				rowElement.dataset.dragRow = row.id;
				rowElement.style.setProperty( '--logical-forms-drag-columns', 12 );
				rowElement.setAttribute( 'role', 'group' );
				rowElement.setAttribute(
					'aria-label',
					`${ strings.row } ${ index + 1 }`
				);

				for ( const key of row.fields ) {
					const field = state.fields[ key ];
					const type = types[ field.type ];
					const card = element(
						'div',
						'logical-forms-drag-card' +
							( selectedKey === key ? ' is-selected' : '' )
					);
					card.dataset.dragKey = key;
					card.classList.toggle(
						'is-label-hidden',
						field.settings.hide_label === true
					);
					card.classList.toggle(
						'has-conditions',
						!! field.conditional_logic?.enabled
					);
					if ( field.conditional_logic?.enabled ) {
						card.dataset.conditionalLogic = 'enabled';
					}

					card.style.gridColumn =
						'span ' + rowSpans( row )[ key ];
					card.tabIndex = 0;
					card.setAttribute( 'role', 'group' );
					card.setAttribute(
						'aria-label',
						`${ describe( key ) } ${ strings.field.toLowerCase() }`
					);
					card.title = strings.keyboard;
					const header = element( 'div', 'logical-forms-drag-card-heading' );
					header.dataset.dragHeading = '';
					const handle = element( 'span', 'logical-forms-drag-handle' );
					handle.append( icon( 'drag' ) );
					handle.dataset.dragHandle = '';
					handle.setAttribute( 'aria-hidden', 'true' );
					header.append( handle );
					if (
						! type ||
						( field.type !== 'section' && field.type !== 'page_break' )
					) {
						header.append(
							element(
								'strong',
								'',
								field.settings.label +
									( field.settings.required ? ' *' : '' )
							)
						);
					}
					if ( field.type === 'repeater' && field.settings.disabled === true ) {
						header.append(
							element(
								'span',
								'logical-forms-visibility-badge',
								strings.disabledField
							)
						);
					}
					if ( field.conditional_logic?.enabled ) {
						header.append(
							element(
								'span',
								'logical-forms-condition-badge',
								conditionStrings.indicator
							)
						);
					}
					if (
						field.type === 'hidden' ||
						field.settings.visibility === 'hidden' ||
						field.settings.visibility === 'internal'
					) {
						header.append(
							element(
								'span',
								'logical-forms-visibility-badge',
								field.settings.visibility === 'internal'
									? strings.internalField
									: strings.hiddenField
							)
						);
					}
					const serverTemplate = document.createElement( 'template' );

					serverTemplate.innerHTML =
						renderCache.get( String( key ) )?.preview || '';

					const unavailableRepeater = ! type && field.type === 'repeater';
					const preview =
						serverTemplate.content.firstElementChild?.cloneNode( true ) ||
							element( 'div', '', unavailableRepeater ? strings.missingRepeater : type ? strings.editorMissing : strings.missing );
					preview.className =
						'logical-forms-drag-field-preview ' +
						( field.settings.css_class || '' );
					if ( ! unavailableRepeater ) {
						preview.setAttribute( 'aria-hidden', 'true' );
					}
					const baseline = renderCache.get( String( key ) )?.previewSettings || {};
					updateFieldPreview(
						preview,
						{ ...field, settings: effectiveChoiceSettings( field.settings, taxonomyChoices ) },
						effectiveChoiceSettings( baseline, taxonomyChoices ),
						strings
					);
					updateFieldTextLayout(
						preview,
						field.settings,
						state.settings
					);

					if ( field.type === 'section' || field.type === 'page_break' ) {
						for ( const heading of preview.querySelectorAll(
							'.logical-forms-section-heading, .logical-forms-page-break > span, [data-preview-page-title]'
						) ) {
							heading.dataset.dragHeading = '';
						}
					}

					for ( const node of preview.querySelectorAll(
						'[data-preview-label],[data-preview-description]:not([data-consent-description])'
					) ) {
						node.remove();
					}

					for ( const node of preview.querySelectorAll( '*' ) ) {
						for ( const attribute of [
							'id',
							'for',
							'aria-describedby',
							'aria-labelledby',
						] ) {
							if ( node.hasAttribute( attribute ) ) {
								node.setAttribute(
									attribute,
									node
										.getAttribute( attribute )
										.replaceAll(
											'logical-forms-builder-native-preview',
											'logical-forms-builder-card-' + key
										)
								);
							}
						}
					}

					for ( const control of preview.querySelectorAll(
						'input,textarea,select,button'
					) ) {
						if ( control.tagName !== 'BUTTON' ) {
							control.classList.add( 'logical-forms-drag-input' );
						}
						control.disabled = true;
						control.tabIndex = -1;
						control.removeAttribute( 'name' );
						control.removeAttribute( 'aria-describedby' );
						control.removeAttribute( 'aria-labelledby' );
					}

					const actions = element(
						'div',
						'logical-forms-drag-card-actions'
					);
					const remove = element( 'button', '' );
					remove.append( icon( 'trash' ) );
					const duplicate = element( 'button', '' );
					duplicate.type = 'button';
					duplicate.dataset.dragDuplicate = key;
					duplicate.setAttribute(
						'aria-label',
						`${ strings.duplicate } ${ describe( key ) }`
					);
					duplicate.title = strings.duplicate;
					duplicate.append( icon( 'duplicate' ) );
					remove.type = 'button';
					remove.dataset.dragRemove = key;
					remove.setAttribute(
						'aria-label',
						`${ strings.remove } ${ describe( key ) }`
					);
					remove.title = strings.remove;

					const badge = element(
						'span',
						'logical-forms-builder-field-id',
						'#' + key
					);
					badge.setAttribute(
						'aria-label',
						strings.fieldId + ' ' + key
					);
					actions.append( badge );
					actions.append( duplicate, remove );
					card.append( header, preview, actions );

					if ( type && ! type.full_row ) {
						card.append(
							resizeHandle( key, resizeBounds( state, key ) )
						);
					}

					if (
						field.type !== 'consent' && field.settings.help &&
						! type?.display_only
					) {
						const description = element(
							'div',
							'logical-forms-builder-field-help',
							field.settings.help
						);
						if (
							preview.classList.contains(
								'logical-forms-description-above'
							)
						) {
							card.insertBefore( description, preview );
						} else {
							card.append( description );
						}
					}

					duplicate.disabled = ! type;
					if ( state.layout.groups?.[ key ] && ! unavailableRepeater ) {
						card.classList.add( 'logical-forms-builder-group' );
						let children = preview.querySelector(
							'[data-group-fields]'
						);
						if ( ! children && ! type ) {
							children = element( 'div', '' );
						}
						if ( children ) {
							children.className = 'logical-forms-builder-group-fields';
							children.dataset.dragGroup = key;
							children.replaceChildren();
							card.append( children );
							const rowActions = preview.querySelector(
								'[data-repeater-preview-actions]'
							);
							if ( rowActions ) {
								// One illustrative row; these never duplicate configured children.
								rowActions.querySelector(
									'[data-repeater-preview-add]'
								).textContent = field.settings.add_label;
								rowActions.querySelector(
									'[data-repeater-preview-remove]'
								).textContent = field.settings.remove_label;
								card.append( rowActions );
							}
							renderRows(
								state.layout.groups[ key ].rows,
								children
							);
							if ( ! children.childElementCount )
								children.append(
									element(
										'p',
										'logical-forms-builder-group-empty',
										strings.emptyGroup
									)
								);
						}
					}
					rowElement.append( card );
				}
				host.append( rowElement );
				rowSortables.push(
					new Sortable( rowElement, sortableOptions( 'field' ) )
				);
			}
		}
		if ( orderedPages( state, pageMembership( state ) ).length > 1 ) {
			const header = root
				.querySelector( '[data-builder-page-header]' )
				.content.cloneNode( true );
			const firstPageTitle =
				state.settings.pagination?.first_page_title ??
				paginationDefaults.first_page_title;
			header.querySelector( '[data-builder-first-page]' ).textContent =
				firstPageTitle.trim() || strings.paginationSettings;
			board.append( header );
		}
		renderRows( state.layout.rows, board );

		if ( Object.keys( state.fields ).length ) {
			const wrapper = element(
				'div',
				'logical-forms-builder-submit' +
					( selectedSubmit ? ' is-selected' : '' )
			);
			wrapper.dataset.builderSubmit = '';
			wrapper.dataset.alignment = state.settings.button_alignment;
			wrapper.classList.toggle( 'is-full-width', state.settings.button_span === 12 );
			const button = element(
				'button',
				'logical-forms-builder-submit-preview',
				state.settings.submit_label
			);
			button.type = 'button';
			button.dataset.builderSubmitSelect = '';
			button.setAttribute( 'aria-label', strings.editSubmit );
			wrapper.append( button );
			board.append( wrapper );
			emit( 'submit.rendered', {
				settings: copy( buttonSettings( state ) ),
				element: wrapper,
			} );
		} else if ( selectedSubmit ) {
			selectedSubmit = false;
		}

		if ( ! state.layout.rows.length ) {
			const empty = element( 'div', 'logical-forms-drag-empty' );
			empty.append(
				element( 'h2', '', strings.empty ),
				element( 'p', '', strings.emptyHelp )
			);
			board.append( empty );
		}
		for ( const card of board.querySelectorAll( '[data-drag-key]' ) ) {
			emit( 'field.rendered', {
				fieldId: Number( card.dataset.dragKey ),
				field: copy( state.fields[ card.dataset.dragKey ] ),
				element: card,
			} );
		}

		const completed = events;
		events = [];

		for ( const [ name, data ] of completed ) {
			emit( name, data );
		}
		root.querySelector( '[data-drag-undo]' ).disabled = ! history.length;
		root.querySelector( '[data-drag-clear]' ).disabled = ! Object.keys(
			state.fields
		).length;

		if ( ! state.fields[ selectedKey ] ) {
			selectedKey = null;
		}

		if ( updateOptions ) {
			renderOptions();
		}
		scroller.scrollTop = scrollTop;
		scroller.scrollLeft = scrollLeft;
		updateSaveState();
	}

	// Resizing previews geometry only; one committed transition enters history.

	/**
	 * Create an accessible width slider with current bounds and cancellation wiring.
	 *
	 * @param {string|number} id Field identity.
	 * @param {Object} bounds Current width limits.
	 * @return {HTMLElement}
	 */
	const resizeHandle = ( id, bounds ) => {
		const handle = element( 'span', 'logical-forms-builder-resize' );
		handle.dataset.resize = id;
		handle.tabIndex = 0;
		handle.setAttribute( 'role', 'slider' );
		handle.setAttribute(
			'aria-label',
			strings.resizeField + ' ' + describe( id )
		);
		handle.setAttribute( 'aria-orientation', 'horizontal' );
		handle.setAttribute( 'aria-valuemin', bounds.minimum );
		handle.setAttribute( 'aria-valuemax', bounds.maximum );
		handle.setAttribute( 'aria-valuenow', bounds.current );

		handle.title = strings.resizeHelp;
		handle.addEventListener( 'lostpointercapture', () =>
			finishResize( true )
		);
		return handle;
	};

	/**
	 * Accept one width transition through the existing guards, history and hooks.
	 *
	 * @param {string|number} id Field identity.
	 * @param {number} span Requested grid span.
	 * @param {Object|string} source Operation source or drag source.
	 * @return {boolean}
	 */
	const commitResize = ( id, span, source ) => {
		if (
			saving ||
			resizing ||
			pending ||
			types[ state.fields[ id ]?.type ]?.full_row
		) {
			return false;
		}

		const next = resizeField( state, id, span );

		if (
			JSON.stringify( next ) === JSON.stringify( state ) ||
			! remember( next, source )
		) {
			return false;
		}
		render();
		announce( strings.resized );
		return true;
	};

	/**
	 * Apply temporary width geometry without entering draft history.
	 *
	 * @param {Object} document Current form draft.
	 * @return {void}
	 */
	const previewWidths = ( document ) => {
		for ( const row of allRows( document ) ) {
			for ( const id of row.fields ) {
				board.querySelector(
					`[data-drag-key="${ id }"]`
				).style.gridColumn = 'span ' + rowSpans( row )[ id ];
			}
		}
	};

	/**
	 * Finish or cancel a resize, restore the draft geometry and return focus.
	 *
	 * @param {boolean} cancelled Whether to discard the resize preview.
	 * @return {void}
	 */
	const finishResize = ( cancelled ) => {
		if ( ! resizing ) {
			return;
		}

		const finished = resizing;
		resizing = null;
		options.inert = false;
		palette.inert = false;
		title.disabled = false;
		root.classList.remove( 'is-resizing' );

		if ( ! cancelled && finished.moved ) {
			commitResize( finished.id, finished.span, 'resize' );
		}
		previewWidths( state );
		const handle = [ ...board.querySelectorAll( '[data-resize]' ) ].find(
			( node ) => node.dataset.resize === finished.id
		);
		handle?.focus( { preventScroll: true } );
		updateSaveState();
	};
	board.addEventListener( 'pointerdown', ( event ) => {
		const handle = event.target.closest( '[data-resize]' );

		if (
			! handle ||
			event.button !== 0 ||
			saving ||
			resizing ||
			pending ||
			drag
		) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		const id = handle.dataset.resize;
		const row = handle.closest( '[data-drag-row]' );
		const rect = row.getBoundingClientRect();
		const computed = getComputedStyle( row );
		const gap = parseFloat( computed.columnGap );
		const direction = computed.direction === 'rtl' ? -1 : 1;
		const current = resizeBounds( state, id ).current;
		resizing = {
			id,
			start: event.clientX,
			current,
			span: current,
			moved: false,
			direction,
			pitch: ( rect.width + gap ) / 12,
			original: state,
			pointer: event.pointerId,
		};
		handle.setPointerCapture( event.pointerId );
		options.inert = true;
		palette.inert = true;
		title.disabled = true;
		root.classList.add( 'is-resizing' );
		updateSaveState();
	} );
	document.addEventListener( 'pointermove', ( event ) => {
		if ( ! resizing || event.pointerId !== resizing.pointer ) {
			return;
		}

		if ( Math.abs( event.clientX - resizing.start ) > 2 ) {
			resizing.moved = true;
		}

		const requested =
			resizing.current +
			Math.round(
				( ( event.clientX - resizing.start ) * resizing.direction ) /
					resizing.pitch
			);
		const next = resizeField( resizing.original, resizing.id, requested );
		resizing.span = resizeBounds( next, resizing.id ).current;
		previewWidths( next );
	} );
	document.addEventListener( 'pointerup', ( event ) => {
		if ( resizing && event.pointerId === resizing.pointer ) {
			finishResize( false );
		}
	} );
	document.addEventListener( 'pointercancel', () => finishResize( true ) );
	window.addEventListener( 'blur', () => finishResize( true ) );
	board.addEventListener( 'keydown', ( event ) => {
		const handle = event.target.closest( '[data-resize]' );

		if ( ! handle ) {
			return;
		}

		const id = handle.dataset.resize;
		const bounds = resizeBounds( state, id );
		const span =
			event.key === 'ArrowRight'
				? bounds.current + 1
				: event.key === 'ArrowLeft'
				? bounds.current - 1
				: event.key === 'Home'
				? bounds.minimum
				: event.key === 'End'
				? bounds.maximum
				: null;

		if ( span === null ) {
			return;
		}
		event.preventDefault();
		event.stopPropagation();
		commitResize( id, span, 'keyboard' );
		[ ...board.querySelectorAll( '[data-resize]' ) ]
			.find( ( node ) => node.dataset.resize === id )
			?.focus( { preventScroll: true } );
	} );
	document.addEventListener(
		'keydown',
		( event ) => {
			if ( event.key === 'Escape' && resizing ) {
				event.preventDefault();
				finishResize( true );
			}
		},
		true
	);

	// A fresh activation is deliberate; suppress only the click left over from a drag.
	for ( const eventName of [ 'mousedown', 'touchstart', 'keydown' ] ) {
		root.addEventListener(
			eventName,
			() => {
				if ( ! drag ) {
					ignoreClickUntil = 0;
				}
			},
			true
		);
	}

	palette.addEventListener( 'click', ( event ) => {
		const button = event.target.closest( '[data-builder-field-label]' );

		if ( ! button || performance.now() < ignoreClickUntil || drag ) {
			return;
		}

		if ( button.hasAttribute( 'data-builder-pro-field' ) ) {
			showFieldMessage(
				strings.proField.replace(
					'%s',
					() => button.dataset.builderFieldLabel
				)
			);
		} else {
			append( button.dataset.dragType );
		}
	} );
	board.addEventListener( 'click', ( event ) => {
		if ( drag || resizing || performance.now() < ignoreClickUntil ) {
			return;
		}

		if ( event.target.closest( '[data-resize]' ) ) {
			return;
		}

		if ( event.target.closest( '[data-builder-submit]' ) ) {
			selectSubmit();
			return;
		}
		if ( event.target.closest( '[data-builder-pagination-select]' ) ) {
			select( null, false );
			selectedPagination = true;
			renderOptions();
			showPanel( 'options' );
			return;
		}

		const duplicate = event.target.closest( '[data-drag-duplicate]' );

		if ( duplicate ) {
			duplicateFieldCommand( duplicate.dataset.dragDuplicate ).catch(
				() => {}
			);
			return;
		}

		const remove = event.target.closest( '[data-drag-remove]' );

		if ( remove ) {
			const id = remove.dataset.dragRemove;
			removeCommand( () => removeField( state, id ) )
				.then( ( changed ) => {
					if ( changed ) {
						palette
							.querySelector( 'button' )
							?.focus( { preventScroll: true } );
					}
				} )
				.catch( () => {} );
		}

		if ( ! remove ) {
			select(
				event.target.closest( '[data-drag-key]' )?.dataset.dragKey ||
					null
			);
		}
	} );
	board.addEventListener( 'keydown', ( event ) => {
		const card = event.target.closest( '[data-drag-key]' );

		if (
			card &&
			event.target === card &&
			[ 'Enter', ' ' ].includes( event.key ) &&
			! drag
		) {
			event.preventDefault();
			select( card.dataset.dragKey );
			options.querySelector( '[data-setting-key]' )?.focus();
			return;
		}

		if (
			! card ||
			event.target !== card ||
			! event.altKey ||
			! event.key.startsWith( 'Arrow' ) ||
			drag
		) {
			return;
		}
		event.preventDefault();
		const key = card.dataset.dragKey;
		const row = fieldRow( state, key );
		const index = row.fields.indexOf( key );
		const parent = fieldParent( state, key );
		const rows = groupRows( state, parent );
		const rowIndex = rows.indexOf( row );
		let target = null;

		if ( event.key === 'ArrowLeft' && index > 0 ) {
			target = {
				kind: 'beside',
				field: row.fields[ index - 1 ],
				side: 'left',
			};
		}

		if ( event.key === 'ArrowRight' && index < row.fields.length - 1 ) {
			target = {
				kind: 'beside',
				field: row.fields[ index + 1 ],
				side: 'right',
			};
		}

		if ( event.key === 'ArrowLeft' && index === 0 && rowIndex > 0 ) {
			target = {
				kind: 'beside',
				field: rows[ rowIndex - 1 ].fields[
					rows[ rowIndex - 1 ].fields.length - 1
				],
				side: 'right',
			};
		}

		if (
			event.key === 'ArrowRight' &&
			index === row.fields.length - 1 &&
			rowIndex < rows.length - 1
		) {
			target = {
				kind: 'beside',
				field: rows[ rowIndex + 1 ].fields[ 0 ],
				side: 'left',
			};
		}

		if ( event.key === 'ArrowUp' ) {
			target = {
				kind: 'row',
				group: parent,
				before: rows[ Math.max( 0, rowIndex - 1 ) ].id,
			};
		}

		if ( event.key === 'ArrowDown' ) {
			target = {
				kind: 'row',
				group: parent,
				before: rows[ rowIndex + 2 ]?.id || null,
			};
		}

		if ( target ) {
			finishChange(
				place( state, { field: key }, target, types, identify ),
				strings.moved,
				true
			);
		}
	} );
	root.querySelector( '[data-drag-search]' ).addEventListener(
		'input',
		( event ) => {
			const query = event.target.value.trim().toLocaleLowerCase();
			let count = 0;

			for ( const button of palette.querySelectorAll(
				'[data-builder-field-label]'
			) ) {
				button.hidden = ! button.dataset.builderFieldLabel
					.toLocaleLowerCase()
					.includes( query );

				if ( ! button.hidden ) {
					count++;
				}
			}

			for ( const group of palette.querySelectorAll(
				'[data-field-category]'
			) ) {
				group.hidden = ! [
					...group.querySelectorAll( '[data-builder-field-label]' ),
				].some( ( button ) => ! button.hidden );
				group.open = query
					? ! group.hidden
					: categoryState.get( group.dataset.fieldCategory ) !==
					  false;
			}
			root.querySelector( '[data-drag-no-results]' ).hidden = count > 0;
		}
	);
	root.querySelector( '[data-drag-undo]' ).addEventListener( 'click', () => {
		if ( drag || resizing || saving || ! history.length ) {
			return;
		}
		removeCommand( () => history.at( -1 ), 'undo', false ).catch(
			() => {}
		);
	} );
	root.querySelector( '[data-drag-clear]' ).addEventListener( 'click', () => {
		if (
			drag ||
			resizing ||
			saving ||
			! Object.keys( state.fields ).length
		) {
			return;
		}
		removeCommand(
			() => ( { ...state, ...emptyDocument() } ),
			'clear'
		).catch( () => {} );
	} );
	addTab.addEventListener( 'click', () => showPanel( 'add' ) );
	optionsTab.addEventListener( 'click', () => showPanel( 'options' ) );

	for ( const tab of [ addTab, optionsTab ] ) {
		tab.addEventListener( 'keydown', ( event ) => {
			if (
				! [ 'ArrowLeft', 'ArrowRight', 'Home', 'End' ].includes(
					event.key
				) ||
				optionsTab.disabled
			) {
				return;
			}
			event.preventDefault();
			const next =
				event.key === 'Home'
					? addTab
					: event.key === 'End'
					? optionsTab
					: tab === addTab
					? optionsTab
					: addTab;
			next.click();
			next.focus();
		} );
	}
	options.addEventListener( 'click', ( event ) => {
		if ( event.target.closest( '[data-builder-pro-calculation]' ) ) {
			showFieldMessage( strings.proCalculation );
		}
	} );

	options.addEventListener( 'focusin', ( event ) => {
		if ( editingControl !== event.target ) {
			editingControl = null;
		}
	} );
	options.addEventListener( 'input', ( event ) => {
		const pageControl = event.target.closest( '[data-pagination-setting]' );
		if ( pageControl ) {
			if ( saving || resizing || ! selectedPagination ) return;
			const values = {
				...paginationDefaults,
				...state.settings.pagination,
				[ pageControl.dataset.paginationSetting ]:
					pageControl.type === 'checkbox'
						? pageControl.checked
						: pageControl.value,
			};
			if (
				remember(
					{
						...state,
						settings: { ...state.settings, pagination: values },
					},
					'pagination',
					editingControl !== pageControl
				)
			) {
				editingControl = pageControl;
				render( false );
				emit( 'pagination.updated', { settings: copy( values ) } );
			}
			return;
		}
		const buttonControl = event.target.closest( '[data-button-setting]' );

		if ( buttonControl ) {
			if ( saving || resizing || ! selectedSubmit ) {
				return;
			}

			const key = buttonControl.dataset.buttonSetting;
			const value = key === 'button_span' ? Number( buttonControl.value ) : buttonControl.value;
			const next = {
				...state,
				settings: { ...state.settings, [ key ]: value },
			};

			if (
				! remember(
					next,
					'settings',
					buttonControl.tagName === 'SELECT' ||
						editingControl !== buttonControl
				)
			) {
				renderOptions();
				return;
			}

			settingsErrors = {};
			notice.hidden = true;

			for ( const node of options.querySelectorAll(
				'.logical-forms-builder-option-error'
			) ) {
				node.remove();
			}

			for ( const node of options.querySelectorAll( '[aria-invalid]' ) ) {
				node.removeAttribute( 'aria-invalid' );
				node.removeAttribute( 'aria-describedby' );
			}
			editingControl = buttonControl;
			render( false );
			return;
		}

		const control = event.target.closest( '[data-setting-key]' );

		if (
			! control ||
			saving ||
			resizing ||
			! state.fields[ selectedKey ]
		) {
			return;
		}
		delete errors[ selectedKey ];
		notice.hidden = true;

		for ( const node of options.querySelectorAll(
			'.logical-forms-builder-option-error'
		) ) {
			node.remove();
		}

		for ( const node of options.querySelectorAll( '[aria-invalid]' ) ) {
			node.removeAttribute( 'aria-invalid' );
			node.setAttribute(
				'aria-describedby',
				( node.getAttribute( 'aria-describedby' ) || '' )
					.split( ' ' )
					.filter( ( id ) => ! id.endsWith( '-error' ) )
					.join( ' ' )
			);
		}

		const next = normalize( state );
		const settingValue = window.logicalFormsSettingControls.read( control );
		const settingKey = control.dataset.settingKey;
		next.fields[ selectedKey ] = {
			...state.fields[ selectedKey ],
			settings: {
				...state.fields[ selectedKey ].settings,
				[ settingKey ]: control.logicalFormsDormantExclusions
					? [ ...settingValue, ...control.logicalFormsDormantExclusions ]
					: settingValue,
			},
		};

		if ( settingKey === 'choice_taxonomy' && settingValue !== state.fields[ selectedKey ].settings.choice_taxonomy ) {
			next.fields[ selectedKey ].settings.choice_excluded_terms = [];
		}

		if (
			[ 'name_inputs', 'address_inputs' ].includes(
				control.dataset.settingControl
			)
		) {
			next.fields[ selectedKey ].settings.required = next.fields[
				selectedKey
			].settings.inputs.some(
				( input ) => input.enabled && input.required
			);
		}
		if (
			next.fields[ selectedKey ].type === 'image_choices' &&
			control.dataset.settingKey === 'selection_mode' &&
			control.value === 'single'
		) {
			next.fields[ selectedKey ].settings.defaults = next.fields[
				selectedKey
			].settings.defaults.slice( 0, 1 );
		}

		if (
			! remember(
				next,
				'settings',
				event.detail?.record ?? editingControl !== control
			)
		) {
			renderOptions();
			return;
		}
		editingControl = control;
		if ( control.dataset.settingKey === 'review_scope' ) {
			updateReviewExclusions( state.fields[ selectedKey ] );
		}
		updateTemporalSettings( options, state.fields[ selectedKey ] );
		updateImageChoiceSettings( options, state.fields[ selectedKey ] );
		updateTaxonomyChoiceSettings( state.fields[ selectedKey ], settingKey === 'choice_taxonomy' );
		updatePrefillSettings( state.fields[ selectedKey ] );
		calculationEditor?.update( state.fields[ selectedKey ].settings.calculation_enabled === true );
		updateLabelHint( state.fields[ selectedKey ] );
		const conditionsHost = options.querySelector(
			'[data-condition-target="field"]'
		);
		if ( conditionsHost ) {
			conditionsHost.hidden = state.fields[ selectedKey ].settings.visibility === 'internal';
		}
		// Only redraw the canvas: the active option and caret remain untouched.
		render( false );
		updateSaveState();
	} );
	title?.addEventListener( 'input', updateSaveState );
	saveButton?.addEventListener( 'click', async () => {
		if ( saving || resizing || pending ) {
			return;
		}

		if (
			! emit( 'form.before_save', { definition: wire( state ) }, true )
		) {
			return;
		}
		emit( 'form.saving' );
		clearTimeout( savedNoticeTimer );
		savedNoticeTimer = null;
		saving = true;
		errors = {};
		settingsErrors = {};
		notice.hidden = true;
		updateSaveState();
		root.querySelector( '.logical-forms-drag-workspace' ).inert = true;
		title.disabled = true;

		for ( const button of root.querySelectorAll(
			'[data-drag-undo],[data-drag-clear]'
		) ) {
			button.disabled = true;
		}
		try {
			const removed = [ ...savedFieldIds ].filter(
				( id ) => ! state.fields[ id ]
			);
			const approved = removed.every( ( id ) =>
				removalApprovals.has( id )
			);
			const payload = {
				version,
				title: title.value,
				status: form.status,
				definition: wire( state ),
				field_tokens: fieldTokens,
				...( approved && removed.length
					? {
							confirm_delete_fields: removed
								.filter(
									( id ) =>
										removalApprovals.get( id ).dataConfirmed
								)
								.map( Number ),
					  }
					: {} ),
			};

			/**
			 * Send the frozen draft through the existing versioned form Save request.
			 *
			 * @return {Promise<Response>}
			 */
			const send = () =>
				fetch( endpoint, {
					method: 'PUT',
					credentials: 'same-origin',
					headers: {
						'Content-Type': 'application/json',
						'X-WP-Nonce': nonce,
					},
					body: JSON.stringify( payload ),
				} );
			let response = await send();
			let body = await response.json();

			if (
				! response.ok &&
				body.code === 'logical_forms_field_deletion_confirmation'
			) {
				if (
					! window.confirm(
						( body.data?.confirm_delete_fields || [] ).length === 1
							? strings.confirmFieldDelete
							: strings.confirmFieldsDelete
					)
				) {
					announce( strings.deletionCancelled );
					emit( 'form.save_cancelled', { reason: 'field_deletion' } );
					return;
				}
				payload.confirm_delete_fields = body.data.confirm_delete_fields;
				response = await send();
				body = await response.json();
			}

			if ( ! response.ok ) {
				errors = body.data?.fields || {};
				settingsErrors = body.data?.settings || {};
				throw new Error( body.message || strings.failed );
			}
			state = normalize( body.definition );
			savedDefinition = state;
			version = body.version;
			savedFieldIds = new Set( Object.keys( state.fields ) );
			removalApprovals.clear();
			Object.assign( fieldTokens, body.field_tokens || {} );
			title.value = body.title;
			savedSnapshot = snapshot();
			savedNoticeTimer = setTimeout( () => {
				savedNoticeTimer = null;
				updateSaveState();
			}, 3000 );
			render();
			announce( strings.saved );
			emit( 'form.saved', { version, definition: wire( state ) } );
		} catch ( error ) {
			emit( 'form.save_failed', { message: error.message } );
			noticeText.textContent = error.message || strings.failed;
			notice.hidden = false;
			const invalid = Object.keys( errors )[ 0 ];

			if (
				Object.keys( settingsErrors ).some( ( key ) =>
					buttonKeys.includes( key )
				)
			) {
				selectSubmit();
			}

			if ( invalid ) {
				select( invalid );
			}
		} finally {
			saving = false;
			root.querySelector( '.logical-forms-drag-workspace' ).inert = false;
			title.disabled = false;
			root.querySelector( '[data-drag-undo]' ).disabled =
				! history.length;
			root.querySelector( '[data-drag-clear]' ).disabled = ! Object.keys(
				state.fields
			).length;
			updateSaveState();

			if (
				Object.keys( errors ).length ||
				Object.keys( settingsErrors ).length
			) {
				if ( ! calculationEditor?.focusError() ) {
					options.querySelector( '[aria-invalid=true]' )?.focus();
				}
			}
		}
	} );
	window.addEventListener( 'beforeunload', ( event ) => {
		if ( dirty() ) {
			event.preventDefault();
			event.returnValue = '';
		}
	} );

	for ( const name of [
		'mousemove',
		'touchmove',
		'mouseup',
		'touchend',
		'touchcancel',
	] ) {
		document.addEventListener( name, track, {
			capture: true,
			passive: true,
		} );
	}
	document.addEventListener(
		'scroll',
		() => {
			if ( drag && ! drag.cancelled ) {
				drag.target = targetAt( drag.point );
				indicate( drag.target );
			}
		},
		true
	);
	document.addEventListener(
		'keydown',
		( event ) => {
			if ( event.key !== 'Escape' || ! drag ) {
				return;
			}
			event.preventDefault();
			drag.cancelled = true;
			hideIndicator();
			document.dispatchEvent(
				new MouseEvent( 'mouseup', { bubbles: true } )
			);
		},
		true
	);
	window.addEventListener( 'blur', () => {
		if ( ! drag ) {
			return;
		}
		drag.cancelled = true;
		document.dispatchEvent(
			new MouseEvent( 'mouseup', { bubbles: true } )
		);
	} );
	window.addEventListener( 'pagehide', ( event ) => {
		if ( event.persisted ) {
			return;
		}
		document.documentElement.classList.remove( 'logical-forms-builder-document' );
		for ( const sortable of paletteSortables ) {
			sortable.destroy();
		}
		boardSortable.destroy();

		for ( const sortable of rowSortables ) {
			sortable.destroy();
		}
	} );
	builder = Object.freeze( {
		root,

		/**
		 * Read a detached form snapshot with the current held edit version.
		 *
		 * @return {Object}
		 */
		getForm: () => ( {
			id: form?.id || null,
			version,
			definition: wire( state ),
		} ),

		/**
		 * Read a detached configured field without exposing mutable builder state.
		 *
		 * @param {string|number} id Field identity.
		 * @return {Object|null}
		 */
		getField: ( id ) =>
			state.fields[ String( id ) ]
				? copy( state.fields[ String( id ) ] )
				: null,

		/**
		 * Subscribe to a native builder event and return its matching unsubscribe callback.
		 *
		 * @param {string} name Existing event, setting or panel name.
		 * @param {Function} callback Extension subscriber.
		 * @return {Function}
		 */
		on: ( name, callback ) => {
			/**
			 * Pass the native extension event to the subscriber and honor its veto.
			 *
			 * @param {Event|Object} event Native browser or library event.
			 * @return {void}
			 */
			const listener = ( event ) => {
				if ( callback( event.detail, event ) === false ) {
					event.preventDefault();
				}
			};
			root.addEventListener( 'logicalforms:' + name, listener );
			return () =>
				root.removeEventListener( 'logicalforms:' + name, listener );
		},

		/**
		 * Create a field through the serialized server-allocation path.
		 *
		 * @param {string} type Registered field or control type.
		 * @param {Object} [target] Requested placement or destination.
		 * @param {Object|null} [settings] Proposed native settings.
		 * @return {Promise<number|boolean>}
		 */
		addField: (
			type,
			target = { kind: 'row', before: null },
			settings = null
		) => createField( type, target, settings, 'api' ),

		/**
		 * Request an independent field copy through server allocation.
		 *
		 * @param {string|number} id Field identity.
		 * @return {Promise<number|boolean>}
		 */
		duplicateField: ( id ) => duplicateFieldCommand( String( id ) ),

		/**
		 * Request guarded field removal through the serialized builder command.
		 *
		 * @param {string|number} id Field identity.
		 * @return {Promise<boolean>}
		 */
		removeField: ( id ) =>
			removeCommand(
				() =>
					state.fields[ String( id ) ]
						? removeField( state, String( id ) )
						: state,
				'api'
			),

		/**
		 * Replace one conditional group through local history and cancellation hooks.
		 *
		 * @param {string|number} id Field identity.
		 * @param {Object} group Proposed conditional group.
		 * @return {boolean}
		 */
		setConditionalLogic: ( id, group ) => setConditionalLogic( id, group ),

		/**
		 * Propose local field settings through existing draft validation, hooks and history.
		 *
		 * @param {string|number} id Field identity.
		 * @param {Object|null} settings Proposed native settings.
		 * @return {boolean} Whether the draft accepted the update.
		 */
		updateField: ( id, settings ) => {
			if ( saving || resizing ) {
				return false;
			}
			id = String( id );

			if ( ! state.fields[ id ] ) {
				return false;
			}

			const next = normalize( state );
			next.fields[ id ] = {
				...next.fields[ id ],
				settings: {
					...next.fields[ id ].settings,
					...copy( settings ),
				},
			};
			const value = next.fields[ id ].settings;

			if (
				state.fields[ id ].type === 'name' &&
				Array.isArray( value.inputs )
			) {
				value.required = value.inputs.some(
					( input ) => input.enabled && input.required
				);
			}

			if (
				Array.isArray( state.fields[ id ].settings.choices ) &&
				! choiceShape(
					value.choices,
					value.defaults,
					types[ state.fields[ id ].type ]?.value_type ===
						'string_list' &&
						( state.fields[ id ].type !== 'image_choices' ||
							value.selection_mode !== 'single' )
				)
			) {
				return false;
			}

			if ( ! remember( next, 'api' ) ) {
				return false;
			}
			render();
			return true;
		},

		/**
		 * Accept a valid choice/default draft through the shared history and hook path.
		 *
		 * @param {string|number} id Field identity.
		 * @param {Array<Object>} choices Proposed choice rows.
		 * @param {Array<string>} [defaults] Proposed selected values.
		 * @return {boolean}
		 */
		setChoices: ( id, choices, defaults = [] ) =>
			setChoices( id, choices, defaults ),

		/**
		 * Commit a field placement through the existing model and transition hooks.
		 *
		 * @param {string|number} id Field identity.
		 * @param {Object} target Requested placement or destination.
		 * @return {boolean}
		 */
		moveField: ( id, target ) =>
			! saving &&
			! resizing &&
			finishChange(
				place(
					state,
					{ field: String( id ) },
					placement( target ),
					types,
					identify
				),
				strings.moved,
				false,
				'api'
			),

		/**
		 * Select a field’s existing options by its numeric identity.
		 *
		 * @param {string|number} id Field identity.
		 * @return {void}
		 */
		selectField: ( id ) => select( String( id ) ),
		selectSubmit,

		/**
		 * Propose a field span through the guarded resize command.
		 *
		 * @param {string|number} id Field identity.
		 * @param {number} span Requested grid span.
		 * @return {boolean}
		 */
		resizeField: ( id, span ) => commitResize( String( id ), span, 'api' ),

		/**
		 * Read an independent copy of the form-owned submit settings.
		 *
		 * @return {Object}
		 */
		getSubmitSettings: () => copy( buttonSettings( state ) ),

		/**
		 * Request explicit server rendering for the current configured field.
		 *
		 * @param {string|number} id Field identity.
		 * @return {Promise<boolean>}
		 */
		refreshField: ( id ) => refresh( String( id ) ),

		/**
		 * Wait for already queued commands without scheduling preview requests.
		 *
		 * @return {Promise<*>}
		 */
		whenIdle: () => queue,
	} );
	root.logicalFormsBuilder = builder;
	render();
	root.dataset.dragMounted = 'true';
	emit( 'builder.ready' );
}
