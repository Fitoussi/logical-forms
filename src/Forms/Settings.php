<?php
/**
 * Native General Settings defaults and validation shared by every form writer.
 *
 * @package LogicalForms\Forms
 */

namespace LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep product settings independent of their administration controls.
 */
final class Settings {

	/**
	 * Declare the General tab and its native controls.
	 *
	 * @return array Tab declaration.
	 */
	public static function general(): array {
		$positions      = [
			'above' => __( 'Above inputs', 'logical-forms' ),
			'below' => __( 'Below inputs', 'logical-forms' ),
		];
		$placement_help = __( 'Used by fields set to Inherit from form. You can override placement in each field’s Appearance options.', 'logical-forms' );
		$sections       = [
			'details'    => [
				'title'    => __( 'Form details', 'logical-forms' ),
				'priority' => 10,
				'fields'   => [
					'title'       => [
						'label'       => __( 'Form name', 'logical-forms' ),
						'type'        => 'text',
						'value_type'  => 'string',
						'priority'    => 10,
						'form_record' => true,
						'attributes'  => [
							'maxlength' => 255,
							'required'  => true,
						],
					],
					'description' => [
						'label'      => __( 'Description', 'logical-forms' ),
						'type'       => 'textarea',
						'value_type' => 'string',
						'default'    => '',
						'priority'   => 20,
						'attributes' => [
							'rows'      => 3,
							'maxlength' => 10000,
						],
					],
					'status'      => [
						'label'       => __( 'Status', 'logical-forms' ),
						'type'        => 'select',
						'value_type'  => 'string',
						'priority'    => 30,
						'form_record' => true,
						'options'     => [
							'active'   => __( 'Active', 'logical-forms' ),
							'inactive' => __( 'Inactive', 'logical-forms' ),
						],
						'status_help' => [
							'active'   => __( 'Active forms accept new submissions.', 'logical-forms' ),
							'inactive' => __( 'Inactive forms do not accept new submissions.', 'logical-forms' ),
						],
					],
				],
			],
			'display'    => [
				'title'    => __( 'Display', 'logical-forms' ),
				'priority' => 20,
				'fields'   => [
					'show_title'       => [
						'label'      => __( 'Show form title', 'logical-forms' ),
						'type'       => 'checkbox',
						'value_type' => 'boolean',
						'default'    => true,
						'priority'   => 10,
					],
					'show_description' => [
						'label'      => __( 'Show form description', 'logical-forms' ),
						'type'       => 'checkbox',
						'value_type' => 'boolean',
						'default'    => true,
						'priority'   => 20,
					],
				],
			],
			'layout'     => [
				'title'    => __( 'Layout', 'logical-forms' ),
				'priority' => 30,
				'fields'   => [
					'description_position' => [
						'label'      => __( 'Field description placement', 'logical-forms' ),
						'type'       => 'select',
						'value_type' => 'string',
						'default'    => 'above',
						'options'    => $positions,
						'tooltip'    => $placement_help,
						'priority'   => 10,
					],
					'validation_position'  => [
						'label'      => __( 'Validation message placement', 'logical-forms' ),
						'type'       => 'select',
						'value_type' => 'string',
						'default'    => 'above',
						'options'    => $positions,
						'tooltip'    => $placement_help,
						'priority'   => 20,
					],
					'sub_label_position'   => [
						'label'      => __( 'Sub-label placement', 'logical-forms' ),
						'type'       => 'select',
						'value_type' => 'string',
						'default'    => 'above',
						'options'    => $positions,
						'tooltip'    => $placement_help . ' ' . __( 'Time captions default to Below inputs; choose Inherit on the Time field to use this default.', 'logical-forms' ),
						'priority'   => 30,
					],
				],
			],
			'access'     => [
				'title'    => __( 'Access', 'logical-forms' ),
				'priority' => 40,
				'fields'   => [
					'require_login' => [
						'label'       => __( 'Require login', 'logical-forms' ),
						'type'        => 'checkbox',
						'value_type'  => 'boolean',
						'default'     => false,
						'description' => __( 'Any logged-in user can use this form. Logged-out visitors see the message and a login link.', 'logical-forms' ),
						'priority'    => 10,
					],
					'login_message' => [
						'label'       => __( 'Logged-out message', 'logical-forms' ),
						'type'        => 'textarea',
						'value_type'  => 'string',
						'default'     => __( 'Please log in to use this form.', 'logical-forms' ),
						'description' => __( 'Plain text. Leave blank to use the default message. A login link is added automatically.', 'logical-forms' ),
						'priority'    => 20,
						'attributes'  => [
							'rows'      => 3,
							'maxlength' => 1000,
						],
					],
				],
			],
			'spam'       => [
				'title'    => __( 'Spam protection', 'logical-forms' ),
				'priority' => 50,
				'fields'   => [
					'honeypot' => [
						'label'       => __( 'Enable honeypot protection', 'logical-forms' ),
						'type'        => 'checkbox',
						'value_type'  => 'boolean',
						'default'     => true,
						'description' => __( 'Use a hidden field to help reject automated submissions.', 'logical-forms' ),
					],
				],
			],
			'submission' => [
				'title'    => __( 'Submission', 'logical-forms' ),
				'priority' => 60,
				'fields'   => [
					'submission_method' => [
						'label'      => __( 'Submission method', 'logical-forms' ),
						'type'       => 'select',
						'value_type' => 'string',
						'default'    => 'ajax',
						'tooltip'    => __( 'AJAX and Page reload validate each page on the server before Next. JS navigation changes pages locally and checks server-only rules at final submission, which reloads the page.', 'logical-forms' ),
						'options'    => [
							'ajax'   => __( 'AJAX', 'logical-forms' ),
							'reload' => __( 'Page reload', 'logical-forms' ),
							'js'     => __( 'JS navigation', 'logical-forms' ),
						],
					],
				],
			],
			'advanced'   => [
				'title'    => __( 'CSS classes', 'logical-forms' ),
				'priority' => 70,
				'fields'   => [
					'form_class' => [
						'label'       => __( 'Form CSS classes', 'logical-forms' ),
						'type'        => 'text',
						'value_type'  => 'string',
						'default'     => '',
						'description' => __( 'Separate multiple class names with spaces.', 'logical-forms' ),
						'attributes'  => [ 'maxlength' => 1024 ],
					],
				],
			],
		];

		return [
			'title'       => __( 'General', 'logical-forms' ),
			'heading'     => __( 'General settings', 'logical-forms' ),
			'description' => __( 'Manage form details and display.', 'logical-forms' ),
			'position'    => 10,
			'capability'  => 'manage_options',
			'sections'    => $sections,
		];
	}

