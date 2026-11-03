<?php
/**
 * Saved-form builder and optional browser-only layout experiment.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

use LogicalForms\Admin\ConditionsEditor;

use LogicalForms\Settings\Schema;
use LogicalForms\Fields\Registry;
use LogicalForms\Forms;
use LogicalForms\Forms\Settings;
use LogicalForms\Frontend\Controller as FrontendController;
use LogicalForms\Admin\Settings\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Supply the shared editor shell and provider-generated field option templates.
 */
final class FormBuilder {

	/**
	 * Registered providers supply labels and native defaults.
	 *
	 * @var Registry
	 */
	private Registry $fields;

	/**
	 * Optional persistence; null retains the separate layout experiment.
	 *
	 * @var Forms|null
	 */
	private ?Forms $forms;


	/**
	 * Receive the existing catalog without changing the Field API.
	 *
	 * @param Registry   $fields Registered field providers.
	 * @param Forms|null $forms Optional real form persistence.
	 */
	public function __construct( Registry $fields, ?Forms $forms = null ) {
		$this->fields = $fields;
		$this->forms  = $forms;
	}

	/**
	 * Load only this screen's bundled assets.
	 *
	 * @return array|\WP_Error Saved record or prototype view data.
	 */
	public function load() {
		$form = null;

		if ( $this->forms ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Inert read of an authorized saved form.
			$requested = isset( $_GET['form_id'] ) && is_string( $_GET['form_id'] ) ? sanitize_text_field( wp_unslash( $_GET['form_id'] ) ) : '';
			$id        = ctype_digit( $requested ) ? (int) $requested : 0;
			$form      = $this->forms->get( $id );

			if ( is_wp_error( $form ) ) {
				return new \WP_Error( 'settings_not_found', $form->get_error_message() );
			}
		}

		add_filter(
			'admin_body_class',
			[
				$this,
				'body_class',
			]
		);

		\LogicalForms\UI\Icons::enqueue();
		wp_enqueue_editor();
		wp_enqueue_media();

		$kinds = [
			'css' => 'style',
			'js'  => 'script',
		];

		foreach ( $kinds as $extension => $kind ) {
			$file    = 'build/' . $extension . '/form-builder.min.' . $extension;
			$version = LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file );

			if ( 'style' === $kind ) {
				wp_enqueue_style( 'lforms-form-builder', LFORMS_URL . $file, [], $version );
			} else {
				\LogicalForms\Admin\SettingControls::enqueue();
				$dependencies = [
					'logical-forms-setting-controls',
					'wp-hooks',
				];
				wp_enqueue_script( 'lforms-form-builder', LFORMS_URL . $file, $dependencies, $version, true );
			}
		}

		if ( $form ) {
			\LogicalForms\Admin\FormHeader::enqueue();
		}

