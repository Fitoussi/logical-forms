<?php
/**
 * Native single-value range input using the existing decimal contract.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse Number validation and indexing without introducing a second value format.
 */
class Slider extends Number {

	/**
	 * Stable registered type.
	 *
	 * @var string
	 */
	protected string $type = 'slider';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 90;

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-sliders';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Number Slider', 'logical-forms' );
	}

	/**
	 * A native slider always displays a value and needs explicit bounds and step.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		unset( $settings['placeholder'], $settings['autocomplete'], $settings['required'] );
		$defaults = [
			'min'     => '0',
			'max'     => '100',
			'step'    => '1',
			'default' => '0',
		];

		foreach ( $defaults as $key => $value ) {
			$settings[ $key ]['default'] = $value;
		}

		$settings['step']['tooltip']    = __( 'Positive increments from the minimum, such as 1 or 0.5.', 'logical-forms' );
		$settings['default']['tooltip'] = __( 'The slider always has a value. Set its initial position within the range.', 'logical-forms' );
		return $settings;
	}

	/**
	 * Require usable native bounds and a step-aligned initial position.
	 *
	 * @param array $settings Prepared decimal settings.
	 *
	 * @return true|\WP_Error Configuration result.
	 */
	public function validate_settings( array $settings ) {
		$keys            = [ 'min', 'max', 'step', 'default' ];
		$integer_digits  = 1;
		$fraction_digits = 0;

		foreach ( $keys as $key ) {
			$value = Decimal::normalize( $settings[ $key ] );

			if ( null === $value || '' === $value ) {
				return new \WP_Error( 'logical_forms_slider_settings', __( 'Set a numeric minimum, maximum, positive step and initial value.', 'logical-forms' ) );
			}

			// Native range controls use browser numbers, unlike the exact Number input.
			$parts           = explode( '.', ltrim( $value, '-' ), 2 );
			$integer_digits  = max( $integer_digits, strlen( $parts[0] ) );
			$fraction_digits = max( $fraction_digits, strlen( $parts[1] ?? '' ) );
		}

		if ( $integer_digits + $fraction_digits > 15 || $fraction_digits > 6 ) {
			return new \WP_Error( 'logical_forms_slider_precision', __( 'Use a range and step fitting within 15 total digits and 6 decimal places. Use Number for higher precision.', 'logical-forms' ) );
		}

		if ( Decimal::compare( $settings['min'], $settings['max'] ) >= 0 ) {
			return new \WP_Error( 'logical_forms_slider_range', __( 'Maximum must be greater than minimum.', 'logical-forms' ) );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Missing active slider values are invalid rather than silently defaulted.
	 *
	 * @param string $value Canonical decimal or blank.
	 * @param array  $form Form context.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate( $value, array $form ) {
		return '' === $value ? new \WP_Error( 'logical_forms_slider_value', __( 'Select a slider value.', 'logical-forms' ) ) : parent::validate( $value, $form );
	}

	/**
	 * Reject initial positions the native range would silently clamp or round.
	 *
	 * @param mixed $raw Initial numeric candidate.
	 *
	 * @return string|\WP_Error Representable slider value or a constraint error.
	 */
	public function normalize_prefill_value( $raw ) {
		$value = parent::normalize_prefill_value( $raw );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		$result = $this->validate( $value, [] );
		return is_wp_error( $result ) ? $result : $value;
	}

	/**
	 * Render the native range plus its readable current value.
	 *
	 * @param mixed $value Current numeric string.
	 * @param array $attributes Owned native attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Range and output markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-slider-input'] = '';
		$hidden                          = 'builder_preview' === ( $context['surface'] ?? '' ) ? '' : ' hidden';
		return '<div class="logical-forms-slider">' . parent::render_input( $value, $attributes, $context ) . '<output class="logical-forms-slider-value" for="' . esc_attr( $attributes['id'] ) . '" data-slider-value' . $hidden . '>' . esc_html( $value ) . '</output></div>';
	}

	/**
	 * Choose the native range control, including keyboard/no-JS interaction.
	 *
	 * @return string Native HTML type.
	 */
	protected function input_type(): string {
		return 'range';
	}
}
