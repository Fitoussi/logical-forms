<?php
/**
 * Shared selection behavior independent of builder and storage.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Specialize markup while sharing settings, validation and formatted labels.
 */
abstract class Choice extends Field {

	/**
	 * Choice inputs retain their own array/component names within each row.
	 *
	 * @return bool Whether this provider supports repeating rows.
	 */
	public function supports_repeater(): bool {
		$types = [ 'select', 'radio', 'checkboxes', 'multiselect', 'image_choices' ];

		return in_array( $this->type, $types, true );
	}

	/**
	 * Offer population for the bundled exact-value selection providers.
	 *
	 * @return bool Whether this type supports initial selections.
	 */
	public function supports_prefill(): bool {
		$types = [
			'select',
			'radio',
			'checkboxes',
			'multiselect',
			'image_choices',
		];

		return in_array( $this->type, $types, true );
	}

	/**
	 * Resolve exact initial choices without selection limits or submission hooks.
	 *
	 * @param mixed $raw Scalar selection or native list.
	 *
	 * @return string|array|\WP_Error Canonical selections or a membership error.
	 */
	public function normalize_prefill_value( $raw ) {
		if ( $this->allows_multiple() && is_string( $raw ) ) {
			$raw = '' === $raw ? [] : [ $raw ];
		}

		$value = parent::normalize_prefill_value( $raw );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		$selections = $this->allows_multiple() ? $value : ( '' === $value ? [] : [ $value ] );
		$choices    = $selections ? $this->get_choices() : [];

		foreach ( $selections as $selection ) {
			if ( null === Choices::label( $selection, $choices ) ) {
				return new \WP_Error( 'logical_forms_prefill_choice', __( 'Choose from the current saved choice values.', 'logical-forms' ) );
			}
		}

		return $value;
	}

	/**
	 * Single selections compare saved values, never mutable choice labels.
	 *
	 * @return bool Whether this is a reviewed single-selection type.
	 */
	public function supports_unique_values(): bool {
		return 'select' === $this->type || 'radio' === $this->type;
	}

	/**
	 * Use byte-exact saved choice values.
	 *
	 * @param string $value Canonical selected value.
	 *
	 * @return array Indexed equality description.
	 */
	public function get_duplicate_comparison( string $value ): array {
		$comparison         = parent::get_duplicate_comparison( $value );
		$comparison['kind'] = 'exact';
		return $comparison;
	}

	/**
	 * Maximum visible choices in Radio and Checkboxes builder cards only.
	 *
	 * @var int
	 */
	public const BUILDER_PREVIEW_LIMIT = 5;

	/**
	 * Keep long groups compact on the canvas without changing configured choices.
	 *
	 * @param array $context Rendering surface.
	 *
	 * @return array Choices for this render only.
	 */
	protected function get_render_choices( array $context ): array {
		$choices = $this->get_choices();

		return 'builder_preview' === ( $context['surface'] ?? '' ) ? array_slice( $choices, 0, self::BUILDER_PREVIEW_LIMIT ) : $choices;
	}

	/**
	 * Supply the remaining count and local-preview binding only on builder cards.
	 *
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped summary, or no extra visitor markup.
	 */
	protected function render_choices_summary( array $context ): string {
		if ( 'builder_preview' !== ( $context['surface'] ?? '' ) ) {
			return '';
		}

		$remaining = max( 0, count( $this->get_choices() ) - self::BUILDER_PREVIEW_LIMIT );
		/* translators: %s: number of choices omitted from the builder preview. */
		$template = __( '+%s more choices', 'logical-forms' );

		return '<span class="logical-forms-choice-preview-more" data-choice-more data-choice-preview-limit="' . self::BUILDER_PREVIEW_LIMIT . '" data-choice-more-template="' . esc_attr( $template ) . '"' . ( $remaining ? '' : ' hidden' ) . '>' . esc_html( sprintf( $template, number_format_i18n( $remaining ) ) ) . '</span>';
	}

	/**
	 * Declare an optional Clear selection control for a choice provider.
	 *
	 * @param string $tooltip Translated help for a provider with specific eligibility.
	 *
	 * @return array Native boolean option declaration.
	 */
	protected function clear_selection_setting( string $tooltip = '' ): array {
		return $this->checkbox_setting(
			[
				'label'   => __( 'Show clear selection', 'logical-forms' ),
				'tooltip' => '' !== $tooltip ? $tooltip : __( 'Offer a Clear selection button when this optional field has a selected choice. Required fields do not show it.', 'logical-forms' ),
			]
		);
	}

