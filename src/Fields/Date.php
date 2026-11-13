<?php
/**
 * Calendar dates with explicit display formats and canonical string storage.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collect a date without inventing a time, timestamp or timezone.
 */
class Date extends Text {

	/**
	 * Largest inclusive year range presented as a dropdown.
	 *
	 * @var int
	 */
	private const YEAR_DROPDOWN_LIMIT = 200;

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
	protected string $type = 'date';

	/**
	 * Palette group.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Shared calendar artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-calendar';

	/**
	 * Return the translated type title.
	 *
	 * @return string Palette title.
	 */
	public function get_title(): string {
		return __( 'Date', 'logical-forms' );
	}

	/**
	 * Declare formats and canonical bounds through the existing settings UI.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		$required = $settings['required'];
		unset( $settings['required'] );
		$settings['input_style'] = $this->select_setting(
			[
				'label'   => __( 'Input style', 'logical-forms' ),
				'default' => 'picker',
				'options' => [
					'picker'    => __( 'Calendar picker', 'logical-forms' ),
					'dropdowns' => __( 'Dropdowns', 'logical-forms' ),
				],
			]
		);
		$settings['format']      = $this->select_setting(
			[
				'label'   => __( 'Format', 'logical-forms' ),
				'default' => 'Y-m-d',
				'options' => [
					'Y-m-d' => __( 'YYYY-MM-DD (2026-10-30)', 'logical-forms' ),
					'm/d/Y' => __( 'MM/DD/YYYY (10/30/2026)', 'logical-forms' ),
					'd/m/Y' => __( 'DD/MM/YYYY (30/10/2026)', 'logical-forms' ),
				],
			]
		);
		$labels                  = [
			'day'   => __( 'Day', 'logical-forms' ),
			'month' => __( 'Month', 'logical-forms' ),
			'year'  => __( 'Year', 'logical-forms' ),
		];

		foreach ( $labels as $key => $label ) {
			$settings[ $key . '_placeholder' ] = $this->text_setting(
				[
					/* translators: %s: Name of the date or time component. */
					'label'   => sprintf( __( '%s placeholder', 'logical-forms' ), $label ),
					'default' => $label,
					'group'   => 'appearance',
					'rules'   => [
						'max_length' => 255,
					],
				]
			);
		}

		$labels = [
			'min'     => __( 'Minimum date', 'logical-forms' ),
			'max'     => __( 'Maximum date', 'logical-forms' ),
			'default' => __( 'Default value', 'logical-forms' ),
		];

		foreach ( $labels as $key => $label ) {
			$settings[ $key ] = $this->text_setting(
				[
					'label'    => $label,
					'group'    => 'default' === $key ? 'advanced' : 'general',
					'tooltip'  => __( 'Use YYYY-MM-DD. Leave blank for no value.', 'logical-forms' ),
					'sanitize' => false,
				]
			);
		}

		$settings['required']             = $required;
		$settings['placeholder']['group'] = 'appearance';
		return $settings;
	}

	/**
	 * Pair the date bounds and keep dropdown prompts in date format order.
	 *
	 * @return array Compact builder collections.
	 */
	protected function get_builder_setting_rows(): array {
		$labels = $this->input_labels();
		$order  = [ 'year', 'month', 'day' ];
		$rows   = [];

		if ( 'm/d/Y' === $this->get_setting( 'format' ) ) {
			$order = [ 'month', 'day', 'year' ];
		} elseif ( 'd/m/Y' === $this->get_setting( 'format' ) ) {
			$order = [ 'day', 'month', 'year' ];
		}

		foreach ( $order as $key ) {
			$rows[ $key . '_placeholder' ] = $labels[ $key ];
		}

		return [
			'date_range'   => [
				'label'  => __( 'Date range', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'min' => __( 'Earliest', 'logical-forms' ),
					'max' => __( 'Latest', 'logical-forms' ),
				],
			],
			'placeholders' => [
				'label' => __( 'Placeholders', 'logical-forms' ),
				'rows'  => $rows,
			],
		];
	}

	/**
	 * Read named date parts without changing the scalar storage contract.
	 *
	 * @param mixed $value Raw string or date-part map.
	 *
	 * @return bool Whether the candidate has a readable transport shape.
	 */
	public function accepts_input( $value ): bool {
		if ( is_string( $value ) ) {
			return parent::accepts_input( $value );
		}

		$keys = [ 'year', 'month', 'day' ];

		if ( ! is_array( $value ) || array_diff( array_keys( $value ), $keys ) ) {
			return false;
		}

		foreach ( $value as $part ) {
			if ( ! is_string( $part ) || ! Values::valid( $part ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Group either presentation under one accessible legend and field identity.
	 *
	 * @return bool Whether the field uses a fieldset.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Parse ISO or the selected numeric format without rollover or guessing.
	 *
	 * @param mixed  $raw Candidate string.
	 * @param string $format Explicit display format.
	 *
	 * @return string|null Canonical date, blank or invalid.
	 */
	public static function canonical( $raw, string $format = 'Y-m-d' ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}

		$value = trim( $raw );

		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '/^([0-9]{4})-([0-9]{1,2})-([0-9]{1,2})$/D', $value, $parts ) ) {
			$year  = (int) $parts[1];
			$month = (int) $parts[2];
			$day   = (int) $parts[3];
		} elseif ( ( 'm/d/Y' === $format || 'd/m/Y' === $format ) && preg_match( '/^([0-9]{1,2})\/([0-9]{1,2})\/([0-9]{4})$/D', $value, $parts ) ) {
			$year  = (int) $parts[3];
			$month = (int) $parts[ 'm/d/Y' === $format ? 1 : 2 ];
			$day   = (int) $parts[ 'm/d/Y' === $format ? 2 : 1 ];
		} else {
			return null;
		}

		return $year > 0 && checkdate( $month, $day, $year ) ? sprintf( '%04d-%02d-%02d', $year, $month, $day ) : null;
	}

	/**
	 * Canonicalize settings independently of the selected display format.
	 *
	 * @param array $settings Candidate settings.
	 *
	 * @return array Prepared settings.
	 */
	public function normalize_settings( array $settings ): array {
		$keys = [ 'min', 'max', 'default' ];

		foreach ( $keys as $key ) {
			$value = self::canonical( $settings[ $key ] );

			if ( null !== $value ) {
				$settings[ $key ] = $value;
			}
		}

		return $settings;
	}

	/**
	 * Validate bounds together and check the initial default without Required.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true|\WP_Error Configuration outcome.
	 */
	public function validate_settings( array $settings ) {
		$keys = [ 'min', 'max', 'default' ];

		foreach ( $keys as $key ) {
			if ( null === self::canonical( $settings[ $key ] ) ) {
				return $this->invalid();
			}
		}

		if ( '' !== $settings['min'] && '' !== $settings['max'] && strcmp( $settings['min'], $settings['max'] ) > 0 ) {
			return new \WP_Error( 'logical_forms_date_range', __( 'Minimum date cannot be after maximum date.', 'logical-forms' ) );
		}

		return $this->validate_limits( $settings['default'], $settings );
	}

	/**
	 * Normalize the native submitted string once.
	 *
	 * @param mixed $raw Candidate value.
	 *
	 * @return string|\WP_Error Canonical value or syntax error.
	 */
	public function normalize_value( $raw ) {
		if ( is_array( $raw ) ) {
			if ( ! $this->accepts_input( $raw ) ) {
				return $this->invalid();
			}

			$empty = [
				'year'  => '',
				'month' => '',
				'day'   => '',
			];
			$parts = array_replace( $empty, $raw );

			if ( '' === implode( '', $parts ) ) {
				return '';
			}

			if ( ! preg_match( '/^[0-9]{1,4}$/D', $parts['year'] ) ) {
				return $this->invalid();
			}

			$raw = str_pad( $parts['year'], 4, '0', STR_PAD_LEFT ) . '-' . $parts['month'] . '-' . $parts['day'];
		}

		$value = self::canonical( $raw, $this->get_setting( 'format', 'Y-m-d' ) );
		return null === $value ? $this->invalid() : $value;
	}

	/**
	 * Read canonical prefill independently of the configured display order.
	 *
	 * @param mixed $raw Initial YYYY-MM-DD string.
	 *
	 * @return string|\WP_Error Canonical date or syntax error.
	 */
	public function normalize_prefill_value( $raw ) {
		$value = is_string( $raw ) ? self::canonical( $raw ) : null;
		return null !== $value && $raw === $value ? $value : $this->invalid();
	}

	/**
	 * Validate inclusive limits and offer an explicit provider filter.
	 *
	 * @param string $value Canonical value.
	 * @param array  $form Form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate( $value, array $form ) {
		return apply_filters( 'logical_forms_date_validation', $this->validate_limits( $value, $this->get_settings() ), $value, $this, $form );
	}

	/**
	 * Check fixed canonical bounds without converting to a timestamp.
	 *
	 * @param string $value Canonical date or blank.
	 * @param array  $settings Prepared settings.
	 *
	 * @return true|\WP_Error Constraint outcome.
	 */
	protected function validate_limits( string $value, array $settings ) {
		$messages = $this->validation_messages( $settings );

		if ( '' !== $value && '' !== $settings['min'] && strcmp( $value, $settings['min'] ) < 0 ) {
			return new \WP_Error( 'logical_forms_date_limits', $messages['min'] );
		}

		if ( '' !== $value && '' !== $settings['max'] && strcmp( $value, $settings['max'] ) > 0 ) {
			return new \WP_Error( 'logical_forms_date_limits', $messages['max'] );
		}

		return true;
	}

	/**
	 * Describe a chronological source with its explicit live input format.
	 *
	 * @return array Whole-field condition metadata.
	 */
	public function get_condition_inputs(): array {
		return [
			'' => [
				'label'  => $this->label,
				'type'   => 'date',
				'format' => $this->get_setting( 'format' ),
			],
		];
	}

	/**
	 * Format historical canonical values without applying today's constraints.
	 *
	 * @param mixed  $value Saved value.
	 * @param string $context Destination.
	 *
	 * @return string Display text or escaped HTML.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		$text = is_string( $value ) ? $value : '';

		if ( 'csv' === $context ) {
			return $text;
		}

		if ( '' !== $text && self::canonical( $text ) === $text ) {
			$parts  = explode( '-', $text );
			$format = $this->get_setting( 'format', 'Y-m-d' );

			if ( 'm/d/Y' === $format ) {
				$text = $parts[1] . '/' . $parts[2] . '/' . $parts[0];
			} elseif ( 'd/m/Y' === $format ) {
				$text = $parts[2] . '/' . $parts[1] . '/' . $parts[0];
			}
		}

		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Render one named text control with scoped picker configuration.
	 *
	 * @param mixed $value Display candidate, including rejected raw text.
	 * @param array $attributes Core attributes.
	 * @param array $context Render context.
	 *
	 * @return string Escaped native input.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$year                                   = (int) wp_date( 'Y' );
		$attributes['data-temporal-labels']     = wp_json_encode( $this->input_labels() );
		$attributes['data-temporal-year-start'] = (string) max( 1, $year - 100 );
		$attributes['data-temporal-year-end']   = (string) min( 9999, $year + 20 );
		$attributes['data-temporal-year-limit'] = (string) self::YEAR_DROPDOWN_LIMIT;
		$attributes['data-temporal-type']       = 'date';
		$attributes['data-temporal-default']    = $this->format_value( ! empty( $context['initial_value_resolved'] ) ? $value : $this->default_value() );
		$attributes['data-temporal-format']     = $this->get_setting( 'format' );
		$attributes['data-temporal-min']        = $this->get_setting( 'min' );
		$attributes['data-temporal-max']        = $this->get_setting( 'max' );
		$attributes['data-temporal-error']      = Messages::get( 'date_invalid', __( 'Enter a complete, valid date.', 'logical-forms' ) );
		$attributes['data-temporal-errors']     = wp_json_encode( $this->validation_messages( $this->get_settings() ) );
		$attributes['data-temporal-enhanced']   = 'picker' === $this->get_setting( 'input_style' ) && 'hidden' !== $this->get_visibility() ? 'true' : 'false';
		$options                                = apply_filters( 'logical_forms_datepicker_options', $this->picker_options(), $this, $context['form'] ?? [], $context );
		$attributes['data-temporal-options']    = wp_json_encode( $options );

		if ( 'dropdowns' === $this->get_setting( 'input_style' ) ) {
			return $this->render_dropdowns( $value, $attributes );
		}

		$attributes['id']        .= '-input';
		$attributes['aria-label'] = $this->label;
		return parent::render_input( $this->format_value( $value ), $attributes, $context );
	}

	/**
	 * Render ordered native date parts, retaining partial or rejected values.
	 *
	 * @param mixed $value Canonical string or raw part map.
	 * @param array $attributes Shared identity and validation attributes.
	 *
	 * @return string Escaped native controls.
	 */
	protected function render_dropdowns( $value, array $attributes ): string {
		$values = is_array( $value ) ? $value : [];

		if ( is_string( $value ) && self::canonical( $value ) === $value && '' !== $value ) {
			$keys   = [ 'year', 'month', 'day' ];
			$values = array_combine( $keys, explode( '-', $value ) );
		}

		$min        = $this->get_setting( 'min' );
		$max        = $this->get_setting( 'max' );
		$first_year = (int) $attributes['data-temporal-year-start'];
		$last_year  = (int) $attributes['data-temporal-year-end'];

		if ( '' !== $min || '' !== $max ) {
			$first_year = '' === $min ? 1 : (int) substr( $min, 0, 4 );
			$last_year  = '' === $max ? 9999 : (int) substr( $max, 0, 4 );
		}

		$use_year_input = $last_year - $first_year + 1 > self::YEAR_DROPDOWN_LIMIT;
		$labels         = $this->input_labels();
		$order          = [ 'year', 'month', 'day' ];

		if ( 'm/d/Y' === $this->get_setting( 'format' ) ) {
			$order = [ 'month', 'day', 'year' ];
		} elseif ( 'd/m/Y' === $this->get_setting( 'format' ) ) {
			$order = [ 'day', 'month', 'year' ];
		}

		$group = $attributes;
		unset( $group['id'], $group['name'], $group['required'], $group['disabled'], $group['autocomplete'], $group['aria-invalid'], $group['aria-describedby'] );
		$group['class']                  = 'logical-forms-temporal-parts';
		$group['data-temporal-parts']    = 'date';
		$group['data-temporal-required'] = $attributes['required'] ? 'true' : 'false';
		$html                            = '<div' . $this->attributes( $group ) . '>';

		foreach ( $order as $key ) {
			$input                       = $attributes;
			$input['id']                .= '-' . $key;
			$input['name']              .= '[' . $key . ']';
			$input['data-temporal-part'] = $key;
			$input['aria-label']         = $labels[ $key ];
			unset( $input['data-temporal-type'], $input['data-temporal-enhanced'] );
			$current  = $values[ $key ] ?? '';
			$selected = '' !== $current && ctype_digit( $current ) ? (string) (int) $current : $current;
			$prompt   = $this->get_setting( $key . '_placeholder' );

			if ( 'year' === $key && $use_year_input ) {
				$input['type']        = 'text';
				$input['inputmode']   = 'numeric';
				$input['placeholder'] = $prompt;
				$input['value']       = is_array( $value ) ? $current : $selected;
				$html                .= '<div><input' . $this->attributes( $input ) . '></div>';
				continue;
			}

			$start = 'year' === $key ? $first_year : 1;
			$end   = 'year' === $key ? $last_year : ( 'month' === $key ? 12 : 31 );
			$html .= '<div><select' . $this->attributes( $input ) . '><option value="">' . esc_html( $prompt ) . '</option>';

			if ( '' !== $selected && ( ! ctype_digit( $selected ) || (int) $selected < $start || (int) $selected > $end ) ) {
				$html .= '<option value="' . esc_attr( $current ) . '" selected>' . esc_html( $current ) . '</option>';
			}

			for ( $number = $start; $number <= $end; ++$number ) {
				$html .= '<option value="' . esc_attr( (string) $number ) . '"' . selected( $selected, (string) $number, false ) . '>' . esc_html( (string) $number ) . '</option>';
			}

			$html .= '</select></div>';
		}

		return $html . '</div>';
	}

	/**
	 * Use WordPress's loaded calendar names and site first weekday per instance.
	 *
	 * @return array JSON-safe presentation options.
	 */
	protected function picker_options(): array {
		global $wp_locale;
		$weekdays       = [];
		$short_weekdays = [];
		$months         = [];
		$short_months   = [];

		for ( $day = 0; $day < 7; ++$day ) {
			$name             = $wp_locale->get_weekday( $day );
			$weekdays[]       = $name;
			$short_weekdays[] = $wp_locale->get_weekday_abbrev( $name );
		}

		for ( $month = 1; $month <= 12; ++$month ) {
			$name           = $wp_locale->get_month( $month );
			$months[]       = $name;
			$short_months[] = $wp_locale->get_month_abbrev( $name );
		}

		return [
			'locale' => [
				'firstDayOfWeek' => (int) get_option( 'start_of_week', 0 ),
				'weekdays'       => [
					'longhand'  => $weekdays,
					'shorthand' => $short_weekdays,
				],
				'months'         => [
					'longhand'  => $months,
					'shorthand' => $short_months,
				],
			],
		];
	}

	/**
	 * Keep accessible component names independent from configurable option prompts.
	 *
	 * @return array Labels keyed by stable component names.
	 */
	protected function input_labels(): array {
		return [
			'year'  => __( 'Year', 'logical-forms' ),
			'month' => __( 'Month', 'logical-forms' ),
			'day'   => __( 'Day', 'logical-forms' ),
		];
	}

	/**
	 * Explain invalid date syntax without silently changing submitted content.
	 *
	 * @return \WP_Error Syntax failure.
	 */
	protected function invalid(): \WP_Error {
		return new \WP_Error( 'logical_forms_date_invalid', Messages::get( 'date_invalid', __( 'Enter a complete, valid date.', 'logical-forms' ) ) );
	}

	/**
	 * Explain syntax and configured bounds separately in PHP and JavaScript.
	 *
	 * @param array $settings Current prepared limits.
	 *
	 * @return array Messages keyed by failed rule.
	 */
	protected function validation_messages( array $settings ): array {
		return [
			'invalid'  => Messages::get( 'date_invalid', __( 'Enter a complete, valid date.', 'logical-forms' ) ),
			'required' => Messages::get( 'required', __( 'This field is required.', 'logical-forms' ) ),
			/* translators: %s: canonical minimum date. */
			'min'      => Messages::get( 'date_min', sprintf( __( 'Enter a date on or after %s.', 'logical-forms' ), $settings['min'] ), [ '{min}' => $settings['min'] ] ),
			/* translators: %s: canonical maximum date. */
			'max'      => Messages::get( 'date_max', sprintf( __( 'Enter a date on or before %s.', 'logical-forms' ), $settings['max'] ), [ '{max}' => $settings['max'] ] ),
		];
	}
}
