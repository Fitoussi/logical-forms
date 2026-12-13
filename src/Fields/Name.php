<?php
/**
 * One configured Name field with ordered, individually configured inputs.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

use LogicalForms\Admin\SettingControls;

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- Shared control and Field callbacks retain their declared context.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own Name input settings, native values, markup and search projections.
 */
class Name extends Compound {

	/**
	 * Name can map WordPress first/last properties without splitting display names.
	 *
	 * @return array Supported initial sources.
	 */
	public function get_prefill_sources(): array {
		return parent::get_prefill_sources() + [ 'current_user' => __( 'Current user', 'logical-forms' ) ];
	}

	/**
	 * Stable provider identity.
	 *
	 * @var string
	 */
	protected string $type = 'name';

	/**
	 * Builder order within its palette category.
	 *
	 * @var int
	 */
	protected int $priority = 10;

	/**
	 * Personal-information palette category.
	 *
	 * @var string
	 */
	protected string $category = 'personal';

	/**
	 * Native associative value shape.
	 *
	 * @var string
	 */
	protected string $value_type = 'object';

	/**
	 * Shared palette artwork.
	 *
	 * @var string
	 */
	protected string $icon = 'logical-forms-icon-user';

	/**
	 * Return the translated type title.
	 *
	 * @return string Type title.
	 */
	public function get_title(): string {
		return __( 'Name', 'logical-forms' );
	}

	/**
	 * Declare the three stable parts independently of configured display order.
	 *
	 * @return array Default ordered input settings.
	 */
	public static function input_defaults(): array {
		$labels = [
			'first'  => __( 'First name', 'logical-forms' ),
			'middle' => __( 'Middle name', 'logical-forms' ),
			'last'   => __( 'Last name', 'logical-forms' ),
		];
		$inputs = [];

		foreach ( $labels as $key => $label ) {
			$inputs[] = [
				'key'         => $key,
				'enabled'     => 'middle' !== $key,
				'label'       => $label,
				'required'    => false,
				'placeholder' => '',
				'default'     => '',
				'description' => '',
			];
		}

		return $inputs;
	}

	/**
	 * Register the product-owned settings control through the shared adapter API.
	 *
	 * @return void
	 */
	public static function register_control(): void {
		SettingControls::register( 'name_inputs', [ self::class, 'render_inputs_setting' ], [ self::class, 'submitted_inputs' ] );
	}

	/**
	 * Convert the hidden native settings transport without coercing input members.
	 *
	 * @param mixed $raw Submitted JSON or native input list.
	 * @param array $option Setting declaration.
	 *
	 * @return mixed Native candidate; provider validation follows.
	 */
	public static function submitted_inputs( $raw, array $option ) {
		return is_string( $raw ) ? json_decode( $raw, true ) : $raw;
	}

	/**
	 * Render predefined input settings through Compound and the shared Settings UI.
	 *
	 * @param array $args Owned identity, attributes and current value.
	 * @param array $option Setting declaration.
	 * @param array $context Settings surface.
	 *
	 * @return string Escaped control markup.
	 */
	public static function render_inputs_setting( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared setting adapter signature.
		$field = new self( $context['field_id'] ?? 0, $context['field'] ?? [] );
		return $field->render_inputs_editor( $args, $context, true );
	}

	/**
	 * Declare common settings and one ordered input settings list.
	 *
	 * @return array Native declarations.
	 */
	public function get_settings_fields(): array {
		$settings                  = parent::get_settings_fields();
		$settings['help']['label'] = __( 'Description', 'logical-forms' );
		$settings['inputs']        = [
			'type'       => 'name_inputs',
			'value_type' => 'array',
			'label'      => __( 'Name inputs', 'logical-forms' ),
			'default'    => self::input_defaults(),
		];
		return $settings;
	}

