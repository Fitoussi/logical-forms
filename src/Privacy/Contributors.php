<?php
/**
 * Accountable privacy contributors without loading inactive add-ons.
 *
 * @package LogicalForms\Privacy
 */

namespace LogicalForms\Privacy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep storage and workflow authority with the owning extension.
 */
final class Contributors {

	/**
	 * Registered owner callbacks and independent journal streams.
	 *
	 * @var array
	 */
	private static array $owners = [];

	/**
	 * Register an owner, with checked entry phases and optional journal paging.
	 *
	 * @param string $owner Stable owner.
	 * @param array  $callbacks Named privacy phases plus retention guard and maintenance.
	 * @throws \InvalidArgumentException When a contributor declaration is invalid.
	 * @return void
	 */
	public static function register( string $owner, array $callbacks ): void {
		$allowed = [ 'prepare', 'finish', 'release', 'scan', 'upper', 'export', 'retention', 'maintain' ];

		if ( ! preg_match( '/^[a-z_]+$/D', $owner ) || array_diff( array_keys( $callbacks ), $allowed ) ) {
			throw new \InvalidArgumentException( 'Invalid privacy contributor.' );
		}

		foreach ( $callbacks as $callback ) {
			if ( ! is_callable( $callback ) ) {
				throw new \InvalidArgumentException( 'Invalid privacy callback.' );
			}
		}

		self::$owners[ $owner ] = $callbacks;
	}

	/**
	 * Read declarations for this initialized request.
	 *
	 * @return array Owner callbacks.
	 */
	public static function all(): array {
		return self::$owners;
	}

	/**
	 * Detect known persisted integrations whose cleanup owner is unavailable.
	 *
	 * @param array|null $entry Optional exact entry; null reports site-wide availability.
	 * @return array Safe incomplete-cleanup messages.
	 */
	public static function unavailable( ?array $entry = null ): array {
		global $wpdb;
		$tables   = [
			'registration' => [ 'lforms_registrations', 'lforms_profile_updates' ],
			'posts'        => [ 'lforms_create_posts' ],
			'help_scout'   => [ 'lforms_helpscout_results' ],
			'webhooks'     => [ 'lforms_webhooks_results' ],
			'mailchimp'    => [ 'lforms_mailchimp_results', 'lforms_mailchimp_reservations' ],
		];
		$messages = [];

		foreach ( $tables as $owner => $suffixes ) {
			if ( isset( self::$owners[ $owner ] ) ) {
				continue;
			}

			foreach ( $suffixes as $suffix ) {
				$table = $wpdb->prefix . $suffix;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Fixed owner manifest, not inactive workflow execution.
				$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );

				if ( $wpdb->last_error ) {
					$messages[] = __( 'Integration storage could not be checked. Manual privacy review is required.', 'logical-forms' );
					continue;
				}

				if ( $exists !== $table ) {
					continue;
				}

				$where = $entry ? $wpdb->prepare( ' WHERE form_id=%d AND entry_id=%d', $entry['form_id'], $entry['id'] ) : '';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed table manifest; both ownership values use %d.
				$found = $wpdb->get_var( $wpdb->prepare( 'SELECT entry_id FROM %i', $table ) . $where . ' LIMIT 1' );

				if ( $found || $wpdb->last_error ) {
					/* translators: %s: Integration storage owner. */
					$messages[] = sprintf( __( 'The %s privacy contributor is unavailable. Its retained data requires review; reactivate the integration to complete cleanup.', 'logical-forms' ), $owner );
					break;
				}
			}
		}

		return array_values( array_unique( $messages ) );
	}
}
