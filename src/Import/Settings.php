<?php
/**
 * Complete product settings import through existing feature writers.
 *
 * @package LogicalForms\Import
 */

namespace LogicalForms\Import;

use LogicalForms\Export;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Captcha\Settings as CaptchaSettings;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Apply a starting configuration without per-setting selection or a review UI.
 */
final class Settings {

	/**
	 * Validate native user settings independently of source option names/versions.
	 *
	 * @param array $settings Complete product configuration.
	 *
	 * @return array|\WP_Error Validated configuration or failure.
	 */
	public static function prepare( array $settings ) {
		if (
			! is_array( $settings['email'] ?? null )
			|| count( $settings['email'] ) !== 1
			|| ! Delivery::valid_mode( $settings['email']['mode'] ?? null )
			|| ! is_array( $settings['captcha'] ?? null )
			|| ! is_array( $settings['messages'] ?? null )
		) {
			return new \WP_Error( 'logical_forms_settings_import', __( 'Choose a complete supported Logical Forms settings file.', 'logical-forms' ) );
		}

		$captcha  = CaptchaSettings::prepare( $settings['captcha'] );
		$messages = \LogicalForms\Messages::prepare( $settings['messages'] );

		if ( is_wp_error( $captcha ) ) {
			return $captcha;
		}

		if ( is_wp_error( $messages ) ) {
			return $messages;
		}

		$prepared = [
			'email'    => $settings['email'],
			'captcha'  => $captcha,
			'messages' => $messages,
		];
		$groups   = SiteTabs::prepare_transfer( array_diff_key( $settings, $prepared ) );

		return is_wp_error( $groups ) ? $groups : $prepared + $groups;
	}

	/**
	 * Validate the entire snapshot, then replace product settings in normal order.
	 *
	 * @param array $bundle Decoded native settings envelope.
	 *
	 * @return array|\WP_Error Applied category names or failure with actual progress.
	 */
	public function run( array $bundle ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot import plugin settings.', 'logical-forms' ) );
		}

		if (
			'logical-forms' !== ( $bundle['format'] ?? null )
			|| Export::FORMAT_VERSION !== ( $bundle['format_version'] ?? null )
			|| 'settings' !== ( $bundle['kind'] ?? null )
			|| ! is_array( $bundle['settings'] ?? null )
		) {
			return new \WP_Error( 'logical_forms_import_format', __( 'Unsupported Logical Forms settings file.', 'logical-forms' ) );
		}

		try {
			$settings = apply_filters( 'logical_forms_settings_import_prepare', $bundle['settings'] );
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'logical_forms_settings_import', __( 'An extension could not prepare the settings. Nothing was saved.', 'logical-forms' ) );
		}

		$settings = is_array( $settings ) ? self::prepare( $settings ) : new \WP_Error( 'logical_forms_settings_import', __( 'Invalid imported settings.', 'logical-forms' ) );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$core = [
			'email'    => null,
			'captcha'  => null,
			'messages' => null,
		];
		$plan = SiteTabs::import_plan( array_diff_key( $settings, $core ) );

		if ( is_wp_error( $plan ) ) {
			return $plan;
		}

		$current = Delivery::settings();

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		$saved = Delivery::update( $settings['email']['mode'], $current['version'] );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$captcha                 = $settings['captcha'];
		$captcha['clear_secret'] = '' === $captcha['secret_key'] ? '1' : '';
		$saved                   = CaptchaSettings::save( $captcha );

		if ( is_wp_error( $saved ) ) {
			return new \WP_Error( $saved->get_error_code(), __( 'Email settings were applied, but CAPTCHA settings could not be saved.', 'logical-forms' ), [ 'applied' => [ 'email' ] ] );
		}

		$current_messages = \LogicalForms\Messages::settings();
		$saved            = is_wp_error( $current_messages ) ? $current_messages : \LogicalForms\Messages::save( $settings['messages'], $current_messages['version'] );

		if ( is_wp_error( $saved ) ) {
			return new \WP_Error( $saved->get_error_code(), __( 'Email and CAPTCHA settings were applied, but validation messages could not be saved.', 'logical-forms' ), [ 'applied' => [ 'email', 'captcha' ] ] );
		}

		$applied = [
			'email',
			'captcha',
			'messages',
		];

		foreach ( $plan as $slug => $edit ) {
			$saved = SiteTabs::import( $slug, $edit );

			if ( is_wp_error( $saved ) ) {
				/* translators: %s: List of categories already applied. */
				$message = sprintf( __( 'An extension’s settings could not be saved. Already applied: %s.', 'logical-forms' ), implode( ', ', $applied ) );
				return new \WP_Error( $saved->get_error_code(), $message, [ 'applied' => $applied ] );
			}

			$applied[] = $slug;
		}

		try {
			do_action( 'logical_forms_settings_imported', $settings );
		} catch ( \Throwable $error ) {
			// All settings writes have completed; preserve the successful outcome.
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Do not expose configuration or credentials.
			error_log( 'Logical Forms: an after-import callback failed; settings are already saved.' );
		}
		return [ 'applied' => $applied ];
	}
}
