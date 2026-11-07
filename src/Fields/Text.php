<?php
/**
 * Shared single-line text behavior and standard field options.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Fields\Support\InputMask;
use LogicalForms\Admin\Dashboard\UI\Controls as UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Extend this type for simple text-derived fields.
 */
class Text extends Field {

	/**
	 * Native text controls support repeated rows; Rich Text opts out separately.
	 *
	 * @return bool Whether this provider can repeat.
	 */
	public function supports_repeater(): bool {
		$types = [ 'text', 'paragraph', 'email', 'phone', 'url', 'number', 'slider', 'rating', 'date', 'time', 'hidden' ];

		return in_array( $this->type, $types, true );
	}

	/**
	 * Enable reviewed text-derived types; extension types opt in explicitly.
	 *
	 * @return bool Whether the native scalar can be populated initially.
	 */
	public function supports_prefill(): bool {
		$types = [
			'text',
			'paragraph',
			'rich_text',
			'email',
			'phone',
			'url',
			'number',
			'slider',
			'rating',
			'date',
			'time',
			'hidden',
		];

		return in_array( $this->type, $types, true );
	}

	/**
	 * Enable reviewed scalar types; other Text subclasses opt in explicitly.
	 *
	 * @return bool Whether the current type supports scalar uniqueness.
	 */
	public function supports_unique_values(): bool {
		$types = [
			'text',
			'paragraph',
			'email',
			'phone',
			'url',
			'number',
			'date',
			'time',
			'hidden',
		];

		return in_array( $this->type, $types, true );
	}

	/**
	 * Preserve URL path/query case while using normal text equality elsewhere.
	 *
	 * @param string $value Canonical scalar value.
	 *
	 * @return array Indexed equality description.
	 */
	public function get_duplicate_comparison( string $value ): array {
		$comparison = parent::get_duplicate_comparison( $value );

		if ( 'url' === $this->type ) {
			$comparison['kind'] = 'exact';
		}

		return $comparison;
	}

	/**
	 * Plain text providers may expose character limits; formatted types opt out.
	 *
	 * @var bool
	 */
	protected bool $character_limits = true;

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'text';

	/**
	 * Mirror single-line WordPress normalization in live condition sources.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'text';

	/**
	 * Return the translated type title, not a configured field label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Text', 'logical-forms' );
	}

	/**
	 * Declare the available settings using inherited helpers.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                 = parent::get_settings_fields();
		$settings['placeholder']  = $this->placeholder_setting();
		$settings['default']      = $this->textarea_setting(
			[
				'label' => __( 'Default value', 'logical-forms' ),
				'type'  => 'paragraph' === $this->type ? 'textarea' : 'text',
				'group' => 'advanced',
			]
		);
		$settings['autocomplete'] = $this->text_setting(
			[
				'label'   => __( 'Autocomplete', 'logical-forms' ),
				'default' => 'email' === $this->type ? 'email' : '',
				'group'   => 'advanced',
				'tooltip' => __( 'Use a browser autocomplete token, such as email, organization or off. Leave blank for browser defaults.', 'logical-forms' ),
			]
		);

		if ( $this->character_limits ) {
			$labels = [
				'min_length' => __( 'Minimum characters', 'logical-forms' ),
				'max_length' => __( 'Maximum characters', 'logical-forms' ),
			];

			foreach ( $labels as $key => $label ) {
				$settings[ $key ] = $this->text_setting(
					[
						'type'       => 'number',
						'label'      => $label,
						'group'      => 'advanced',
						'attributes' => [
							'min'  => 0,
							'step' => 1,
						],
						'tooltip'    => __( 'Leave blank for no limit. Counts characters, including spaces.', 'logical-forms' ),
					]
				);
			}
		}

		if ( $this->supports_input_mask() ) {
			$settings['input_mask'] = $this->text_setting(
				[
					'label'    => __( 'Input mask', 'logical-forms' ),
					'group'    => 'advanced',
					'sanitize' => false,
					'rules'    => [ 'max_length' => 255 ],
					'tooltip'  => __( '9: digit; a: letter; *: letter or digit. Put an optional ending in […]. Escape a literal token with a backslash. Example: 99999[-9999]. A mask checks format only.', 'logical-forms' ),
				]
			);
		}

		if ( 'text' === $this->type ) {
			$settings['default']['priority']      = 120;
			$settings['autocomplete']['priority'] = 130;
		}

		return $settings;
	}

	/**
	 * Display character limits together in the Builder.
	 *
	 * @return array Compact builder collections.
	 */
	protected function get_builder_setting_rows(): array {
		return [
			'character_limits' => [
				'label'  => __( 'Character limits', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'min_length' => __( 'Min', 'logical-forms' ),
					'max_length' => __( 'Max', 'logical-forms' ),
				],
			],
		];
	}

