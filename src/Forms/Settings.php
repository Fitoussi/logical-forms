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
	 * Supply complete defaults for new forms and partial settings commands.
	 *
	 * @return array Native form settings.
	 */
	public static function defaults(): array {
		return [
			'appearance'           => [],
			'description'          => '',
			'show_title'           => true,
			'show_description'     => true,
			'honeypot'             => true,
			'require_login'        => false,
			'login_message'        => __( 'Please log in to use this form.', 'logical-forms' ),
			'submission_method'    => 'ajax',
			'description_position' => 'above',
			'validation_position'  => 'above',
			'sub_label_position'   => 'above',
			'submit_label'         => __( 'Submit', 'logical-forms' ),
			'processing_label'     => __( 'Sending…', 'logical-forms' ),
			'form_class'           => '',
			'button_class'         => '',
			'button_alignment'     => 'left',
			'button_span'          => 0,
		];
	}

	/**
	 * Share the closed button layout choices across both settings surfaces.
	 *
	 * @param string $key Native setting name.
	 *
	 * @return array Value-to-label choices, or empty for free text.
	 */
	public static function choices( string $key ): array {
		$positions = [ 'description_position', 'validation_position', 'sub_label_position' ];

		if ( in_array( $key, $positions, true ) ) {
			return [
				'above' => __( 'Above inputs', 'logical-forms' ),
				'below' => __( 'Below inputs', 'logical-forms' ),
			];
		}

		$choices = [
			'submission_method' => [
				'ajax'   => __( 'AJAX', 'logical-forms' ),
				'reload' => __( 'Page reload', 'logical-forms' ),
				'js'     => __( 'JS navigation', 'logical-forms' ),
			],
			'button_alignment'  => [
				'left'   => __( 'Left', 'logical-forms' ),
				'center' => __( 'Center', 'logical-forms' ),
				'right'  => __( 'Right', 'logical-forms' ),
			],
		];

		return $choices[ $key ] ?? [];
	}

	/**
	 * Validate native values, not browser strings or arbitrary CSS.
	 *
	 * @param array $input Complete or partial settings with defaults applied.
	 *
	 * @return array|\WP_Error Canonical settings or keyed validation errors.
	 */
	public static function prepare( array $input ) {
		$defaults   = self::defaults();
		$pagination = null;
		$extensions = $input['extensions'] ?? [];

		if ( array_key_exists( 'extensions', $input ) && ! SettingsTabs::readable( $input['extensions'] ) ) {
			return self::error( [], __( 'Invalid form extension settings.', 'logical-forms' ) );
		}

		unset( $input['extensions'] );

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

		if ( array_diff_key( $input, $defaults ) ) {
			return self::error( [], __( 'Unknown form settings.', 'logical-forms' ) );
		}

		$values         = array_replace( $defaults, $input );
		$errors         = [];
		$allowed_keys   = [
			'submit_label',
			'processing_label',
		];
		$multiline_keys = [
			'description',
			'login_message',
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
				if ( ! is_int( $value ) || ( 0 !== $value && ( $value < 3 || $value > 12 ) ) ) {
					$errors[ $key ] = __( 'Use automatic width or 3 to 12 whole columns.', 'logical-forms' );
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

			$choices = self::choices( $key );

			if ( $choices && ! array_key_exists( $value, $choices ) ) {
				$errors[ $key ] = __( 'Choose a supported value.', 'logical-forms' );
				continue;
			}

			$values[ $key ] = in_array( $key, $multiline_keys, true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
			$limit          = 'description' === $key ? 10000 : ( 'login_message' === $key ? 1000 : ( str_ends_with( $key, '_class' ) ? 1024 : 255 ) );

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

		if ( $extensions ) {
			$values['extensions'] = $extensions;
		}

		return $errors ? self::error( $errors, __( 'Check the highlighted form settings.', 'logical-forms' ) ) : $values;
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
