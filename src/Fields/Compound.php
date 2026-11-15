<?php
/**
 * Shared behavior for one field composed of named text/select inputs.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\SettingControls;
use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share input settings and value processing without creating child field objects.
 */
abstract class Compound extends Field {

	/**
	 * Maximum number of Unicode code points per normalized submitted part.
	 */
	private const INPUT_MAX_LENGTH = 255;

	/**
	 * Named components remain grouped within one repeating child value.
	 *
	 * @return bool Whether this provider supports repeating rows.
	 */
	public function supports_repeater(): bool {
		return 'name' === $this->type || 'address' === $this->type;
	}

	/**
	 * Name and Address expose real labels for their component inputs.
	 *
	 * @return bool Whether component label placement applies.
	 */
	public function supports_sub_labels(): bool {
		return true;
	}

	/**
	 * Enable the bundled compound providers without opting in extension types.
	 *
	 * @return bool Whether this type supplies initial named input values.
	 */
	public function supports_prefill(): bool {
		return 'name' === $this->type || 'address' === $this->type;
	}

	/**
	 * Merge supplied parts over configured defaults only for initial population.
	 *
	 * @param mixed $raw Native partial map, or an empty map to clear all inputs.
	 *
	 * @return array|\WP_Error Complete normalized map or provider error.
	 */
	public function normalize_prefill_value( $raw ) {
		if ( ! is_array( $raw ) ) {
			return $this->invalid_value( false );
		}

		return parent::normalize_prefill_value( [] === $raw ? $this->empty_value() : array_replace( $this->default_value(), $raw ) );
	}

	/**
	 * Compound values retain their named input map.
	 *
	 * @var string
	 */
	protected string $value_type = 'object';

	/**
	 * Named text inputs use WordPress single-line normalization.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'text';

	/**
	 * Declare stable input keys and their initial settings.
	 *
	 * @return array Input configurations in canonical order.
	 */
	abstract public static function input_defaults(): array;

	/**
	 * Retain every declared component, including currently disabled inputs.
	 *
	 * @return array Input keys and configured labels.
	 */
	public function get_export_columns(): array {
		$columns = [];

		foreach ( $this->get_inputs() as $key => $input ) {
			$columns[ $key ] = $input['label'];
		}

		return $columns;
	}

	/**
	 * Declare ordinary Settings UI controls for one predefined input.
	 *
	 * @param array $input Configured input, including its stable key.
	 * @param array $context Owning settings surface and UI instance.
	 *
	 * @return array Setting declarations in display order.
	 */
	protected function get_input_settings_fields( array $input, array $context ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Providers can specialize controls by input and surface.
		return [
			'label'       => $this->text_setting( [ 'label' => __( 'Label', 'logical-forms' ) ] ),
			'placeholder' => $this->placeholder_setting(),
			'description' => $this->textarea_setting( [ 'label' => __( 'Description', 'logical-forms' ) ] ),
			'default'     => $this->text_setting( [ 'label' => __( 'Default value', 'logical-forms' ) ] ),
			'required'    => $this->required_setting(),
		];
	}

