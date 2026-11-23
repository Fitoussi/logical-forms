<?php
/**
 * Shared declarations and native setting validation for Fields and Actions.
 *
 * @package LogicalForms\Settings
 */

namespace LogicalForms\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Validate common contracts while retaining provider-owned JSON metadata.
 */
final class Schema {

	/**
	 * Executable rule handlers never enter a stored declaration.
	 *
	 * @var array
	 */
	private static array $rules = [];

	/**
	 * Register a rule with declaration and native-value validators.
	 *
	 * @param string   $name        Rule identity.
	 * @param callable $declaration Validates rule arguments and option; returns true or WP_Error.
	 * @param callable $value       Validates native value, rule arguments and option.
	 *
	 * @return true|\WP_Error Registration outcome.
	 */
	public static function register_rule( string $name, callable $declaration, callable $value ) {
		$core = [
			'required',
			'max_length',
		];

		if ( ! self::valid_key( $name ) || in_array( $name, $core, true ) || isset( self::$rules[ $name ] ) ) {
			return self::error( __( 'Invalid or duplicate settings rule.', 'logical-forms' ) );
		}

		self::$rules[ $name ] = [
			'declaration' => $declaration,
			'value'       => $value,
		];
		return true;
	}

	/**
	 * Validate bounded JSON values without coercion, objects, resources or nonfinite numbers.
	 *
	 * @param mixed $value Candidate declaration/value.
	 * @param int   $depth Current nesting level.
	 *
	 * @return bool Whether encoding is safe and unambiguous.
	 */
	public static function json_value( $value, int $depth = 0 ): bool {
		if ( $depth > 16 ) {
			return false;
		}

		if ( is_array( $value ) ) {
			if ( count( $value ) > 1000 ) {
				return false;
			}

			foreach ( $value as $key => $item ) {
				if ( ( is_string( $key ) && 1 !== preg_match( '//u', $key ) ) || ! self::json_value( $item, $depth + 1 ) ) {
					return false;
				}
			}

			return true;
		}

		return null === $value || is_bool( $value ) || is_int( $value ) || ( is_float( $value ) && is_finite( $value ) ) || ( is_string( $value ) && 1 === preg_match( '//u', $value ) );
	}

	/**
	 * Prepare common metadata without dropping additional provider declarations.
	 *
	 * @param array $fields Named declarations.
	 *
	 * @return array|\WP_Error Complete schema or registration failure.
	 */
	public static function declarations( array $fields ) {
		$types           = [
			'string',
			'boolean',
			'integer',
			'number',
			'array',
			'object',
			'string_list',
			'choices',
		];
		$defaults        = [
			'description' => '',
			'tooltip'     => '',
			'attributes'  => [],
			'group'       => 'general',
			'rules'       => [],
		];
		$text_types      = [
			'string',
			'integer',
			'number',
		];
		$select_types    = [
			'string',
			'integer',
		];
		$string_controls = [
			'textarea',
			'editor',
			'email',
			'url',
			'search',
			'date',
		];
		$choice_controls = [
			'select',
			'radio',
			'multiselect',
			'checkboxes',
		];

		if ( count( $fields ) > 100 || ! self::json_value( $fields ) || strlen( (string) wp_json_encode( $fields ) ) > 1048576 ) {
			return self::error( __( 'Invalid settings declarations.', 'logical-forms' ) );
		}

		foreach ( $fields as $key => $option ) {
			if ( ! self::valid_key( $key ) || ! is_array( $option ) ) {
				return self::error( __( 'Invalid setting identity or declaration.', 'logical-forms' ) );
			}

			$option = array_replace( $defaults, $option );

			if (
				! self::valid_key( $option['type'] ?? null )
				|| ! in_array( $option['value_type'] ?? null, $types, true )
				|| ! is_string( $option['label'] ?? null )
				|| '' === trim( $option['label'] )
				|| ! is_string( $option['description'] )
				|| ! is_string( $option['tooltip'] )
				|| ! self::valid_key( $option['group'] )
				|| ( array_key_exists( 'priority', $option ) && ! is_int( $option['priority'] ) )
				|| ( array_key_exists( 'searchable', $option ) && ( ! is_bool( $option['searchable'] ) || 'select' !== $option['type'] ) )
				|| ! self::valid_attributes( $option['attributes'] )
				|| ! is_array( $option['rules'] )
				|| ( isset( $option['max_bytes'] ) && ( ! is_int( $option['max_bytes'] ) || $option['max_bytes'] < 1 || $option['max_bytes'] > 1048576 ) )
				|| ( ( 'checkbox' === $option['type'] || 'toggle' === $option['type'] ) && 'boolean' !== $option['value_type'] )
				|| ( ( 'text' === $option['type'] || 'number' === $option['type'] ) && ! in_array( $option['value_type'], $text_types, true ) )
				|| ( ( 'select' === $option['type'] || 'radio' === $option['type'] ) && ! in_array( $option['value_type'], $select_types, true ) )
				|| ( self::list_control( $option['type'] ) && 'string_list' !== $option['value_type'] )
				|| ( in_array( $option['type'], $string_controls, true ) && 'string' !== $option['value_type'] )
				|| ( 'choices' === $option['type'] && 'choices' !== $option['value_type'] )
				|| ( 'choice_defaults' === $option['type'] && 'string_list' !== $option['value_type'] )
			) {
				return self::error( __( 'Invalid settings metadata or native value type.', 'logical-forms' ) );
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
			} elseif ( in_array( $option['type'], $choice_controls, true ) ) {
				return self::error( __( 'Select options require available choices.', 'logical-forms' ) );
			}

			foreach ( $option['rules'] as $name => $arguments ) {
				if ( 'required' === $name ) {
					$valid = is_bool( $arguments );
				} elseif ( 'max_length' === $name ) {
					$valid = is_int( $arguments ) && $arguments > 0 && 'string' === $option['value_type'];
				} else {
					$valid = self::rule( $name, 'declaration', $arguments, $option );
				}

				if ( true !== $valid ) {
					return is_wp_error( $valid ) ? $valid : self::error( __( 'Invalid settings rule declaration.', 'logical-forms' ) );
				}
			}

			if ( array_key_exists( 'default', $option ) ) {
				$value = self::value( $option['default'], $option );

				if ( is_wp_error( $value ) ) {
					return $value;
				}
			}

			$fields[ $key ] = $option;
		}

		return $fields;
	}

