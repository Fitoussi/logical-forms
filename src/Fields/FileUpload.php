<?php
/**
 * File selection backed by owned WordPress attachments.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\Dashboard\UI\Controls as UI;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Messages;
use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describe and validate files; Uploads owns filesystem and attachment writes.
 */
class FileUpload extends Field {

	/**
	 * Maximum references supported by a single File Upload field.
	 */
	private const MAX_FILES = 50;

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'file_upload';

	/**
	 * Both selection modes store a list of attachment ID strings.
	 *
	 * @var string
	 */
	protected string $value_type = 'string_list';

	/**
	 * Builder palette category.
	 *
	 * @var string
	 */
	protected string $category = 'advanced';

	/**
	 * Shared upload artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-upload';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Title.
	 */
	public function get_title(): string {
		return __( 'File Upload', 'logical-forms' );
	}

	/**
	 * Accept visibility rules without exposing opaque attachment IDs as rule choices.
	 *
	 * @return array No comparison sources in this milestone.
	 */
	public function get_condition_inputs(): array {
		return [];
	}

	/**
	 * Declare file constraints without text-only settings.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                  = $this->common_settings( $this->get_title() );
		$settings['multiple']      = $this->checkbox_setting( [ 'label' => __( 'Allow multiple files', 'logical-forms' ) ] );
		$settings['allowed_types'] = [
			'type'       => 'upload_types',
			'value_type' => 'string_list',
			'label'      => __( 'Allowed file types', 'logical-forms' ),
			'default'    => [ 'jpg', 'jpeg', 'png', 'webp', 'pdf' ],
			'group'      => 'general',
			'attributes' => [
				'multiple'              => true,
				'data-setting-enhanced' => 'true',
			],
			'tooltip'    => __( 'Choose the file types this field accepts. Once a file is attached to an entry, anyone with its download link can access it.', 'logical-forms' ),
		];
		$settings['max_size']      = $this->text_setting(
			[
				'type'       => 'number',
				'label'      => __( 'Maximum file size (MB)', 'logical-forms' ),
				'default'    => '5',
				'attributes' => [
					'min'  => '0.01',
					'step' => '0.01',
				],
				'tooltip'    => __( 'The server upload limit still applies. This limit is per file.', 'logical-forms' ),
			]
		);
		$settings['max_files']     = $this->text_setting(
			[
				'type'       => 'number',
				'value_type' => 'integer',
				'label'      => __( 'Maximum files', 'logical-forms' ),
				'default'    => 5,
				'attributes' => [
					'min'  => 1,
					'max'  => 50,
					'step' => 1,
				],
			]
		);
		$settings['instructions']  = $this->text_setting(
			[
				'label'   => __( 'Upload instructions', 'logical-forms' ),
				'default' => __( 'Drop files here or choose files.', 'logical-forms' ),
				'group'   => 'appearance',
			]
		);
		return $settings;
	}

	/**
	 * Check saved author constraints, independent of a particular server limit.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings ) {
		if (
			! $settings['allowed_types']
			|| array_diff( $settings['allowed_types'], array_keys( Uploads::mimes() ) )
			|| ! is_numeric( $settings['max_size'] )
			|| (float) $settings['max_size'] <= 0
			|| (float) $settings['max_size'] > 1024
			|| $settings['max_files'] < 1
			|| $settings['max_files'] > self::MAX_FILES
		) {
			return new \WP_Error( 'logical_forms_upload_settings', __( 'Choose allowed file types, a positive size limit and a file count between 1 and 50.', 'logical-forms' ) );
		}

		return true;
	}

	/**
	 * Keep the dormant multi-file limit in PHP without displaying it in single mode.
	 *
	 * @param UI     $ui Shared settings renderer.
	 * @param string $key Setting identity.
	 * @param array  $option Declaration.
	 * @param array  $schema Complete declarations.
	 * @param array  $errors Current errors.
	 *
	 * @return void
	 */
	protected function render_builder_setting( UI $ui, string $key, array $option, array $schema, array $errors ): void {
		if ( 'max_files' === $key ) {
			echo '<div data-upload-count-setting' . ( $this->get_setting( 'multiple' ) ? '' : ' hidden' ) . '>';
		}

		parent::render_builder_setting( $ui, $key, $option, $schema, $errors );

		if ( 'max_files' === $key ) {
			echo '</div>';
		}
	}

