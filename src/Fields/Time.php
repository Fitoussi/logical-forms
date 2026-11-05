<?php
/**
 * Wall-clock times with explicit formats, bounds and minute intervals.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Store one HH:MM string without associating it with a date or timezone.
 */
class Time extends Text {

	/**
	 * Separate Time inputs have optional captions; the picker has none.
	 *
	 * @return bool Whether this provider supports sub-label placement.
	 */
	public function supports_sub_labels(): bool {
		return true;
	}

	/**
	 * Retain Time's below-input captions until an explicit override is chosen.
	 *
	 * @return array Shared appearance settings with the provider default.
	 */
	protected function placement_settings(): array {
		$settings                                  = parent::placement_settings();
		$settings['sub_label_position']['default'] = 'below';
		return $settings;
	}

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
	protected string $type = 'time';

	/**
	 * Palette category.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Shared clock artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-clock';

	/**
	 * Return the translated type title.
	 *
	 * @return string Palette title.
	 */
	public function get_title(): string {
		return __( 'Time', 'logical-forms' );
	}

	/**
	 * Declare clock format, canonical bounds and a positive minute interval.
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
				'default' => 'separate',
				'options' => [
					'separate' => __( 'Hour and minute', 'logical-forms' ),
					'picker'   => __( 'Time picker', 'logical-forms' ),
				],
			]
		);
		$settings['format']      = $this->select_setting(
			[
				'label'   => __( 'Format', 'logical-forms' ),
				'default' => 'H:i',
				'options' => [
					'H:i'   => __( '24-hour (13:30)', 'logical-forms' ),
					'g:i A' => __( '12-hour (1:30 PM)', 'logical-forms' ),
				],
			]
		);
		$labels                  = [
			'hour'   => __( 'Hour', 'logical-forms' ),
			'minute' => __( 'Minute', 'logical-forms' ),
			'period' => __( 'AM/PM', 'logical-forms' ),
		];

		foreach ( $labels as $key => $label ) {
			$settings[ $key . '_placeholder' ] = $this->text_setting(
				[
					/* translators: %s: time component name. */
					'label'   => sprintf( __( '%s placeholder', 'logical-forms' ), $label ),
					'default' => $label,
					'group'   => 'appearance',
					'rules'   => [ 'max_length' => 255 ],
				]
			);
			$settings[ $key . '_label' ]       = $this->text_setting(
				[
					/* translators: %s: time component name. */
					'label'   => sprintf( __( '%s sub-label', 'logical-forms' ), $label ),
					'default' => '',
					'group'   => 'general',
					'rules'   => [
						'max_length' => 255,
					],
				]
			);
		}

		$labels = [
			'min'     => __( 'Minimum time', 'logical-forms' ),
			'max'     => __( 'Maximum time', 'logical-forms' ),
			'default' => __( 'Default value', 'logical-forms' ),
		];

		foreach ( $labels as $key => $label ) {
			$settings[ $key ] = $this->text_setting(
				[
					'label'    => $label,
					'group'    => 'default' === $key ? 'advanced' : 'general',
					'tooltip'  => __( 'Use 24-hour HH:MM. Leave blank for no value.', 'logical-forms' ),
					'sanitize' => false,
				]
			);
		}

		$settings['interval']             = $this->text_setting(
			[
				'label'      => __( 'Interval in minutes', 'logical-forms' ),
				'type'       => 'number',
				'default'    => '30',
				'sanitize'   => false,
				'attributes' => [
					'inputmode' => 'numeric',
					'min'       => 1,
					'max'       => 1440,
					'step'      => 1,
				],
				'tooltip'    => __( 'Use 1–1440 minutes, for example 5, 15, 30 or 60. Steps start at Minimum, or midnight when blank.', 'logical-forms' ),
			]
		);
		$settings['required']             = $required;
		$settings['placeholder']['group'] = 'appearance';
		return $settings;
	}

	/**
	 * Pair the time bounds and group component captions and prompts.
	 *
	 * @return array Compact builder collections.
	 */
	protected function get_builder_setting_rows(): array {
		$placeholders = [];
		$captions     = [];

		foreach ( $this->input_labels() as $key => $label ) {
			$placeholders[ $key . '_placeholder' ] = $label;
			$captions[ $key . '_label' ]           = $label;
		}

		return [
			'time_range'   => [
				'label'  => __( 'Time range', 'logical-forms' ),
				'layout' => 'pair',
				'rows'   => [
					'min' => __( 'Earliest', 'logical-forms' ),
					'max' => __( 'Latest', 'logical-forms' ),
				],
			],
			'placeholders' => [
				'label' => __( 'Placeholders', 'logical-forms' ),
				'rows'  => $placeholders,
			],
			'sub_labels'   => [
				'label' => __( 'Sub-labels', 'logical-forms' ),
				'rows'  => $captions,
			],
		];
	}

	/**
	 * Accept hour/minute/period transport while keeping normalized values scalar.
	 *
	 * @param mixed $value Raw candidate.
	 *
	 * @return bool Whether this field can read the input shape.
	 */
	public function accepts_input( $value ): bool {
		if ( is_string( $value ) ) {
			return parent::accepts_input( $value );
		}

		$keys = [ 'hour', 'minute', 'period' ];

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
	 * Keep the field label as an accessible legend across both input styles.
	 *
	 * @return bool Whether this field uses a group wrapper.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Parse an explicit clock without accepting seconds, offsets or rollover.
	 *
	 * @param mixed  $raw Candidate string.
	 * @param string $format Explicit display format.
	 *
	 * @return string|null Canonical time, blank or invalid.
	 */
	public static function canonical( $raw, string $format = 'H:i' ): ?string {
		if ( ! is_string( $raw ) ) {
			return null;
		}

		$value = trim( $raw );

		if ( '' === $value ) {
			return '';
		}

		if ( preg_match( '/^([0-9]{1,2}):([0-9]{2})$/D', $value, $parts ) ) {
			$hour   = (int) $parts[1];
			$minute = (int) $parts[2];
		} elseif ( 'g:i A' === $format && preg_match( '/^([0-9]{1,2}):([0-9]{2})[ ]*([AP]M)$/iD', $value, $parts ) && (int) $parts[1] >= 1 && (int) $parts[1] <= 12 ) {
			$hour   = (int) $parts[1] % 12 + ( 'PM' === strtoupper( $parts[3] ) ? 12 : 0 );
			$minute = (int) $parts[2];
		} else {
			return null;
		}

		return $hour <= 23 && $minute <= 59 ? sprintf( '%02d:%02d', $hour, $minute ) : null;
	}

	/**
	 * Convert a canonical time to its minute offset within the same day.
	 *
	 * @param string $value Canonical nonblank time.
	 *
	 * @return int Minutes since midnight.
	 */
	public static function minutes( string $value ): int {
		return (int) substr( $value, 0, 2 ) * 60 + (int) substr( $value, 3, 2 );
	}

	/**
	 * Keep saved bounds/defaults canonical across display-format changes.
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
	 * Validate configuration as a range, then check its default.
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

		if ( ! preg_match( '/^[0-9]{1,4}$/D', $settings['interval'] ) || (int) $settings['interval'] < 1 || (int) $settings['interval'] > 1440 ) {
			return new \WP_Error( 'logical_forms_time_interval', __( 'Use a whole minute interval from 1 through 1440.', 'logical-forms' ) );
		}

		if ( '' !== $settings['min'] && '' !== $settings['max'] && strcmp( $settings['min'], $settings['max'] ) > 0 ) {
			return new \WP_Error( 'logical_forms_time_range', __( 'Minimum time cannot be after maximum time.', 'logical-forms' ) );
		}

		return $this->validate_limits( $settings['default'], $settings );
	}

	/**
	 * Normalize a submitted display or canonical clock string once.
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
				'hour'   => '',
				'minute' => '',
				'period' => '',
			];
			$parts = array_replace( $empty, $raw );

			if ( '' === implode( '', $parts ) ) {
				return '';
			}

			if ( ! preg_match( '/^[0-9]{1,2}$/D', $parts['hour'] ) || ! preg_match( '/^[0-9]{1,2}$/D', $parts['minute'] ) || (int) $parts['minute'] > 59 ) {
				return $this->invalid();
			}

			if ( 'g:i A' === $this->get_setting( 'format' ) ) {
				if ( '' === $parts['period'] ) {
					return $this->invalid();
				}

				$raw = $parts['hour'] . ':' . str_pad( $parts['minute'], 2, '0', STR_PAD_LEFT ) . ' ' . $parts['period'];
			} else {
				if ( '' !== $parts['period'] ) {
					return $this->invalid();
				}

				$raw = $parts['hour'] . ':' . str_pad( $parts['minute'], 2, '0', STR_PAD_LEFT );
			}
		}

		$value = self::canonical( $raw, $this->get_setting( 'format', 'H:i' ) );
		return null === $value ? $this->invalid() : $value;
	}

	/**
	 * Read canonical prefill independently of the configured clock display.
	 *
	 * @param mixed $raw Initial HH:MM string.
	 *
	 * @return string|\WP_Error Canonical time or syntax error.
	 */
	public function normalize_prefill_value( $raw ) {
		$value = is_string( $raw ) ? self::canonical( $raw ) : null;
		return null !== $value && $raw === $value ? $value : $this->invalid();
	}

	/**
	 * Validate bounds/step and offer an explicit provider filter.
	 *
	 * @param string $value Canonical value.
	 * @param array  $form Form context.
	 *
	 * @return true|\WP_Error Validation outcome.
	 */
	public function validate( $value, array $form ) {
		return apply_filters( 'logical_forms_time_validation', $this->validate_limits( $value, $this->get_settings() ), $value, $this, $form );
	}

	/**
	 * Reject off-step values instead of rounding them into different input.
	 *
	 * @param string $value Canonical value or blank.
	 * @param array  $settings Prepared settings.
	 *
	 * @return true|\WP_Error Constraint outcome.
	 */
	protected function validate_limits( string $value, array $settings ) {
		if ( '' === $value ) {
			return true;
		}

		$base     = '' !== $settings['min'] ? self::minutes( $settings['min'] ) : 0;
		$messages = $this->validation_messages( $settings );

		if ( '' !== $settings['min'] && strcmp( $value, $settings['min'] ) < 0 ) {
			return new \WP_Error( 'logical_forms_time_limits', $messages['min'] );
		}

		if ( '' !== $settings['max'] && strcmp( $value, $settings['max'] ) > 0 ) {
			return new \WP_Error( 'logical_forms_time_limits', $messages['max'] );
		}

		if ( 0 !== ( self::minutes( $value ) - $base ) % (int) $settings['interval'] ) {
			return new \WP_Error( 'logical_forms_time_limits', $messages['interval'] );
		}

		return true;
	}

	/**
	 * Describe a chronological whole-field source.
	 *
	 * @return array Condition metadata.
	 */
	public function get_condition_inputs(): array {
		return [
			'' => [
				'label'  => $this->label,
				'type'   => 'time',
				'format' => $this->get_setting( 'format' ),
			],
		];
	}

	/**
	 * Format historical values without revalidating current limits.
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

		if ( '' !== $text && self::canonical( $text ) === $text && 'g:i A' === $this->get_setting( 'format' ) ) {
			$hour = (int) substr( $text, 0, 2 );
			$text = ( $hour % 12 ? $hour % 12 : 12 ) . substr( $text, 2 ) . ( $hour >= 12 ? ' PM' : ' AM' );
		}

		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Render one named input; the picker never owns a second transport value.
	 *
	 * @param mixed $value Display candidate, including rejected text.
	 * @param array $attributes Core attributes.
	 * @param array $context Render context.
	 *
	 * @return string Escaped native input.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-temporal-labels']   = wp_json_encode( $this->input_labels() );
		$attributes['data-temporal-type']     = 'time';
		$attributes['data-temporal-default']  = $this->format_value( ! empty( $context['initial_value_resolved'] ) ? $value : $this->default_value() );
		$attributes['data-temporal-format']   = $this->get_setting( 'format' );
		$attributes['data-temporal-min']      = $this->get_setting( 'min' );
		$attributes['data-temporal-max']      = $this->get_setting( 'max' );
		$attributes['data-temporal-interval'] = $this->get_setting( 'interval' );
		$attributes['data-temporal-error']    = \LogicalForms\Messages::get( 'time_invalid', __( 'Enter a complete, valid time.', 'logical-forms' ) );
		$attributes['data-temporal-errors']   = wp_json_encode( $this->validation_messages( $this->get_settings() ) );
		$attributes['data-temporal-enhanced'] = 'picker' === $this->get_setting( 'input_style' ) && 'hidden' !== $this->get_visibility() ? 'true' : 'false';
		$options                              = apply_filters( 'logical_forms_timepicker_options', [], $this, $context['form'] ?? [], $context );
		$attributes['data-temporal-options']  = wp_json_encode( $options );

		if ( 'separate' === $this->get_setting( 'input_style' ) ) {
			return $this->render_parts( $value, $attributes, $context );
		}

		$attributes['id']        .= '-input';
		$attributes['aria-label'] = $this->label;
		return parent::render_input( $this->format_value( $value ), $attributes, $context );
	}

	/**
	 * Render hour/minute and optional AM/PM with predictable part identifiers.
	 *
	 * @param mixed $value Canonical string or rejected component map.
	 * @param array $attributes Core identity and validation attributes.
	 * @param array $context Owning form and rendering surface.
	 *
	 * @return string Escaped native inputs.
	 */
	protected function render_parts( $value, array $attributes, array $context = [] ): string {
		$twelve = 'g:i A' === $this->get_setting( 'format' );
		$values = is_array( $value ) ? $value : [];

		if ( is_string( $value ) && '' !== $value && self::canonical( $value ) === $value ) {
			$hour   = (int) substr( $value, 0, 2 );
			$values = [
				'hour'   => (string) ( $twelve ? ( $hour % 12 ? $hour % 12 : 12 ) : $hour ),
				'minute' => substr( $value, 3 ),
				'period' => $twelve ? ( $hour < 12 ? 'AM' : 'PM' ) : '',
			];
		}

		$labels = $this->input_labels();

		if ( ! $twelve ) {
			unset( $labels['period'] );
		}

		$group = $attributes;
		unset( $group['id'], $group['name'], $group['required'], $group['disabled'], $group['autocomplete'], $group['aria-invalid'], $group['aria-describedby'] );
		$group['class']                  = 'logical-forms-temporal-parts';
		$group['data-temporal-parts']    = 'time';
		$group['data-temporal-required'] = $attributes['required'] ? 'true' : 'false';
		$html                            = '<div' . $this->attributes( $group ) . '>';

		foreach ( $labels as $key => $label ) {
			$input                       = $attributes;
			$input['id']                .= '-' . $key;
			$input['name']              .= '[' . $key . ']';
			$input['data-temporal-part'] = $key;
			$input['aria-label']         = $label;
			$caption                     = $this->get_setting( $key . '_label' );
			$caption_id                  = $input['id'] . '-caption';

			if ( '' !== $caption ) {
				$input['aria-describedby'] = trim( ( $input['aria-describedby'] ?? '' ) . ' ' . $caption_id );
			}

			unset( $input['data-temporal-type'], $input['data-temporal-enhanced'] );
			$html        .= '<div>';
			$caption_html = '' !== $caption ? '<div class="logical-forms-temporal-sub-label" id="' . esc_attr( $caption_id ) . '">' . esc_html( $caption ) . '</div>' : '';
			$html        .= 'above' === $this->get_text_position( 'sub_label', $context ) ? $caption_html : '';

			if ( 'period' === $key ) {
				$html   .= '<select' . $this->attributes( $input ) . '><option value="">' . esc_html( $this->get_setting( $key . '_placeholder' ) ) . '</option>';
				$periods = [ 'AM', 'PM' ];

				foreach ( $periods as $period ) {
					$html .= '<option' . $this->attributes( [ 'value' => $period ] ) . selected( $values[ $key ] ?? '', $period, false ) . '>' . esc_html( $period ) . '</option>';
				}

				$html .= '</select>';
			} else {
				$input['type']        = 'number';
				$input['inputmode']   = 'numeric';
				$input['min']         = 'hour' === $key && $twelve ? 1 : 0;
				$input['max']         = 'hour' === $key ? ( $twelve ? 12 : 23 ) : 59;
				$input['step']        = 1;
				$input['placeholder'] = $this->get_setting( $key . '_placeholder' );
				$input['value']       = $values[ $key ] ?? '';
				$html                .= '<input' . $this->attributes( $input ) . '>';
			}

			$html .= 'below' === $this->get_text_position( 'sub_label', $context ) ? $caption_html : '';

			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Explain invalid clock syntax.
	 *
	 * @return \WP_Error Syntax failure.
	 */
	protected function invalid(): \WP_Error {
		return new \WP_Error( 'logical_forms_time_invalid', \LogicalForms\Messages::get( 'time_invalid', __( 'Enter a complete, valid time.', 'logical-forms' ) ) );
	}

	/**
	 * Share precise constraint messages without mentioning limits for syntax errors.
	 *
	 * @param array $settings Current prepared settings.
	 *
	 * @return array Rule-keyed frontend/server messages.
	 */
	protected function validation_messages( array $settings ): array {
		return [
			'invalid'  => \LogicalForms\Messages::get( 'time_invalid', __( 'Enter a complete, valid time.', 'logical-forms' ) ),
			'required' => \LogicalForms\Messages::get( 'required', __( 'This field is required.', 'logical-forms' ) ),
			/* translators: %s: canonical minimum time. */
			'min'      => \LogicalForms\Messages::get( 'time_min', sprintf( __( 'Enter a time at or after %s.', 'logical-forms' ), $settings['min'] ), [ '{min}' => $settings['min'] ] ),
			/* translators: %s: canonical maximum time. */
			'max'      => \LogicalForms\Messages::get( 'time_max', sprintf( __( 'Enter a time at or before %s.', 'logical-forms' ), $settings['max'] ), [ '{max}' => $settings['max'] ] ),
			/* translators: 1: minute interval, 2: canonical interval start. */
			'interval' => \LogicalForms\Messages::get(
				'time_interval',
				/* translators: 1: minute interval, 2: canonical interval start. */
				sprintf( __( 'Use %1$d-minute intervals starting at %2$s.', 'logical-forms' ), (int) $settings['interval'], $settings['min'] ? $settings['min'] : '00:00' ),
				[
					'{step}' => $settings['interval'],
					'{base}' => $settings['min'] ? $settings['min'] : '00:00',
				]
			),
		];
	}

	/**
	 * Read accessible component names independently from optional visible captions.
	 *
	 * @return array Translated component names.
	 */
	protected function input_labels(): array {
		return [
			'hour'   => __( 'Hour', 'logical-forms' ),
			'minute' => __( 'Minute', 'logical-forms' ),
			'period' => __( 'AM/PM', 'logical-forms' ),
		];
	}
}
