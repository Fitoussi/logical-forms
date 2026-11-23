<?php
/**
 * Email normalization and validation with inherited options/rendering.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the core type extendable by other plugins.
 */
class Email extends Text {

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
	protected string $type = 'email';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 20;

	/**
	 * Contact details live in the Personal palette group.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Email normalization trims but does not repair submitted syntax.
	 *
	 * @var string
	 */
	protected string $condition_normalization = 'trim';

	/**
	 * Shared palette icon.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-mail';

	/**
	 * Return the translated type title, not a configured field label.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Email', 'logical-forms' );
	}

	/**
	 * Add optional confirmation without changing the native string value contract.
	 *
	 * @return array Shared and Email-specific setting declarations.
	 */
	public function get_settings_fields(): array {
		$settings                             = parent::get_settings_fields();
		$settings['autocomplete']['default']  = 'email';
		$settings['confirmation']             = $this->toggle_setting(
			[
				'label'   => __( 'Enable email confirmation', 'logical-forms' ),
				'tooltip' => __( 'Ask visitors to enter their email twice. Only the primary email is saved in the entry.', 'logical-forms' ),
			]
		);
		$settings['confirmation_label']       = $this->text_setting(
			[
				'label'   => __( 'Confirmation label', 'logical-forms' ),
				'default' => __( 'Confirm email', 'logical-forms' ),
				'rules'   => [ 'required' => true ],
			]
		);
		$settings['confirmation_placeholder'] = $this->text_setting(
			[
				'group' => 'appearance',
				'label' => __( 'Confirmation placeholder', 'logical-forms' ),
			]
		);
		return $settings;
	}

	/**
	 * Preserve malformed email syntax for validation and safe redisplay.
	 *
	 * @param mixed $raw   Unslashed candidate.
	 *
	 * @return string|\WP_Error Trimmed candidate or error.
	 */
	public function normalize_value( $raw ) {
		return is_string( $raw ) ? trim( $raw ) : new \WP_Error( 'logical_forms_email_shape', __( 'Enter an email address.', 'logical-forms' ) );
	}

	/**
	 * Reject a nonblank default that fails email syntax validation.
	 *
	 * @param array $settings Prepared native settings.
	 *
	 * @return true|\WP_Error Settings outcome.
	 */
	public function validate_settings( array $settings ) {
		$result = $this->validate_address( $settings['default'] );

		if ( is_wp_error( $result ) ) {
			$message = $result->get_error_message();
			return new \WP_Error( 'logical_forms_settings_invalid', $message, [ 'fields' => [ 'default' => $message ] ] );
		}

		return parent::validate_settings( $settings );
	}

	/**
	 * Validate a normalized field value after the core required check.
	 *
	 * @param string $value Normalized field value.
	 * @param array  $form  Form context.
	 *
	 * @return true|\WP_Error Value outcome.
	 */
	public function validate( $value, array $form ) {
		$result = parent::validate( $value, $form );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->validate_address( $value );
	}

	/**
	 * Check email syntax when an address is present.
	 *
	 * @param string $value Prepared email address or blank.
	 *
	 * @return true|\WP_Error Syntax outcome.
	 */
	private function validate_address( string $value ) {
		return '' === $value || is_email( $value ) ? true : new \WP_Error( 'logical_forms_email_invalid', Messages::get( 'email_invalid', __( 'Enter a valid email address.', 'logical-forms' ) ) );
	}

	/**
	 * Compare trimmed addresses for browser submissions, retaining case and one value.
	 *
	 * @param string $value Validated primary email, or optional blank.
	 * @param mixed  $confirmation Repeated browser address, or null when missing.
	 *
	 * @return true|\WP_Error Matching outcome.
	 */
	public function validate_confirmation( $value, $confirmation ) {
		if ( ! $this->get_setting( 'confirmation' ) ) {
			return true;
		}

		$repeated = null === $confirmation ? '' : $this->normalize_value( $confirmation );

		if ( is_string( $repeated ) && $value === $repeated ) {
			return true;
		}

		$message = $this->get_validation_message( 'invalid', Messages::get( 'email_confirmation', __( 'Email addresses do not match.', 'logical-forms' ) ) );
		return new \WP_Error( 'logical_forms_email_confirmation', $message, [ 'inputs' => [ 'confirmation' => $message ] ] );
	}

	/**
	 * Render the optional repeat control outside the authoritative field-value map.
	 *
	 * Builder markup retains a hidden scaffold for local toggle/label updates.
	 * Confirmation starts blank and is never prefilled from a saved default.
	 *
	 * @param mixed $value Primary display value.
	 * @param array $attributes Primary native attributes.
	 * @param array $context Rendering context and rejected confirmation candidate.
	 *
	 * @return string Escaped Email controls.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$attributes['data-email-primary'] = 'true';
		$html                             = parent::render_input( $value, $attributes, $context );
		$builder                          = 'builder_preview' === ( $context['surface'] ?? '' );
		$enabled                          = $this->get_setting( 'confirmation' ) && ( $builder || 'visible' === $this->get_visibility() );

		if ( 'entry_edit' === ( $context['surface'] ?? '' ) || ! empty( $context['owner_entry_edit'] ) || ( ! $enabled && ! $builder ) ) {
			return $html;
		}

		$repeated                              = $attributes;
		$repeated['id']                       .= '-confirmation';
		$repeated['name']                      = 'logical_forms[confirmations][' . $this->id . ']';
		$repeated['type']                      = 'email';
		$repeated['value']                     = is_string( $context['confirmation'] ?? null ) ? $context['confirmation'] : '';
		$repeated['placeholder']               = $this->get_setting( 'confirmation_placeholder' );
		$repeated['data-email-confirmation']   = 'true';
		$repeated['data-confirmation-message'] = $this->get_validation_message( 'invalid', Messages::get( 'email_confirmation', __( 'Email addresses do not match.', 'logical-forms' ) ) );
		unset( $repeated['data-email-primary'] );

		if ( isset( $context['input_errors']['confirmation'] ) ) {
			$repeated['data-confirmation-server-error'] = $attributes['id'] . '-error';
		}

		$html .= '<div class="logical-forms-email-confirmation"' . ( $enabled ? '' : ' hidden' ) . '>';
		$html .= '<label class="logical-forms-email-confirmation-label" for="' . esc_attr( $repeated['id'] ) . '">' . esc_html( $this->get_setting( 'confirmation_label' ) ) . '</label>';
		$html .= '<input' . $this->attributes( $repeated ) . '></div>';
		return $html;
	}

	/**
	 * Reuse the text renderer with native email semantics.
	 *
	 * @return string HTML input type.
	 */
	protected function input_type(): string {
		return 'email';
	}
}
