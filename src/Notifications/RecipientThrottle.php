<?php
/**
 * Admission limits for notifications addressed by a submitted field.
 *
 * @package LogicalForms\Notifications
 */

namespace LogicalForms\Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Private counters must participate in the entry transaction without the options cache.

/**
 * Reserve a site-wide address allowance and a per-form allowance together.
 *
 * @internal
 */
final class RecipientThrottle {

	/**
	 * Private, non-autoloaded hourly option names.
	 */
	private const PREFIX = 'lforms_notification_quota_';

	/**
	 * Charge the final To addresses after validation, inside the entry transaction.
	 *
	 * The site row serializes reservations across forms and stays locked until
	 * the entry and its runs commit or roll back.
	 *
	 * @param int   $form_id Accepted form identity.
	 * @param array $addresses Validated To addresses.
	 *
	 * @return string Empty on success or a safe skipped-run reason.
	 */
	public static function reserve( int $form_id, array $addresses ): string {
		global $wpdb;
		$engine = $wpdb->get_var( $wpdb->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $wpdb->options ) );

		if ( 'InnoDB' !== $engine ) {
			return 'notification_rate_unavailable';
		}

		$locked = $wpdb->query( $wpdb->prepare( 'INSERT INTO %i (option_name,option_value,autoload) VALUES (%s,%s,%s) ON DUPLICATE KEY UPDATE option_name=option_name', $wpdb->options, self::PREFIX . 'lock', '', 'off' ) );

		if ( false === $locked ) {
			return 'notification_rate_unavailable';
		}

		$window        = self::PREFIX . gmdate( 'YmdH' ) . '_';
		$form_limit    = defined( 'LFORMS_NOTIFICATION_FORM_HOURLY_LIMIT' ) ? max( 1, (int) LFORMS_NOTIFICATION_FORM_HOURLY_LIMIT ) : 60;
		$address_limit = defined( 'LFORMS_NOTIFICATION_ADDRESS_HOURLY_LIMIT' ) ? max( 1, (int) LFORMS_NOTIFICATION_ADDRESS_HOURLY_LIMIT ) : 3;
		$limits        = [ $window . 'form_' . $form_id => $form_limit ];

		foreach ( $addresses as $address ) {
			$hash                              = hash_hmac( 'sha256', 'notification-recipient:' . get_current_blog_id() . ':' . strtolower( trim( $address ) ), wp_salt( 'nonce' ) );
			$limits[ $window . 'to_' . $hash ] = $address_limit;
		}

		$names = array_keys( $limits );
		$slots = implode( ',', array_fill( 0, count( $names ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Each generated slot has a prepared option name.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM %i WHERE option_name IN ($slots)", $wpdb->options, ...$names ), OBJECT_K );

		if ( $wpdb->last_error ) {
			return 'notification_rate_unavailable';
		}

		foreach ( $rows as $name => $row ) {
			if ( ! ctype_digit( $row->option_value ) ) {
				return 'notification_rate_unavailable';
			}

			if ( (int) $row->option_value >= $limits[ $name ] ) {
				return 'notification_rate_limited';
			}
		}

		$values = implode( ',', array_fill( 0, count( $names ), "(%s,'1','off')" ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Each generated tuple has a prepared option name.
		$saved = $wpdb->query( $wpdb->prepare( "INSERT INTO %i (option_name,option_value,autoload) VALUES $values ON DUPLICATE KEY UPDATE option_value=CAST(option_value AS UNSIGNED)+1", $wpdb->options, ...$names ) );
		return false === $saved ? 'notification_rate_unavailable' : '';
	}

	/**
	 * Remove a bounded batch of old counters through the existing worker.
	 *
	 * Keep the preceding hour available for submissions crossing the boundary.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		global $wpdb;
		$before = self::PREFIX . gmdate( 'YmdH', time() - HOUR_IN_SECONDS ) . '_';
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s AND option_name<%s ORDER BY option_name LIMIT 100', $wpdb->options, $wpdb->esc_like( self::PREFIX ) . '%', $before ) );
	}
}