	/**
	 * Opt in plain Text without enabling masks on its formatted child providers.
	 *
	 * Extensions with a compatible text input may override this method explicitly.
	 *
	 * @return bool Whether this provider offers the mask setting and behavior.
	 */
	protected function supports_input_mask(): bool {
		return 'text' === $this->type;
	}

	/**
	 * Keep the fixed preset interface in PHP and the expression as the sole value.
	 *
	 * @param UI     $ui Scoped Settings UI.
	 * @param string $key Setting identity.
	 * @param array  $option Prepared declaration.
	 * @param array  $schema Complete declarations.
	 * @param array  $errors Keyed Save errors.
	 *
	 * @return void
	 */
	protected function render_builder_setting( UI $ui, string $key, array $option, array $schema, array $errors ): void {
		$limit_keys = [ 'min_length', 'max_length' ];

		if ( isset( $schema['input_mask'] ) && in_array( $key, $limit_keys, true ) ) {
			echo '<div data-mask-limits' . ( '' !== $this->get_setting( 'input_mask', '' ) ? ' hidden' : '' ) . '>';
			parent::render_builder_setting( $ui, $key, $option, $schema, $errors );
			echo '</div>';
			return;
		}

		if ( 'input_mask' !== $key ) {
			parent::render_builder_setting( $ui, $key, $option, $schema, $errors );
			return;
		}

		$pattern = $this->get_setting( $key, '' );
		$options = [ '' => __( 'None', 'logical-forms' ) ];

		foreach ( InputMask::presets( $this ) as $preset ) {
			$options[ $preset['pattern'] ] = $preset['label'];
		}

		$options['__custom'] = __( 'Custom', 'logical-forms' );
		$selection           = isset( $options[ $pattern ] ) ? $pattern : '__custom';

		echo '<div data-mask-settings>';
		$ui->select(
			[
				'id'         => $ui->id( 'field-' . $this->id . '-mask-preset' ),
				'name'       => 'logical_forms_mask_preset[' . $this->id . ']',
				'label'      => __( 'Input mask', 'logical-forms' ),
				'tooltip'    => $option['tooltip'],
				'value'      => $selection,
				'options'    => $options,
				'attributes' => [ 'data-mask-preset' => '' ],
			]
		);
		echo '<div data-mask-custom' . ( '__custom' === $selection ? '' : ' hidden' ) . '>';
		$option['label']   = __( 'Custom pattern', 'logical-forms' );
		$option['tooltip'] = __( 'Example: aa-9999 or 99999[-9999].', 'logical-forms' );
		parent::render_builder_setting( $ui, $key, $option, $schema, $errors );
		echo '</div>';
		echo '</div>';
	}

