<?php
/**
 * Saved-form builder with provider-rendered field previews and settings.
 *
 * @package LogicalForms\Admin\Forms\Builder
 */

namespace LogicalForms\Admin\Forms\Builder;

use LogicalForms\Admin\ConditionsEditor;
use LogicalForms\Admin\Dashboard\UI\Assets;
use LogicalForms\Admin\Forms\Header;
use LogicalForms\Http\Routes;

use LogicalForms\Settings\Schema;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\ReviewStep;
use LogicalForms\Fields\TaxonomyChoices;
use LogicalForms\Forms;
use LogicalForms\Forms\Settings;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Conditions;
use LogicalForms\UI\Icons;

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
	 * Form persistence and protected field commands.
	 *
	 * @var Forms
	 */
	private Forms $forms;


	/**
	 * Receive the existing catalog without changing the Field API.
	 *
	 * @param Registry $fields Registered field providers.
	 * @param Forms    $forms Real form persistence.
	 */
	public function __construct( Registry $fields, Forms $forms ) {
		$this->fields = $fields;
		$this->forms  = $forms;
	}

	/**
	 * Load only this screen's bundled assets.
	 *
	 * @return array|\WP_Error Saved record or an unavailable-form error.
	 */
	public function load() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Inert read of an authorized saved form.
		$requested = isset( $_GET['form_id'] ) && is_string( $_GET['form_id'] ) ? sanitize_text_field( wp_unslash( $_GET['form_id'] ) ) : '';
		$id        = ctype_digit( $requested ) ? (int) $requested : 0;
		$form      = $this->forms->get( $id );

		if ( is_wp_error( $form ) ) {
			return new \WP_Error( 'settings_not_found', $form->get_error_message() );
		}

		add_filter(
			'admin_body_class',
			[
				$this,
				'body_class',
			]
		);

		Icons::enqueue();
		wp_enqueue_editor();
		wp_enqueue_media();

		$assets = [
			'path'    => LFORMS_PATH . 'build/',
			'version' => LFORMS_VERSION,
		];
		Assets::enqueue_ui_styles( LFORMS_SLUG, $assets );

		$kinds = [
			'css' => 'style',
			'js'  => 'script',
		];

		foreach ( $kinds as $extension => $kind ) {
			$file    = 'build/' . $extension . '/form-builder.min.' . $extension;
			$version = LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file );

			if ( 'style' === $kind ) {
				wp_enqueue_style( 'logical-forms-form-builder', LFORMS_URL . $file, [ 'logical-forms-settings-ui' ], $version );
			} else {
				SettingControls::enqueue();
				$dependencies = [
					'logical-forms-setting-controls',
					'wp-hooks',
				];
				$dependencies = apply_filters( 'logical_forms_builder_script_dependencies', $dependencies );
				wp_enqueue_script( 'logical-forms-form-builder', LFORMS_URL . $file, $dependencies, $version, true );
			}
		}

		Header::enqueue();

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
		return $classes . ' logical-forms-builder-screen';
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
			'button_span'      => __( 'Width', 'logical-forms' ),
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

		ConditionsEditor::render( 0, Conditions::defaults(), false, false, 'submit' );
	}

	/**
	 * Describe the Pro fields the palette can show before their providers register.
	 *
	 * @return array Palette metadata keyed by field type.
	 */
	private function pro_fields(): array {
		return [
			'date'           => [
				'label'    => __( 'Date', 'logical-forms' ),
				'icon'     => 'logical-forms-icon-calendar',
				'category' => 'personal',
				'priority' => 60,
			],
			'time'           => [
				'label'    => __( 'Time', 'logical-forms' ),
				'icon'     => 'logical-forms-icon-clock',
				'category' => 'personal',
				'priority' => 70,
			],
			'rich_text'      => [
				'label'    => __( 'Rich Text', 'logical-forms' ),
				'icon'     => 'logical-forms-icon-paragraph',
				'category' => 'advanced',
				'priority' => 10,
			],
			'page_break'     => [
				'label'    => __( 'Page Break', 'logical-forms' ),
				'icon'     => 'logical-forms-icon-file',
				'category' => 'layout',
				'priority' => 40,
			],
			'review_answers' => [
				'label'    => __( 'Review Answers', 'logical-forms' ),
				'icon'     => 'logical-forms-icon-file',
				'category' => 'layout',
				'priority' => 50,
			],
			'repeater'       => [
				'label'    => __( 'Repeater', 'logical-forms' ),
				'icon'     => 'logical-forms-icon-repeat',
				'category' => 'layout',
				'priority' => 30,
			],
		];
	}

	/**
	 * Sort palette buttons without changing provider registration or tie order.
	 *
	 * @param array $fields Palette metadata keyed by field type.
	 *
	 * @return array Fields in ascending priority and registration order.
	 */
	private function sort_palette_fields( array $fields ): array {
		$positions = array_flip( array_keys( $fields ) );
		uksort(
			$fields,
			static function ( string $left, string $right ) use ( $fields, $positions ): int {
				$priority = $fields[ $left ]['priority'] <=> $fields[ $right ]['priority'];

				if ( 0 !== $priority ) {
					return $priority;
				}

				return $positions[ $left ] <=> $positions[ $right ];
			}
		);

		return $fields;
	}

	/**
	 * Render the shared editor shell with provider-generated field options.
	 *
	 * @param array $view Loaded saved-form view.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
		$types          = [];
		$form           = $view['data']['form'];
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
			$types[ $key ]                       = [
				'icon'              => $definition['icon'],
				'category'          => $definition['category'],
				'priority'          => $definition['priority'],
				'label'             => $definition['label'],
				'value_type'        => $definition['value_type'],
				'value_kind'        => $definition['value_kind'],
				'display_only'      => $definition['display_only'],
				'sensitive'         => $definition['sensitive'],
				'full_row'          => $definition['full_row'] ?? false,
				'review_step'       => $this->fields->get( $key ) instanceof ReviewStep,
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

		foreach ( $this->pro_fields() as $key => $type ) {
			if ( ! isset( $types[ $key ] ) ) {
				$category                            = $type['category'];
				$categories[ $category ]           ??= ucwords( str_replace( '_', ' ', $category ) );
				$category_types[ $category ][ $key ] = $type;
			}
		}

		$rendered  = [];
		$templates = [];
		$renderer  = new Fields( $this->forms, $this->fields );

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

		$form_keys  = [
			'id',
			'title',
			'status',
			'version',
			'definition',
		];
		$config     = [
			'conditionStrings'    => ConditionsEditor::strings(),
			'conditionOperators'  => Conditions::operators(),
			'choicePresets'       => ChoicePresets::catalog(
				[
					'form_id' => $form['id'] ?? null,
					'surface' => 'builder',
				]
			),
			'choiceStrings'       => ChoicesEditor::strings(),
			'taxonomyChoices'     => (object) TaxonomyChoices::catalog(),
			'settingsDefaults'    => Settings::defaults(),
			'types'               => $types,
			'rendered'            => (object) $rendered,
			'form'                => array_intersect_key( $form, array_flip( $form_keys ) ),
			'endpoint'            => Routes::url( 'forms/' . $form['id'] ),
			'calculationEndpoint' => Routes::url( 'forms/' . $form['id'] . '/builder/calculation' ),
			'nonce'               => wp_create_nonce( 'wp_rest' ),
			'strings'             => [
				'calculationValid'    => __( 'Formula is valid.', 'logical-forms' ),
				'calculationSumRows'  => __( 'sum of all rows', 'logical-forms' ),
				'calculationChecking' => __( 'Checking formula…', 'logical-forms' ),
				'calculationFailed'   => __( 'Could not validate the formula.', 'logical-forms' ),
				'calcDependent'       => __( 'Update the formulas that use this field before removing it.', 'logical-forms' ),
				'clearSelection'      => __( 'Clear selection', 'logical-forms' ),
				'resizeField'         => __( 'Resize field', 'logical-forms' ),
				'resizeHelp'          => __( 'Drag to resize. Use arrow keys, Home or End when focused.', 'logical-forms' ),
				'resized'             => __( 'Width updated.', 'logical-forms' ),
				'submitButton'        => __( 'Submit button', 'logical-forms' ),
				'pagination'          => __( 'Pagination', 'logical-forms' ),
				'paginationSettings'  => __( 'Pagination settings', 'logical-forms' ),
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
				'missing'             => __( 'This field is unavailable. The rest of the form can still be edited and submitted. Reactivate its provider to restore this field.', 'logical-forms' ),
				'missingRepeater'     => __( 'Repeater is unavailable. This form can still accept submissions. Previously submitted rows are available in Entries.', 'logical-forms' ),
				'missingPlacement'    => __( 'Reactivate the field provider to change its placement or add fields to it.', 'logical-forms' ),
				'reviewPlacement'     => __( 'Place Review Answers between main rows, outside Sections and Repeaters.', 'logical-forms' ),
				'disableField'        => __( 'Disable field', 'logical-forms' ),
				'disabledField'       => __( 'Disabled for new submissions', 'logical-forms' ),
				/* translators: %s: Field type title. */
				'proField'            => __( '%s is available in Logical Forms Pro. Activate Pro to add this field.', 'logical-forms' ),
				'proCalculation'      => __( 'Calculation is available in Logical Forms Pro. Activate Pro to use it.', 'logical-forms' ),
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
			'logical-forms-form-builder',
			'window.logicalFormsBuilderConfig = window.logicalFormsBuilderConfig || {}; window.logicalFormsBuilderConfig[' . wp_json_encode( $config_id ) . '] = ' . wp_json_encode( $config, $json_flags ) . ';',
			'before'
		);
		?>
		<div class="logical-forms-form-builder logical-forms-settings-ui" data-form-builder data-builder-config="<?php echo esc_attr( $config_id ); ?>">
			<?php
			echo '<h1 class="screen-reader-text">' . esc_html__( 'Form builder', 'logical-forms' ) . '</h1>';
			Header::render(
				$form,
				'build',
				function () use ( $form ): void {
					?>
					<div class="logical-forms-builder-actions">
						<span class="logical-forms-builder-mode" role="status" data-builder-save-state data-save-state="unsaved" hidden><?php esc_html_e( 'Unsaved changes', 'logical-forms' ); ?></span>
						<button type="button" data-drag-undo disabled aria-label="<?php esc_attr_e( 'Undo', 'logical-forms' ); ?>"><?php echo Icons::render( 'logical-forms-icon-undo', 'logical-forms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Undo', 'logical-forms' ); ?></span></button>
						<button type="button" data-drag-clear disabled aria-label="<?php esc_attr_e( 'Clear form', 'logical-forms' ); ?>"><?php echo Icons::render( 'logical-forms-icon-trash', 'logical-forms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Clear', 'logical-forms' ); ?></span></button>
						<?php Header::publishing_actions( $form ); ?>
						<button type="button" class="logical-forms-builder-save" data-builder-save aria-busy="false"><span class="logical-forms-builder-save-spinner" data-builder-save-spinner aria-hidden="true" hidden></span><span data-builder-save-label><?php esc_html_e( 'Save form', 'logical-forms' ); ?></span></button>
					</div>
					<?php
				}
			);
		?>
			<div class="logical-forms-drag-workspace">
				<aside class="logical-forms-drag-sidebar" aria-labelledby="logical-forms-drag-add-heading">
					<div class="logical-forms-builder-sidebar-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Builder sidebar', 'logical-forms' ); ?>"><button type="button" role="tab" aria-selected="true" aria-controls="logical-forms-builder-add-panel" id="logical-forms-builder-add-tab" data-builder-add-tab><?php esc_html_e( 'Add fields', 'logical-forms' ); ?></button><button type="button" role="tab" aria-selected="false" aria-controls="logical-forms-builder-options-panel" id="logical-forms-builder-options-tab" data-builder-options-tab disabled><?php esc_html_e( 'Field options', 'logical-forms' ); ?></button></div>
					<div class="logical-forms-notice logical-forms-notice--info logical-forms-builder-field-message" role="status" aria-live="polite" data-builder-field-message hidden><p></p></div>
					<div id="logical-forms-builder-add-panel" class="logical-forms-builder-add-panel" role="tabpanel" aria-labelledby="logical-forms-builder-add-tab" data-builder-add-panel>
					<div class="logical-forms-builder-sidebar-heading"><h2 id="logical-forms-drag-add-heading"><?php esc_html_e( 'Add fields', 'logical-forms' ); ?></h2><label class="logical-forms-builder-search"><span class="screen-reader-text"><?php esc_html_e( 'Search fields', 'logical-forms' ); ?></span><input type="search" placeholder="<?php esc_attr_e( 'Search fields…', 'logical-forms' ); ?>" data-drag-search autocomplete="off"></label></div>
					<div class="logical-forms-drag-palette" data-drag-palette>
						<?php
						foreach ( $categories as $category => $label ) {
							$buttons = $this->sort_palette_fields( $category_types[ $category ] ?? [] );

							if ( ! $buttons ) {
								continue;
							}

							echo '<details class="logical-forms-builder-category" data-field-category="' . esc_attr( $category ) . '" open><summary>' . esc_html( $label ) . '</summary><div class="logical-forms-builder-category-fields" data-drag-palette-items>';

							foreach ( $buttons as $key => $type ) {
									$locked    = ! isset( $types[ $key ] );
									$attribute = $locked ? 'data-builder-pro-field' : 'data-drag-type';
								?>
								<button type="button" class="logical-forms-drag-type" data-builder-field-label="<?php echo esc_attr( $type['label'] ); ?>" <?php echo esc_attr( $attribute ); ?>="<?php echo esc_attr( $key ); ?>">
									<?php echo Icons::render( $type['icon'], 'logical-forms-builder-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?>
									<span><?php echo esc_html( $type['label'] ); ?></span>
									<?php if ( $locked ) : ?>
										<span class="logical-forms-builder-pro-badge"><?php esc_html_e( 'Pro', 'logical-forms' ); ?></span>
									<?php endif; ?>
								</button>
								<?php
							}

							echo '</div></details>';
						}
						?>
					</div>
					<p class="logical-forms-builder-no-results" data-drag-no-results hidden><?php esc_html_e( 'No matching fields.', 'logical-forms' ); ?></p>
					</div>
					<div id="logical-forms-builder-options-panel" class="logical-forms-builder-options" role="tabpanel" aria-labelledby="logical-forms-builder-options-tab" data-builder-options-panel hidden><h2 data-builder-field-heading></h2><div data-builder-options></div></div>
					<div class="logical-forms-builder-sidebar-footer"><p><?php esc_html_e( 'Click to add. Drag to place.', 'logical-forms' ); ?></p><small><?php esc_html_e( 'Save your changes before leaving.', 'logical-forms' ); ?></small></div>
				</aside>
				<main class="logical-forms-drag-form" aria-label="<?php esc_attr_e( 'Form canvas', 'logical-forms' ); ?>" data-drag-scroller>
					<noscript><p><?php esc_html_e( 'JavaScript is required to use the form builder.', 'logical-forms' ); ?></p></noscript>
					<div class="logical-forms-notice logical-forms-notice--error logical-forms-builder-notice" role="alert" data-builder-notice hidden><p></p></div>
					<div class="logical-forms-drag-board" data-drag-board></div>
				</main>
			</div>
			<p class="logical-forms-drag-status screen-reader-text" role="status" aria-live="polite" data-drag-status><?php esc_html_e( 'Ready to add fields.', 'logical-forms' ); ?></p>
			<?php
			foreach ( $templates as $field_id => $markup ) {
				// Trusted Field renderers own markup escaping; templates remain inert until mounted.
				echo '<template data-builder-field-preview="' . esc_attr( (string) $field_id ) . '">' . $markup['preview'] . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing Field API output.
				echo '<template data-builder-field-options="' . esc_attr( (string) $field_id ) . '">' . $markup['options'] . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Existing Settings UI output.
			}

			$ui = new Controls(
				[
					'prefix'   => LFORMS_SLUG,
					'instance' => 'builder-options',
				]
			);

			echo '<template data-builder-submit-template>';
			$this->render_submit_options( $ui );
			echo '</template>';
			echo '<template data-builder-pagination-template>';
			Pagination::render( $ui );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shared icon renderer returns escaped class markup.
			echo '</template><template data-builder-page-header><button type="button" class="logical-forms-builder-page-header" data-builder-pagination-select>' . Icons::render( 'logical-forms-icon-settings' ) . '<span data-builder-first-page></span></button></template>';

			?>
			<div class="logical-forms-drag-indicator" data-drag-indicator hidden><span></span></div>
			<div class="logical-forms-drag-preview" data-drag-preview aria-hidden="true" hidden></div>
		</div>
		<?php
	}
}
