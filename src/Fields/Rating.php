<?php
/**
 * Accessible whole-star ratings stored as canonical numeric strings.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Use native radio interaction with existing numeric search and condition support.
 */
class Rating extends Number {

	/**
	 * Stable registered type.
	 *
	 * @var string
	 */
	protected string $type = 'rating';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 100;

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-star';

	/**
	 * Return the translated palette title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Rating', 'logical-forms' );
	}

	/**
	 * Keep a small scale setting instead of editable numeric bounds or defaults.
	 *
	 * @return array Native setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings = $this->common_settings( $this->get_title() );
		$options  = [];

		for ( $scale = 2; $scale <= 10; ++$scale ) {
			$options[ (string) $scale ] = (string) $scale;
		}

		$settings['scale'] = $this->select_setting(
			[
				'label'   => __( 'Maximum rating', 'logical-forms' ),
				'default' => '5',
				'options' => $options,
			]
		);
		return $settings;
	}

	/**
	 * Rating settings are fully described by their native declarations.
	 *
	 * @param array $settings Prepared settings.
	 *
	 * @return true No extra cross-setting constraints.
	 */
	public function validate_settings( array $settings ) {
		return true;
	}

	/**
	 * Begin with no rating selected, independently of the scale.
	 *
	 * @return string Empty initial value.
	 */
	public function default_value() {
		return '';
	}

	/**
	 * Keep initial ratings within the actual native radio choices.
	 *
	 * @param mixed $raw Initial numeric candidate.
	 *
	 * @return string|\WP_Error Representable star value or a constraint error.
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
	 * Enforce a whole rating in the configured scale; Required remains shared.
	 *
	 * @param string $value Canonical numeric string or blank.
	 * @param array  $form Form context.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	public function validate( $value, array $form ) {
		if ( '' === $value ) {
			return true;
		}

		return ctype_digit( $value ) && Decimal::compare( $value, '1' ) >= 0 && Decimal::compare( $value, $this->get_setting( 'scale' ) ) <= 0 ? true : new \WP_Error( 'logical_forms_rating_value', __( 'Choose a whole-star rating within the available scale.', 'logical-forms' ) );
	}

	/**
	 * Share field messages without Number's undeclared range and step settings.
	 *
	 * Native radio choices enforce the scale in the browser; validate() checks PHP.
	 *
	 * @return array Shared validation metadata for this configured rating.
	 */
	public function get_validation_options(): array {
		return Field::get_validation_options();
	}

	/**
	 * Native radios share an accessible fieldset legend.
	 *
	 * @return bool Whether to use a group wrapper.
	 */
	public function is_group(): bool {
		return true;
	}

	/**
	 * Render keyboard-operable radios; CSS decorates them without changing values.
	 *
	 * @param mixed $value Current rating.
	 * @param array $attributes Owned native attributes.
	 * @param array $context Rendering context.
	 *
	 * @return string Group of whole-star controls.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$scale = (int) $this->get_setting( 'scale' );
		/* translators: 1: Selected rating, 2: Maximum rating. */
		$caption_template = __( '%1$d out of %2$d', 'logical-forms' );
		$html             = '<div class="logical-forms-rating" data-rating-scale="' . esc_attr( $scale ) . '" data-rating-caption="' . esc_attr( $caption_template ) . '">';

		for ( $rating = 1; $rating <= $scale; ++$rating ) {
			$input            = $attributes;
			$input['id']     .= '-rating-' . $rating;
			$input['type']    = 'radio';
			$input['value']   = (string) $rating;
			$input['checked'] = (string) $rating === $value;
			$caption          = sprintf( $caption_template, $rating, $scale );
			$html            .= '<label class="logical-forms-rating-choice" for="' . esc_attr( $input['id'] ) . '"><input' . $this->attributes( $input ) . '><span class="logical-forms-rating-star" aria-hidden="true">★</span><span class="logical-forms-rating-caption">' . esc_html( $caption ) . '</span></label>';
		}

		return $html . '</div>';
	}
}
