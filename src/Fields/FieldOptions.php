<?php
/**
 * Field option declarations and their independent server validation.
 *
 * @package LogicalForms\Fields
 */

namespace LogicalForms\Fields;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Describe setting values without importing an admin renderer.
 */
final class FieldOptions {

	/**
	 * Declare a single-line string option.
	 *
	 * @param array $args Label, default, help, group and rules.
	 *
	 * @return array Plain option declaration.
	 */
	public static function text( array $args ): array {
		$control_defaults = [
			'control'    => 'text',
			'value_type' => 'string',
			'label'      => '',
			'help'       => '',
			'default'    => '',
			'group'      => 'general',
			'rules'      => [],
		];

		return array_replace( $control_defaults, $args );
	}

	/**
	 * Declare a multiline string option.
	 *
	 * @param array $args Option arguments.
	 *
	 * @return array Plain option declaration.
	 */
	public static function textarea( array $args ): array {
		return self::text(
			array_replace(
				[ 'control' => 'textarea' ],
				$args
			)
		);
	}

	/**
	 * Declare a boolean option.
	 *
	 * @param array $args Option arguments.
	 *
	 * @return array Plain option declaration.
	 */
	public static function checkbox( array $args ): array {
		$checkbox_defaults = [
			'control'    => 'checkbox',
			'value_type' => 'boolean',
			'default'    => false,
		];

		return self::text(
			array_replace( $checkbox_defaults, $args )
		);
	}

	/**
	 * Declare a selection from explicit stable string values.
	 *
	 * @param array $args Option arguments including choices.
	 *
	 * @return array Plain option declaration.
	 */
	public static function select( array $args ): array {
		$select_defaults = [
			'control' => 'select',
			'options' => [],
		];

		return self::text(
			array_replace( $select_defaults, $args )
		);
	}

	/**
	 * Declare the visible field label option.
	 *
	 * @param string $label Label for a new instance.
	 *
	 * @return array Plain option declaration.
	 */
	public static function label( string $label = 'Text' ): array {
		return self::text(
			[
				'label'   => __( 'Label', 'logical-forms' ),
				'default' => $label,
				'rules'   => [
					'required'   => true,
					'max_length' => 255,
				],
			]
		);
	}

	/**
	 * Declare the field help option.
	 *
	 * @return array Plain option declaration.
	 */
	public static function help(): array {
		return self::textarea(
			[
				'label' => __( 'Help text', 'logical-forms' ),
			]
		);
	}

	/**
	 * Declare required-answer behavior.
	 *
	 * @return array Plain option declaration.
	 */
	public static function required(): array {
		return self::checkbox(
			[
				'label' => __( 'Required', 'logical-forms' ),
			]
		);
	}

	/**
	 * Declare the native input placeholder option.
	 *
	 * @return array Plain option declaration.
	 */
	public static function placeholder(): array {
		return self::text(
			[
				'label' => __( 'Placeholder', 'logical-forms' ),
			]
		);
	}

	/**
	 * Validate stable field/type/option identities without renaming them.
	 *
	 * @param mixed $key Candidate key.
	 *
	 * @return bool Whether the key is supported.
	 */
	public static function valid_key( $key ): bool {
		return is_string( $key ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $key );
	}

