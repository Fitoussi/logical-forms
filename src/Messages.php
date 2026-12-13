<?php
/**
 * Site-wide plain-text validation messages and contextual substitutions.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep message preferences independent of stored forms and validation rules.
 */
final class Messages {

	/**
	 * Store only explicit overrides; reading defaults never creates this option.
	 *
	 * @var string
	 */
	public const OPTION = 'lforms_validation_messages';

	/**
	 * Name the message editor's existing sidebar categories in display order.
	 *
	 * @return array Stable section IDs and translated titles.
	 */
	public static function groups(): array {
		return [
			'general'     => __( 'General', 'logical-forms' ),
			'limits'      => __( 'Limits', 'logical-forms' ),
			'date-time'   => __( 'Date and Time', 'logical-forms' ),
			'file-upload' => __( 'File Upload', 'logical-forms' ),
		];
	}

	/**
	 * Select declarations for one registered message editor section.
	 *
	 * @param string $section Stable sidebar ID.
	 *
	 * @return array Section controls; unknown IDs return no controls.
	 */
	public static function group_fields( string $section ): array {
		$result = [];

		foreach ( self::settings_fields() as $key => $field ) {
			if ( $section === $field['section'] ) {
				$result[ $key ] = $field;
			}
		}

		return $result;
	}

