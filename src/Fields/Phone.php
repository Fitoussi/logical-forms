<?php
/**
 * Native telephone collection with provider-owned format validation.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preserve telephone presentation while exposing a text-only digits projection.
 */
class Phone extends Text {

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
	protected string $type = 'phone';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 30;

	/**
	 * Contact fields belong to the Personal palette.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Use the existing shared telephone artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-phone';

	/**
	 * Keep browser condition values consistent with trimmed submitted values.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'trim';

	/**
	 * Return the translated type title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Phone', 'logical-forms' );
	}

	/**
	 * Add format selection to the existing shared settings contract.
	 *
	 * @return array Setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                            = parent::get_settings_fields();
		$settings['autocomplete']['default'] = 'tel';
		$settings['default']['sanitize']     = false;
		$settings['format']                  = $this->select_setting(
			[
				'label'   => __( 'Format', 'logical-forms' ),
				'default' => 'international',
				'options' => [
					'international' => __( 'International (unformatted)', 'logical-forms' ),
					'us'            => __( 'US', 'logical-forms' ),
				],
				'tooltip' => __( 'International accepts common number formats and extensions. US formats while typing and expects ten national digits, optionally prefixed with 1.', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Trim surrounding whitespace without repairing invalid phone content.
	 *
	 * @param mixed $raw Unslashed submitted candidate.
	 *
	 * @return string|\WP_Error Trimmed string or shape error.
	 */
	public function normalize_value( $raw ) {
		return is_string( $raw ) ? trim( $raw ) : new \WP_Error( 'logical_forms_phone_shape', __( 'Enter a phone number.', 'logical-forms' ) );
	}

	/**
	 * Reject an invalid nonblank default without treating it as a submission.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Settings outcome.
	 */
	public function validate_settings( array $settings ) {
		$value  = $this->normalize_value( $settings['default'] );
		$result = '' === $value ? true : $this->validate_number( $value, $settings['format'] );

		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'logical_forms_settings_invalid', $result->get_error_message(), [ 'fields' => [ 'default' => $result->get_error_message() ] ] );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Validate the selected format and allow explicit extension policies.
	 *
	 * @param string $value Normalized string.
	 * @param array  $form Current form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $form ) {
		$result = '' === $value ? true : $this->validate_number( $value, $this->get_setting( 'format' ) );
		return apply_filters( 'logical_forms_phone_validation', $result, $value, $this, $form );
	}

	/**
	 * Check syntax and optional US length without inferring a subscriber's country.
	 *
	 * @param string $value Normalized phone string.
	 * @param string $format Configured format.
	 *
	 * @return true|\WP_Error Format outcome.
	 */
	protected function validate_number( string $value, string $format ) {
		$parts = $this->number_parts( $value );

		if ( null === $parts ) {
			return new \WP_Error( 'logical_forms_phone_invalid', Messages::get( 'phone_invalid', __( 'Enter a valid phone number.', 'logical-forms' ) ) );
		}

		if ( 'us' === $format ) {
			$digits           = $parts['digits'];
			$explicit_country = str_starts_with( $value, '+' );

			if ( $explicit_country && ( 11 !== strlen( $digits ) || ! str_starts_with( $digits, '1' ) ) ) {
				return new \WP_Error( 'logical_forms_phone_invalid', Messages::get( 'phone_invalid', __( 'Enter a ten-digit US phone number, optionally prefixed with 1.', 'logical-forms' ) ) );
			}

			if ( 11 === strlen( $digits ) && str_starts_with( $digits, '1' ) ) {
				$digits = substr( $digits, 1 );
			}

			if ( 10 !== strlen( $digits ) ) {
				return new \WP_Error( 'logical_forms_phone_invalid', Messages::get( 'phone_invalid', __( 'Enter a ten-digit US phone number, optionally prefixed with 1.', 'logical-forms' ) ) );
			}
		}

		return true;
	}

	/**
	 * Separate an optional extension from the base number's digits.
	 *
	 * @param string $value Phone presentation.
	 *
	 * @return array|null Parsed parts, or null for incompatible syntax.
	 */
	protected function number_parts( string $value ): ?array {
		if ( ! preg_match( '/^(\+?[0-9(][0-9() .\t-]*?)(?:[ \t]*(?:x|ext\.?)[ \t]*([0-9]+))?$/iD', $value, $matches ) ) {
			return null;
		}

		$digits = preg_replace( '/[^0-9]/', '', $matches[1] );

		if ( '' === $digits ) {
			return null;
		}

		return [
			'digits'    => $digits,
			'extension' => $matches[2] ?? '',
		];
	}

	/**
	 * Narrow candidates by base digits, retaining optional US country prefixes.
	 *
	 * @param string $value Canonical telephone presentation.
	 *
	 * @return array Indexed candidates requiring a final extension-aware check.
	 */
	public function get_duplicate_comparison( string $value ): array {
		$parts  = $this->duplicate_parts( $value );
		$digits = $parts['digits'] ?? '';
		$values = [ $digits ];

		if ( 'us' === $this->get_setting( 'format' ) && 10 === strlen( $digits ) ) {
			$values[] = '1' . $digits;
		}

		return [
			'kind'      => 'projected',
			'component' => 'digits',
			'values'    => $values,
		];
	}

	/**
	 * Ignore punctuation but preserve extensions and international country codes.
	 *
	 * @param string $value Canonical submitted phone.
	 * @param string $candidate Previously stored phone.
	 *
	 * @return bool Whether both presentations identify the same base and extension.
	 */
	public function duplicate_values_match( string $value, string $candidate ): bool {
		$parts = $this->duplicate_parts( $value );
		return null !== $parts && $parts === $this->duplicate_parts( $candidate );
	}

	/**
	 * Normalize only the explicitly selected US country's optional prefix.
	 *
	 * @param string $value Stored or submitted presentation.
	 *
	 * @return array|null Comparable parts.
	 */
	private function duplicate_parts( string $value ): ?array {
		$parts = $this->number_parts( $value );

		if ( null !== $parts && 'us' === $this->get_setting( 'format' ) && 11 === strlen( $parts['digits'] ) && str_starts_with( $parts['digits'], '1' ) ) {
			$parts['digits'] = substr( $parts['digits'], 1 );
		}

		return $parts;
	}

	/**
	 * Keep ordinary text search and add a punctuation-independent base projection.
	 *
	 * @param string $value Accepted phone string.
	 *
	 * @return array|\WP_Error Existing text descriptors.
	 */
	public function get_query_values( $value ) {
		$rows = parent::get_query_values( $value );

		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$parts = $this->number_parts( $value );

		if ( null !== $parts ) {
			$rows[] = [
				'component' => 'digits',
				'ordinal'   => 0,
				'kind'      => 'text',
				'value'     => $parts['digits'],
			];
		}

		return $rows;
	}

	/**
	 * Expose the selected format without changing submitted values or server policy.
	 *
	 * @param mixed $value Display candidate.
	 * @param array $attributes Native attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped telephone input.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-phone-format'] = $this->get_setting( 'format' );
		return parent::render_input( $value, $attributes, $context );
	}

	/**
	 * Keep native telephone semantics without a country-picker dependency.
	 *
	 * @return string HTML input type.
	 */
	protected function input_type(): string {
		return 'tel';
	}
}
