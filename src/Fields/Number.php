<?php
/**
 * Configured decimal quantities with exact validation and numeric projections.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\Dashboard\UI\Controls as UI;
use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse the native text lifecycle while keeping numeric behavior in the field.
 */
class Number extends Text {

	/**
	 * Builder controls displayed in the Calculation dialog.
	 *
	 * @var string[]
	 */
	private const CALCULATION_SETTINGS = [ 'calculation_enabled', 'formula', 'calculation_places' ];

	/**
	 * This provider uses format-specific constraints instead of text character limits.
	 *
	 * @var bool
	 */
	protected bool $character_limits = false;

	/**
	 * Stable field type.
	 *
	 * @var string
	 */
	protected string $type = 'number';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 30;

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-number';

	/**
	 * Numeric search projection; the native value remains a decimal string.
	 *
	 * @var string
	 */
	protected string $value_kind = 'number';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Number', 'logical-forms' );
	}

	/**
	 * Declare optional bounds, a display default and allowed increments.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		$required = $settings['required'];
		unset( $settings['required'] );
		$settings['required'] = $required;
		$labels               = [
			'default' => __( 'Default value', 'logical-forms' ),
			'min'     => __( 'Minimum', 'logical-forms' ),
			'max'     => __( 'Maximum', 'logical-forms' ),
			'step'    => __( 'Step', 'logical-forms' ),
		];

		foreach ( $labels as $key => $label ) {
			$settings[ $key ] = $this->text_setting(
				[
					'label'      => $label,
					'group'      => 'default' === $key ? 'advanced' : 'general',
					'default'    => 'step' === $key ? 'any' : '',
					'attributes' => [ 'inputmode' => 'decimal' ],
				]
			);
		}

		$settings['step']['tooltip'] = __( 'Use any for unrestricted decimals, 1 for whole-number increments, or a positive decimal such as 0.01.', 'logical-forms' );

		if ( 'number' === $this->type && has_filter( 'logical_forms_calculation_plan' ) ) {
			$settings['calculation_enabled'] = $this->toggle_setting(
				[
					'label' => __( 'Enable calculation', 'logical-forms' ),
					'group' => 'advanced',
				]
			);
			$settings['formula']             = $this->textarea_setting(
				[
					'label'       => __( 'Formula', 'logical-forms' ),
					'description' => __( 'Use Number fields, decimals, percentages like 15%, arithmetic operators and parentheses.', 'logical-forms' ),
					'group'       => 'advanced',
					'attributes'  => [
						'maxlength' => 512,
						'rows'      => 3,
					],
					'rules'       => [ 'max_length' => 512 ],
					'sanitize'    => false,
				]
			);
			$settings['calculation_places']  = $this->text_setting(
				[
					'type'        => 'number',
					'value_type'  => 'integer',
					'label'       => __( 'Round to', 'logical-forms' ),
					'description' => __( 'Decimal places, from 0 to 30.', 'logical-forms' ),
					'group'       => 'advanced',
					'default'     => 2,
					'attributes'  => [
						'min'  => 0,
						'max'  => 30,
						'step' => 1,
					],
				]
			);
		}

		return $settings;
	}

	/**
	 * Keep Calculation controls out of the inline Builder groups.
	 *
	 * @return array Inline setting declarations.
	 */
	protected function get_builder_settings_fields(): array {
		return array_diff_key( parent::get_builder_settings_fields(), array_flip( self::CALCULATION_SETTINGS ) );
	}

	/**
	 * Render Number options followed by the Calculation dialog.
	 *
	 * @param UI    $ui Scoped presentation helpers.
	 * @param array $errors Keyed server messages.
	 *
	 * @return void
	 */
	public function render_builder_settings( UI $ui, array $errors = [] ): void {
		parent::render_builder_settings( $ui, $errors );

		if ( 'number' !== $this->type ) {
			return;
		}

		$schema = parent::get_builder_settings_fields();

		if ( array_diff( self::CALCULATION_SETTINGS, array_keys( $schema ) ) ) {
			$editor_class  = 'logical-forms-calculation-editor';
			$trigger_class = 'logical-forms-calculation-trigger';
			$icon          = 'logical-forms-icon-number';
			$label         = __( 'Calculation', 'logical-forms' );
			$option_saved  = false;
			$preview_key   = 'pro-calculation';
			include LFORMS_PATH . 'templates/admin/locked-option-row.php';
			return;
		}

		include LFORMS_PATH . 'templates/admin/calculation-editor.php';
	}

	/**
	 * Display the lower and upper bounds together in the Builder.
	 *
	 * @return array Compact builder collections.
	 */
	protected function get_builder_setting_rows(): array {
		return parent::get_builder_setting_rows() + [
			'range' => [
				'label'  => __( 'Range', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'min' => __( 'Min', 'logical-forms' ),
					'max' => __( 'Max', 'logical-forms' ),
				],
			],
		];
	}

	/**
	 * Canonicalize valid decimal settings while preserving invalid candidates for errors.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Prepared settings.
	 */
	public function normalize_settings( array $settings ): array {
		$keys = [ 'default', 'min', 'max', 'step' ];

		foreach ( $keys as $key ) {
			$value = Decimal::normalize( $settings[ $key ] ?? null );

			if ( null !== $value ) {
				$settings[ $key ] = $value;
			}
		}

		return $settings;
	}

	/**
	 * Check numeric settings together, including their default's constraints.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings ) {
		$places = $settings['calculation_places'] ?? 2;

		if ( $places < 0 || $places > 30 ) {
			$message = __( 'Choose between 0 and 30 decimal places.', 'logical-forms' );
			return new \WP_Error( 'logical_forms_calculation_places', $message, [ 'fields' => [ 'calculation_places' => $message ] ] );
		}

		$keys = [ 'default', 'min', 'max' ];

		foreach ( $keys as $key ) {
			if ( null === Decimal::normalize( $settings[ $key ] ) ) {
				return $this->invalid_number();
			}
		}

		$step = $settings['step'];

		if ( 'any' !== $step && ( null === Decimal::normalize( $step ) || '' === $step || Decimal::compare( $step, '0' ) <= 0 ) ) {
			return new \WP_Error( 'logical_forms_number_step', __( 'Step must be any or a positive decimal.', 'logical-forms' ) );
		}

		if ( '' !== $settings['min'] && '' !== $settings['max'] && Decimal::compare( $settings['min'], $settings['max'] ) > 0 ) {
			return new \WP_Error( 'logical_forms_number_range', __( 'Minimum cannot be greater than maximum.', 'logical-forms' ) );
		}

		return ! empty( $settings['calculation_enabled'] ) ? true : $this->validate_limits( $settings['default'], $settings );
	}

	/**
	 * Return the configured display default, without supplying missing submissions.
	 *
	 * @return string Canonical decimal or blank.
	 */
	public function default_value() {
		return $this->is_calculated() ? '' : $this->get_setting( 'default', '' );
	}

	/**
	 * Identify calculated Number fields without enabling the option on subclasses.
	 *
	 * @return bool Whether the saved formula supplies this field's value.
	 */
	public function is_calculated(): bool {
		return 'number' === $this->type && $this->get_setting( 'calculation_enabled', false );
	}

	/**
	 * Identify a calculated output in stored definitions even when Pro is inactive.
	 *
	 * @param array $field Saved field definition.
	 * @return bool Whether the saved field uses a formula.
	 */
	public static function has_saved_formula( array $field ): bool {
		return 'number' === ( $field['type'] ?? '' ) && true === ( $field['settings']['calculation_enabled'] ?? false );
	}

	/**
	 * Parse an ordinary decimal without stripping malformed characters.
	 *
	 * @param mixed $raw Unslashed candidate.
	 *
	 * @return string|\WP_Error Canonical value or error.
	 */
	public function normalize_value( $raw ) {
		$value = Decimal::normalize( $raw );
		return null === $value ? $this->invalid_number() : $value;
	}

	/**
	 * Validate current bounds and step after the inherited required check.
	 *
	 * @param string $value Canonical decimal or blank.
	 * @param array  $form Form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate( $value, array $form ) {
		$settings = $this->get_settings();

		if ( $this->is_calculated() ) {
			$settings['step'] = 'any';
		}

		return $this->validate_limits( $value, $settings );
	}

	/**
	 * Render native numeric attributes and retain the configured browser step base.
	 *
	 * @param mixed $value Display value.
	 * @param array $attributes Core attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped input markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['step']                = $this->get_setting( 'step', 'any' );
		$attributes['data-number-default'] = $this->default_value();

		if ( ! empty( $context['calculation_read_only'] ) ) {
			$attributes['readonly'] = true;
			unset( $attributes['name'] );
		}

		if ( $this->is_calculated() ) {
			$attributes['step']     = 'any';
			$attributes['readonly'] = true;
			$surface                = $context['surface'] ?? 'frontend';

			if ( 'frontend' === $surface || 'preview' === $surface || 'entry_edit' === $surface ) {
				unset( $attributes['name'] );
				$program = array_key_exists( 'calculation_program', $context )
					? $context['calculation_program']
					: apply_filters( 'logical_forms_compile_calculation', null, $this->get_setting( 'formula' ) );

				if ( null !== $program ) {
					$attributes['data-calculation']        = wp_json_encode( $program );
					$attributes['data-calculation-places'] = (string) $this->get_setting( 'calculation_places' );
				}
			}
		}

		if ( ! empty( $context['initial_value_resolved'] ) ) {
			$attributes['data-number-reset'] = $value;
		}

		$bounds = [ 'min', 'max' ];

		foreach ( $bounds as $key ) {
			$bound = $this->get_setting( $key, '' );

			if ( '' !== $bound ) {
				$attributes[ $key ] = $bound;
			}
		}

		return parent::render_input( $value, $attributes, $context );
	}

	/**
	 * Select native numeric input semantics.
	 *
	 * @return string Native input type.
	 */
	protected function input_type(): string {
		return 'number';
	}

	/**
	 * Describe one typed value, retaining blank as a nonnumeric value.
	 *
	 * @param string $value Canonical value.
	 *
	 * @return array Numeric query descriptor.
	 */
	public function get_query_values( $value ) {
		return [
			[
				'component' => '',
				'ordinal'   => 0,
				'kind'      => 'number',
				'value'     => $value,
			],
		];
	}

	/**
	 * Enforce inclusive bounds and exact increments for values or defaults.
	 *
	 * @param string $value Canonical candidate.
	 * @param array  $settings Prepared numeric settings.
	 *
	 * @return true|\WP_Error Constraint outcome.
	 */
	protected function validate_limits( string $value, array $settings ) {
		if ( '' === $value ) {
			return true;
		}

		if ( '' !== $settings['min'] && Decimal::compare( $value, $settings['min'] ) < 0 ) {
			return new \WP_Error( 'logical_forms_number_min', Messages::get( 'number_min', sprintf( /* translators: %s: Minimum number. */ __( 'Enter a number greater than or equal to %s.', 'logical-forms' ), $settings['min'] ), [ '{min}' => $settings['min'] ] ) );
		}

		if ( '' !== $settings['max'] && Decimal::compare( $value, $settings['max'] ) > 0 ) {
			return new \WP_Error( 'logical_forms_number_max', Messages::get( 'number_max', sprintf( /* translators: %s: Maximum number. */ __( 'Enter a number less than or equal to %s.', 'logical-forms' ), $settings['max'] ), [ '{max}' => $settings['max'] ] ) );
		}

		$base = '' !== $settings['min'] ? $settings['min'] : ( '' !== $settings['default'] ? $settings['default'] : '0' );

		if ( 'any' !== $settings['step'] && ! Decimal::on_step( $value, $settings['step'], $base ) ) {
			return new \WP_Error(
				'logical_forms_number_step',
				Messages::get(
					'number_step',
					sprintf( /* translators: 1: Step, 2: Step base. */ __( 'Enter a number in increments of %1$s from %2$s.', 'logical-forms' ), $settings['step'], $base ),
					[
						'{step}' => $settings['step'],
						'{base}' => $base,
					]
				)
			);
		}

		return true;
	}

	/**
	 * Explain the accepted syntax and storage precision without rounding a value.
	 *
	 * @return \WP_Error Numeric input error.
	 */
	protected function invalid_number(): \WP_Error {
		return new \WP_Error( 'logical_forms_number_invalid', Messages::get( 'number_invalid', __( 'Enter a decimal using digits and a decimal point, with at most 35 integer digits and 30 decimal places. Do not include separators or an exponent.', 'logical-forms' ) ) );
	}

	/**
	 * Share contextual numeric feedback with the browser's native constraints.
	 *
	 * @return array Constraints and resolved messages.
	 */
	public function get_validation_options(): array {
		$options  = parent::get_validation_options();
		$settings = $this->get_settings();
		$base     = '' !== $settings['min'] ? $settings['min'] : ( '' !== $settings['default'] ? $settings['default'] : '0' );
		/* translators: %s: Minimum number. */
		$options['number_min_message'] = Messages::get( 'number_min', sprintf( __( 'Enter a number greater than or equal to %s.', 'logical-forms' ), $settings['min'] ), [ '{min}' => $settings['min'] ] );
		/* translators: %s: Maximum number. */
		$options['number_max_message']  = Messages::get( 'number_max', sprintf( __( 'Enter a number less than or equal to %s.', 'logical-forms' ), $settings['max'] ), [ '{max}' => $settings['max'] ] );
		$options['number_step_message'] = Messages::get(
			'number_step',
			/* translators: 1: Step, 2: Step base. */
			sprintf( __( 'Enter a number in increments of %1$s from %2$s.', 'logical-forms' ), $settings['step'], $base ),
			[
				'{step}' => $settings['step'],
				'{base}' => $base,
			]
		);

		if ( '' === $settings['min'] ) {
			unset( $options['number_min_message'] );
		}

		if ( '' === $settings['max'] ) {
			unset( $options['number_max_message'] );
		}

		if ( 'any' === $settings['step'] ) {
			unset( $options['number_step_message'] );
		}

		return $options;
	}
}
