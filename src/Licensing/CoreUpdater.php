<?php
/**
 * Free Core beta updates, independent of the paid suite license.
 *
 * @package LogicalForms
 */

namespace LogicalForms\Licensing;

use OddlyLogical\Licensing\PublicPluginUpdater;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register only this build's explicit external-update policy.
 */
final class CoreUpdater {

	/**
	 * Unlicensed native EDD Free Core product.
	 *
	 * @var int
	 */
	public const ITEM_ID = 372559;

	/**
	 * Keep runtime composition idempotent.
	 *
	 * @var bool
	 */
	private static bool $registered = false;

	/**
	 * Register after SDK election, for both admin and cron.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! is_admin() && ! wp_doing_cron() && ( ! defined( 'WP_CLI' ) || ! WP_CLI ) ) {
			return;
		}

		if ( self::$registered ) {
			return;
		}

		self::$registered = true;

		if ( did_action( 'init' ) ) {
			self::register_updater();
		} else {
			add_action( 'init', [ self::class, 'register_updater' ], 5 );
		}
	}

	/**
	 * Require the beta switch and non-directory update header before opting in.
	 *
	 * @return void
	 */
	public static function register_updater(): void {
		if ( ! defined( 'LFORMS_BETA_UPDATES' ) || true !== LFORMS_BETA_UPDATES || ! class_exists( PublicPluginUpdater::class ) ) {
			return;
		}

		$headers = get_file_data( LFORMS_PLUGIN_FILE, [ 'UpdateURI' => 'Update URI' ] );

		if ( 'false' !== $headers['UpdateURI'] ) {
			return;
		}

		$item_id = defined( 'LFORMS_BETA_UPDATE_ITEM_ID' ) ? LFORMS_BETA_UPDATE_ITEM_ID : self::ITEM_ID;
		$store   = defined( 'LFORMS_BETA_UPDATE_STORE_URL' ) ? LFORMS_BETA_UPDATE_STORE_URL : 'https://geomywp.com/';

		if ( ( ! is_int( $item_id ) && ! is_string( $item_id ) ) || ! preg_match( '/\A[1-9][0-9]{0,15}\z/D', (string) $item_id ) || ! is_string( $store ) ) {
			return;
		}

		PublicPluginUpdater::register(
			$store,
			[
				'file'    => LFORMS_PLUGIN_FILE,
				'item_id' => (int) $item_id,
				'version' => LFORMS_VERSION,
				'beta'    => false,
			]
		);
	}
}