	/**
	 * Flatten the core fields by their saved keys.
	 *
	 * @return array Core declarations.
	 */
	private static function general_fields(): array {
		$fields = [];

		foreach ( self::general()['sections'] as $section ) {
			$fields += $section['fields'];
		}

		return $fields;
	}

	/**
	 * Supply complete defaults for new forms and partial settings commands.
	 *
	 * @return array Native form settings.
	 */
	public static function defaults(): array {
		return self::defaults_from( self::general_fields() );
	}

	/**
	 * Identify the keys reserved for core settings in a form definition.
	 *
	 * @return array Core settings keyed by name.
	 */
	public static function core_keys(): array {
		return self::defaults() + [ 'pagination' => null ];
	}

	/**
	 * Combine General defaults with settings owned by other screens.
	 *
	 * @param array $fields Core General declarations.
	 *
	 * @return array Native defaults.
	 */
	private static function defaults_from( array $fields ): array {
		$defaults = [ 'appearance' => [] ];

		foreach ( $fields as $key => $field ) {
			if ( empty( $field['form_record'] ) ) {
				$defaults[ $key ] = $field['default'];
			}
		}

		return $defaults + [
			'submit_label'     => __( 'Submit', 'logical-forms' ),
			'processing_label' => __( 'Sending…', 'logical-forms' ),
			'button_class'     => '',
			'button_alignment' => 'left',
			'button_span'      => 0,
		];
	}

	/**
	 * Return the choices shown by the settings controls.
	 *
	 * @param string $key Native setting name.
	 *
	 * @return array Value-to-label choices, or empty for free text.
	 */
	public static function choices( string $key ): array {
		if ( 'button_span' === $key ) {
			return [
				0  => __( 'Auto', 'logical-forms' ),
				12 => __( 'Full width', 'logical-forms' ),
			];
		}

		if ( 'button_alignment' === $key ) {
			return [
				'left'   => __( 'Left', 'logical-forms' ),
				'center' => __( 'Center', 'logical-forms' ),
				'right'  => __( 'Right', 'logical-forms' ),
			];
		}

		return self::general_fields()[ $key ]['options'] ?? [];
	}