	/**
	 * Report an actionable input-settings error.
	 *
	 * @return \WP_Error Settings validation error.
	 */
	protected function invalid_settings(): \WP_Error {
		return new \WP_Error( 'logical_forms_name_settings', __( 'Keep all three name inputs, enable at least one and check their labels and settings.', 'logical-forms' ), [ 'fields' => [ 'inputs' => __( 'Check the name input settings.', 'logical-forms' ) ] ] );
	}

	/**
	 * Join saved parts in the current configured order, retaining hidden old values.
	 *
	 * @param mixed  $value Saved map.
	 * @param string $context Output destination.
	 *
	 * @return string Full formatted Name.
	 */
	public function format_value( $value, string $context = 'text' ): string {
		$parts = [];

		foreach ( $this->get_inputs() as $key => $input ) {
			$part = $this->format_input_value( $value, $key );

			if ( '' !== $part ) {
				$parts[] = $part;
			}
		}

		$text = implode( ' ', $parts );
		return 'html' === $context ? esc_html( $text ) : $text;
	}

	/**
	 * Render enabled inputs in DOM order with per-input descriptions and errors.
	 *
	 * @param mixed $value Display map.
	 * @param array $attributes Shared core attributes.
	 * @param array $context Public or builder context.
	 *
	 * @return string Escaped compound markup.
	 */
	public function render_input( $value, array $attributes, array $context = [] ): string {
		$html         = '<div class="logical-forms-name-inputs">';
		$autocomplete = [
			'first'  => 'given-name',
			'middle' => 'additional-name',
			'last'   => 'family-name',
		];

		foreach ( $this->render_inputs( $context ) as $key => $input ) {
			if ( ! $input['enabled'] ) {
				continue;
			}

			$id        = $attributes['id'] . '-' . $key;
			$error     = $context['input_errors'][ $key ]['message'] ?? '';
			$described = trim( ( $attributes['aria-describedby'] ?? '' ) . ( '' !== $input['description'] ? ' ' . $id . '-description' : '' ) . ( '' !== $error ? ' ' . $id . '-error' : '' ) );
			$identity  = [
				'type'             => 'text',
				'id'               => $id,
				'name'             => $attributes['name'] . '[' . $key . ']',
				'value'            => $value[ $key ] ?? '',
				'placeholder'      => $input['placeholder'],
				'autocomplete'     => $autocomplete[ $key ] ?? 'off',
				'required'         => $input['required'],
				'aria-invalid'     => '' !== $error ? 'true' : null,
				'aria-describedby' => '' !== $described ? $described : null,
				'data-name-input'  => $key,
			];
			$owned     = $this->input_attributes( $attributes, $identity, $key, $context );
			$html     .= '<div class="logical-forms-name-input">' . $this->input_content( $id, $input, '<input' . $this->attributes( $owned ) . '>', $error, $context );

			$html .= '</div>';
		}

		return $html . '</div>';
	}

	/**
	 * Preserve Name's existing malformed-value messages.
	 *
	 * @param bool $input Whether a member failed rather than the map.
	 *
	 * @return \WP_Error Existing Name error.
	 */
	protected function invalid_value( bool $input ): \WP_Error {
		return new \WP_Error( 'logical_forms_name_shape', $input ? __( 'Send text only for enabled Name inputs.', 'logical-forms' ) : __( 'Send the named Name inputs.', 'logical-forms' ) );
	}

	/**
	 * Preserve Name's existing required message and part errors.
	 *
	 * @param array $errors Errors keyed by input.
	 *
	 * @return \WP_Error Existing Name error.
	 */
	protected function missing_inputs( array $errors ): \WP_Error {
		return new \WP_Error( 'logical_forms_required', __( 'Complete the required name inputs.', 'logical-forms' ), [ 'inputs' => $errors ] );
	}

	/**
	 * Preserve Name's existing text-length message and part errors.
	 *
	 * @param array $errors Errors keyed by input.
	 *
	 * @return \WP_Error Existing Name error.
	 */
	protected function invalid_lengths( array $errors ): \WP_Error {
		return new \WP_Error( 'logical_forms_name_length', __( 'Check the name inputs.', 'logical-forms' ), [ 'inputs' => $errors ] );
	}
}