	/**
	 * Normalize only native attachment references, without uploading or claiming.
	 *
	 * @param mixed $raw Candidate references.
	 *
	 * @return array|\WP_Error ID strings or shape error.
	 */
	public function normalize_value( $raw ) {
		if ( ! is_array( $raw ) || count( $raw ) > self::MAX_FILES || ! array_is_list( $raw ) ) {
			return new \WP_Error( 'logical_forms_upload_invalid', Messages::get( 'upload_invalid', __( 'Choose a valid file.', 'logical-forms' ) ) );
		}

		foreach ( $raw as $id ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]{0,15}$/D', $id ) ) {
				return new \WP_Error( 'logical_forms_upload_invalid', Messages::get( 'upload_invalid', __( 'Choose a valid file.', 'logical-forms' ) ) );
			}
		}

		return array_values( array_unique( $raw ) );
	}

	/**
	 * Provide a native empty list for omitted selections and entry defaults.
	 *
	 * @return array No files.
	 */
	public function empty_value() {
		return [];
	}

	/**
	 * Report emptiness independently of the selected file mode.
	 *
	 * @param mixed $value Native list.
	 *
	 * @return bool Whether no file is selected.
	 */
	public function is_empty( $value ): bool {
		return [] === $value;
	}

	/**
	 * Register the PHP-owned native list with the existing Settings UI lifecycle.
	 *
	 * @return void
	 */
	public static function register_control(): void {
		SettingControls::register( 'upload_types', [ self::class, 'render_types' ], [ self::class, 'submitted_types' ] );
	}

	/**
	 * Preserve native multiple-selection values, including an empty selection.
	 *
	 * @param mixed $raw Submitted types.
	 * @param array $option Shared declaration.
	 *
	 * @return mixed Native candidate.
	 */
	public static function submitted_types( $raw, array $option ) {
		return null === $raw ? [] : $raw;
	}

	/**
	 * Render fixed supported-type options through the shared label/tooltip API.
	 *
	 * @param array $args Owned UI arguments.
	 * @param array $option Setting declaration.
	 * @param array $context Settings context.
	 *
	 * @return string Escaped native selection.
	 */
	public static function render_types( array $args, array $option, array $context ): string {
		$field = new self();
		/* translators: %s: Label of the selected item. */
		$remove_label     = __( 'Remove %s', 'logical-forms' );
		$owned_attributes = [
			'id'                      => $args['id'],
			'name'                    => $args['name'] . '[]',
			'multiple'                => true,
			'size'                    => 5,
			'data-country-search'     => __( 'Search file types', 'logical-forms' ),
			'data-country-remove'     => $remove_label,
			'data-country-no-results' => __( 'No matching file types.', 'logical-forms' ),
		];
		$attributes       = array_replace( $args['attributes'], $owned_attributes );
		ob_start();
		$context['ui']->label( $args );
		$html = '<div class="logical-forms-settings-field">' . ob_get_clean() . '<select' . $field->attributes( $attributes ) . '>';

		foreach ( Uploads::mimes() as $value => $mime ) {
			$label = $value;
			$html .= '<option value="' . esc_attr( $value ) . '"' . selected( in_array( $value, $args['value'], true ), true, false ) . '>' . esc_html( $label ) . '</option>';
		}

		return $html . '</select></div>';
	}

	/**
	 * Enforce the mode's effective count.
	 *
	 * @return int Maximum selected files.
	 */
	public function file_limit(): int {
		return $this->get_setting( 'multiple' ) ? $this->get_setting( 'max_files' ) : 1;
	}

	/**
	 * Resolve upload feedback for PHP staging and the matching browser checks.
	 *
	 * @param string $key Message identity.
	 * @param string $fallback Translated provider text.
	 *
	 * @return string Plain text with effective limits and field overrides.
	 */
	public function upload_message( string $key, string $fallback ): string {
		$tokens = [
			'{max}'   => (string) $this->file_limit(),
			'{size}'  => size_format( $this->byte_limit() ),
			'{types}' => implode( ', ', $this->get_setting( 'allowed_types' ) ),
		];
		return $this->get_validation_message( 'invalid', Messages::get( $key, $fallback, $tokens ) );
	}

	/**
	 * Supply the same field-specific upload messages to local file selection.
	 *
	 * @return array Ordinary validation settings and upload feedback.
	 */
	public function get_validation_options(): array {
		$options                          = parent::get_validation_options();
		$options['upload_limits_message'] = $this->upload_message( 'upload_limits', __( 'Choose an allowed file type within the maximum file size.', 'logical-forms' ) );
		$options['upload_count_message']  = $this->upload_message( 'upload_count', __( 'Too many files selected.', 'logical-forms' ) );
		$options['upload_failed_message'] = $this->upload_message( 'upload_failed', __( 'Upload failed. Please try again.', 'logical-forms' ) );
		return $options;
	}

	/**
	 * Bound file bytes by author settings and this server.
	 *
	 * @return int Effective byte limit.
	 */
	public function byte_limit(): int {
		return min( (int) ( (float) $this->get_setting( 'max_size' ) * MB_IN_BYTES ), wp_max_upload_size() );
	}

	/**
	 * Check attachment existence and constraints; acceptance checks ownership later.
	 *
	 * @param mixed $value Normalized attachment references.
	 * @param array $form Form context.
	 *
	 * @return true|\WP_Error Field validation result.
	 */
	public function validate( $value, array $form ) {
		if ( count( $value ) > $this->file_limit() ) {
			return new \WP_Error( 'logical_forms_upload_invalid', Messages::get( 'upload_count', __( 'Too many files selected.', 'logical-forms' ), [ '{max}' => (string) $this->file_limit() ] ) );
		}

		foreach ( $value as $id ) {
			$file = Uploads::descriptor( (int) $id );

			if ( ! $file || ! is_file( get_attached_file( (int) $id ) ) || ! in_array( $file['extension'], $this->get_setting( 'allowed_types' ), true ) || $file['size'] > $this->byte_limit() ) {
				return new \WP_Error( 'logical_forms_upload_invalid', Messages::get( 'upload_invalid', __( 'A selected file is missing or does not meet this field’s file limits.', 'logical-forms' ) ) );
			}
		}

		return true;
	}

	/**
	 * Render native selection plus preserved references, progressively enhanced in JS.
	 *
	 * @param mixed $value Preserved references.
	 * @param array $attributes Core identity/accessibility attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped field markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		if ( ! empty( $context['owner_entry_edit'] ) ) {
			return $this->render_owner_upload( $value, $attributes, $context['owner_saved_uploads'] ?? [] );
		}

		$files                           = Uploads::browser_files( $this, $value, $context['form']['id'] ?? 0, $context['upload_owner'] ?? '' );
		$attributes['type']              = 'file';
		$attributes['name']             .= '[]';
		$attributes['multiple']          = $this->get_setting( 'multiple' );
		$attributes['accept']            = '.' . implode( ',.', $this->get_setting( 'allowed_types' ) );
		$attributes['required']          = $this->get_setting( 'required' ) && ! $files;
		$attributes['data-upload-input'] = '';
		$preview_class                   = ! empty( $context['read_only'] ) || 'builder_preview' === ( $context['surface'] ?? '' ) ? ' is-preview' : '';
		$html                            = '<div class="logical-forms-upload' . esc_attr( $preview_class ) . '" data-upload-field data-limit="' . esc_attr( $this->file_limit() ) . '" data-max-bytes="' . esc_attr( $this->byte_limit() ) . '">';
		$html                           .= $this->upload_picker( $attributes, $this->get_setting( 'instructions' ) );
		$html                           .= '<div data-upload-feedback role="status" aria-live="polite"></div><ul class="logical-forms-upload-list" data-upload-list>';

		foreach ( $files as $id => $file ) {
			$html .= '<li class="logical-forms-upload-file" data-upload-id="' . esc_attr( (string) $id ) . '"><div class="logical-forms-upload-details"><span class="logical-forms-upload-name">' . esc_html( $file['name'] ) . '</span><span class="logical-forms-upload-size">' . esc_html( size_format( $file['size'] ) ) . '</span></div><input type="hidden" name="logical_forms[uploads][' . esc_attr( $this->id ) . '][]" value="' . esc_attr( (string) $id ) . '"><label data-upload-remove-native><input type="checkbox" name="logical_forms[remove_uploads][' . esc_attr( $this->id ) . '][]" value="' . esc_attr( (string) $id ) . '">' . esc_html__( 'Remove file', 'logical-forms' ) . '</label><progress max="100" value="100" aria-label="' . esc_attr( $file['name'] ) . '"></progress></li>';
		}

		return $html . '</ul></div>';
	}

	/**
	 * Render the picker on both submission and owner edit surfaces.
	 *
	 * @param array  $attributes Native input attributes.
	 * @param string $instructions Picker description.
	 * @return string Escaped drop area.
	 */
	private function upload_picker( array $attributes, string $instructions ): string {
		$instructions_id                = $attributes['id'] . '-upload-instructions';
		$limits_id                      = $attributes['id'] . '-upload-limits';
		$attributes['aria-describedby'] = trim( ( $attributes['aria-describedby'] ?? '' ) . ' ' . $instructions_id . ' ' . $limits_id );
		$html                           = '<div class="logical-forms-upload-dropzone" data-upload-dropzone>';
		$html                          .= '<svg class="logical-forms-upload-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="' . esc_url( LFORMS_URL . 'assets/icons.svg#upload' ) . '"></use></svg>';
		$html                          .= '<div id="' . esc_attr( $instructions_id ) . '" data-upload-instructions>' . esc_html( $instructions ) . '</div>';
		$html                          .= '<span class="logical-forms-upload-select" data-upload-select data-single-label="' . esc_attr__( 'Select file', 'logical-forms' ) . '" data-multiple-label="' . esc_attr__( 'Select files', 'logical-forms' ) . '">' . ( ! empty( $attributes['multiple'] ) ? esc_html__( 'Select files', 'logical-forms' ) : esc_html__( 'Select file', 'logical-forms' ) ) . '</span>';
		return $html . '<div class="logical-forms-upload-limits" id="' . esc_attr( $limits_id ) . '">' . esc_html( implode( ', ', $this->get_setting( 'allowed_types' ) ) . ' · ' . size_format( $this->byte_limit() ) ) . '</div><input' . $this->attributes( $attributes ) . '></div>';
	}

	/**
	 * Render native file changes that travel with the rest of the owner's draft.
	 *
	 * @param array $value Authorized saved and staged IDs.
	 * @param array $attributes Standard input attributes.
	 * @param array $saved The entry's current file IDs.
	 * @return string Escaped owner controls.
	 */
	private function render_owner_upload( array $value, array $attributes, array $saved ): string {
		$field_id               = esc_attr( (string) $this->get_id() );
		$references             = 'logical_forms[edit_files][' . $field_id . '][]';
		$uploads                = 'logical_forms[edit_uploads][' . $field_id . ']';
		$multiple               = $this->get_setting( 'multiple' );
		$primary_slot           = ! $multiple && $value ? reset( $value ) : '0';
		$attributes['type']     = 'file';
		$attributes['accept']   = '.' . implode( ',.', $this->get_setting( 'allowed_types' ) );
		$attributes['name']     = $uploads . '[' . $primary_slot . '][]';
		$attributes['multiple'] = $multiple;
		$attributes['required'] = false;
		$html                   = '<div class="logical-forms-upload" data-upload-native="true"><input type="hidden" name="' . esc_attr( $references ) . '" value=""><ul class="logical-forms-upload-list">';

		foreach ( $value as $id ) {
			$file  = Uploads::descriptor( (int) $id );
			$name  = $file['name'] ?? __( 'File unavailable', 'logical-forms' );
			$html .= '<li class="logical-forms-upload-file"><div class="logical-forms-upload-details"><span class="logical-forms-upload-name">' . esc_html( $name ) . '</span>';

			if ( ! in_array( $id, $saved, true ) ) {
				$html .= '<span class="logical-forms-upload-size">' . esc_html__( 'Pending save', 'logical-forms' ) . '</span>';
			}

			$html .= '</div><input type="hidden" name="' . esc_attr( $references ) . '" value="' . esc_attr( $id ) . '"><label data-upload-remove-native><input type="checkbox" name="logical_forms[edit_remove_uploads][' . $field_id . '][]" value="' . esc_attr( $id ) . '">' . esc_html__( 'Remove', 'logical-forms' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span></label>';

			if ( $primary_slot !== $id ) {
				$replacement = [
					'id'       => $attributes['id'] . '-replace-' . $id,
					'name'     => $uploads . '[' . $id . '][]',
					'multiple' => false,
				];
				$picker      = array_replace( $attributes, $replacement );
				$html       .= '<label>' . esc_html__( 'Replace file', 'logical-forms' ) . '<span class="screen-reader-text"> ' . esc_html( $name ) . '</span><input' . $this->attributes( $picker ) . '></label>';
			}

			$html .= '</li>';
		}

		$label = '0' === $primary_slot ? $this->get_setting( 'instructions' ) : __( 'Replace file', 'logical-forms' );
		return $html . '</ul>' . $this->upload_picker( $attributes, $label ) . '<div class="logical-forms-upload-selection" data-upload-selection role="status" aria-live="polite"></div></div>';
	}

	/**
	 * Provide readable links for message/CSV contexts and safe links for details.
	 *
	 * @param mixed  $value Saved IDs.
	 * @param string $context Destination format.
	 *
	 * @return string Formatted value.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		$output = [];
		$html   = 'html' === $context;
		$print  = 'print' === $context;

		foreach ( $value as $id ) {
			$file = Uploads::descriptor( (int) $id );

			if ( ! $file ) {
				if ( 'csv' === $context ) {
					/* translators: %d: missing uploaded file identity. */
					$output[] = sprintf( __( 'Unavailable file #%d', 'logical-forms' ), $id );
				} else {
					$output[] = esc_html__( 'File unavailable', 'logical-forms' );
				}

				continue;
			}

			if ( $html || $print ) {
				$name     = esc_html( $file['name'] );
				$label    = $html ? '<a href="' . esc_url( $file['url'] ) . '">' . $name . '</a>' : $name;
				$output[] = $label . ' (' . esc_html( size_format( $file['size'] ) ) . ')';
			} else {
				$output[] = $file['url'];
			}
		}

		return implode( $html || $print ? '<br>' : "\n", $output );
	}

	/**
	 * Index names and MIME types, without indexing binary file contents.
	 *
	 * @param mixed $value Saved IDs.
	 *
	 * @return array Existing entry index descriptors.
	 */
	public function get_query_values( $value ) {
		$rows = [
			[
				'component' => 'count',
				'ordinal'   => 0,
				'kind'      => 'number',
				'value'     => (string) count( $value ),
			],
		];

		foreach ( $value as $ordinal => $id ) {
			$file = Uploads::descriptor( (int) $id );

			if ( $file ) {
				$rows[] = [
					'component' => '',
					'ordinal'   => $ordinal,
					'kind'      => 'text',
					'value'     => $file['name'],
				];
				$rows[] = [
					'component' => 'mime',
					'ordinal'   => $ordinal,
					'kind'      => 'text',
					'value'     => $file['mime'],
				];
			}
		}

		return $rows;
	}
}
