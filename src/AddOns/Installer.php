<?php
/**
 * Install official add-ons using the single saved suite license.
 *
 * @package LogicalForms\AddOns
 */

namespace LogicalForms\AddOns;

use LogicalForms\Licensing\LicenseManager;
use OddlyLogical\Licensing\Compatibility\WPGeo\LicenseKeyInstaller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep store authorization, archive checks and filesystem installation SDK-owned.
 */
final class Installer {

	/**
	 * Check local installation capability without a network or license mutation.
	 *
	 * @return bool Whether native installation and the elected SDK are available.
	 */
	public static function available(): bool {
		return current_user_can( 'install_plugins' ) && class_exists( LicenseKeyInstaller::class );
	}

	/**
	 * Request fresh store authorization for one exact allowlisted deliverable.
	 *
	 * The page handler owns its operation/add-on nonce. This boundary independently
	 * rechecks native capability and the saved suite; it never accepts a posted key,
	 * URL, product ID or package ID. Installation does not activate the plugin.
	 *
	 * @param string $slug Official add-on slug.
	 * @return true|\WP_Error Installed or a bounded, credential-free failure.
	 */
	public static function install( string $slug ) {
		$package = Catalog::package( $slug );

		if ( ! current_user_can( 'manage_options' ) || ! self::available() || ! $package ) {
			return new \WP_Error( 'logical_forms_addon_install_forbidden', __( 'You cannot install this add-on. Check your WordPress permissions and try again.', 'logical-forms' ) );
		}

		$license = new LicenseManager();

		if ( 'valid' !== $license->catalog_status() ) {
			return new \WP_Error( 'logical_forms_addon_license', __( 'Activate a valid Logical Forms license above before installing add-ons.', 'logical-forms' ) );
		}

		try {
			$result = ( new LicenseKeyInstaller() )->install( $license->get_license_key(), $package['product_id'], $package['package_id'], Catalog::plugin( $slug ) );
		} catch ( \Throwable $failure ) {
			$result = [];
		}

		if ( true === ( $result['installed'] ?? false ) && Catalog::plugin( $slug ) === ( $result['plugin_basename'] ?? null ) ) {
			return true;
		}

		$messages = [
			'not_entitled'                    => __( 'The store could not authorize this add-on with your license. Review your license above.', 'logical-forms' ),
			'installation_in_progress'        => __( 'This add-on is already being installed. Wait a moment, then reload Add-ons.', 'logical-forms' ),
			'plugin_already_installed'        => __( 'This add-on folder already exists. Reload Add-ons or review it on the Plugins page.', 'logical-forms' ),
			'filesystem_credentials_required' => __( 'WordPress needs filesystem credentials. Install the add-on ZIP from the Plugins page.', 'logical-forms' ),
			'rate_limited'                    => __( 'Too many download attempts. Wait a few minutes and try again.', 'logical-forms' ),
			'service_unavailable'             => __( 'The download service could not be reached. Try again later.', 'logical-forms' ),
			'package_download_failed'         => __( 'The store could not deliver the add-on download. Try again later.', 'logical-forms' ),
			'invalid_ticket_response'         => __( 'The store returned an invalid download authorization. Try again later.', 'logical-forms' ),
			'invalid_package'                 => __( 'The downloaded add-on could not be verified. Try again later.', 'logical-forms' ),
		];
		$message  = $messages[ $result['error_code'] ?? '' ] ?? __( 'The add-on could not be installed. Reload Add-ons to check its status before trying again.', 'logical-forms' );
		return new \WP_Error( 'logical_forms_addon_installation', $message );
	}
}