	/**
	 * Render predefined input sections in PHP; JavaScript only binds draft edits.
	 *
	 * @param array $args Owned JSON-control identity, value and feedback.
	 * @param array $context Settings context containing the shared UI instance.
	 * @param bool  $reorder Whether this provider permits input reordering.
	 *
	 * @return string Escaped editor markup, including native settings controls.
	 */
	protected function render_inputs_editor( array $args, array $context, bool $reorder ): string {
		$kind       = $this->get_type();
		$identity   = [
			'id'                        => $args['id'],
			'name'                      => $args['name'],
			'type'                      => 'hidden',
			'value'                     => wp_json_encode( $args['value'] ),
			'data-' . $kind . '-inputs' => 'true',
		];
		$attributes = array_replace( $args['attributes'], $identity );
		ob_start();

		try {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Field::attributes escapes the owned hidden-control attributes.
			echo '<div class="logical-forms-settings-field logical-forms-' . esc_attr( $kind ) . '-editor" data-' . esc_attr( $kind ) . '-inputs-editor><h3 class="logical-forms-settings-heading">' . esc_html( $args['label'] ) . '</h3><input' . $this->attributes( $attributes ) . '><div data-' . esc_attr( $kind ) . '-input-rows>';

			foreach ( $args['value'] as $input ) {
				$key      = $input['key'];
				$settings = apply_filters( 'logical_forms_compound_input_settings', $this->get_input_settings_fields( $input, $context ), $this, $input, $context );
				echo '<details data-' . esc_attr( $kind ) . '-input-row="' . esc_attr( $key ) . '"><summary>';

				if ( $reorder ) {
					echo '<button type="button" data-' . esc_attr( $kind ) . '-input-handle aria-label="' . esc_attr( __( 'Move input. Use Alt and Up or Down to reorder.', 'logical-forms' ) . ' ' . $input['label'] ) . '">⠿</button>';
				}

				echo '<input type="checkbox" data-' . esc_attr( $kind ) . '-input-enabled aria-label="' . esc_attr( __( 'Enable input', 'logical-forms' ) . ' ' . $input['label'] ) . '"' . checked( $input['enabled'], true, false ) . '><span data-' . esc_attr( $kind ) . '-input-title>' . esc_html( $input['label'] ) . '</span><span class="logical-forms-icon logical-forms-icon-settings logical-forms-' . esc_attr( $kind ) . '-input-settings" aria-hidden="true"></span></summary><div>';

				foreach ( $settings as $setting => $option ) {
					$this->render_input_setting( $args, $input, $setting, $option, $context );
				}

				echo '</div></details>';
			}

			echo '</div>';

			if ( '' !== $args['error'] ) {
				echo '<p class="logical-forms-builder-option-error">' . esc_html( $args['error'] ) . '</p>';
			}

			echo '</div>';
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	/**
	 * Reuse the ordinary control adapter and expose the final PHP markup.
	 *
	 * @param array  $args Parent JSON-control identity.
	 * @param array  $input Configured input.
	 * @param string $key Setting key within this input.
	 * @param array  $option Setting declaration, including presentation attributes.
	 * @param array  $context Owning settings UI and surface.
	 *
	 * @return void
	 */
	protected function render_input_setting( array $args, array $input, string $key, array $option, array $context ): void {
		$control       = [
			'id'              => $args['id'] . '-' . $input['key'] . '-' . $key,
			'name'            => 'input_settings[' . $args['id'] . '][' . $input['key'] . '][' . $key . ']',
			'label'           => $option['label'],
			'description'     => $option['description'],
			'value'           => $input[ $key ] ?? $option['default'],
			'unchecked_value' => null,
			'attributes'      => [
				'data-' . $this->get_type() . '-input-setting' => $key,
				'aria-label' => $input['key'] . ' ' . $option['label'],
			],
		];
		$text_controls = [ 'text', 'textarea' ];

		if ( in_array( $option['type'], $text_controls, true ) ) {
			$control['attributes']['maxlength'] = 'description' === $key ? 1000 : 255;
		}

		ob_start();

		try {
			SettingControls::render( $context['ui'], $control, $option, $context );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$html = apply_filters( 'logical_forms_compound_input_setting_html', $html, $this, $input, $key, $option, $context );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared Settings UI and trusted output filters own escaping.
	}

	/**
	 * Normalize input text and derive the group marker from required inputs.
	 *
	 * @param array $settings Native candidate settings.
	 *
	 * @return array Settings with the derived common marker.
	 */
	public function normalize_settings( array $settings ): array {
		$settings['required'] = false;
		$text_keys            = [
			'label',
			'placeholder',
			'default',
			'description',
		];

		foreach ( is_array( $settings['inputs'] ?? null ) ? $settings['inputs'] : [] as $index => $input ) {
			if ( ! is_array( $input ) ) {
				continue;
			}

			foreach ( $text_keys as $key ) {
				$value = $input[ $key ] ?? null;

				if ( is_string( $value ) && 1 === preg_match( '//u', $value ) ) {
					$input[ $key ] = 'description' === $key ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
				}
			}

			$settings['inputs'][ $index ] = $input;

			if ( true === ( $input['enabled'] ?? null ) && true === ( $input['required'] ?? null ) ) {
				$settings['required'] = true;
			}
		}

		return $settings;
	}

	/**
	 * Check provider-owned input configuration, not a global list of value keys.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Settings outcome.
	 */
	public function validate_settings( array $settings ) {
		$defaults  = static::input_defaults();
		$keys      = array_keys( $defaults[0] );
		$names     = array_column( $defaults, 'key' );
		$seen      = [];
		$enabled   = false;
		$text_keys = [ 'label', 'placeholder', 'default', 'description' ];

		if ( count( $settings['inputs'] ) !== count( $names ) ) {
			return $this->invalid_settings();
		}

		foreach ( $settings['inputs'] as $input ) {
			if (
				! is_array( $input )
				|| array_diff( $keys, array_keys( $input ) )
				|| array_diff( array_keys( $input ), $keys )
				|| ! in_array( $input['key'], $names, true )
				|| isset( $seen[ $input['key'] ] )
				|| ! is_bool( $input['enabled'] )
				|| ! is_bool( $input['required'] )
			) {
				return $this->invalid_settings();
			}

			foreach ( $text_keys as $key ) {
				if ( ! is_string( $input[ $key ] ) || mb_strlen( $input[ $key ] ) > ( 'description' === $key ? 1000 : 255 ) ) {
					return $this->invalid_settings();
				}
			}

			if ( '' === trim( $input['label'] ) ) {
				return $this->invalid_settings();
			}

			$seen[ $input['key'] ] = true;
			$enabled               = $enabled || $input['enabled'];
		}

		return $enabled ? true : $this->invalid_settings();
	}

	/**
	 * Hide the derived parent Required setting without mutating cached declarations.
	 *
	 * @return array Editable declarations.
	 */
	protected function get_builder_settings_fields(): array {
		$settings = parent::get_builder_settings_fields();
		unset( $settings['required'] );
		return $settings;
	}

	/**
	 * Describe inputs in configured visual order, retaining disabled identities.
	 *
	 * @return array Metadata keyed by part.
	 */
	public function get_inputs(): array {
		$inputs = [];

		foreach ( $this->get_setting( 'inputs', static::input_defaults() ) as $input ) {
			$inputs[ $input['key'] ] = $input;
		}

		return $inputs;
	}

	/**
	 * Expose all parts in the entry editor, retaining existing requirements.
	 *
	 * @param array $context Render context.
	 *
	 * @return array Input metadata keyed by part.
	 */
	protected function render_inputs( array $context ): array {
		return 'entry_edit' === ( $context['surface'] ?? '' ) ? $this->entry_edit_inputs() : $this->get_inputs();
	}

	/**
	 * Make disabled parts available as optional inputs for saved entry edits.
	 *
	 * @return array Input metadata keyed by part.
	 */
	private function entry_edit_inputs(): array {
		$inputs = $this->get_inputs();

		foreach ( $inputs as $key => $input ) {
			if ( ! $input['enabled'] ) {
				$inputs[ $key ]['enabled']  = true;
				$inputs[ $key ]['required'] = false;
			}
		}

		return $inputs;
	}

	/**
	 * Process edits with all parts available on a temporary field instance.
	 *
	 * @param mixed $raw Raw field value.
	 * @param array $form Form context.
	 * @param array $context Validation context.
	 *
	 * @return array|\WP_Error Validated value or error.
	 */
	public function process( $raw, array $form = [], array $context = [] ) {
		if ( 'entry_update' === ( $context['operation'] ?? '' ) && empty( $context['submission'] ) && ( $this instanceof Name || $this instanceof Address ) ) {
			$editor                     = clone $this;
			$editor->settings['inputs'] = array_values( $this->entry_edit_inputs() );
			return $editor->process_entry_value( $raw, $form, $context );
		}

		return parent::process( $raw, $form, $context );
	}

	/**
	 * Run the shared field lifecycle on the temporary editor instance.
	 *
	 * @param mixed $raw Raw field value.
	 * @param array $form Form context.
	 * @param array $context Validation context.
	 *
	 * @return array|\WP_Error Validated value or error.
	 */
	private function process_entry_value( $raw, array $form, array $context ) {
		return parent::process( $raw, $form, $context );
	}

	/**
	 * Render a semantic group with separately labeled inputs.
	 *
	 * @return bool Whether the field uses fieldset/legend.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Supply a stable map even when all inputs are empty.
	 *
	 * @return array Blank value.
	 */
	public function empty_value(): array {
		return array_fill_keys( array_column( static::input_defaults(), 'key' ), '' );
	}

	/**
	 * Apply defaults on initial rendering only.
	 *
	 * @return array Initial display value.
	 */
	public function default_value(): array {
		$value = $this->empty_value();

		foreach ( $this->get_inputs() as $key => $input ) {
			$value[ $key ] = $input['enabled'] ? $input['default'] : '';
		}

		return $value;
	}

	/**
	 * Normalize only known string inputs; disabled inputs accept no new content.
	 *
	 * @param mixed $raw Unslashed candidate map.
	 *
	 * @return array|\WP_Error Canonical compound field value.
	 */
	public function normalize_value( $raw ) {
		$value = $this->empty_value();

		if ( ! is_array( $raw ) || array_diff_key( $raw, $value ) ) {
			return $this->invalid_value( false );
		}

		foreach ( $this->get_inputs() as $key => $input ) {
			$part = $raw[ $key ] ?? '';

			if ( ! is_string( $part ) || ( array_key_exists( $key, $raw ) && null === $raw[ $key ] ) || ( ! $input['enabled'] && '' !== $part ) ) {
				return $this->invalid_value( true );
			}

			$value[ $key ] = $this->normalize_input( $part, $key );
		}

		return $value;
	}

	/**
	 * Treat only an entirely blank compound field as empty.
	 *
	 * @param mixed $value Canonical map.
	 *
	 * @return bool Whether every part is blank.
	 */
	public function is_empty( $value ): bool {
		return ! array_filter( $value, 'strlen' );
	}

	/**
	 * Require each enabled input independently.
	 *
	 * @param mixed $value Canonical map.
	 *
	 * @return true|\WP_Error Required outcome with part details.
	 */
	public function validate_required( $value ) {
		$errors = [];

		foreach ( $this->get_inputs() as $key => $input ) {
			if ( $input['enabled'] && $input['required'] && '' === $value[ $key ] ) {
				$errors[ $key ] = [
					'code'    => 'logical_forms_required',
					'message' => __( 'This input is required.', 'logical-forms' ),
				];
			}
		}

		return $errors ? $this->missing_inputs( $errors ) : true;
	}

	/**
	 * Bound text parts without imposing spelling or character-set rules.
	 *
	 * @param mixed $value Canonical map.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Content validation outcome.
	 */
	public function validate( $value, array $form ) {
		$errors = [];

		foreach ( $value as $key => $part ) {
			if ( mb_strlen( $part, 'UTF-8' ) > self::INPUT_MAX_LENGTH ) {
				$errors[ $key ] = [
					'code'    => 'logical_forms_' . $this->type . '_length',
					'message' => self::input_max_length_message(),
				];
			}
		}

		return $errors ? $this->invalid_lengths( $errors ) : true;
	}

	/**
	 * Supply the normalized text limit and feedback for each native text part.
	 *
	 * @return array Shared browser validation options.
	 */
	public function get_validation_options(): array {
		$options                      = parent::get_validation_options();
		$options['input_max_length']  = self::INPUT_MAX_LENGTH;
		$options['input_max_message'] = self::input_max_length_message();
		return $options;
	}

	/**
	 * Resolve the shared message used by both validators.
	 *
	 * @return string Translated text limit message.
	 */
	private static function input_max_length_message(): string {
		/* translators: %d: maximum character count. */
		return Messages::get( 'max_length', sprintf( __( 'Use at most %d characters.', 'logical-forms' ), self::INPUT_MAX_LENGTH ), [ '{max}' => self::INPUT_MAX_LENGTH ] );
	}

	/**
	 * Keep whole-map search order stable independently of presentation settings.
	 *
	 * @param mixed $value Canonical map.
	 *
	 * @return array Whole-map and nonempty part text projections.
	 */
	public function get_query_values( $value ): array {
		$parts = array_filter( $value, 'strlen' );
		$rows  = [];

		if ( $parts ) {
			$rows[] = [
				'component' => '',
				'ordinal'   => 0,
				'kind'      => 'text',
				'value'     => implode( ' ', $parts ),
			];
		}

		foreach ( $parts as $key => $part ) {
			$rows[] = [
				'component' => $key,
				'ordinal'   => 0,
				'kind'      => 'text',
				'value'     => $part,
			];
		}

		return $rows;
	}

	/**
	 * Normalize one string after the shared shape checks.
	 *
	 * @param string $value Unslashed input text.
	 * @param string $key Stable input key.
	 *
	 * @return string Canonical input value.
	 */
	protected function normalize_input( string $value, string $key ): string {
		return sanitize_text_field( $value );
	}

	/**
	 * Report invalid shared input settings.
	 *
	 * @return \WP_Error Settings error.
	 */
	protected function invalid_settings(): \WP_Error {
		return new \WP_Error( 'logical_forms_compound_settings', __( 'Enable at least one input and check its settings.', 'logical-forms' ), [ 'fields' => [ 'inputs' => __( 'Check the input settings.', 'logical-forms' ) ] ] );
	}

	/**
	 * Report malformed or disabled input content.
	 *
	 * @param bool $input Whether a member failed rather than the map itself.
	 *
	 * @return \WP_Error Value shape error.
	 */
	protected function invalid_value( bool $input ): \WP_Error {
		return new \WP_Error( 'logical_forms_' . $this->type . '_shape', $input ? __( 'Send text only for enabled inputs.', 'logical-forms' ) : __( 'Send the named field inputs.', 'logical-forms' ) );
	}

	/**
	 * Report missing required inputs with their individual errors.
	 *
	 * @param array $errors Errors keyed by input.
	 *
	 * @return \WP_Error Required input errors.
	 */
	protected function missing_inputs( array $errors ): \WP_Error {
		return new \WP_Error( 'logical_forms_required', __( 'Complete the required inputs.', 'logical-forms' ), [ 'inputs' => $errors ] );
	}

	/**
	 * Report input text length errors.
	 *
	 * @param array $errors Errors keyed by input.
	 *
	 * @return \WP_Error Input length errors.
	 */
	protected function invalid_lengths( array $errors ): \WP_Error {
		return new \WP_Error( 'logical_forms_' . $this->type . '_length', __( 'Check the field inputs.', 'logical-forms' ), [ 'inputs' => $errors ] );
	}

	/**
	 * Filter one native input while retaining identity and error associations.
	 *
	 * @param array  $attributes Shared parent attributes.
	 * @param array  $identity Input-owned native attributes.
	 * @param string $key Stable input key.
	 * @param array  $context Render context.
	 *
	 * @return array Attributes ready for escaping.
	 */
	protected function input_attributes( array $attributes, array $identity, string $key, array $context ): array {
		$owned     = array_replace( $attributes, $identity );
		$filtered  = apply_filters( 'logical_forms_field_input_attributes', $owned, $key, $this->to_array(), $context['form'] ?? [], $context );
		$filtered  = is_array( $filtered ) ? $filtered : [];
		$protected = [ 'type', 'id', 'name', 'value', 'required', 'disabled', 'aria-invalid', 'aria-describedby' ];

		foreach ( $protected as $attribute ) {
			unset( $filtered[ $attribute ] );
		}

		return array_replace( $filtered, array_intersect_key( $owned, array_flip( $protected ) ) );
	}

	/**
	 * Render an actual input label with its required marker.
	 *
	 * @param string $id Native input ID.
	 * @param array  $input Prepared input settings.
	 *
	 * @return string Escaped label markup.
	 */
	protected function input_label( string $id, array $input ): string {
		return '<label class="logical-forms-sub-label" for="' . esc_attr( $id ) . '">' . esc_html( $input['label'] ) . ( $input['required'] ? '<span class="logical-forms-required"> *</span>' : '' ) . '</label>';
	}

	/**
	 * Render input descriptions and errors using the shared associated IDs.
	 *
	 * @param string $id Native input ID.
	 * @param array  $input Prepared input settings.
	 * @param string $error Current input error.
	 *
	 * @param array  $context Owning form and rendering surface.
	 * @param string $position Side currently being rendered.
	 *
	 * @return string Escaped supporting markup for this side of the input.
	 */
	protected function input_messages( string $id, array $input, string $error, array $context = [], string $position = 'below' ): string {
		$html = '';

		if ( '' !== $input['description'] && $position === $this->get_text_position( 'description', $context ) ) {
			$html .= '<div class="logical-forms-input-description" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( $input['description'] ) . '</div>';
		}

		if ( '' !== $error && $position === $this->get_text_position( 'validation', $context ) ) {
			$html .= '<div class="logical-forms-field-error" id="' . esc_attr( $id . '-error' ) . '">' . esc_html( $error ) . '</div>';
		}

		return $html;
	}

	/**
	 * Place a component's label, supporting text and native control in DOM order.
	 *
	 * @param string $id Native input identity.
	 * @param array  $input Component settings.
	 * @param string $control Already escaped input or select markup.
	 * @param string $error Current component error.
	 * @param array  $context Owning form and rendering surface.
	 *
	 * @return string Component contents without an additional wrapper.
	 */
	protected function input_content( string $id, array $input, string $control, string $error, array $context ): string {
		$label = $this->input_label( $id, $input );
		$html  = 'above' === $this->get_text_position( 'sub_label', $context ) ? $label : '';
		$html .= $this->input_messages( $id, $input, $error, $context, 'above' );
		$html .= $control;
		$html .= 'below' === $this->get_text_position( 'sub_label', $context ) ? $label : '';
		return $html . $this->input_messages( $id, $input, $error, $context, 'below' );
	}
}
