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
use OddlyLogical\Licensing\Store\HostedInstallation;
use OddlyLogical\Licensing\Store\InstallationReceiver;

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
			&& ( null !== self::provider() || class_exists( InstallationReceiver::class ) );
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
	 * Register the first-install receiver after WordPress initializes its REST API.
	 *
	 * @return void
	 */
	public static function register_receiver(): void {
		if ( class_exists( InstallationReceiver::class ) ) {
			self::receiver()->register();
			add_filter( 'rest_request_after_callbacks', [ self::class, 'remember_callback_failure' ], 10, 3 );
		}
	}

	/**
	 * Remember a handled failure from our SDK receiver for the initiating session.
	 *
	 * @param mixed            $response REST dispatch result.
	 * @param array            $handler  Matched route handler.
	 * @param \WP_REST_Request $request  Dispatched request.
	 * @return mixed Original result for the Account Service.
	 */
	public static function remember_callback_failure( $response, array $handler, \WP_REST_Request $request ) {
		if (
			'/logical-forms/v1/installation-callback' !== $request->get_route()
			|| ! is_array( $handler['callback'] ?? null )
			|| ! ( ( $handler['callback'][0] ?? null ) instanceof InstallationReceiver )
			|| ! ( $response instanceof \WP_REST_Response )
			|| 409 !== $response->get_status()
		) {
			return $response;
		}

		// The receiver authenticated these JSON fields before returning its result.
		$body   = $request->get_json_params();
		$intent = $body['intent_id'] ?? '';
		$result = $response->get_data();
		$code   = $result['error_code'] ?? '';
		$native = $result['wp_error_code'] ?? '';
		$file   = $result['wp_error_file'] ?? '';

		if ( isset( $result['wp_error_code'] ) || isset( $result['wp_error_file'] ) ) {
			// Keep native diagnostics on this site. The store only needs the SDK result.
			unset( $result['wp_error_code'], $result['wp_error_file'] );
			$response->set_data( $result );
		}

		if ( false === ( $result['installed'] ?? null ) && is_string( $intent ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $intent ) && self::valid_error_code( $code ) ) {
			$notice = [ 'error_code' => $code ];

			if ( self::valid_native_code( $native ) ) {
				$notice['wp_error_code'] = $native;

				if ( is_string( $file ) && '' !== $file ) {
					$notice['wp_error_file'] = $file;
				}
			}

			set_transient( 'lforms_install_error_' . $intent, $notice, HOUR_IN_SECONDS );
		}

		return $response;
	}

	/**
	 * Look up the most recent hosted install started by this administrator session.
	 *
	 * @return string Site-local transient key.
	 */
	private static function attempt_key(): string {
		return 'lforms_install_attempt_' . wp_hash( get_current_user_id() . ':' . wp_get_session_token() );
	}

	/**
	 * Take a completed failure notice on a full Add-ons page visit.
	 *
	 * @return \WP_Error|null Installation failure, when available.
	 */
	public static function take_failure(): ?\WP_Error {
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'install_plugins' ) ) {
			return null;
		}

		$attempt = get_transient( self::attempt_key() );
		$intent  = is_array( $attempt ) ? ( $attempt['intent_id'] ?? null ) : $attempt;

		if ( ! is_string( $intent ) ) {
			return null;
		}

		$key    = 'lforms_install_error_' . $intent;
		$notice = get_transient( $key );
		$code   = is_array( $notice ) ? ( $notice['error_code'] ?? '' ) : $notice;

		if ( ! self::valid_error_code( $code ) ) {
			return null;
		}

		delete_transient( $key );
		$plugin            = is_array( $attempt ) ? ( $attempt['plugin'] ?? '' ) : '';
		$manual_codes      = [
			'filesystem_credentials_required',
			'installation_failed',
			'package_download_failed',
			'temporary_file_unavailable',
		];
		$show_upload_links = in_array( $code, $manual_codes, true ) && current_user_can( 'upload_plugins' ) && wp_is_file_mod_allowed( 'plugins' );

		if ( $show_upload_links && '' !== $plugin && is_file( WP_PLUGIN_DIR . '/' . $plugin ) ) {
			return null;
		}

		return self::installation_error( is_array( $notice ) ? $notice : [ 'error_code' => $code ], $show_upload_links );
	}

	/**
	 * Bind hosted approvals to the Logical Forms route and saved suite license.
	 *
	 * @return InstallationReceiver
	 */
	private static function receiver(): InstallationReceiver {
		return new InstallationReceiver( 'logical-forms/v1', [ self::class, 'resolve_license' ] );
	}

	/**
	 * Resolve the saved key only for the approved package in the current inventory.
	 *
	 * @param string $product Store product identifier.
	 * @param string $package Store package identifier.
	 * @param string $plugin  Canonical plugin basename.
	 * @return string Current suite key, or an empty string when unavailable.
	 */
	public static function resolve_license( string $product, string $package, string $plugin ): string {
		$item = Inventory::get( dirname( $plugin ) );

		if (
			null === $item
			|| ! empty( $item['conflict'] )
			|| 'logical-forms-all-access' !== $item['license_group']
			|| $product !== $item['product_id']
			|| '' === $package
			|| $package !== $item['package_id']
			|| $plugin !== $item['plugin']
		) {
			return '';
		}

		return LicenseManager::installation_key();
	}

	/**
	 * Share license and identity checks without accepting browser-owned packages.
	 *
	 * @param string $slug Official add-on.
	 * @param string $mode Fixed operation.
	 * @return true|array|\WP_Error
	 */
	private static function run( string $slug, string $mode ) {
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
			} else {
				$result = ( new HostedInstallation() )->begin( $license->get_license_key(), $package['product_id'], $package['package_id'], Catalog::plugin( $slug ), AddOnsPage::url(), self::receiver() );
			}
		} catch ( \Throwable $failure ) {
			$result = [];
		}

		if ( isset( $result['handoff'] ) ) {
			$attempt = [
				'intent_id' => $result['intent_id'],
				'plugin'    => $product['plugin'],
			];
			set_transient( self::attempt_key(), $attempt, HOUR_IN_SECONDS );
			return $result;
		}

		if ( true === ( $result['installed'] ?? false ) && Catalog::plugin( $slug ) === ( $result['plugin_basename'] ?? null ) ) {
			return true;
		}

		return self::installation_error( $result );
	}

	/**
	 * Allow only SDK identifiers emitted by the installation flows.
	 *
	 * @param mixed $code Candidate SDK error.
	 * @return bool Whether the identifier may be displayed.
	 */
	private static function valid_error_code( $code ): bool {
		$codes = [
			'approval_unavailable',
			'filesystem_credentials_required',
			'insufficient_permissions',
			'installation_cleanup_failed',
			'installation_failed',
			'installation_in_progress',
			'installation_verification_failed',
			'intent_unavailable',
			'invalid_approval_response',
			'invalid_package',
			'invalid_request',
			'invalid_ticket_response',
			'not_entitled',
			'package_download_failed',
			'plugin_already_installed',
			'rate_limited',
			'service_unavailable',
			'temporary_file_unavailable',
		];

		return in_array( $code, $codes, true );
	}

	/**
	 * Accept a bounded machine identifier from the WordPress upgrader.
	 *
	 * @param mixed $code Native error code.
	 * @return bool Whether the identifier may be displayed.
	 */
	private static function valid_native_code( $code ): bool {
		return is_string( $code ) && 1 === preg_match( '/\A[a-zA-Z0-9][a-zA-Z0-9_.-]{0,63}\z/', $code );
	}

	/**
	 * Pair the existing installation guidance with the SDK diagnostic.
	 *
	 * @param array $result            Local SDK failure details.
	 * @param bool  $show_upload_links Offer manual recovery for a confirmed hosted failure.
	 * @return \WP_Error Page or AJAX feedback.
	 */
	private static function installation_error( array $result, bool $show_upload_links = false ): \WP_Error {
		$code     = $result['error_code'] ?? '';
		$native   = $result['wp_error_code'] ?? '';
		$file     = $result['wp_error_file'] ?? '';
		$messages = [
			'invalid_request'                 => __( 'Automatic installation is unavailable for this site or session. You can upload the add-on ZIP from your account.', 'logical-forms' ),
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
		$message  = $messages[ is_string( $code ) ? $code : '' ] ?? __( 'The add-on could not be installed. Reload Add-ons to check its status before trying again.', 'logical-forms' );

		if ( $show_upload_links && 'installation_failed' === $code ) {
			$message = __( 'WordPress could not install the add-on automatically.', 'logical-forms' );
		}

		if ( self::valid_error_code( $code ) ) {
			/* translators: %s: installation error code from the licensing SDK. */
			$message .= ' ' . sprintf( __( 'SDK error code: %s', 'logical-forms' ), $code );

			if ( self::valid_native_code( $native ) ) {
				/* translators: %s: native WordPress upgrader error code. */
				$message .= ' ' . sprintf( __( 'WordPress error code: %s', 'logical-forms' ), $native );

				if ( ( 'copy_failed_pclzip' === $native || 'copy_failed_ziparchive' === $native ) && is_string( $file ) && '' !== $file ) {
					/* translators: %s: relative filename inside the add-on ZIP. */
					$message .= ' ' . sprintf( __( 'File: %s', 'logical-forms' ), $file );
				}
			}
		}

		return new \WP_Error( 'logical_forms_addon_installation', $message, [ 'show_upload_links' => $show_upload_links ] );
	}
}
