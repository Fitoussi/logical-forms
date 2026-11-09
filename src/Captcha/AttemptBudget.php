<?php
/**
 * Bound outbound verification calls for a signed browser attempt.
 *
 * @package LogicalForms\Captcha
 */

namespace LogicalForms\Captcha;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Private counters use atomic database writes and bypass the options cache.

/**
 * Store only the signed attempt's hash, expiry and call count.
 *
 * @internal
 */
final class AttemptBudget {

	/**
	 * Private non-autoloaded options, ordered by expiry.
	 */
	private const PREFIX = 'lforms_captcha_attempt_';

	/**
	 * Maximum calls during one signed attempt.
	 */
	private const MAX_CALLS = 5;

	/**
	 * Reserve one call before any provider request.
	 *
	 * The conditional update admits only one caller for the last slot, even
	 * when several PHP workers use the same attempt concurrently.
	 *
	 * @param string $attempt_key Verified browser attempt hash.
	 * @param int    $expires Signed expiration timestamp.
	 *
	 * @return bool|null Reserved slot, false when exhausted, or null on storage failure.
	 */
	public static function reserve( string $attempt_key, int $expires ): ?bool {
		global $wpdb;

		if ( $expires < time() ) {
			return false;
		}

		$name    = self::PREFIX . gmdate( 'YmdHis', $expires ) . '_' . $attempt_key;
		$created = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_name=option_name', $wpdb->options, $name, '0', 'off' ) );

		if ( false === $created ) {
			return null;
		}

		if ( 1 === $created ) {
			self::cleanup();
		}

		$reserved = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET option_value=CAST(option_value AS UNSIGNED)+1 WHERE option_name=%s AND CAST(option_value AS UNSIGNED)<%d', $wpdb->options, $name, self::MAX_CALLS ) );

		if ( false === $reserved ) {
			return null;
		}

		return 1 === $reserved && $expires >= time();
	}

	/**
	 * Reap expired counters with a short grace period for in-flight requests.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		global $wpdb;
		$before = self::PREFIX . gmdate( 'YmdHis', time() - 5 * MINUTE_IN_SECONDS ) . '_';
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s AND option_name<%s ORDER BY option_name LIMIT 100', $wpdb->options, $wpdb->esc_like( self::PREFIX ) . '%', $before ) );
	}
}
