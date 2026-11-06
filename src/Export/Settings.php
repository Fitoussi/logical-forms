<?php
/**
 * Complete product settings export, including saved credentials.
 *
 * @package LogicalForms\Export
 */

namespace LogicalForms\Export;

use LogicalForms\Notifications\Delivery;
use LogicalForms\Captcha\Settings as CaptchaSettings;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copy user configuration without operational options or form records.
 */
final class Settings extends \LogicalForms\Export {

	/**
	 * Name the settings snapshot.
	 *
	 * @return string Download filename.
	 */
	public function filename(): string {
		return 'logical-forms-settings-' . gmdate( 'Y-m-d' ) . '.json';
	}

	/**
	 * Collect saved settings through their feature owners.
	 *
	 * @return array|\WP_Error Complete native envelope or failure.
	 */
	public function data() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot export plugin settings.', 'logical-forms' ) );
		}

		$delivery = Delivery::settings();
		$messages = \LogicalForms\Messages::settings();

		if ( is_wp_error( $delivery ) ) {
			return $delivery;
		}

		if ( is_wp_error( $messages ) ) {
			return $messages;
		}

		$extensions = SiteTabs::export();

		if ( is_wp_error( $extensions ) ) {
			return $extensions;
		}

		$settings = [
			'email'    => [ 'mode' => $delivery['mode'] ],
			'captcha'  => CaptchaSettings::get(),
			'messages' => $messages['values'],
		];

		if ( $extensions ) {
			$settings['extensions'] = $extensions;
		}

		$settings = apply_filters( 'logical_forms_settings_export', $settings );
		$settings = is_array( $settings ) ? \LogicalForms\Import\Settings::prepare( $settings ) : new \WP_Error( 'logical_forms_settings_export', __( 'An extension returned invalid settings export data.', 'logical-forms' ) );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		return [
			'format'         => 'logical-forms',
			'format_version' => self::FORMAT_VERSION,
			'kind'           => 'settings',
			'plugin_version' => LFORMS_VERSION,
			'settings'       => $settings,
		];
	}
}
