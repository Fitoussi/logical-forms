<?php
/**
 * Request-only password input and shared server/browser validation rules.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use ZxcvbnPhp\Zxcvbn;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collect credentials without making them ordinary entry answers.
 */
class Password extends Field {

	/**
	 * Stable provider identity.
	 *
	 * @var string
	 */
	protected string $type = 'password';

	/**
	 * Account credentials follow the other personal details.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Palette order owned by the provider.
	 *
	 * @var int
	 */
	protected int $priority = 60;

	/**
	 * Existing product icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-password';

	/**
	 * Read the translated palette label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Password', 'logical-forms' );
	}

	/**
	 * Exclude this provider from ordinary value processing.
	 *
	 * @return bool Always sensitive.
	 */
	public function is_sensitive(): bool {
		return true;
	}

	/**
	 * Declare presentation and the minimum estimated password strength together.
	 *
	 * @return array Native field settings, without defaults or population.
	 */
	public function get_settings_fields(): array {
		$settings = parent::get_settings_fields();
		unset( $settings['visibility'] );
		$settings['purpose']          = $this->select_setting(
			[
				'label'   => __( 'Password purpose', 'logical-forms' ),
				'default' => 'new',
				'options' => [
					'new'     => __( 'New password', 'logical-forms' ),
					'current' => __( 'Current password', 'logical-forms' ),
				],
			]
		);
		$settings['placeholder']      = $this->placeholder_setting();
		$settings['show_password']    = $this->toggle_setting(
			[
				'label'   => __( 'Show password visibility button', 'logical-forms' ),
				'default' => true,
			]
		);
		$settings['confirmation']     = $this->toggle_setting(
			[
				'label'   => __( 'Confirm password', 'logical-forms' ),
				'tooltip' => __( 'Applies to New password fields. Current passwords are checked against the signed-in account.', 'logical-forms' ),
			]
		);
		$settings['minimum_strength'] = $this->select_setting(
			[
				'label'   => __( 'Minimum password strength', 'logical-forms' ),
				'default' => 'strong',
				'options' => [
					'none'   => __( 'Disabled', 'logical-forms' ),
					'weak'   => __( 'Weak', 'logical-forms' ),
					'medium' => __( 'Medium', 'logical-forms' ),
					'strong' => __( 'Strong', 'logical-forms' ),
				],
				'tooltip' => __( 'Applies to New password fields. Show a live strength meter and require this strength. Current passwords are checked against the signed-in account instead.', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Translate the configured level into the standard zero-to-four score.
	 *
	 * @return int Minimum score, or -1 when strength enforcement is disabled.
	 */
	public function minimum_score(): int {
		if ( 'current' === $this->get_setting( 'purpose', 'new' ) ) {
			return -1;
		}

		$level = $this->get_setting( 'minimum_strength', 'strong' );

		if ( 'none' === $level ) {
			return -1;
		} elseif ( 'weak' === $level ) {
			return 1;
		} elseif ( 'medium' === $level ) {
			return 3;
		}

		return 4;
	}

	/**
	 * Preserve password bytes; trimming or text sanitization changes credentials.
	 *
	 * @param mixed $raw Unslashed candidate.
	 * @return string|\WP_Error Exact UTF-8 password or safe shape error.
	 */
	public function normalize_value( $raw ) {
		return is_string( $raw ) && strlen( $raw ) <= 4096 && false === strpos( $raw, "\0" ) && 1 === preg_match( '//u', $raw )
			? $raw : new \WP_Error( 'logical_forms_password_shape', __( 'Enter a valid password.', 'logical-forms' ) );
	}

	/**
	 * Distinguish an empty password without treating zero as empty.
	 *
	 * @param mixed $value Normalized password.
	 * @return bool Whether no password was supplied.
	 */
	public function is_empty( $value ): bool {
		return '' === $value;
	}

	/**
	 * Describe the minimum score and translated feedback without credential data.
	 *
	 * @return array Rules with translated failure messages.
	 */
	public function password_rules(): array {
		return [
			'minimum'          => $this->minimum_score(),
			'labels'           => [
				__( 'Very weak', 'logical-forms' ),
				__( 'Weak', 'logical-forms' ),
				__( 'Weak', 'logical-forms' ),
				__( 'Medium', 'logical-forms' ),
				__( 'Strong', 'logical-forms' ),
			],
			'checking'         => __( 'Checking password strength…', 'logical-forms' ),
			'strength_message' => __( 'Use a stronger password or a longer, less predictable passphrase.', 'logical-forms' ),
			'match_message'    => __( 'Passwords do not match.', 'logical-forms' ),
		];
	}

	/**
	 * Estimate strength on PHP even when the browser meter is absent or bypassed.
	 *
	 * The scoring input is bounded to the first 100 Unicode characters in both
	 * PHP and JavaScript. The actual password is never shortened or transformed.
	 *
	 * @param string $value Validated password.
	 * @return int Estimated zero-to-four strength score.
	 */
	public function strength( string $value ): int {
		$result = ( new Zxcvbn() )->passwordStrength( mb_substr( $value, 0, 100, 'UTF-8' ) );
		return (int) $result['score'];
	}

	/**
	 * Validate credentials without invoking ordinary answer-validation hooks.
	 *
	 * @param mixed $raw Primary password.
	 * @param mixed $confirmation Confirmation password.
	 * @return true|\WP_Error Safe error containing no submitted value.
	 */
	public function validate_secret( $raw, $confirmation ) {
		$value = $this->normalize_value( $raw );

		if ( is_wp_error( $value ) ) {
			return $value;
		}

		$required = $this->validate_required( $value );

		if ( true !== $required ) {
			return $this->validation_error( $required, 'required' );
		}

		$rules   = $this->password_rules();
		$message = '';

		if ( 'current' === $this->get_setting( 'purpose', 'new' ) ) {
			$user = wp_get_current_user();
			return '' === $value || ( $user->exists() && wp_check_password( $value, $user->user_pass, $user->ID ) )
				? true : $this->validation_error( new \WP_Error( 'logical_forms_current_password', __( 'Your current password is incorrect.', 'logical-forms' ) ) );
		}

		if ( '' !== $value && $rules['minimum'] >= 0 && $this->strength( $value ) < $rules['minimum'] ) {
			$message = $rules['strength_message'];
		}

		if ( '' === $message && $this->get_setting( 'confirmation', false ) && $value !== $confirmation ) {
			$message = $rules['match_message'];
		}

		return '' === $message ? true : $this->validation_error( new \WP_Error( 'logical_forms_password_invalid', $message ) );
	}

	/**
	 * Always ignore saved/default/rejected values and render a fresh input.
	 *
	 * @param mixed $value Ignored ordinary value.
	 * @param array $context Rendering context.
	 * @return string|\WP_Error Empty password controls or no entry editor input.
	 */
	public function render( $value = '', array $context = [] ) {
		if ( 'entry_edit' === ( $context['surface'] ?? '' ) || ! empty( $context['owner_entry_edit'] ) ) {
			return '';
		}

		return parent::render( '', $context );
	}

	/**
	 * Render a primary and optional confirmation in the dedicated secret channel.
	 *
	 * @param mixed $value Ignored ordinary value.
	 * @param array $attributes Shared input attributes.
	 * @param array $context Field rendering context.
	 * @return string Escaped native controls.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$builder                              = 'builder_preview' === ( $context['surface'] ?? '' );
		$attributes['type']                   = 'password';
		$attributes['value']                  = '';
		$attributes['name']                   = 'logical_forms[secrets][' . $this->id . '][value]';
		$current                              = 'current' === $this->get_setting( 'purpose', 'new' );
		$attributes['autocomplete']           = $current ? 'current-password' : 'new-password';
		$attributes['placeholder']            = $this->get_setting( 'placeholder', '' );
		$attributes['data-password-primary']  = 'true';
		$attributes['data-password-rules']    = wp_json_encode( $this->password_rules() );
		$attributes['data-password-strength'] = $this->minimum_score() >= 0 ? 'true' : 'false';
		$attributes['spellcheck']             = 'false';
		$attributes['autocapitalize']         = 'none';
		$html                                 = '<div class="logical-forms-password-control"><input' . $this->attributes( $attributes ) . '>';
		$html                                .= '<button type="button" class="logical-forms-password-toggle" data-password-toggle data-password-toggle-enabled="' . ( ! $builder && $this->get_setting( 'show_password', true ) ? 'true' : 'false' ) . '" data-show-label="' . esc_attr__( 'Show password', 'logical-forms' ) . '" data-hide-label="' . esc_attr__( 'Hide password', 'logical-forms' ) . '" aria-controls="' . esc_attr( $attributes['id'] ) . '" aria-label="' . esc_attr__( 'Show password', 'logical-forms' ) . '" title="' . esc_attr__( 'Show password', 'logical-forms' ) . '" aria-pressed="false" hidden>' . Icons::render( 'logical-forms-icon-preview' ) . '</button></div>';

		if ( $builder || ( ! $current && $this->get_setting( 'confirmation', false ) ) ) {
			$confirmation                               = $attributes;
			$confirmation['id']                        .= '-confirmation';
			$confirmation['name']                       = 'logical_forms[secrets][' . $this->id . '][confirmation]';
			$confirmation['value']                      = '';
			$confirmation['data-password-confirmation'] = 'true';
			unset( $confirmation['data-password-primary'], $confirmation['data-password-rules'], $confirmation['data-password-strength'] );
			$html .= '<div class="logical-forms-password-confirmation"' . ( ! $current && $this->get_setting( 'confirmation', false ) ? '' : ' hidden' ) . '><label class="logical-forms-password-confirmation-label" for="' . esc_attr( $confirmation['id'] ) . '">' . esc_html__( 'Confirm password', 'logical-forms' ) . '</label><input' . $this->attributes( $confirmation ) . '></div>';
		}

		$html .= '<div class="logical-forms-password-strength" data-password-meter aria-live="polite" hidden></div>';
		return $html;
	}
}