	/**
	 * Validate a JSON-safe settings schema, including its defaults.
	 *
	 * @param array $schema Setting declarations keyed by stable identity.
	 *
	 * @return true|\WP_Error Declaration outcome.
	 */
	public static function schema( array $schema ) {
		$allowed_option_keys = [
			'control',
			'value_type',
			'label',
			'help',
			'default',
			'group',
			'rules',
			'options',
		];
		$allowed_value_types = [
			'string',
			'boolean',
		];
		$allowed_rules_keys  = [
			'required',
			'max_length',
		];
		$allowed_controls    = [
			'text',
			'textarea',
			'select',
		];

		foreach ( $schema as $key => $option ) {
			if ( ! self::valid_key( $key ) || ! is_array( $option ) || array_diff( array_keys( $option ), $allowed_option_keys ) ) {
				return self::error( __( 'Invalid field option declaration.', 'logical-forms' ) );
			}

			$properties = [
				'control',
				'value_type',
				'label',
				'help',
				'group',
			];

			foreach ( $properties as $property ) {
				if ( ! isset( $option[ $property ] ) || ! is_string( $option[ $property ] ) ) {
					return self::error( __( 'Field options require string metadata.', 'logical-forms' ) );
				}
			}

			if (
				! self::valid_key( $option['control'] )
				|| ! self::valid_key( $option['group'] )
				|| '' === trim( $option['label'] )
				|| ! in_array( $option['value_type'], $allowed_value_types, true )
				|| ! array_key_exists( 'default', $option )
				|| ! isset( $option['rules'] )
				|| ! is_array( $option['rules'] )
				|| array_diff( array_keys( $option['rules'] ), $allowed_rules_keys )
			) {
				return self::error( __( 'Invalid field option metadata or rules.', 'logical-forms' ) );
			}

			$rules = $option['rules'];

			if (
				( array_key_exists( 'required', $rules ) && ( ! is_bool( $rules['required'] ) || 'string' !== $option['value_type'] ) )
				|| ( array_key_exists( 'max_length', $rules ) && ( ! is_int( $rules['max_length'] ) || $rules['max_length'] < 1 || 'string' !== $option['value_type'] ) )
			) {
				return self::error( __( 'Invalid field option rule values.', 'logical-forms' ) );
			}

			if ( ( 'checkbox' === $option['control'] && 'boolean' !== $option['value_type'] ) || ( in_array( $option['control'], $allowed_controls, true ) && 'string' !== $option['value_type'] ) ) {
				return self::error( __( 'The option control and value type disagree.', 'logical-forms' ) );
			}

			if ( isset( $option['options'] ) ) {
				if ( ! is_array( $option['options'] ) || ! $option['options'] ) {
					return self::error( __( 'Select options require available choices.', 'logical-forms' ) );
				}

				foreach ( $option['options'] as $label ) {
					if ( ! is_string( $label ) ) {
						return self::error( __( 'Choice labels must be strings.', 'logical-forms' ) );
					}
				}
			} elseif ( 'select' === $option['control'] ) {
				return self::error( __( 'Select options require available choices.', 'logical-forms' ) );
			}

			$value = self::value( $option['default'], $option );

			if ( is_wp_error( $value ) || $value !== $option['default'] ) {
				return self::error( __( 'An option default does not satisfy its declaration.', 'logical-forms' ) );
			}
		}

		return true;
	}

	/**
	 * Apply defaults and validate complete native settings.
	 *
	 * @param array $input  Native setting values, not raw checkbox transport strings.
	 * @param array $schema Validated declarations.
	 *
	 * @return array|\WP_Error Canonical settings or associated errors.
	 */
	public static function values( array $input, array $schema ) {
		if ( array_diff( array_keys( $input ), array_keys( $schema ) ) ) {
			return self::error( __( 'Unknown field setting.', 'logical-forms' ) );
		}

		$values = [];
		$errors = [];

		foreach ( $schema as $key => $option ) {
			$value = self::value( array_key_exists( $key, $input ) ? $input[ $key ] : $option['default'], $option );

			if ( is_wp_error( $value ) ) {
				$errors[ $key ] = $value->get_error_message();
			} else {
				$values[ $key ] = $value;
			}
		}

		return $errors ? new \WP_Error(
			'logical_forms_settings_invalid',
			__( 'Check the highlighted field options.', 'logical-forms' ),
			[
				'fields' => $errors,
			]
		) : $values;
	}

	/**
	 * Validate and normalize a single declared value.
	 *
	 * @param mixed $raw    Candidate value.
	 * @param array $option Validated option declaration.
	 *
	 * @return string|bool|\WP_Error Canonical setting value or error.
	 */
	private static function value( $raw, array $option ) {
		if ( 'boolean' === $option['value_type'] ) {
			return is_bool( $raw ) ? $raw : self::error( __( 'Choose a boolean value.', 'logical-forms' ) );
		}

		if ( ! is_string( $raw ) || 1 !== preg_match( '//u', $raw ) ) {
			return self::error( __( 'Enter a text value.', 'logical-forms' ) );
		}

		$value = 'textarea' === $option['control'] ? sanitize_textarea_field( $raw ) : sanitize_text_field( $raw );

		if ( ! empty( $option['rules']['required'] ) && '' === trim( $value ) ) {
			return self::error( __( 'This option is required.', 'logical-forms' ) );
		}

		if ( isset( $option['rules']['max_length'] ) && preg_match_all( '/./us', $value ) > $option['rules']['max_length'] ) {
			return self::error( __( 'This option is too long.', 'logical-forms' ) );
		}

		if ( 'select' === $option['control'] && ! array_key_exists( $value, $option['options'] ) ) {
			return self::error( __( 'Choose an available option.', 'logical-forms' ) );
		}

		return $value;
	}

	/**
	 * Return a predictable declaration/settings failure.
	 *
	 * @param string $message Safe error message.
	 *
	 * @return \WP_Error Error value.
	 */
	private static function error( string $message ): \WP_Error {
		return new \WP_Error( 'logical_forms_option_invalid', $message );
	}
}
