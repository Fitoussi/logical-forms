<?php
/**
 * Product settings export without the site-local CAPTCHA secret.
 *
 * @package LogicalForms\Export
 */

namespace LogicalForms\Export;

use LogicalForms\Notifications\Delivery;
use LogicalForms\Captcha\Settings as CaptchaSettings;
use LogicalForms\Settings\SiteTabs;
use LogicalForms\Export;
use LogicalForms\Import\Settings as ImportSettings;
use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Copy user configuration without operational options or form records.
 */
final class Settings extends Export {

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
		$messages = Messages::settings();

		if ( is_wp_error( $delivery ) ) {
			return $delivery;
		}

		if ( is_wp_error( $messages ) ) {
			return $messages;
		}

		$groups = SiteTabs::export();

		if ( is_wp_error( $groups ) ) {
			return $groups;
		}

		$captcha = CaptchaSettings::get();
		unset( $captcha['secret_key'] );
		$settings = [
			'email'    => [ 'mode' => $delivery['mode'] ],
			'captcha'  => $captcha,
			'messages' => $messages['values'],
		] + $groups;
		$settings = apply_filters( 'logical_forms_settings_export', $settings );
		$settings = is_array( $settings ) ? ImportSettings::prepare( $settings ) : new \WP_Error( 'logical_forms_settings_export', __( 'An extension returned invalid settings export data.', 'logical-forms' ) );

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