	/**
	 * Render the opted-in Clear selection button for an optional field.
	 *
	 * @param array $attributes Native control attributes for this surface.
	 *
	 * @return string Escaped button markup or an empty string.
	 */
	protected function render_clear_selection( array $attributes ): string {
		if ( ! $this->get_setting( 'show_clear_selection', false ) || $this->get_setting( 'required' ) ) {
			return '';
		}

		return '<button type="button" class="logical-forms-clear-choice" data-clear-choice' . ( ! empty( $attributes['disabled'] ) ? ' disabled' : ' hidden' ) . '>' . esc_html__( 'Clear selection', 'logical-forms' ) . '</button>';
	}

	/**
	 * Declare optional progressive search for a native select control.
	 *
	 * @param bool $enabled Whether new instances enable the enhancement.
	 *
	 * @return array Native boolean option declaration.
	 */
	protected function enhanced_option( bool $enabled ): array {
		return $this->toggle_setting(
			[
				'label'   => __( 'Enhanced control', 'logical-forms' ),
				'group'   => 'appearance',
				'tooltip' => __( 'Search available options. A native select remains available without JavaScript.', 'logical-forms' ),
				'default' => $enabled,
			]
		);
	}

	/**
	 * Mark only opted-in select instances with translated enhancement labels.
	 *
	 * @param array $attributes Core control attributes.
	 *
	 * @return array Escaped later by the native markup helper.
	 */
	protected function enhanced_attributes( array $attributes ): array {
		$attributes['data-choice-enhanced']   = $this->get_setting( 'enhanced' ) ? 'true' : null;
		$attributes['data-choice-search']     = __( 'Search options…', 'logical-forms' );
		$attributes['data-choice-no-results'] = __( 'No options match your search.', 'logical-forms' );
		/* translators: %s: Label of the selected item. */
		$attributes['data-choice-remove-label'] = __( 'Remove %s', 'logical-forms' );
		return $attributes;
	}

	/**
	 * Declare selection cardinality for settings and field value processing.
	 *
	 * @return bool Whether this provider accepts several selections.
	 */
	public function allows_multiple(): bool {
		return false;
	}

	/**
	 * Supply an empty field value without applying configured defaults.
	 *
	 * @return string|array Native empty selection.
	 */
	public function empty_value() {
		return $this->allows_multiple() ? [] : '';
	}

	/**
	 * Display selection limits together when the field permits multiple values.
	 *
	 * @return array Compact builder collections.
	 */
	protected function get_builder_setting_rows(): array {
		return [
			'selection_limits' => [
				'label'  => __( 'Selection limits', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'min_selections' => __( 'Min', 'logical-forms' ),
					'max_selections' => __( 'Max', 'logical-forms' ),
				],
			],
		];
	}

