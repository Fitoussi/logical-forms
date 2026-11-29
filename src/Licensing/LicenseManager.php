<?php
/**
 * Configure the single Logical Forms suite license.
 *
 * @package LogicalForms\Licensing
 */

namespace LogicalForms\Licensing;

use LogicalForms\AddOns\Inventory;
use LogicalForms\AddOns\StoreCatalog;
use OddlyLogical\Licensing\PluginUpdater;
use OddlyLogical\Licensing\Compatibility\WPGeo\LicenseManagerBase;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep suite credentials separate from form settings and other products.
 */
final class LicenseManager extends LicenseManagerBase {

	/**
	 * Native EDD master product for every Logical Forms pass plan.
	 *
	 * @var int
	 */
	public const ITEM_ID = 372558;

	/**
	 * Configure native SDK operations without registering an updater for Free.
	 *
	 * @param string $license_key Explicit key for an SDK operation.
	 */
	public function __construct( $license_key = '' ) {
		$args = [
			'prefix'                 => 'lforms',
			'catalog_id'             => 'logical-forms-all-access',
			'license_meta'           => 'lforms_license',
			'network_license_option' => 'lforms_network_update_license',
			'item_id'                => defined( 'LFORMS_LICENSE_ITEM_ID' ) ? absint( LFORMS_LICENSE_ITEM_ID ) : self::ITEM_ID,
			'item_name'              => 'Logical Forms All Access Pass',
			'version'                => LFORMS_VERSION,
			'full_path'              => LFORMS_PLUGIN_FILE,
			'store_url'              => 'https://geomywp.com',
			'account_url'            => 'https://geomywp.com/your-account/',
			'support_url'            => 'https://logicalforms.io/support/',
			'settings_url'           => 'admin.php?page=logical-forms-addons#logical-forms-license',
			'enable_updater'         => false,
			'enable_action_links'    => false,
		];
		parent::__construct( $license_key, $args );
	}

	/**
	 * Require the exact approved store product before any remote operation.
	 *
	 * @return bool Whether a suite product has been configured.
	 */
	public function configured(): bool {
		return 0 < (int) $this->get_config( 'item_id', 0 );
	}

	/**
	 * Register installed companions with the one saved suite key.
	 *
	 * Read installed headers so inactive companions receive updates too. Keep
	 * activation/check operations on the master pass; each updater identifies its
	 * own Download. The store remains responsible for download authorization.
	 *
	 * @return void
	 */
	public function register_addon_updaters(): void {
		if ( ! $this->configured() ) {
			return;
		}

		$context = $this->get_update_license_context();
		$store   = $this->get_store_url();

		if ( [] === $context || null === $store ) {
			return;
		}

		StoreCatalog::read();

		foreach ( Inventory::all() as $addon ) {
			if ( 0 === $addon['item_id'] || 'logical-forms-all-access' !== $addon['license_group'] || ( ! empty( $addon['conflict'] ) && empty( $addon['registered'] ) ) ) {
				continue;
			}

			$file = WP_PLUGIN_DIR . '/' . $addon['plugin'];

			if ( ! is_readable( $file ) ) {
				continue;
			}

			$headers = get_file_data( $file, [ 'Version' => 'Version' ] );

			if ( '' === $headers['Version'] ) {
				continue;
			}

			PluginUpdater::register(
				$store,
				[
					'file'    => $file,
					'version' => $headers['Version'],
					'license' => $context['key'],
					'url'     => rawurlencode( $context['url'] ),
					'item_id' => $addon['item_id'],
					'author'  => 'Oddly Logical',
					'beta'    => false,
				]
			);
		}
	}

	/**
	 * Describe cached suite state without authorizing downloads or making requests.
	 *
	 * @return string Public presentation status only, without credentials.
	 */
	public function catalog_status(): string {
		if ( ! $this->configured() ) {
			return 'unconfigured';
		}

		$data = $this->get_license_data();

		if ( ! is_array( $data ) || ! is_string( $data['key'] ?? null ) || '' === trim( $data['key'] ) ) {
			return 'inactive';
		}

		if ( ! is_numeric( $data['item_id'] ?? null ) || (int) $data['item_id'] !== (int) $this->get_config( 'item_id', 0 ) ) {
			return 'invalid';
		}

		if ( 'expired' === ( $data['status'] ?? '' ) || 'expired' === ( $data['error'] ?? '' ) ) {
			return 'expired';
		}

		if ( 'valid' !== ( $data['status'] ?? '' ) ) {
			return 'invalid';
		}

		$expires = $data['expires'] ?? '';

		if ( ! is_string( $expires ) ) {
			return 'invalid';
		}

		if ( '' !== $expires && 'lifetime' !== $expires ) {
			$timestamp = strtotime( $expires );

			if ( false === $timestamp || $timestamp <= time() ) {
				return 'expired';
			}
		}

		return 'valid';
	}

	/**
	 * Retain SDK endpoint policy; never send a key with a missing product ID.
	 *
	 * @param mixed $endpoints Optional SDK endpoint profile.
	 * @return string|null Verified origin, or null before store setup.
	 */
	protected function get_store_url( $endpoints = null ) {
		if ( ! $this->configured() ) {
			return null;
		}

		if ( 0 === func_num_args() ) {
			return parent::get_store_url();
		}

		return parent::get_store_url( $endpoints );
	}

	/**
	 * Avoid periodic requests and timers until a product and key are present.
	 *
	 * @return void
	 */
	public function verify_license_periodically() {
		if ( ! $this->configured() || '' === $this->get_license_key() ) {
			return;
		}

		parent::verify_license_periodically();
	}

	/**
	 * Describe suite licensing without gating existing forms or add-on features.
	 *
	 * @return array SDK operation messages.
	 */
	public function get_messages() {
		$messages               = parent::get_messages();
		$messages['active']     = __( 'Your Logical Forms license is active for this site.', 'logical-forms' );
		$messages['key_prompt'] = __( 'Enter your Logical Forms license key for add-on downloads, updates and support.', 'logical-forms' );
		// translators: %1$s expiration date, %2$s opening account link, %3$s closing link.
		$messages['expired']       = __( 'Your license expired on %1$s. %2$sRenew your license%3$s for add-on downloads, updates and support. Your forms and installed add-ons remain available.', 'logical-forms' );
		$messages['error_generic'] = $this->configured()
			? __( 'The license server could not be reached. Please try again. Your forms and installed add-ons remain available.', 'logical-forms' )
			: __( 'License activation is not available yet. Your forms and installed add-ons remain available.', 'logical-forms' );
		return $messages;
	}
}