	/**
	 * Validate native values, not browser strings or arbitrary CSS.
	 *
	 * @param array $input Complete or partial settings with defaults applied.
	 *
	 * @return array|\WP_Error Canonical settings or keyed validation errors.
	 */
	public static function prepare( array $input ) {
		$fields     = self::general_fields();
		$defaults   = self::defaults_from( $fields );
		$pagination = null;

		if ( array_key_exists( 'pagination', $input ) ) {
			if ( ! is_array( $input['pagination'] ) ) {
				return self::error( [], __( 'Invalid pagination settings.', 'logical-forms' ) );
			}

			$pagination = Pages::settings( $input['pagination'] );
			unset( $input['pagination'] );

			if ( is_wp_error( $pagination ) ) {
				return $pagination;
			}
		}

		$groups = array_diff_key( $input, $defaults );

		if ( ! SettingsRegistry::readable( $groups ) ) {
			return self::error( [], __( 'Invalid custom form settings.', 'logical-forms' ) );
		}

		$values       = array_replace( $defaults, array_intersect_key( $input, $defaults ) );
		$errors       = [];
		$allowed_keys = [
			'submit_label',
			'processing_label',
		];

		foreach ( $defaults as $key => $default ) {
			$value = $values[ $key ];

			if ( 'appearance' === $key ) {
				$appearance = is_array( $value ) ? Appearance::prepare( $value ) : null;

				if ( null === $appearance || is_wp_error( $appearance ) ) {
					return $appearance ?? self::error( [], __( 'Invalid appearance settings.', 'logical-forms' ) );
				}

				$values[ $key ] = $appearance;
				continue;
			}

			if ( 'button_span' === $key ) {
				if ( 0 !== $value && 12 !== $value ) {
					$errors[ $key ] = __( 'Choose Auto or Full width.', 'logical-forms' );
				}

				continue;
			}

			if ( is_bool( $default ) ) {
				if ( ! is_bool( $value ) ) {
					$errors[ $key ] = __( 'Choose an enabled or disabled value.', 'logical-forms' );
				}

				continue;
			}

			if ( ! is_string( $value ) || 1 !== preg_match( '//u', $value ) ) {
				$errors[ $key ] = __( 'Enter valid text.', 'logical-forms' );
				continue;
			}

			$choices = 'button_alignment' === $key ? self::choices( $key ) : ( $fields[ $key ]['options'] ?? [] );

			if ( $choices && ! array_key_exists( $value, $choices ) ) {
				$errors[ $key ] = __( 'Choose a supported value.', 'logical-forms' );
				continue;
			}

			$values[ $key ] = 'textarea' === ( $fields[ $key ]['type'] ?? '' ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			$limit          = $fields[ $key ]['attributes']['maxlength'] ?? ( 'button_class' === $key ? 1024 : 255 );

			if ( preg_match_all( '/./us', $values[ $key ] ) > $limit || ( in_array( $key, $allowed_keys, true ) && '' === trim( $values[ $key ] ) ) ) {
				/* translators: %d: Maximum number of characters. */
				$errors[ $key ] = sprintf( __( 'Enter text of at most %d characters.', 'logical-forms' ), $limit );
			}

			if ( str_ends_with( $key, '_class' ) ) {
				$classes = preg_split( '/\s+/', trim( $value ), -1, PREG_SPLIT_NO_EMPTY );

				foreach ( $classes as $class ) {
					if ( sanitize_html_class( $class ) !== $class ) {
						$errors[ $key ] = __( 'Use class names containing letters, numbers, hyphens or underscores, separated by spaces.', 'logical-forms' );
					}
				}

				$values[ $key ] = implode( ' ', array_unique( $classes ) );
			}
		}

		if ( null !== $pagination ) {
			$values['pagination'] = $pagination;
		}

		return $errors ? self::error( $errors, __( 'Check the highlighted form settings.', 'logical-forms' ) ) : $values + $groups;
	}

	/**
	 * Return settings errors in a transport-independent shape.
	 *
	 * @param array  $errors Keyed control messages.
	 * @param string $message Summary.
	 *
	 * @return \WP_Error Validation failure.
	 */
	private static function error( array $errors, string $message ): \WP_Error {
		return new \WP_Error(
			'logical_forms_settings_invalid',
			$message,
			[
				'status'   => 400,
				'settings' => $errors,
			]
		);
	}
}