		return [
			'data' => [
				'form' => $form,
			],
		];
	}

	/**
	 * Limit the full-window shell to this registered builder screen.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes with the builder marker.
	 */
	public function body_class( string $classes ): string {
		return $classes . ' lforms-builder-screen';
	}

	/**
	 * Render form-owned button controls; these never allocate a field instance.
	 *
	 * @param Controls $ui Existing isolated control scope.
	 *
	 * @return void
	 */
	private function render_submit_options( Controls $ui ): void {
		$labels = [
			'submit_label'     => __( 'Button text', 'logical-forms' ),
			'processing_label' => __( 'Processing text', 'logical-forms' ),
			'button_alignment' => __( 'Alignment', 'logical-forms' ),
			'button_class'     => __( 'Button CSS classes', 'logical-forms' ),
		];

		foreach ( $labels as $key => $label ) {
			$args    = [
				'id'         => $ui->id( 'submit-' . $key ),
				'name'       => 'settings[' . $key . ']',
				'label'      => $label,
				'value'      => Settings::defaults()[ $key ],
				'attributes' => [
					'data-button-setting' => $key,
				],
			];
			$choices = Settings::choices( $key );

			if ( $choices ) {
				$args['options'] = $choices;
				$ui->select( $args );
			} else {
				$args['attributes']['maxlength'] = 'button_class' === $key ? 1024 : 255;
				$args['attributes']['required']  = 'button_class' !== $key;
				$ui->input( $args );
			}
		}
	}

	/**
	 * Render the shared editor shell with provider-generated field options.
	 *
	 * @param array $view Loaded record or prototype shell view.
	 *
	 * @return void
	 */
	public function render( array $view = [] ): void {
		$types          = [];
		$form           = $view['data']['form'] ?? null;
		$persistent     = null !== $this->forms;
		$list_url       = admin_url( 'admin.php?page=logical-forms-forms' );
		$categories     = apply_filters(
			'logical_forms_builder_categories',
			[
				'basic'    => __( 'Basic', 'logical-forms' ),
				'personal' => __( 'Personal', 'logical-forms' ),
				'layout'   => __( 'Layout & Content', 'logical-forms' ),
			],
			$this->fields
		);
		$category_types = [];

		foreach ( $this->fields->definitions() as $key => $definition ) {
			if ( ! $persistent && $this->fields->get( $key ) instanceof \LogicalForms\Fields\Choice ) {
				continue;
			}

			$types[ $key ]                       = [
				'icon'              => $definition['icon'],
				'category'          => $definition['category'],
				'label'             => $definition['label'],
				'value_type'        => $definition['value_type'],
				'value_kind'        => $definition['value_kind'],
				'display_only'      => $definition['display_only'],
				'full_row'          => $definition['full_row'] ?? false,
				'max_instances'     => $definition['max_instances'],
				'supports_children' => $definition['supports_children'] ?? false,
				'repeater_child'    => $this->fields->get( $key )->supports_repeater(),
				'settings'          => Schema::values( [], $definition['settings'], true ),
				'editable'          => $this->fields->get( $key )->supports_builder_settings(),
			];
			$category                            = $definition['category'];
			$categories[ $category ]           ??= ucwords( str_replace( '_', ' ', $category ) );
			$category_types[ $category ][ $key ] = $types[ $key ];
		}

		$rendered  = [];
		$templates = [];

		if ( $form ) {
			$renderer = new Fields( $this->forms, $this->fields );

			foreach ( $form['definition']['fields'] as $field_id => $field ) {
				$result = $renderer->markup( $form['id'], $field_id, $field, $form );

				if ( ! is_wp_error( $result ) ) {
					$templates[ $field_id ] = [
						'preview' => $result['preview'],
						'options' => $result['options'],
					];
					$rendered[ $field_id ]  = [
						'token'           => $result['token'],
						'conditionInputs' => $result['conditionInputs'],
					];
				}
			}
		}

		$form_keys  = [
			'id',
			'title',
			'status',
			'version',
			'definition',
		];
		$config     = [
			'conditionStrings'   => ConditionsEditor::strings(),
			'conditionOperators' => \LogicalForms\Conditions::operators(),
			'choicePresets'      => $persistent ? \LogicalForms\Admin\Builder\ChoicePresets::catalog(
				[
					'form_id' => $form['id'] ?? null,
					'surface' => 'builder',
				]
			) : [],
			'choiceStrings'      => ChoicesEditor::strings(),
			'settingsDefaults'   => Settings::defaults(),
			'types'              => $types,
			'rendered'           => (object) $rendered,
			'form'               => $form ? array_intersect_key( $form, array_flip( $form_keys ) ) : null,
			'persistent'         => $persistent,
			'endpoint'           => $form ? \LogicalForms\Http\Routes::url( 'forms/' . $form['id'] ) : '',
			'nonce'              => $persistent ? wp_create_nonce( 'wp_rest' ) : '',
			'strings'            => [
				'clearSelection'      => __( 'Clear selection', 'logical-forms' ),
				'automaticWidth'      => __( 'Automatic width', 'logical-forms' ),
				'resizeField'         => __( 'Resize field', 'logical-forms' ),
				'resizeSubmit'        => __( 'Resize submit button', 'logical-forms' ),
				'resizeHelp'          => __( 'Drag to resize. Use arrow keys, Home or End when focused. Delete restores automatic submit width.', 'logical-forms' ),
				'resized'             => __( 'Width updated.', 'logical-forms' ),
				'submitButton'        => __( 'Submit button', 'logical-forms' ),
				'pagination'          => __( 'Pagination', 'logical-forms' ),
				'nextEarlierSource'   => __( 'Next button conditions must use fields before this Page Break.', 'logical-forms' ),
				'pageBreakOutside'    => __( 'Place Page Breaks between main rows, outside Sections.', 'logical-forms' ),
				'pageEarlierSource'   => __( 'Page conditions must use fields on an earlier page.', 'logical-forms' ),
				'buttonOptions'       => __( 'Button options', 'logical-forms' ),
				'fieldOptions'        => __( 'Field options', 'logical-forms' ),
				'editSubmit'          => __( 'Edit submit button', 'logical-forms' ),
				'saved'               => __( 'Saved', 'logical-forms' ),
				'changesSaved'        => __( 'Changes saved', 'logical-forms' ),
				'unsaved'             => __( 'Unsaved changes', 'logical-forms' ),
				'saving'              => __( 'Saving…', 'logical-forms' ),
				'save'                => __( 'Save form', 'logical-forms' ),
				'failed'              => __( 'The form could not be saved. Your edits are still here.', 'logical-forms' ),
				'confirmFieldDelete'  => __( 'Delete this field? Its saved entry data will be permanently deleted when you save the form.', 'logical-forms' ),
				'confirmGroupDelete'  => __( 'Delete this group and its fields? Their saved entry data will be permanently deleted when you save the form.', 'logical-forms' ),
				'emptyGroup'          => __( 'Drag fields here to add them to this Section.', 'logical-forms' ),
				'confirmFieldsDelete' => __( 'Delete these fields? Their saved entry data will be permanently deleted when you save the form.', 'logical-forms' ),
				'removalCancelled'    => __( 'Removal canceled. The fields and your other edits are still here.', 'logical-forms' ),
				'deletionCancelled'   => __( 'Save canceled. Your unsaved changes are still here.', 'logical-forms' ),
				'missing'             => __( 'This field provider is unavailable. Its saved settings have been retained.', 'logical-forms' ),
				'editorMissing'       => __( 'An option editor is unavailable. Its saved settings have been retained.', 'logical-forms' ),
				'empty'               => __( 'Build your form', 'logical-forms' ),
				'emptyHelp'           => __( 'Choose a field from the sidebar, or drag one here.', 'logical-forms' ),
				'keyboard'            => __( 'Drag to arrange. Alt + arrow keys also move this field.', 'logical-forms' ),
				'added'               => __( 'Field added.', 'logical-forms' ),
				'moved'               => __( 'Field moved.', 'logical-forms' ),
				'removed'             => __( 'Field removed.', 'logical-forms' ),
				'cancelled'           => __( 'Drag cancelled. Nothing changed.', 'logical-forms' ),
				'full'                => __( 'That row already has four fields. Drop above or below it to create a new row.', 'logical-forms' ),
				'outside'             => __( 'Drop inside the form to place this field.', 'logical-forms' ),
				'repeaterChild'       => __( 'This field cannot be placed inside a Repeater yet.', 'logical-forms' ),
				'newRow'              => __( 'New row', 'logical-forms' ),
				'inRow'               => __( 'Insert in row', 'logical-forms' ),
				'duplicate'           => __( 'Duplicate', 'logical-forms' ),
				'duplicated'          => __( 'Field duplicated.', 'logical-forms' ),
				'remove'              => __( 'Remove', 'logical-forms' ),
				'row'                 => __( 'Row', 'logical-forms' ),
				'fieldId'             => __( 'Field ID', 'logical-forms' ),
				'hiddenField'         => __( 'Hidden', 'logical-forms' ),
				'internalField'       => __( 'Internal', 'logical-forms' ),
				'field'               => __( 'Field', 'logical-forms' ),
				'fields'              => __( 'fields', 'logical-forms' ),
				'rows'                => __( 'rows', 'logical-forms' ),
				'cleared'             => __( 'Form cleared.', 'logical-forms' ),
				'undone'              => __( 'Last change undone.', 'logical-forms' ),
				'unchanged'           => __( 'Field stays in its current position.', 'logical-forms' ),
				/* translators: %s: Field type title. */
				'instanceLimitOne'    => __( 'Only one %s field is allowed per form.', 'logical-forms' ),
				/* translators: 1: Maximum instances, 2: Field type title. */
				'instanceLimitMany'   => __( 'This form allows a maximum of %1$d %2$s fields.', 'logical-forms' ),
				'captchaAddedLast'    => __( 'CAPTCHA was added to the final page so visitors can verify just before submitting.', 'logical-forms' ),
				'captchaPlacement'    => __( 'Place CAPTCHA on the final page, without field, page or Section conditions.', 'logical-forms' ),
			],
		];
		$config_id  = wp_unique_id( 'lforms-builder-' );
		$json_flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		// Associate each editor with its own data before the enqueued builder runs.
		wp_add_inline_script(
			'lforms-form-builder',
			'window.logicalFormsBuilderConfig = window.logicalFormsBuilderConfig || {}; window.logicalFormsBuilderConfig[' . wp_json_encode( $config_id ) . '] = ' . wp_json_encode( $config, $json_flags ) . ';',
			'before'
		);
		?>
		<div class="lforms-drag-prototype" data-drag-prototype data-builder-persistent="<?php echo $persistent ? 'true' : 'false'; ?>" data-builder-config="<?php echo esc_attr( $config_id ); ?>">
			<?php
			if ( $persistent && $form ) {
				echo '<h1 class="screen-reader-text">' . esc_html__( 'Form builder', 'logical-forms' ) . '</h1>';
				\LogicalForms\Admin\FormHeader::render(
					$form,
					'build',
					function () use ( $form ): void {
						?>
						<div class="lforms-builder-actions">
							<span class="lforms-builder-mode" role="status" data-builder-save-state data-save-state="unsaved" hidden><?php esc_html_e( 'Unsaved changes', 'logical-forms' ); ?></span>
							<button type="button" data-drag-undo disabled aria-label="<?php esc_attr_e( 'Undo', 'logical-forms' ); ?>"><?php echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-undo', 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Undo', 'logical-forms' ); ?></span></button>
							<button type="button" data-drag-clear disabled aria-label="<?php esc_attr_e( 'Clear form', 'logical-forms' ); ?>"><?php echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-trash', 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Clear', 'logical-forms' ); ?></span></button>
							<a class="lforms-builder-preview" href="<?php echo esc_url( FrontendController::preview_url( $form['id'] ) ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Preview saved form', 'logical-forms' ); ?>" title="<?php esc_attr_e( 'Preview the last saved version of this form.', 'logical-forms' ); ?>"><?php echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-preview', 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Preview', 'logical-forms' ); ?></span></a>
							<button type="button" class="lforms-builder-save" data-builder-save aria-busy="false"><span class="lforms-builder-save-spinner" data-builder-save-spinner aria-hidden="true" hidden></span><span data-builder-save-label><?php esc_html_e( 'Save form', 'logical-forms' ); ?></span></button>
						</div>
						<?php
					}
				);
			} else {
				?>
				<header class="lforms-builder-header">
					<div class="lforms-builder-identity">
						<a class="lforms-builder-brand" href="<?php echo esc_url( $list_url ); ?>" aria-label="<?php esc_attr_e( 'Logical Forms overview', 'logical-forms' ); ?>"><img src="<?php echo esc_url( LFORMS_URL . 'build/images/settings-symbol.svg' ); ?>" width="25" height="25" alt=""><span>Logical Forms</span></a>
						<h1 class="lforms-builder-title"><?php esc_html_e( 'Untitled form', 'logical-forms' ); ?></h1><span class="lforms-builder-mode"><?php esc_html_e( 'Layout preview', 'logical-forms' ); ?></span>
					</div>
					<div class="lforms-builder-actions">
						<button type="button" data-drag-undo disabled><?php echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-undo', 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Undo', 'logical-forms' ); ?></span></button>
						<button type="button" data-drag-clear disabled aria-label="<?php esc_attr_e( 'Clear form', 'logical-forms' ); ?>"><?php echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-trash', 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Clear', 'logical-forms' ); ?></span></button>
						<a class="lforms-builder-close" href="<?php echo esc_url( $list_url ); ?>" aria-label="<?php esc_attr_e( 'Close builder', 'logical-forms' ); ?>"><?php echo \LogicalForms\UI\Icons::render( 'logical-forms-icon-close', 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?></a>
					</div>
				</header>
				<?php
			}
			?>
			<div class="lforms-drag-workspace">
				<aside class="lforms-drag-sidebar" aria-labelledby="lforms-drag-add-heading">
					<div class="lforms-builder-sidebar-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Builder sidebar', 'logical-forms' ); ?>"><button type="button" role="tab" aria-selected="true" aria-controls="lforms-builder-add-panel" id="lforms-builder-add-tab" data-builder-add-tab><?php esc_html_e( 'Add fields', 'logical-forms' ); ?></button><button type="button" role="tab" aria-selected="false" aria-controls="lforms-builder-options-panel" id="lforms-builder-options-tab" data-builder-options-tab disabled><?php esc_html_e( 'Field options', 'logical-forms' ); ?></button></div>
					<div class="lforms-builder-field-message" role="status" aria-live="polite" data-builder-field-message hidden></div>
					<div id="lforms-builder-add-panel" class="lforms-builder-add-panel" role="tabpanel" aria-labelledby="lforms-builder-add-tab" data-builder-add-panel>
					<div class="lforms-builder-sidebar-heading"><h2 id="lforms-drag-add-heading"><?php esc_html_e( 'Add fields', 'logical-forms' ); ?></h2><label class="lforms-builder-search"><span class="screen-reader-text"><?php esc_html_e( 'Search fields', 'logical-forms' ); ?></span><input type="search" placeholder="<?php esc_attr_e( 'Search fields…', 'logical-forms' ); ?>" data-drag-search autocomplete="off"></label></div>
					<div class="lforms-drag-palette" data-drag-palette>
						<?php
						foreach ( $persistent ? $categories : [ 'all' => '' ] as $category => $label ) {
							$buttons = $persistent ? ( $category_types[ $category ] ?? [] ) : $types;

							if ( ! $buttons ) {
								continue;
							}

							if ( $persistent ) {
								echo '<details class="lforms-builder-category" data-field-category="' . esc_attr( $category ) . '" open><summary>' . esc_html( $label ) . '</summary><div class="lforms-builder-category-fields" data-drag-palette-items>';
							}

							foreach ( $buttons as $key => $type ) {
								?>
							<button type="button" class="lforms-drag-type" data-drag-type="<?php echo esc_attr( $key ); ?>"><?php echo \LogicalForms\UI\Icons::render( $type['icon'], 'lforms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php echo esc_html( $type['label'] ); ?></span></button>
								<?php
							}

							if ( $persistent ) {
								echo '</div></details>';
							}
						}
						?>
					</div>
					<p class="lforms-builder-no-results" data-drag-no-results hidden><?php esc_html_e( 'No matching fields.', 'logical-forms' ); ?></p>
					</div>
					<div id="lforms-builder-options-panel" class="lforms-builder-options" role="tabpanel" aria-labelledby="lforms-builder-options-tab" data-builder-options-panel hidden><h2 data-builder-field-heading></h2><div data-builder-options></div></div>
					<div class="lforms-builder-sidebar-footer"><p><?php esc_html_e( 'Click to add. Drag to place.', 'logical-forms' ); ?></p><small><?php echo esc_html( $persistent ? __( 'Save your changes before leaving.', 'logical-forms' ) : __( 'Changes reset when you reload.', 'logical-forms' ) ); ?></small></div>
				</aside>
				<main class="lforms-drag-form" aria-label="<?php esc_attr_e( 'Form canvas', 'logical-forms' ); ?>" data-drag-scroller>
					<noscript><p><?php esc_html_e( 'JavaScript is required for this drag-and-drop experiment.', 'logical-forms' ); ?></p></noscript>
					<div class="lforms-builder-notice" role="alert" data-builder-notice hidden></div>
					<div class="lforms-drag-board" data-drag-board></div>
				</main>
			</div>
			<p class="lforms-drag-status screen-reader-text" role="status" aria-live="polite" data-drag-status><?php esc_html_e( 'Ready to add fields.', 'logical-forms' ); ?></p>
			<?php
			foreach ( $templates as $field_id => $markup ) {
				// Trusted Field renderers own markup escaping; templates remain inert until mounted.
				echo '<template data-builder-field-preview="' . esc_attr( (string) $field_id ) . '">' . $markup['preview'] . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing Field API output.
				echo '<template data-builder-field-options="' . esc_attr( (string) $field_id ) . '">' . $markup['options'] . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing Settings UI output.
			}

			$ui = new Controls(
				[
					'prefix'   => LFORMS_PREFIX,
					'instance' => 'builder-options',
				]
			);

			if ( $persistent ) {
				echo '<template data-builder-submit-template>';
				$this->render_submit_options( $ui );
				echo '</template>';
				echo '<template data-builder-pagination-template>';
				\LogicalForms\Admin\Pagination::render( $ui );
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared icon renderer returns escaped class markup.
				echo '</template><template data-builder-page-header><button type="button" class="lforms-builder-page-header" data-builder-pagination-select>' . \LogicalForms\UI\Icons::render( 'logical-forms-icon-settings' ) . '<span data-builder-first-page></span></button></template>';
			}

			foreach ( $persistent ? [] : $this->fields->definitions() as $key => $definition ) {
				$preview = $this->fields->create(
					'preview',
					[
						'type' => $key,
					]
				)->render(
					'',
					[
						'id_prefix' => 'lforms-builder-native',
						'surface'   => 'builder_preview',
					]
				);
				?>
				<template data-builder-input-template="<?php echo esc_attr( $key ); ?>">
				<?php
				if ( ! is_wp_error( $preview ) ) {
					echo $preview; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared Field API renderer escapes data; trusted providers own input markup.
				}
				?>
				</template>
				<template data-builder-option-template="<?php echo esc_attr( $key ); ?>"><?php $this->fields->create( 'selected', [ 'type' => $key ] )->render_builder_settings( $ui ); ?></template>
				<?php
			}
			?>
			<pre data-drag-document hidden></pre><span data-drag-count hidden></span>
			<div class="lforms-drag-indicator" data-drag-indicator hidden><span></span></div>
		</div>
		<?php
	}
}