	/**
	 * Validate optional whole-character limits together and check nonblank defaults.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Configuration outcome.
	 */
	public function validate_settings( array $settings ) {
		if ( $this->supports_input_mask() ) {
			$compiled = InputMask::compile( $settings['input_mask'] );

			if ( is_wp_error( $compiled ) ) {
				return $compiled;
			}

			$value = $this->normalize_value( $settings['default'] );

			if ( is_string( $value ) && ! InputMask::valid( $compiled, $value ) ) {
				$message = $this->mask_message( $compiled );
				return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ 'default' => $message ] ] );
			}

			if ( $compiled['tokens'] ) {
				// Retain dormant limits; the mask owns length until it is removed.
				return parent::validate_settings( $settings );
			}
		}

		if ( ! $this->character_limits ) {
			return parent::validate_settings( $settings );
		}

		$keys = [ 'min_length', 'max_length' ];

		foreach ( $keys as $key ) {
			$value = $settings[ $key ];
			$range = [
				'min_range' => 0,
				'max_range' => 9007199254740991,
			];

			if ( '' !== $value && false === filter_var( $value, FILTER_VALIDATE_INT, [ 'options' => $range ] ) ) {
				$message = __( 'Enter a whole number of characters, or leave blank for no limit.', 'logical-forms' );
				return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ $key => $message ] ] );
			}
		}

		if ( '' !== $settings['min_length'] && '' !== $settings['max_length'] && (int) $settings['min_length'] > (int) $settings['max_length'] ) {
			$message = __( 'Maximum characters must be at least Minimum characters.', 'logical-forms' );
			return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ 'max_length' => $message ] ] );
		}

		$value  = $this->normalize_value( $settings['default'] );
		$result = is_string( $value ) ? $this->validate_character_limits( $value, $settings ) : $value;

		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'logical_forms_settings_invalid', $result->get_error_message(), [ 'fields' => [ 'default' => $result->get_error_message() ] ] );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Enforce character limits on normalized values without truncating submissions.
	 *
	 * @param mixed $value Normalized string.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate( $value, array $form ) {
		if ( $this->supports_input_mask() ) {
			$compiled = InputMask::compile( $this->get_setting( 'input_mask', '' ) );

			if ( is_wp_error( $compiled ) ) {
				return $compiled;
			}

			if ( ! InputMask::valid( $compiled, $value ) ) {
				return new \WP_Error( 'logical_forms_input_mask', $this->mask_message( $compiled ) );
			}
		}

		return $this->character_limits ? $this->validate_character_limits( $value, $this->get_settings() ) : parent::validate( $value, $form );
	}

	/**
	 * Describe the accepted formatted value independently of browser placeholders.
	 *
	 * @param array $compiled Prepared mask positions.
	 *
	 * @return string Translated fallback for the existing invalid-message option.
	 */
	protected function mask_message( array $compiled ): string {
		/* translators: %s: formatted example, such as 000-00-0000. */
		return \LogicalForms\Messages::get( 'input_mask', sprintf( __( 'Use this format: %s.', 'logical-forms' ), $compiled['example'] ), [ '{format}' => $compiled['example'] ] );
	}

	/**
	 * Count Unicode code points, with browser/POST line endings treated identically.
	 *
	 * @param string $value Normalized candidate.
	 * @param array  $settings Native limits.
	 *
	 * @return true|\WP_Error Limit outcome; blank values are owned by Required.
	 */
	protected function validate_character_limits( string $value, array $settings ) {
		if ( '' === $value || ( $this->supports_input_mask() && '' !== ( $settings['input_mask'] ?? '' ) ) ) {
			return true;
		}

		$length = mb_strlen( str_replace( "\r\n", "\n", $value ), 'UTF-8' );

		if ( '' !== $settings['min_length'] && $length < (int) $settings['min_length'] ) {
			/* translators: %d: minimum character count. */
			return new \WP_Error( 'logical_forms_min_length', \LogicalForms\Messages::get( 'min_length', sprintf( __( 'Use at least %d characters.', 'logical-forms' ), (int) $settings['min_length'] ), [ '{min}' => $settings['min_length'] ] ) );
		}

		if ( '' !== $settings['max_length'] && $length > (int) $settings['max_length'] ) {
			/* translators: %d: maximum character count. */
			return new \WP_Error( 'logical_forms_max_length', \LogicalForms\Messages::get( 'max_length', sprintf( __( 'Use at most %d characters.', 'logical-forms' ), (int) $settings['max_length'] ), [ '{max}' => $settings['max_length'] ] ) );
		}

		return true;
	}

	/**
	 * Share limits and exact translated messages with the browser.
	 *
	 * @return array Shared validation options.
	 */
	public function get_validation_options(): array {
		$options = parent::get_validation_options();

		if ( $this->supports_input_mask() && '' !== $this->get_setting( 'input_mask', '' ) ) {
			$compiled = InputMask::compile( $this->get_setting( 'input_mask' ) );

			if ( ! is_wp_error( $compiled ) ) {
				$options['input_mask']   = $compiled;
				$options['mask_message'] = $this->mask_message( $compiled );
			}
		}

		if ( $this->character_limits && array_key_exists( 'min_length', $this->get_settings() ) ) {
			$options['min_length'] = $this->get_setting( 'min_length' );
			$options['max_length'] = $this->get_setting( 'max_length' );
			/* translators: %d: minimum character count. */
			$options['min_message'] = \LogicalForms\Messages::get( 'min_length', sprintf( __( 'Use at least %d characters.', 'logical-forms' ), (int) $options['min_length'] ), [ '{min}' => $options['min_length'] ] );
			/* translators: %d: maximum character count. */
			$options['max_message'] = \LogicalForms\Messages::get( 'max_length', sprintf( __( 'Use at most %d characters.', 'logical-forms' ), (int) $options['max_length'] ), [ '{max}' => $options['max_length'] ] );
		}

		return $options;
	}

	/**
	 * Supply a static initial value without filling missing submitted controls.
	 *
	 * @return string Initial normalized text.
	 */
	public function default_value() {
		$value = $this->normalize_value( $this->get_setting( 'default', '' ) );

		return is_string( $value ) ? $value : '';
	}

	/**
	 * Normalize plain strings while rejecting incompatible shapes.
	 *
	 * @param mixed $raw   Unslashed field value.
	 *
	 * @return string|\WP_Error Single-line string or error.
	 */
	public function normalize_value( $raw ) {
		return is_string( $raw ) ? sanitize_text_field( $raw ) : new \WP_Error( 'logical_forms_text_shape', __( 'Enter a text value.', 'logical-forms' ) );
	}

	/**
	 * Preserve zero as a valid nonempty string.
	 *
	 * @param mixed $value Canonical string.
	 *
	 * @return bool Whether the field value is empty.
	 */
	public function is_empty( $value ): bool {
		return '' === $value;
	}

	/**
	 * Render a native input without depending on the admin UI.
	 *
	 * @param mixed $value      Bounded display value.
	 * @param array $attributes Core attributes.
	 * @param array $context    Rendering surface.
	 *
	 * @return string Escaped input markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['type']        = $this->input_type();
		$attributes['value']       = is_string( $value ) ? $value : '';
		$attributes['placeholder'] = $this->get_setting( 'placeholder' );
		$example                   = '';

		if ( $this->supports_input_mask() ) {
			$compiled = InputMask::compile( $this->get_setting( 'input_mask', '' ) );

			if ( ! is_wp_error( $compiled ) ) {
				$id      = $attributes['id'] . '-mask-format';
				$enabled = ! empty( $compiled['tokens'] );

				if ( $enabled ) {
					$attributes['data-input-mask']  = wp_json_encode( $compiled );
					$attributes['aria-describedby'] = trim( ( $attributes['aria-describedby'] ?? '' ) . ' ' . $id );

					if ( $compiled['numeric'] && ! isset( $attributes['inputmode'] ) ) {
						$attributes['inputmode'] = 'numeric';
					}
				}

				if ( $enabled || 'builder_preview' === ( $context['surface'] ?? '' ) ) {
					/* translators: %s: formatted input example. */
					$template = __( 'Format: %s', 'logical-forms' );
					$example  = '<div class="logical-forms-input-description" id="' . esc_attr( $id ) . '" data-preview-mask-example data-mask-example-template="' . esc_attr( $template ) . '"' . ( $enabled ? '' : ' hidden' ) . '>' . esc_html( sprintf( $template, $compiled['example'] ) ) . '</div>';
				}
			}
		}

		return '<input' . $this->attributes( $attributes ) . '>' . $example;
	}

	/**
	 * Select the native HTML type for the shared renderer.
	 *
	 * @return string Input type.
	 */
	protected function input_type(): string {
		return 'text';
	}
}
