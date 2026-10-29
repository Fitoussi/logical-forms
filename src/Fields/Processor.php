<?php
/**
 * Shared settings, value and rendering lifecycle for individual fields.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exercise field contracts without introducing forms storage or submissions.
 */
final class Processor {

	/**
	 * Available behavior providers.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Receive the same registry used by registration hooks.
	 *
	 * @param Registry $registry Field catalog.
	 */
	public function __construct( Registry $registry ) {
		$this->registry = $registry;
	}

	/**
	 * Apply native defaults and validate settings independently of admin controls.
	 *
	 * @param array $field Type/settings configuration.
	 *
	 * @return array|\WP_Error Complete field instance or configuration error.
	 */
	public function prepare( array $field ) {
		$allowed_field_keys = [
			'type',
			'settings',
			'visible_when',
		];

		if (
			array_diff( array_keys( $field ), $allowed_field_keys )
			|| ! isset( $field['type'] )
			|| ! is_string( $field['type'] )
			|| ( array_key_exists( 'visible_when', $field ) && [] !== $field['visible_when'] )
			|| ( array_key_exists( 'settings', $field ) && ! is_array( $field['settings'] ) )
		) {
			return new \WP_Error( 'logical_forms_field_shape', __( 'Invalid field configuration. Conditional rules belong to the later form lifecycle.', 'logical-forms' ) );
		}

		$provider = $this->registry->get( $field['type'] );

		if ( ! $provider ) {
			return new \WP_Error( 'logical_forms_missing_provider', __( 'The required field provider is unavailable. Saved data has been retained.', 'logical-forms' ) );
		}

		$schema   = $this->registry->definitions()[ $field['type'] ]['settings'];
		$settings = FieldOptions::values( $field['settings'] ?? [], $schema );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		if ( '' === trim( $settings['label'] ) ) {
			return new \WP_Error(
				'logical_forms_settings_invalid',
				__( 'The field label is required.', 'logical-forms' ),
				[
					'fields' => [
						'label' => __( 'Enter a field label.', 'logical-forms' ),
					],
				]
			);
		}

		try {
			$result = $provider->validate_settings( $settings );
		} catch ( \Throwable $error ) {
			$result = new \WP_Error( 'logical_forms_settings_interrupted', __( 'The field could not validate these options.', 'logical-forms' ) );
		}

		if ( true !== $result ) {
			return is_wp_error( $result ) ? $result : new \WP_Error( 'logical_forms_settings_result', __( 'The field returned an invalid settings-validation result.', 'logical-forms' ) );
		}

		return [
			'type'         => $field['type'],
			'settings'     => $settings,
			'visible_when' => [],
		];
	}

	/**
	 * Normalize, require, validate and map one active field value.
	 *
	 * @param array $field Prepared or candidate field configuration.
	 * @param mixed $raw   Unslashed answer; the caller supplies the missing empty value.
	 * @param array $form  Optional form context, without invoking submission actions.
	 *
	 * @return array|\WP_Error Field/value/query descriptors or a value error.
	 */
	public function process( array $field, $raw, array $form = [] ) {
		$field = $this->prepare( $field );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$provider = $this->registry->get( $field['type'] );
		try {
			$value = $provider->normalize_value( $raw, $field );

			if ( is_wp_error( $value ) ) {
				return $value;
			}

			if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				return new \WP_Error( 'logical_forms_value_shape', __( 'The field returned a value outside its declared string contract.', 'logical-forms' ) );
			}

			if ( $field['settings']['required'] && $provider->is_empty( $value ) ) {
				return new \WP_Error( 'logical_forms_required', __( 'This field is required.', 'logical-forms' ) );
			}

			$result = $provider->validate( $value, $field, $form );

			if ( true !== $result ) {
				return is_wp_error( $result ) ? $result : new \WP_Error( 'logical_forms_validation_result', __( 'The field returned an invalid validation result.', 'logical-forms' ) );
			}

			$rows = $provider->get_query_values( $value, $field );

			if ( is_wp_error( $rows ) ) {
				return $rows;
			}

			if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
				return new \WP_Error( 'logical_forms_query_shape', __( 'The field returned invalid query descriptors.', 'logical-forms' ) );
			}

			$identities = [];