	/**
	 * Apply declared defaults and validate supplied native settings.
	 *
	 * @param array $input    Native settings.
	 * @param array $schema   Prepared declarations.
	 * @param bool  $sanitize Normalize ordinary field text; Actions own their content policy.
	 *
	 * @return array|\WP_Error Prepared settings or keyed failures.
	 */
	public static function values( array $input, array $schema, bool $sanitize = false ) {
		if ( array_diff( array_keys( $input ), array_keys( $schema ) ) ) {
			return self::error( __( 'Unknown setting.', 'logical-forms' ) );
		}

		$values = [];
		$errors = [];

		foreach ( $schema as $key => $option ) {
			if ( ! array_key_exists( $key, $input ) && ! array_key_exists( 'default', $option ) ) {
				if ( ! empty( $option['rules']['required'] ) ) {
					$errors[ $key ] = __( 'This setting is required.', 'logical-forms' );
				}

				continue;
			}

			$value = array_key_exists( $key, $input ) ? $input[ $key ] : $option['default'];

			// Providers can retain syntax-sensitive text while native shape/rules still run.
			if (
				$sanitize
				&& false !== ( $option['sanitize'] ?? true )
				&& is_string( $value )
				&& 1 === preg_match( '//u', $value )
				&& self::native_control( $option['type'] )
				&& 'string' === $option['value_type']
				&& 'editor' !== $option['type']
			) {
				$value = 'textarea' === $option['type'] ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			}

			$value = self::value( $value, $option );

			if ( is_wp_error( $value ) ) {
				$errors[ $key ] = $value->get_error_message();
			} else {
				$values[ $key ] = $value;
			}
		}

		return $errors ? new \WP_Error( 'logical_forms_settings_invalid', __( 'Check the highlighted settings.', 'logical-forms' ), [ 'fields' => $errors ] ) : $values;
	}

