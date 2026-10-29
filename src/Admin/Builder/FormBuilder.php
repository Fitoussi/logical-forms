<?php
/**
 * Saved-form builder and optional browser-only layout experiment.
 *
 * @package LogicalForms\Admin\Builder
 */

namespace LogicalForms\Admin\Builder;

use LogicalForms\Fields\FieldOptions;
use LogicalForms\Fields\Registry;
use LogicalForms\Fields\Processor;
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
	 * Builder-owned schema-to-controls adapter.
	 *
	 * @var FieldOptionsRenderer
	 */
	private FieldOptionsRenderer $options;

	/**
	 * Receive the existing catalog without changing the Field API.
	 *
	 * @param Registry                  $fields Registered field providers.
	 * @param Forms|null                $forms Optional real form persistence.
	 * @param FieldOptionsRenderer|null $options Option presentation adapter.
	 */
	public function __construct( Registry $fields, ?Forms $forms = null, ?FieldOptionsRenderer $options = null ) {
		$this->fields  = $fields;
		$this->forms   = $forms;
		$this->options = $options ?? new FieldOptionsRenderer();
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
				wp_enqueue_script( 'lforms-form-builder', LFORMS_URL . $file, [], $version, true );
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
	 * Render a decorative icon from a closed local set.
	 *
	 * @param string $name Icon identity.
	 *
	 * @return string Static SVG markup.
	 */
	private function icon( string $name ): string {
		$paths = [
			'text'           => '<path d="M5 5h14M12 5v14M9 19h6M5 5v3M19 5v3"/>',
			'paragraph'      => '<path d="M8 4h13M8 9h13M8 14h13M8 19h9M3 4h1M3 9h1M3 14h1M3 19h1"/>',
			'preview'        => '<path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>',
			'email'          => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
			'acme_reference' => '<path d="m10 3-4 18M18 3l-4 18M4 9h17M3 15h17"/>',
			'undo'           => '<path d="M8 5 3 10l5 5M3 10h11a6 6 0 0 1 0 12" transform="translate(0 -3)"/>',
			'trash'          => '<path d="M4 6h16M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7M14 10v7"/>',
			'close'          => '<path d="m6 6 12 12M18 6 6 18"/>',
		];

		return '<svg class="lforms-builder-icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ( $paths[ $name ] ?? $paths['text'] ) . '</svg>';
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
		$types      = [];
		$form       = $view['data']['form'] ?? null;
		$persistent = null !== $this->forms;
		$list_url   = admin_url( 'admin.php?page=logical-forms-forms' );

		foreach ( $this->fields->definitions() as $key => $definition ) {
			$types[ $key ] = [
				'label'    => $definition['label'],
				'settings' => FieldOptions::values( [], $definition['settings'] ),
				'editable' => $this->options->supports( $definition['settings'] ),
			];
		}

		$rendered = [];

		if ( $form ) {
			$renderer = new Fields( $this->forms, new Processor( $this->fields ), $this->fields );

			foreach ( $form['definition']['fields'] as $field_id => $field ) {
				$result = $renderer->markup( $form['id'], $field_id, $field, $form );

				if ( ! is_wp_error( $result ) ) {
					$rendered[ $field_id ] = $result;
				}
			}
		}

		$config = [
			'settingsDefaults' => Settings::defaults(),
			'types'            => $types,
			'rendered'         => (object) $rendered,
			'form'             => $form,
			'persistent'       => $persistent,
			'endpoint'         => $form ? \LogicalForms\Http\Routes::url( 'forms/' . $form['id'] ) : '',
			'nonce'            => $persistent ? wp_create_nonce( 'wp_rest' ) : '',
			'strings'          => [
				'automaticWidth'      => __( 'Automatic width', 'logical-forms' ),
				'resizeField'         => __( 'Resize field', 'logical-forms' ),
				'resizeSubmit'        => __( 'Resize submit button', 'logical-forms' ),
				'resizeHelp'          => __( 'Drag to resize. Use arrow keys, Home or End when focused. Delete restores automatic submit width.', 'logical-forms' ),
				'resized'             => __( 'Width updated.', 'logical-forms' ),
				'submitButton'        => __( 'Submit button', 'logical-forms' ),
				'buttonOptions'       => __( 'Button options', 'logical-forms' ),
				'fieldOptions'        => __( 'Field options', 'logical-forms' ),
				'editSubmit'          => __( 'Edit submit button', 'logical-forms' ),
				'saved'               => __( 'Saved', 'logical-forms' ),
				'unsaved'             => __( 'Unsaved changes', 'logical-forms' ),
				'saving'              => __( 'Saving…', 'logical-forms' ),
				'failed'              => __( 'The form could not be saved. Your edits are still here.', 'logical-forms' ),
				'confirmFieldDelete'  => __( 'Delete this field? Its saved entry data will be permanently deleted when you save the form.', 'logical-forms' ),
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
				'newRow'              => __( 'New row', 'logical-forms' ),
				'inRow'               => __( 'Insert in row', 'logical-forms' ),
				'duplicate'           => __( 'Duplicate', 'logical-forms' ),
				'duplicated'          => __( 'Field duplicated.', 'logical-forms' ),
				'remove'              => __( 'Remove', 'logical-forms' ),
				'row'                 => __( 'Row', 'logical-forms' ),
				'fieldId'             => __( 'Field ID', 'logical-forms' ),
				'field'               => __( 'Field', 'logical-forms' ),
				'fields'              => __( 'fields', 'logical-forms' ),
				'rows'                => __( 'rows', 'logical-forms' ),
				'cleared'             => __( 'Form cleared.', 'logical-forms' ),
				'undone'              => __( 'Last change undone.', 'logical-forms' ),
				'unchanged'           => __( 'Field stays in its current position.', 'logical-forms' ),
			],
		];
		?>
		<div class="lforms-drag-prototype" data-drag-prototype data-builder-persistent="<?php echo $persistent ? 'true' : 'false'; ?>" data-drag-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<?php
			if ( $persistent && $form ) {
				echo '<h1 class="screen-reader-text">' . esc_html__( 'Form builder', 'logical-forms' ) . '</h1>';
				\LogicalForms\Admin\FormHeader::render(
					$form,
					'build',
					function () use ( $form ): void {
						?>
						<div class="lforms-builder-actions">
							<span class="lforms-builder-mode" role="status" data-builder-save-state><?php esc_html_e( 'Saved', 'logical-forms' ); ?></span>
							<button type="button" data-drag-undo disabled aria-label="<?php esc_attr_e( 'Undo', 'logical-forms' ); ?>"><?php echo $this->icon( 'undo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Undo', 'logical-forms' ); ?></span></button>
							<button type="button" data-drag-clear disabled aria-label="<?php esc_attr_e( 'Clear form', 'logical-forms' ); ?>"><?php echo $this->icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Clear', 'logical-forms' ); ?></span></button>
							<a class="lforms-builder-preview" href="<?php echo esc_url( FrontendController::preview_url( $form['id'] ) ); ?>" target="_blank" rel="noopener" aria-label="<?php esc_attr_e( 'Preview saved form', 'logical-forms' ); ?>" title="<?php esc_attr_e( 'Preview the last saved version of this form.', 'logical-forms' ); ?>"><?php echo $this->icon( 'preview' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Preview', 'logical-forms' ); ?></span></a>
							<button type="button" class="lforms-builder-save" data-builder-save disabled><span><?php esc_html_e( 'Save form', 'logical-forms' ); ?></span></button>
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
						<button type="button" data-drag-undo disabled><?php echo $this->icon( 'undo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Undo', 'logical-forms' ); ?></span></button>
						<button type="button" data-drag-clear disabled aria-label="<?php esc_attr_e( 'Clear form', 'logical-forms' ); ?>"><?php echo $this->icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php esc_html_e( 'Clear', 'logical-forms' ); ?></span></button>
						<a class="lforms-builder-close" href="<?php echo esc_url( $list_url ); ?>" aria-label="<?php esc_attr_e( 'Close builder', 'logical-forms' ); ?>"><?php echo $this->icon( 'close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?></a>
					</div>
				</header>
				<?php
			}
			?>
			<div class="lforms-drag-workspace">
				<aside class="lforms-drag-sidebar" aria-labelledby="lforms-drag-add-heading">
					<div class="lforms-builder-sidebar-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Builder sidebar', 'logical-forms' ); ?>"><button type="button" role="tab" aria-selected="true" aria-controls="lforms-builder-add-panel" id="lforms-builder-add-tab" data-builder-add-tab><?php esc_html_e( 'Add fields', 'logical-forms' ); ?></button><button type="button" role="tab" aria-selected="false" aria-controls="lforms-builder-options-panel" id="lforms-builder-options-tab" data-builder-options-tab disabled><?php esc_html_e( 'Field options', 'logical-forms' ); ?></button></div>
					<div id="lforms-builder-add-panel" class="lforms-builder-add-panel" role="tabpanel" aria-labelledby="lforms-builder-add-tab" data-builder-add-panel>
					<div class="lforms-builder-sidebar-heading"><h2 id="lforms-drag-add-heading"><?php esc_html_e( 'Add fields', 'logical-forms' ); ?></h2><label class="lforms-builder-search"><span class="screen-reader-text"><?php esc_html_e( 'Search fields', 'logical-forms' ); ?></span><input type="search" placeholder="<?php esc_attr_e( 'Search fields…', 'logical-forms' ); ?>" data-drag-search autocomplete="off"></label></div>
					<div class="lforms-drag-palette" data-drag-palette>
						<?php
						foreach ( $types as $key => $type ) {
							?>
							<button type="button" class="lforms-drag-type" data-drag-type="<?php echo esc_attr( $key ); ?>"><?php echo $this->icon( $key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static SVG set. ?><span><?php echo esc_html( $type['label'] ); ?></span></button>
							<?php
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
			}

			$processor = new Processor( $this->fields );

			foreach ( $persistent ? [] : $this->fields->definitions() as $key => $definition ) {
				$preview = $processor->render(
					'preview',
					[
						'type' => $key,
					],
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
				<template data-builder-option-template="<?php echo esc_attr( $key ); ?>"><?php $this->options->render( $ui, 'selected', $definition['settings'], $types[ $key ]['settings'] ); ?></template>
				<?php
			}
			?>
			<pre data-drag-document hidden></pre><span data-drag-count hidden></span>
			<div class="lforms-drag-indicator" data-drag-indicator hidden><span></span></div>
		</div>
		<?php
	}
}