			foreach ( $rows as $row ) {
				if (
					! is_array( $row )
					|| count( $row ) !== 4
					|| ! isset( $row['component'], $row['ordinal'], $row['kind'], $row['value'] )
					|| ! is_string( $row['component'] )
					|| ( '' !== $row['component'] && ! FieldOptions::valid_key( $row['component'] ) )
					|| ! is_int( $row['ordinal'] )
					|| $row['ordinal'] < 0
					|| 'text' !== $row['kind']
					|| ! is_string( $row['value'] )
					|| 1 !== preg_match( '//u', $row['value'] )
				) {
					return new \WP_Error( 'logical_forms_query_shape', __( 'The field returned invalid query descriptors.', 'logical-forms' ) );
				}

				$key = $row['component'] . ':' . $row['ordinal'];

				if ( isset( $identities[ $key ] ) ) {
					return new \WP_Error( 'logical_forms_query_shape', __( 'Query descriptor identities must be unique.', 'logical-forms' ) );
				}

				$identities[ $key ] = true;
			}

			return [
				'field'        => $field,
				'value'        => $value,
				'query_values' => $rows,
			];
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'logical_forms_field_interrupted', __( 'The field could not process this value.', 'logical-forms' ) );
		}
	}

	/**
	 * Render a bounded display value using field-owned input markup.
	 *
	 * @param int|string $key     Stable instance key.
	 * @param array      $field   Field configuration.
	 * @param mixed      $value   Display value, including an invalid prior string.
	 * @param array      $context Optional id_prefix, surface, form and error.
	 *
	 * @return string|\WP_Error Label/input/help/error markup or failure.
	 */
	public function render( int|string $key, array $field, $value = '', array $context = [] ) {
		$field = $this->prepare( $field );

		if ( is_wp_error( $field ) ) {
			return $field;
		}

		$prefix           = $context['id_prefix'] ?? wp_unique_id( 'lforms-field-' );
		$surface          = $context['surface'] ?? 'frontend';
		$allowed_surfaces = [
			'frontend',
			'builder_preview',
		];

		if (
			! ( \LogicalForms\Forms\FieldIds::valid( $key ) || FieldOptions::valid_key( $key ) )
			|| ! is_string( $prefix )
			|| ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $prefix )
			|| ! in_array( $surface, $allowed_surfaces, true )
		) {
			return new \WP_Error( 'logical_forms_render_context', __( 'Invalid field render context.', 'logical-forms' ) );
		}

		$id           = $prefix . '-' . $key;
		$error        = is_string( $context['error'] ?? null ) ? $context['error'] : '';
		$help         = $field['settings']['help'];
		$descriptions = array_merge(
			'' === $help ? [] : [ $id . '-help' ],
			'' === $error ? [] : [ $id . '-error' ]
		);
		$attributes   = [
			'required' => $field['settings']['required'],
			'disabled' => 'builder_preview' === $surface,
		];
		$form         = is_array( $context['form'] ?? null ) ? $context['form'] : [];
		try {
			$filtered = apply_filters( 'logical_forms_field_attributes', $attributes, $field, $form, $context );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The field attributes could not be prepared.', 'logical-forms' ) );
		}
		$attributes                     = is_array( $filtered ) ? $filtered : $attributes;
		$attributes['id']               = $id;
		$attributes['name']             = 'answers[' . $key . ']';
		$attributes['required']         = $field['settings']['required'];
		$attributes['disabled']         = 'builder_preview' === $surface;
		$attributes['aria-invalid']     = '' === $error ? null : 'true';
		$attributes['aria-describedby'] = $descriptions ? implode( ' ', $descriptions ) : null;
		try {
			$input = $this->registry->get( $field['type'] )->render_input( $field, is_string( $value ) ? $value : '', $attributes, $context );
		} catch ( \Throwable $failure ) {
			return new \WP_Error( 'logical_forms_render_failed', __( 'The field could not be rendered.', 'logical-forms' ) );
		}
		$html  = '<div class="logical-forms-field"><label data-preview-label for="' . esc_attr( $id ) . '"><span data-preview-label-text>' . esc_html( $field['settings']['label'] ) . '</span><span data-preview-required' . ( $field['settings']['required'] ? '' : ' hidden' ) . '> *</span></label>' . $input;
		$html .= '<small data-preview-help id="' . esc_attr( $id . '-help' ) . '">' . esc_html( $help ) . '</small>';

		if ( '' !== $error ) {
			$html .= '<p class="logical-forms-field-error" id="' . esc_attr( $id . '-error' ) . '" role="alert">' . esc_html( $error ) . '</p>';
		}

		return $html . '</div>';
	}
}