	/**
	 * Check one native value and its explicitly registered rules.
	 *
	 * @param mixed $value  Native value.
	 * @param array $option Complete declaration.
	 *
	 * @return mixed Same value or WP_Error.
	 */
	public static function value( $value, array $option ) {
		$type  = $option['value_type'];
		$valid = self::json_value( $value );

		if ( 'string' === $type ) {
			$valid = $valid && is_string( $value );
		} elseif ( 'boolean' === $type ) {
			$valid = is_bool( $value );
		} elseif ( 'integer' === $type ) {
			$valid = is_int( $value );
		} elseif ( 'number' === $type ) {
			$valid = $valid && ( is_int( $value ) || is_float( $value ) );
		} elseif ( 'array' === $type ) {
			$valid = $valid && is_array( $value ) && array_is_list( $value );
		} elseif ( 'object' === $type ) {
			$valid = $valid && is_array( $value ) && ( [] === $value || ! array_is_list( $value ) );
		} elseif ( 'choices' === $type ) {
			$valid = $valid && self::valid_choices( $value );
		} elseif ( 'string_list' === $type ) {
			$valid = $valid && is_array( $value ) && array_is_list( $value );

			if ( $valid ) {
				foreach ( $value as $item ) {
					if ( ! is_string( $item ) ) {
						$valid = false;
						break;
					}
				}
			}
		} else {
			$valid = false;
		}

		if ( ! $valid ) {
			return self::error( __( 'The setting has an invalid value type.', 'logical-forms' ) );
		}

		$bytes = is_string( $value ) ? strlen( $value ) : strlen( (string) wp_json_encode( $value ) );

		if ( $bytes > ( $option['max_bytes'] ?? 1048576 ) ) {
			return self::error( __( 'The setting has an invalid value type or exceeds its size limit.', 'logical-forms' ) );
		}

		if ( isset( $option['options'] ) ) {
			$selected = self::list_control( $option['type'] ) ? $value : [ $value ];

			foreach ( $selected as $choice ) {
				if ( ( ! is_string( $choice ) && ! is_int( $choice ) ) || ! array_key_exists( $choice, $option['options'] ) ) {
					return self::error( __( 'Choose an available option.', 'logical-forms' ) );
				}
			}
		}

		if ( '' !== $value ) {
			if ( 'email' === $option['type'] && ! is_email( $value ) ) {
				return self::error( __( 'Enter a valid email address.', 'logical-forms' ) );
			}

			if ( 'url' === $option['type'] && ( ! preg_match( '~^https?://~i', $value ) || false === filter_var( $value, FILTER_VALIDATE_URL ) ) ) {
				return self::error( __( 'Enter a valid HTTP or HTTPS URL.', 'logical-forms' ) );
			}

			if ( 'date' === $option['type'] && ( ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $date ) || ! checkdate( (int) $date[2], (int) $date[3], (int) $date[1] ) ) ) {
				return self::error( __( 'Enter a valid date.', 'logical-forms' ) );
			}
		}

		foreach ( $option['rules'] ?? [] as $name => $arguments ) {
			if ( 'required' === $name ) {
				$valid = ! $arguments || ( null !== $value && '' !== $value && [] !== $value && ( ! is_string( $value ) || '' !== trim( $value ) ) );
			} elseif ( 'max_length' === $name ) {
				$valid = is_string( $value ) && preg_match_all( '/./us', $value ) <= $arguments;
			} else {
				$valid = self::rule( $name, 'value', $value, $arguments, $option );
			}

			if ( true !== $valid ) {
				return is_wp_error( $valid ) ? $valid : self::error( __( 'The setting does not satisfy its validation rules.', 'logical-forms' ) );
			}
		}

