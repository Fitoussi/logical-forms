<?php
/**
 * Website normalization, validation and destination-specific display.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collect HTTP/HTTPS website strings without fetching their destinations.
 */
class Url extends Text {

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
	protected string $type = 'url';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 50;

	/**
	 * Contact fields belong to the Personal palette.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Use the existing website artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-website';

	/**
	 * Mirror scheme normalization for browser condition sources.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'url';

	/**
	 * Return the translated type title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Website / URL', 'logical-forms' );
	}

	/**
	 * Preserve URL path and query case when comparing duplicate values.
	 *
	 * @param string $value Canonical URL.
	 *
	 * @return array Indexed equality description.
	 */
	public function get_duplicate_comparison( string $value ): array {
		$comparison         = parent::get_duplicate_comparison( $value );
		$comparison['kind'] = 'exact';

		return $comparison;
	}

	/**
	 * Reuse shared settings with native URL autocomplete.
	 *
	 * @return array Setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                            = parent::get_settings_fields();
		$settings['autocomplete']['default'] = 'url';
		$settings['default']['sanitize']     = false;
		return $settings;
	}

	/**
	 * Add HTTPS to shorthand without removing malformed submitted content.
	 *
	 * @param mixed $raw Unslashed candidate.
	 *
	 * @return string|\WP_Error Prepared URL or shape error.
	 */
	public function normalize_value( $raw ) {
		if ( ! is_string( $raw ) ) {
			return new \WP_Error( 'logical_forms_url_shape', __( 'Enter a website URL.', 'logical-forms' ) );
		}

		$value = trim( $raw );

		if ( '' === $value ) {
			return '';
		}

		if ( str_starts_with( $value, '//' ) ) {
			return 'https:' . $value;
		}

		// A bare host:port is shorthand, while a supplied URI scheme stays intact.
		if ( preg_match( '/^[a-z][a-z0-9+.-]*:/i', $value ) && ! preg_match( '~^(?:\[[0-9a-f:]+\]|[a-z0-9.-]+):[0-9]+(?:[/?#]|$)~i', $value ) ) {
			return $value;
		}

		return 'https://' . $value;
	}

	/**
	 * Normalize a configured initial value using the same shorthand policy.
	 *
	 * @param array $settings Candidate settings with declared defaults.
	 *
	 * @return array Normalized settings.
	 */
	public function normalize_settings( array $settings ): array {
		if ( is_string( $settings['default'] ) ) {
			$settings['default'] = $this->normalize_value( $settings['default'] );
		}

		return parent::normalize_settings( $settings );
	}

	/**
	 * Reject an invalid nonblank default without applying Required to initial display.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Settings outcome.
	 */
	public function validate_settings( array $settings ) {
		$result = '' === $settings['default'] ? true : $this->validate_url( $settings['default'] );

		if ( is_wp_error( $result ) ) {
			return new \WP_Error( 'logical_forms_settings_invalid', $result->get_error_message(), [ 'fields' => [ 'default' => $result->get_error_message() ] ] );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Apply website syntax validation and allow explicit extension policies.
	 *
	 * @param string $value Normalized URL.
	 * @param array  $form Current form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $form ) {
		$result = '' === $value ? true : $this->validate_url( $value );
		return apply_filters( 'logical_forms_url_validation', $result, $value, $this, $form );
	}

	/**
	 * Validate HTTP/HTTPS syntax with ASCII/punycode hosts and UTF-8 URL tails.
	 *
	 * @param string $value Prepared URL.
	 *
	 * @return true|\WP_Error Format outcome.
	 */
	protected function validate_url( string $value ) {
		$parts     = wp_parse_url( $value );
		$protocols = [
			'http',
			'https',
		];

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), $protocols, true ) || preg_match( '/[^\x00-\x7f]/', $parts['host'] ) ) {
			return $this->invalid_url();
		}

		// Validate UTF-8 path/query/fragment bytes as their percent-encoded equivalent.
		$validation_value = preg_replace_callback( '/[\x80-\xff]+/', [ self::class, 'encode_url_bytes' ], $value );

		return filter_var( $validation_value, FILTER_VALIDATE_URL ) ? true : $this->invalid_url();
	}

	/**
	 * Encode only non-ASCII bytes for PHP's ASCII URL syntax validator.
	 *
	 * @param array $sequence One non-ASCII sequence.
	 *
	 * @return string Percent-encoded bytes.
	 */
	private static function encode_url_bytes( array $sequence ): string {
		return rawurlencode( $sequence[0] );
	}

	/**
	 * Return the field's ordinary syntax error.
	 *
	 * @return \WP_Error Invalid URL outcome.
	 */
	protected function invalid_url(): \WP_Error {
		return new \WP_Error( 'logical_forms_url_invalid', Messages::get( 'url_invalid', __( 'Enter a valid website URL, such as https://example.com.', 'logical-forms' ) ) );
	}

	/**
	 * Mark the native URL control for per-form progressive scheme feedback.
	 *
	 * @param mixed $value Display candidate.
	 * @param array $attributes Native attributes.
	 * @param array $context Rendering surface.
	 *
	 * @return string Escaped native input.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-url-input'] = 'true';
		return parent::render_input( $value, $attributes, $context );
	}

	/**
	 * Link only in HTML contexts; saved values and ordinary merge tags stay strings.
	 *
	 * @param mixed  $value Historical or current saved value.
	 * @param string $context Output destination.
	 *
	 * @return string Destination-ready value.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		if ( 'html' !== $context || ! is_string( $value ) ) {
			return parent::format_value( $value, $context );
		}

		$protocols = [
			'http',
			'https',
		];
		$url       = esc_url( $value, $protocols );

		return '' !== $url && true === $this->validate_url( $value ) ? '<a href="' . $url . '">' . esc_html( $value ) . '</a>' : esc_html( $value );
	}

	/**
	 * Use the browser's native URL input semantics.
	 *
	 * @return string HTML input type.
	 */
	protected function input_type(): string {
		return 'url';
	}
}