	/**
	 * Declare common choices and defaults beside normal field settings.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();

		if ( TaxonomyChoices::supports( $this->type ) ) {
			$settings['choice_source']         = $this->select_setting(
				[
					'label'   => __( 'Choice source', 'logical-forms' ),
					'default' => 'manual',
					'options' => [
						'manual'   => __( 'Manual', 'logical-forms' ),
						'taxonomy' => __( 'WordPress taxonomy', 'logical-forms' ),
					],
				]
			);
			$settings['choice_taxonomy']       = $this->text_setting(
				[
					'type'  => 'choice_taxonomy',
					'label' => __( 'Taxonomy', 'logical-forms' ),
				]
			);
			$settings['choice_excluded_terms'] = $this->text_setting(
				[
					'type'       => 'choice_term_exclusions',
					'value_type' => 'string_list',
					'label'      => __( 'Exclude terms', 'logical-forms' ),
					'default'    => [],
				]
			);
		}

		$settings['choices']  = $this->choices_setting();
		$settings['defaults'] = $this->choice_defaults_setting();

		if ( $this->allows_multiple() ) {
			$labels = [
				'min_selections' => __( 'Minimum selections', 'logical-forms' ),
				'max_selections' => __( 'Maximum selections', 'logical-forms' ),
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
						'tooltip'    => __( 'Limits apply when options are selected. Enable Required to prevent an empty selection. Leave blank for no limit.', 'logical-forms' ),
					]
				);
			}
		}

		return $settings;
	}

	/**
	 * Check defaults against the complete current choices.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration outcome.
	 */
	public function validate_settings( array $settings ) {
		$dynamic = 'taxonomy' === ( $settings['choice_source'] ?? 'manual' );

		if ( $dynamic && ! preg_match( '/^[a-z0-9_-]{1,32}$/D', $settings['choice_taxonomy'] ) ) {
			$message = __( 'Choose a WordPress taxonomy for this field.', 'logical-forms' );
			return new \WP_Error( 'logical_forms_choice_taxonomy', $message, [ 'fields' => [ 'choice_taxonomy' => $message ] ] );
		}

		foreach ( $settings['choice_excluded_terms'] ?? [] as $id ) {
			if ( ! preg_match( '/^[1-9][0-9]*$/D', $id ) ) {
				$message = __( 'Choose terms from the selected taxonomy.', 'logical-forms' );
				return new \WP_Error( 'logical_forms_choice_taxonomy', $message, [ 'fields' => [ 'choice_excluded_terms' => $message ] ] );
			}
		}

		if ( $this->allows_multiple() ) {
			$keys  = [ 'min_selections', 'max_selections' ];
			$range = [
				'min_range' => 0,
				'max_range' => 9007199254740991,
			];

			foreach ( $keys as $key ) {
				if ( '' !== $settings[ $key ] && false === filter_var( $settings[ $key ], FILTER_VALIDATE_INT, [ 'options' => $range ] ) ) {
					$message = __( 'Enter a whole number of selections, or leave blank for no limit.', 'logical-forms' );
					return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ $key => $message ] ] );
				}
			}

			if ( '' !== $settings['min_selections'] && '' !== $settings['max_selections'] && (int) $settings['min_selections'] > (int) $settings['max_selections'] ) {
				$message = __( 'Maximum selections must be at least Minimum selections.', 'logical-forms' );
				return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ 'max_selections' => $message ] ] );
			}

			if ( ( ! $dynamic && (int) $settings['min_selections'] > count( $settings['choices'] ) ) || ( $settings['required'] && '0' === $settings['max_selections'] ) ) {
				$message = __( 'The available choices and selection limits must allow a valid selection.', 'logical-forms' );
				return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ 'min_selections' => $message ] ] );
			}

			$result = $this->validate_selection_limits( $dynamic ? [] : $settings['defaults'], $settings );

			if ( is_wp_error( $result ) ) {
				return new \WP_Error( 'logical_forms_settings_invalid', $result->get_error_message(), [ 'fields' => [ 'defaults' => $result->get_error_message() ] ] );
			}
		}

		if ( ! $this->allows_multiple() && count( $settings['defaults'] ) > 1 ) {
			return new \WP_Error( 'logical_forms_choice_defaults', __( 'Choose at most one default.', 'logical-forms' ) );
		}

		foreach ( $settings['defaults'] as $value ) {
			if ( null === Choices::label( $value, $settings['choices'] ) ) {
				return new \WP_Error( 'logical_forms_choice_defaults', __( 'Choose defaults from the current choices.', 'logical-forms' ) );
			}
		}

		return true;
	}

	/**
	 * Supply defaults only when the renderer explicitly requests initial state.
	 *
	 * @return string|array Selected defaults or native empty selection.
	 */
	public function default_value() {
		if ( 'taxonomy' === $this->get_setting( 'choice_source' ) ) {
			return $this->empty_value();
		}

		return $this->allows_multiple() ? $this->get_setting( 'defaults' ) : ( $this->get_setting( 'defaults' )[0] ?? '' );
	}

	/**
	 * Read the selectable values from the active choice source.
	 *
	 * @return array Choice rows with stable values and current labels.
	 */
	public function get_choices(): array {
		if ( 'taxonomy' !== $this->get_setting( 'choice_source' ) ) {
			return $this->get_setting( 'choices' );
		}

		$excluded = array_fill_keys( $this->get_setting( 'choice_excluded_terms' ), true );
		$choices  = [];

		foreach ( TaxonomyChoices::choices( $this->get_setting( 'choice_taxonomy' ) ) as $choice ) {
			if ( ! isset( $excluded[ $choice['value'] ] ) ) {
				$choices[] = $choice;
			}
		}

		return $choices;
	}

	/**
	 * Supply current choices for conditional logic and entry filters.
	 *
	 * @return array Source metadata.
	 */
	public function get_condition_inputs(): array {
		$inputs = parent::get_condition_inputs();

		if ( isset( $inputs[''] ) && 'taxonomy' === $this->get_setting( 'choice_source' ) ) {
			$inputs['']['choices'] = $this->get_choices();
		}

		return $inputs;
	}

	/**
	 * Preserve submitted identities exactly; validation decides membership.
	 *
	 * @param mixed $raw Unslashed field value.
	 *
	 * @return string|array|\WP_Error Exact field value or canonical selection set.
	 */
	public function normalize_value( $raw ) {
		if ( ! Values::matches( $raw, $this->allows_multiple() ? 'string_list' : 'string' ) ) {
			return new \WP_Error( 'logical_forms_choice_shape', __( 'Choose from the available options using the supported value type.', 'logical-forms' ) );
		}

		return $this->allows_multiple() ? Values::selection( $raw ) : $raw;
	}

	/**
	 * Treat zero as an ordinary selection.
	 *
	 * @param mixed $value Canonical selection.
	 *
	 * @return bool Whether nothing was selected.
	 */
	public function is_empty( $value ): bool {
		return $this->empty_value() === $value;
	}

	/**
	 * Reject forged or removed values on every field value-write surface.
	 *
	 * @param mixed $value Canonical field value.
	 * @param array $form Current form.
	 *
	 * @return true|\WP_Error Membership outcome.
	 */
	public function validate( $value, array $form ) {
		$selections = $this->allows_multiple() ? $value : ( '' === $value ? [] : [ $value ] );
		$choices    = $selections ? $this->get_choices() : [];

		foreach ( $selections as $selection ) {
			if ( null === Choices::label( $selection, $choices ) ) {
				return new \WP_Error( 'logical_forms_choice_invalid', Messages::get( 'choice_invalid', __( 'Choose from the available options.', 'logical-forms' ) ) );
			}
		}

		return $this->allows_multiple() ? $this->validate_selection_limits( $value, $this->get_settings() ) : true;
	}

	/**
	 * Count canonical distinct selections without making optional fields required.
	 *
	 * @param array $value Canonical selections or configured defaults.
	 * @param array $settings Current settings.
	 *
	 * @return true|\WP_Error Cardinality outcome.
	 */
	protected function validate_selection_limits( array $value, array $settings ) {
		$count = count( Values::selection( $value ) );

		if ( 0 === $count ) {
			return true;
		}

		if ( '' !== $settings['min_selections'] && $count < (int) $settings['min_selections'] ) {
			/* translators: %d: minimum selected options. */
			return new \WP_Error( 'logical_forms_min_selections', Messages::get( 'min_selections', sprintf( __( 'Select at least %d options.', 'logical-forms' ), (int) $settings['min_selections'] ), [ '{min}' => $settings['min_selections'] ] ) );
		}

		if ( '' !== $settings['max_selections'] && $count > (int) $settings['max_selections'] ) {
			/* translators: %d: maximum selected options. */
			return new \WP_Error( 'logical_forms_max_selections', Messages::get( 'max_selections', sprintf( __( 'Select no more than %d options.', 'logical-forms' ), (int) $settings['max_selections'] ), [ '{max}' => $settings['max_selections'] ] ) );
		}

		return true;
	}

	/**
	 * Share canonical count constraints and messages with native and enhanced inputs.
	 *
	 * @return array Browser constraints for this configured field.
	 */
	public function get_validation_options(): array {
		$options = parent::get_validation_options();

		if ( $this->allows_multiple() ) {
			$options['min_selections'] = $this->get_setting( 'min_selections' );
			$options['max_selections'] = $this->get_setting( 'max_selections' );
			/* translators: %d: minimum selected options. */
			$options['min_selections_message'] = Messages::get( 'min_selections', sprintf( __( 'Select at least %d options.', 'logical-forms' ), (int) $options['min_selections'] ), [ '{min}' => $options['min_selections'] ] );
			/* translators: %d: maximum selected options. */
			$options['max_selections_message'] = Messages::get( 'max_selections', sprintf( __( 'Select no more than %d options.', 'logical-forms' ), (int) $options['max_selections'] ), [ '{max}' => $options['max_selections'] ] );
		}

		return $options;
	}

	/**
	 * Use current labels and retain visibility of unavailable saved field values.
	 *
	 * @param mixed  $value Saved field value, without revalidating it.
	 * @param string $context Output format, including html_list for multiple selections.
	 *
	 * @return string Escaped HTML or plain output text.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		if ( 'csv' === $context ) {
			return is_array( $value ) ? implode( "\n", $value ) : (string) $value;
		}

		$choices = 'taxonomy' === $this->get_setting( 'choice_source' )
			? TaxonomyChoices::choices( $this->get_setting( 'choice_taxonomy' ) )
			: $this->get_choices();

		if ( $this->allows_multiple() ) {
			$remaining = is_array( $value ) && Values::valid( $value ) ? Values::selection( $value ) : [];
			$labels    = [];

			foreach ( $choices as $choice ) {
				$index = array_search( $choice['value'], $remaining, true );

				if ( false !== $index ) {
					$labels[] = $choice['label'];
					unset( $remaining[ $index ] );
				}
			}

			foreach ( $remaining as $missing ) {
				$labels[] = $missing . ' (' . __( 'unavailable choice', 'logical-forms' ) . ')';
			}

			if ( 'html_list' === $context ) {
				return $labels ? '<ul class="logical-forms-entry-choice-values"><li>' . implode( '</li><li>', array_map( 'esc_html', $labels ) ) . '</li></ul>' : '';
			}

			return 'html' === $context ? implode( '<br>', array_map( 'esc_html', $labels ) ) : implode( ', ', $labels );
		}

		$text  = is_string( $value ) ? $value : '';
		$label = Choices::label( $text, $choices );

		if ( null !== $label ) {
			$text = $label;
		} elseif ( '' !== $text ) {
			$text .= ' (' . __( 'unavailable choice', 'logical-forms' ) . ')';
		}

		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Project each selected identity as a searchable text value.
	 *
	 * @param mixed $value Canonical selection.
	 *
	 * @return array|\WP_Error One descriptor per selection, none for an empty set.
	 */
	public function get_query_values( $value ) {
		if ( ! $this->allows_multiple() ) {
			return parent::get_query_values( $value );
		}

		$rows = [];

		foreach ( $value as $ordinal => $selection ) {
			$rows[] = [
				'component' => '',
				'ordinal'   => $ordinal,
				'kind'      => 'text',
				'value'     => $selection,
			];
		}

		return $rows;
	}

	/**
	 * Allow presentation extensions while keeping selection identity core-owned.
	 *
	 * @param array $attributes Core option attributes.
	 * @param array $choice Current label/value pair.
	 * @param array $context Rendering context.
	 *
	 * @return array Safe attributes with protected identity restored.
	 */
	protected function choice_attributes( array $attributes, array $choice, array $context ): array {
		$filtered  = apply_filters( 'logical_forms_choice_attributes', $attributes, $choice, $this->to_array(), $context );
		$protected = [ 'id', 'name', 'value', 'type', 'checked', 'selected', 'disabled', 'required', 'aria-describedby', 'aria-invalid' ];
		$filtered  = is_array( $filtered ) ? $filtered : $attributes;

		foreach ( $protected as $key ) {
			unset( $filtered[ $key ] );

			if ( array_key_exists( $key, $attributes ) ) {
				$filtered[ $key ] = $attributes[ $key ];
			}
		}

		return $filtered;
	}

	/**
	 * Declare the shared structured choice-list editor.
	 *
	 * @return array Native nested option declaration.
	 */
	protected function choices_setting(): array {
		return $this->text_setting(
			[
				'type'       => 'choices',
				'value_type' => 'choices',
				'label'      => __( 'Choices', 'logical-forms' ),
				'default'    => [
					[
						'label' => __( 'First choice', 'logical-forms' ),
						'value' => 'first',
					],
					[
						'label' => __( 'Second choice', 'logical-forms' ),
						'value' => 'second',
					],
					[
						'label' => __( 'Third choice', 'logical-forms' ),
						'value' => 'third',
					],
				],
			]
		);
	}

	/**
	 * Declare native defaults edited beside their choices.
	 *
	 * @return array Default-list option declaration.
	 */
	protected function choice_defaults_setting(): array {
		return $this->text_setting(
			[
				'type'       => 'choice_defaults',
				'value_type' => 'string_list',
				'label'      => __( 'Default choices', 'logical-forms' ),
				'default'    => [],
			]
		);
	}
}