		return $value;
	}

	/**
	 * Call registered rules with fail-closed return and exception handling.
	 *
	 * @param string $name      Registered rule.
	 * @param string $phase     Declaration or value phase.
	 * @param mixed  ...$args   Rule context.
	 *
	 * @return true|\WP_Error Validation result.
	 */
	private static function rule( string $name, string $phase, ...$args ) {
		try {
			$result = isset( self::$rules[ $name ] ) ? call_user_func( self::$rules[ $name ][ $phase ], ...$args ) : null;
			return true === $result || is_wp_error( $result ) ? $result : self::error( __( 'A settings rule is unavailable or invalid.', 'logical-forms' ) );
		} catch ( \Throwable $failure ) {
			return self::error( __( 'A settings rule could not validate this value.', 'logical-forms' ) );
		}
	}

	/**
	 * Validate stable declaration keys.
	 *
	 * @param mixed $key Candidate identity.
	 *
	 * @return bool Whether the identity is supported.
	 */
	public static function valid_key( $key ): bool {
		return is_string( $key ) && 1 === preg_match( '/^[a-z][a-z0-9_]{0,63}$/D', $key );
	}

	/**
	 * Construct a shared configuration failure.
	 *
	 * @param string $message Safe explanation.
	 *
	 * @return \WP_Error Failure without writes.
	 */
	public static function error( string $message ): \WP_Error {
		return new \WP_Error( 'logical_forms_option_invalid', $message );
	}

	/**
	 * Require JSON-safe scalar HTML attribute declarations.
	 *
	 * @param mixed $attributes Candidate declaration.
	 *
	 * @return bool Whether names and values have the supported native shape.
	 */
	public static function valid_attributes( $attributes ): bool {
		if ( ! is_array( $attributes ) ) {
			return false;
		}

		foreach ( $attributes as $name => $value ) {
			if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $name ) || ! is_scalar( $value ) || ( is_float( $value ) && ! is_finite( $value ) ) ) {
				return false;
			}
		}

		return false !== wp_json_encode( $attributes );
	}

	/**
	 * Validate an ordered, nonempty list of explicit label/value pairs.
	 *
	 * @param mixed $choices Candidate rows.
	 *
	 * @return bool Whether every row has a unique exact saved value.
	 */
	public static function valid_choices( $choices ): bool {
		if ( ! is_array( $choices ) || ! array_is_list( $choices ) || ! $choices ) {
			return false;
		}

		$seen = [];

		foreach ( $choices as $choice ) {
			if (
				! is_array( $choice )
				|| count( $choice ) !== ( array_key_exists( 'image_id', $choice ) ? 3 : 2 )
				|| ( array_key_exists( 'image_id', $choice ) && ( ! is_int( $choice['image_id'] ) || $choice['image_id'] < 0 ) )
				|| ! is_string( $choice['label'] ?? null )
				|| '' === trim( $choice['label'] )
				|| sanitize_text_field( $choice['label'] ) !== $choice['label']
				|| ! self::valid_choice_value( $choice['value'] ?? null )
			) {
				return false;
			}

			$key = 'v:' . $choice['value'];

			if ( isset( $seen[ $key ] ) ) {
				return false;
			}

			$seen[ $key ] = true;
		}

		return true;
	}

	/**
	 * Accept exact, nonempty UTF-8 identities including numeric strings and zero.
	 *
	 * @param mixed $value Candidate identity.
	 *
	 * @return bool Whether the value can round-trip through native controls.
	 */
	public static function valid_choice_value( $value ): bool {
		return is_string( $value ) && '' !== $value && trim( $value ) === $value && 1 === preg_match( '//u', $value ) && ! preg_match( '/[\x00-\x1f\x7f]/', $value );
	}

	/**
	 * Identify the existing product-owned controls.
	 *
	 * @param string $type Control name.
	 *
	 * @return bool Whether the core adapter owns it.
	 */
	public static function native_control( string $type ): bool {
		$types = [
			'text',
			'number',
			'textarea',
			'email',
			'url',
			'search',
			'date',
			'editor',
			'select',
			'radio',
			'multiselect',
			'checkboxes',
			'checkbox',
			'toggle',
			'choices',
			'choice_defaults',
		];

		return in_array( $type, $types, true );
	}

	/**
	 * Identify choice controls that store a list of selected values.
	 *
	 * @param string $type Control name.
	 *
	 * @return bool Whether the control stores a string list.
	 */
	public static function list_control( string $type ): bool {
		return 'multiselect' === $type || 'checkboxes' === $type;
	}

	/**
	 * Validate a JSON-safe settings schema, including its defaults.
	 *
	 * @param array $schema Setting declarations keyed by stable identity.
	 *
	 * @return true|\WP_Error Declaration outcome.
	 */
	public static function field_defaults( array $schema ) {
		$prepared = $schema;

		foreach ( $prepared as $option ) {
			if ( ! array_key_exists( 'default', $option ) ) {
				return self::error( __( 'Field settings require a declared default.', 'logical-forms' ) );
			}

			$value = self::values( [ 'setting' => $option['default'] ], [ 'setting' => $option ], true );

			if ( is_wp_error( $value ) || $value['setting'] !== $option['default'] ) {
				return self::error( __( 'An option default does not satisfy its declaration.', 'logical-forms' ) );
			}
		}

		return true;
	}
}
