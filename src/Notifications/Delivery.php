<?php
/**
 * Site-wide email execution preference, independent of form configuration.
 *
 * @package LogicalForms\Notifications
 */

namespace LogicalForms\Notifications;

use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep sending mode small, versioned and owned by the notification feature.
 */
final class Delivery {

	/**
	 * Store one current native preference without migrating form documents.
	 *
	 * @var string
	 */
	public const OPTION = 'lforms_email_delivery';

	/**
	 * Check a portable sending mode without changing any jobs or settings.
	 *
	 * @param mixed $mode Candidate mode.
	 *
	 * @return bool Whether the native mode is supported.
	 */
	public static function valid_mode( $mode ): bool {
		$modes = [ 'background', 'synchronous' ];
		return in_array( $mode, $modes, true );
	}

	/**
	 * Read the current preference without writing defaults.
	 *
	 * @return array|\WP_Error Mode and held version, or invalid stored data.
	 */
	public static function settings() {
		return self::read_settings( get_option( self::OPTION, null ) );
	}

	/**
	 * Read the mode and version from a stored option snapshot.
	 *
	 * @param mixed $raw Stored option, or null when absent.
	 *
	 * @return array|\WP_Error Mode and version, or invalid stored data.
	 */
	private static function read_settings( $raw ) {
		if ( null === $raw ) {
			return [
				'mode'    => 'background',
				'version' => 1,
			];
		}

		if ( ! is_array( $raw ) || ! is_int( $raw['version'] ?? null ) || $raw['version'] < 1 || ! self::valid_mode( $raw['mode'] ?? null ) ) {
			return Storage::error( 'logical_forms_delivery_settings', __( 'Email sending settings could not be read. Saved settings were retained.', 'logical-forms' ), 500 );
		}

		return [
			'mode'    => $raw['mode'],
			'version' => $raw['version'],
		];
	}

	/**
	 * Resolve the effective sending mode for newly dispatched email runs.
	 *
	 * @return string Background or synchronous; invalid configuration fails to background.
	 */
	public static function mode(): string {
		$settings          = self::settings();
		$mode              = is_wp_error( $settings ) ? 'background' : $settings['mode'];
		$filtered          = apply_filters( 'logical_forms_email_delivery_mode', $mode );
		$allowed_filtereds = [
			'background',
			'synchronous',
		];

		return in_array( $filtered, $allowed_filtereds, true ) ? $filtered : $mode;
	}

	/**
	 * Save an explicitly authorized choice using a held version and atomic CAS.
	 *
	 * @param string $mode Requested native mode.
	 * @param int    $version Held settings version.
	 *
	 * @return array|\WP_Error Committed settings or safe failure.
	 */
	public static function update( string $mode, int $version ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot change email sending settings.', 'logical-forms' ), 403 );
		}

		$raw     = get_option( self::OPTION, null );
		$current = self::read_settings( $raw );

		if ( is_wp_error( $current ) ) {
			return $current;
		}

		if ( ! self::valid_mode( $mode ) || $version !== $current['version'] ) {
			return Storage::error( 'logical_forms_delivery_conflict', __( 'Email sending settings changed or are invalid. Reload before saving.', 'logical-forms' ), 409 );
		}

		if ( $mode === $current['mode'] ) {
			return $current;
		}

		$next = [
			'mode'    => $mode,
			'version' => $version + 1,
		];

		if ( null === $raw ) {
			$written = add_option( self::OPTION, $next, '', false );
		} else {
			global $wpdb;
			$stored = array_replace( $raw, $next );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Atomic held-version write on this feature-owned option.
			$written = 1 === $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=%s WHERE option_name=%s AND BINARY option_value=%s', $wpdb->options, maybe_serialize( $stored ), self::OPTION, maybe_serialize( $raw ) ) );
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
		}

		if ( ! $written ) {
			return Storage::error( 'logical_forms_delivery_conflict', __( 'Email sending settings could not be saved. Reload before retrying.', 'logical-forms' ), 409 );
		}

		try {
			do_action( 'logical_forms_email_delivery_updated', $next, $current );
		} catch ( \Throwable $failure ) {
			// The preference already committed; never report the save as failed.
			return $next;
		}
		return $next;
	}
}
