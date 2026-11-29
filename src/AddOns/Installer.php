<?php
/**
 * Install official add-ons using the single saved suite license.
 *
 * @package LogicalForms\AddOns
 */

namespace LogicalForms\AddOns;

use LogicalForms\Licensing\LicenseManager;
use LogicalForms\Admin\AddOnsPage;
use OddlyLogical\Licensing\Compatibility\WPGeo\LicenseKeyInstaller;
use OddlyLogical\Licensing\Compatibility\WPGeo\HostedInstallation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep store authorization, archive checks and filesystem installation SDK-owned.
 */
final class Installer {

	/**
	 * Request-local providers registered by running official paid add-ons.
	 *
	 * @var array
	 */
	private static array $providers = [];

	/**
	 * Opt an official active paid runtime into subsequent licensed installations.
	 *
	 * @param string   $slug Official providing add-on.
	 * @param callable $callback Paid runtime's installation entry point.
	 * @return void
	 */
	public static function register_provider( string $slug, callable $callback ): void {
		$product = Inventory::get( $slug );

		if ( null !== $product && 0 < $product['item_id'] && 'logical-forms-all-access' === $product['license_group'] ) {
			self::$providers[ $slug ] = $callback;
		}
	}

	/**
	 * Recheck native activation on every command, including same-request changes.
	 *
	 * @return callable|null
	 */
	private static function provider(): ?callable {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		foreach ( self::$providers as $slug => $callback ) {
			if ( is_plugin_active( Catalog::plugin( $slug ) ) && is_callable( $callback ) ) {
				return $callback;
			}
		}

		return null;
	}

	/**
	 * Check local installation capability without a network or license mutation.
	 *
	 * @return bool Whether native installation and the elected SDK are available.
	 */
	public static function available(): bool {
		return current_user_can( 'install_plugins' ) && wp_is_file_mod_allowed( 'plugins' ) && class_exists( LicenseKeyInstaller::class )
			&& ( null !== self::provider() || class_exists( HostedInstallation::class ) );
	}

	/**
	 * Request fresh store authorization for one exact allowlisted deliverable.
	 *
	 * The page handler owns its operation/add-on nonce. This boundary independently
	 * rechecks native capability and the saved suite; it never accepts a posted key,
	 * URL, product ID or package ID. Installation does not activate the plugin.
	 *
	 * @param string $slug Official add-on slug.
	 * @return true|array|\WP_Error Installed, hosted handoff or bounded failure.
	 */
	public static function install( string $slug ) {
		$provider = self::provider();

		if ( null !== $provider ) {
			return call_user_func( $provider, $slug );
		}

		return self::run( $slug, 'begin' );
	}

	/**
	 * Paid-runtime entry point, unavailable when its provider is inactive.
	 *
	 * @param string $slug Requested official add-on.
	 * @return true|\WP_Error
	 */
	public static function install_direct( string $slug ) {
		if ( null === self::provider() ) {
			return new \WP_Error( 'logical_forms_addon_provider', __( 'Reload Add-ons to approve the first paid add-on installation.', 'logical-forms' ) );
		}

		return self::run( $slug, 'direct' );
	}

	/**
	 * Complete the held first installation after a fresh local completion POST.
	 *
	 * @param string $slug Trusted add-on slug.
	 * @param string $intent Original intent locator.
	 * @return true|\WP_Error
	 */
	public static function complete( string $slug, string $intent ) {
		return self::run( $slug, 'complete', $intent );
	}

	/**
	 * Share license and identity checks without accepting browser-owned packages.
	 *
	 * @param string $slug Official add-on.
	 * @param string $mode Fixed operation.
	 * @param string $intent Held completion locator.
	 * @return true|array|\WP_Error
	 */
	private static function run( string $slug, string $mode, string $intent = '' ) {
		$product = Inventory::get( $slug, current_user_can( 'manage_options' ) );
		$package = Catalog::package( $slug );

		if ( ! current_user_can( 'manage_options' ) || ! self::available() || ! $package || 'logical-forms-all-access' !== $product['license_group'] ) {
			return new \WP_Error( 'logical_forms_addon_install_forbidden', __( 'You cannot install this add-on. Check your WordPress permissions and try again.', 'logical-forms' ) );
		}

		$license = new LicenseManager();

		if ( 'valid' !== $license->catalog_status() ) {
			return new \WP_Error( 'logical_forms_addon_license', __( 'Activate a valid Logical Forms license above before installing add-ons.', 'logical-forms' ) );
		}

		try {
			if ( 'direct' === $mode ) {
				$result = ( new LicenseKeyInstaller() )->install( $license->get_license_key(), $package['product_id'], $package['package_id'], Catalog::plugin( $slug ) );
			} elseif ( 'complete' === $mode ) {
				$result = ( new HostedInstallation() )->complete( $intent, $license->get_license_key(), $package['product_id'], $package['package_id'], Catalog::plugin( $slug ) );
			} else {
				$result = ( new HostedInstallation() )->begin( $license->get_license_key(), $package['product_id'], $package['package_id'], Catalog::plugin( $slug ), AddOnsPage::url() );
			}
		} catch ( \Throwable $failure ) {
			$result = [];
		}

		if ( isset( $result['handoff'] ) ) {
			return $result;
		}

		if ( true === ( $result['installed'] ?? false ) && Catalog::plugin( $slug ) === ( $result['plugin_basename'] ?? null ) ) {
			return true;
		}

		$messages = [
			'approval_unavailable'            => __( 'Installation approval is unavailable, cancelled or expired. Reload Add-ons and start a new installation when ready.', 'logical-forms' ),
			'invalid_approval_response'       => __( 'The store returned an invalid installation approval. No add-on was installed.', 'logical-forms' ),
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
