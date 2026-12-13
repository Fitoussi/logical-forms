<?php
/**
 * Unattended entry retention with live workflow and policy guards.
 *
 * @package LogicalForms\Retention
 */

namespace LogicalForms\Retention;

use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;
use LogicalForms\Privacy\Contributors;
use LogicalForms\Privacy\Entries as PrivacyEntries;
use LogicalForms\Privacy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Fixed prepared candidate reads and transaction-owned marker writes.

/**
 * Reuse the normal entry writer without a public deletion endpoint or actor switch.
 */
final class Entries {

	/**
	 * Apply one expected policy to one versioned candidate.
	 *
	 * @param array $entry Canonical candidate.
	 * @param array $form Saved form.
	 * @param array $policy Validated candidate policy.
	 * @param int   $now Fixed current cycle time.
	 * @return array Removed/trashed/deferred/failed counts.
	 * @internal
	 */
	public static function apply( array $entry, array $form, array $policy, int $now ): array {
		$result = [
			'removed'  => 0,
			'trashed'  => 0,
			'deferred' => 0,
			'failed'   => 0,
		];

		if ( ! Runner::authorized() ) {
			$result['failed'] = 1;
			return $result;
		}

		$guard = static function ( array $locked ) use ( $policy, $now ) {
			return self::guard( $locked, $policy, $now );
		};

		if ( 'delete' === $policy['retention'] ) {
			$outcome            = PrivacyEntries::erase_checked( $entry, $form, $guard );
			$result['removed']  = (int) $outcome['items_removed'];
			$result['deferred'] = (int) ! $outcome['items_removed'];
			$result['failed']   = (int) $outcome['cleanup_failed'];
			return $result;
		}

		try {
			$saved              = Loader::entries()->trash_for_retention( $entry['id'], $entry['version'], $guard );
			$result['trashed']  = (int) ! is_wp_error( $saved );
			$result['deferred'] = (int) is_wp_error( $saved );
			$result['failed']   = (int) ( is_wp_error( $saved ) && 'logical_forms_entry_storage' === $saved->get_error_code() );
		} finally {
			self::release();
		}

		return $result;
	}

	/**
	 * Recheck policy and unfinished work inside the form/entry transaction.
	 *
	 * @param array $entry Locked entry.
	 * @param array $expected Candidate policy.
	 * @param int   $now Cycle time.
	 * @return true|\WP_Error Guard outcome.
	 */
	private static function guard( array $entry, array $expected, int $now ) {
		$form   = Loader::forms()->get_configuration( $entry['form_id'] );
		$policy = is_wp_error( $form ) ? [] : Settings::values( $form );

		if (
			! $policy
			|| 'trash' === $form['status']
			|| 'keep' === $policy['retention']
			|| $policy['retention'] !== $expected['retention']
			|| $policy['retention_days'] !== $expected['retention_days']
			|| $entry['created_at'] >= gmdate( 'Y-m-d H:i:s', $now - $policy['retention_days'] * DAY_IN_SECONDS )
		) {
			return self::deferred();
		}

		// Permanent deletion checks inactive owners in erase_checked() before preparing any cleanup.
		if ( 'trash' === $policy['retention'] && Contributors::unavailable( $entry ) ) {
			return self::deferred();
		}

		global $wpdb;
		$busy = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id=%d AND status NOT IN ('sent','skipped','canceled','expired') LIMIT 1 FOR UPDATE", RunStorage::table(), $entry['id'] ) );

		if ( $busy || $wpdb->last_error ) {
			return self::deferred();
		}

		foreach ( Contributors::all() as $callbacks ) {
			if ( isset( $callbacks['retention'] ) && true !== call_user_func( $callbacks['retention'], $entry ) ) {
				return self::deferred();
			}
		}

		if ( 'trash' === $policy['retention'] ) {
			if (
				'trash' === $entry['status']
				|| 1 !== $wpdb->query( $wpdb->prepare( 'UPDATE %i SET retention_trashed=1 WHERE id=%d AND retention_trashed=0', Installer::entries_table(), $entry['id'] ) )
			) {
				return self::deferred();
			}
		}

		return true;
	}

	/**
	 * Release operation-owned extension locks after every result.
	 *
	 * @return void
	 */
	public static function release(): void {
		foreach ( Contributors::all() as $callbacks ) {
			if ( isset( $callbacks['release'] ) ) {
				call_user_func( $callbacks['release'] );
			}
		}
	}

	/**
	 * Return a neutral, non-personal deferred-operation result.
	 *
	 * @return \WP_Error Deferred result.
	 */
	private static function deferred(): \WP_Error {
		return new \WP_Error( 'logical_forms_retention_deferred', __( 'Retention was deferred because the entry, policy or linked workflow needs review.', 'logical-forms' ) );
	}
}