	/**
	 * Describe editable messages and their supported contextual placeholders.
	 *
	 * @return array Message controls keyed by stable validation identity.
	 */
	public static function settings_fields(): array {
		return [
			'required'           => [
				'group'   => __( 'Required', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Required field', 'logical-forms' ),
				'example' => __( 'This field is required.', 'logical-forms' ),
				'tokens'  => '',
			],
			'invalid'            => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Invalid value', 'logical-forms' ),
				'example' => __( 'Enter a valid value.', 'logical-forms' ),
				'tokens'  => '',
			],
			'email_invalid'      => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Email address', 'logical-forms' ),
				'example' => __( 'Enter a valid email address.', 'logical-forms' ),
				'tokens'  => '',
			],
			'email_confirmation' => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Email confirmation', 'logical-forms' ),
				'example' => __( 'Email addresses do not match.', 'logical-forms' ),
				'tokens'  => '',
			],
			'phone_invalid'      => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Phone number', 'logical-forms' ),
				'example' => __( 'Enter a valid phone number.', 'logical-forms' ),
				'tokens'  => '',
			],
			'url_invalid'        => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Website URL', 'logical-forms' ),
				'example' => __( 'Enter a valid website URL, such as https://example.com.', 'logical-forms' ),
				'tokens'  => '',
			],
			'number_invalid'     => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Number', 'logical-forms' ),
				'example' => __( 'Enter a valid number.', 'logical-forms' ),
				'tokens'  => '',
			],
			'choice_invalid'     => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Unavailable choice', 'logical-forms' ),
				'example' => __( 'Choose from the available options.', 'logical-forms' ),
				'tokens'  => '',
			],
			'rich_text_invalid'  => [
				'group'   => __( 'Formats', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Rich Text', 'logical-forms' ),
				'example' => __( 'Enter a text value within the supported editor size.', 'logical-forms' ),
				'tokens'  => '',
			],
			'min_length'         => [
				'group'   => __( 'Characters', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Minimum characters', 'logical-forms' ),
				'example' => __( 'Use at least {min} characters.', 'logical-forms' ),
				'tokens'  => '{min}',
			],
			'max_length'         => [
				'group'   => __( 'Characters', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Maximum characters', 'logical-forms' ),
				'example' => __( 'Use at most {max} characters.', 'logical-forms' ),
				'tokens'  => '{max}',
			],
			'min_selections'     => [
				'group'   => __( 'Selections', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Minimum selections', 'logical-forms' ),
				'example' => __( 'Select at least {min} options.', 'logical-forms' ),
				'tokens'  => '{min}',
			],
			'max_selections'     => [
				'group'   => __( 'Selections', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Maximum selections', 'logical-forms' ),
				'example' => __( 'Select no more than {max} options.', 'logical-forms' ),
				'tokens'  => '{max}',
			],
			'number_min'         => [
				'group'   => __( 'Numbers', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Minimum number', 'logical-forms' ),
				'example' => __( 'Enter a number greater than or equal to {min}.', 'logical-forms' ),
				'tokens'  => '{min}',
			],
			'number_max'         => [
				'group'   => __( 'Numbers', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Maximum number', 'logical-forms' ),
				'example' => __( 'Enter a number less than or equal to {max}.', 'logical-forms' ),
				'tokens'  => '{max}',
			],
			'number_step'        => [
				'group'   => __( 'Numbers', 'logical-forms' ),
				'section' => 'limits',
				'label'   => __( 'Number increment', 'logical-forms' ),
				'example' => __( 'Enter a number in increments of {step} from {base}.', 'logical-forms' ),
				'tokens'  => '{step}, {base}',
			],
			'date_invalid'       => [
				'group'   => __( 'Date', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Invalid date', 'logical-forms' ),
				'example' => __( 'Enter a complete, valid date.', 'logical-forms' ),
				'tokens'  => '',
			],
			'date_min'           => [
				'group'   => __( 'Date', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Earliest date', 'logical-forms' ),
				'example' => __( 'Enter a date on or after {min}.', 'logical-forms' ),
				'tokens'  => '{min}',
			],
			'date_max'           => [
				'group'   => __( 'Date', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Latest date', 'logical-forms' ),
				'example' => __( 'Enter a date on or before {max}.', 'logical-forms' ),
				'tokens'  => '{max}',
			],
			'time_invalid'       => [
				'group'   => __( 'Time', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Invalid time', 'logical-forms' ),
				'example' => __( 'Enter a complete, valid time.', 'logical-forms' ),
				'tokens'  => '',
			],
			'time_min'           => [
				'group'   => __( 'Time', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Earliest time', 'logical-forms' ),
				'example' => __( 'Enter a time at or after {min}.', 'logical-forms' ),
				'tokens'  => '{min}',
			],
			'time_max'           => [
				'group'   => __( 'Time', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Latest time', 'logical-forms' ),
				'example' => __( 'Enter a time at or before {max}.', 'logical-forms' ),
				'tokens'  => '{max}',
			],
			'time_interval'      => [
				'group'   => __( 'Time', 'logical-forms' ),
				'section' => 'date-time',
				'label'   => __( 'Minute interval', 'logical-forms' ),
				'example' => __( 'Use {step}-minute intervals starting at {base}.', 'logical-forms' ),
				'tokens'  => '{step}, {base}',
			],
			'input_mask'         => [
				'group'   => __( 'Input masks', 'logical-forms' ),
				'section' => 'general',
				'label'   => __( 'Mask mismatch', 'logical-forms' ),
				'example' => __( 'Use this format: {format}.', 'logical-forms' ),
				'tokens'  => '{format}',
			],
			'upload_invalid'     => [
				'group'   => __( 'File Upload', 'logical-forms' ),
				'section' => 'file-upload',
				'label'   => __( 'Invalid file', 'logical-forms' ),
				'example' => __( 'Choose a valid file.', 'logical-forms' ),
				'tokens'  => '',
			],
			'upload_limits'      => [
				'group'   => __( 'File Upload', 'logical-forms' ),
				'section' => 'file-upload',
				'label'   => __( 'File type or size', 'logical-forms' ),
				'example' => __( 'Choose an allowed file type within the maximum file size.', 'logical-forms' ),
				'tokens'  => '{types}, {size}',
			],
			'upload_count'       => [
				'group'   => __( 'File Upload', 'logical-forms' ),
				'section' => 'file-upload',
				'label'   => __( 'File count', 'logical-forms' ),
				'example' => __( 'Select no more than {max} files.', 'logical-forms' ),
				'tokens'  => '{max}',
			],
			'upload_failed'      => [
				'group'   => __( 'File Upload', 'logical-forms' ),
				'section' => 'file-upload',
				'label'   => __( 'Upload failure', 'logical-forms' ),
				'example' => __( 'Upload failed. Please try again.', 'logical-forms' ),
				'tokens'  => '',
			],
		];
	}

	/**
	 * Validate portable overrides without accepting HTML or executable templates.
	 *
	 * @param array $values Candidate settings.
	 *
	 * @return array|\WP_Error Complete blank-or-custom message map.
	 */
	public static function prepare( array $values ) {
		$fields = self::settings_fields();
		$result = [];
		$errors = [];

		if ( array_diff_key( $values, $fields ) ) {
			return new \WP_Error( 'logical_forms_messages_settings', __( 'Unknown validation message setting.', 'logical-forms' ) );
		}

		foreach ( $fields as $key => $field ) {
			$value = array_key_exists( $key, $values ) ? $values[ $key ] : '';

			if ( ! is_string( $value ) || mb_strlen( $value, 'UTF-8' ) > 1000 || sanitize_text_field( $value ) !== $value ) {
				$errors[ $key ] = __( 'Use plain text up to 1,000 characters.', 'logical-forms' );
			} else {
				$result[ $key ] = $value;
			}
		}

		return $errors ? new \WP_Error( 'logical_forms_messages_settings', __( 'Check the validation messages. Nothing was saved.', 'logical-forms' ), [ 'fields' => $errors ] ) : $result;
	}

	/**
	 * Read declared preferences and a digest of the full stored option.
	 *
	 * @return array|\WP_Error Values and version, or an unreadable-option error.
	 */
	public static function settings() {
		$raw = get_option( self::OPTION, [] );

		if ( ! is_array( $raw ) ) {
			return new \WP_Error( 'logical_forms_messages_settings', __( 'Validation messages could not be read. Saved settings were retained.', 'logical-forms' ) );
		}

		$values = self::prepare( array_intersect_key( $raw, self::settings_fields() ) );

		if ( is_wp_error( $values ) ) {
			return $values;
		}

		return [
			'values'  => $values,
			'version' => hash( 'sha256', maybe_serialize( $raw ) ),
		];
	}

	/**
	 * Save declared preferences while retaining unused values and protecting newer edits.
	 *
	 * @param array  $values Complete message map.
	 * @param string $version Held digest from settings().
	 *
	 * @return true|\WP_Error Committed outcome.
	 */
	public static function save( array $values, string $version ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot change validation messages.', 'logical-forms' ) );
		}

		$prepared = self::prepare( $values );
		$current  = self::settings();

		if ( is_wp_error( $prepared ) || is_wp_error( $current ) ) {
			return is_wp_error( $prepared ) ? $prepared : $current;
		}

		if ( count( $values ) !== count( $prepared ) || ! hash_equals( $current['version'], $version ) ) {
			return new \WP_Error( 'logical_forms_messages_conflict', __( 'Validation messages changed or the request was incomplete. Reload before saving.', 'logical-forms' ) );
		}

		$raw = get_option( self::OPTION, null );

		if ( ! hash_equals( $version, hash( 'sha256', maybe_serialize( null === $raw ? [] : $raw ) ) ) ) {
			return new \WP_Error( 'logical_forms_messages_conflict', __( 'Validation messages changed. Reload before saving.', 'logical-forms' ) );
		}

		if ( $prepared === $current['values'] ) {
			return true;
		}

		$next = array_filter( $prepared, 'strlen' ) + array_diff_key( $raw ?? [], $prepared );

		if ( null === $raw ) {
			$written = add_option( self::OPTION, $next, '', false );
		} else {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic comparison on this feature-owned option preserves competing edits.
			$written = 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s', $wpdb->options, maybe_serialize( $next ), self::OPTION, maybe_serialize( $raw ) ) );
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		if ( ! $written ) {
			return new \WP_Error( 'logical_forms_messages_conflict', __( 'Validation messages could not be saved. Reload before retrying.', 'logical-forms' ) );
		}

		try {
			do_action( 'logical_forms_messages_updated', $prepared, $current['values'] );
		} catch ( \Throwable $failure ) {
			// The settings committed; an after-save callback cannot undo that outcome.
			return true;
		}

		return true;
	}

	/**
	 * Resolve an override while preserving the provider's translated fallback.
	 *
	 * Named substitutions are literal text, never sprintf, merge tags or code.
	 * The caller escapes the result for its output destination as usual.
	 *
	 * @param string $key Message identity.
	 * @param string $fallback Translated provider text.
	 * @param array  $tokens Context values keyed by their literal brace token.
	 *
	 * @return string Resolved plain text.
	 */
	public static function get( string $key, string $fallback, array $tokens = [] ): string {
		$values  = get_option( self::OPTION, [] );
		$message = is_array( $values ) && is_string( $values[ $key ] ?? null ) ? $values[ $key ] : '';

		if ( '' === $message && str_ends_with( $key, '_invalid' ) && is_array( $values ) && is_string( $values['invalid'] ?? null ) ) {
			$message = $values['invalid'];
		}

		return '' !== $message ? strtr( $message, $tokens ) : $fallback;
	}
}
