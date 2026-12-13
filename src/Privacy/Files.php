<?php
/**
 * Discoverable receipts for files surviving entry erasure.
 *
 * @package LogicalForms\Privacy
 */

namespace LogicalForms\Privacy;

use LogicalForms\Uploads;
use LogicalForms\Retention\Runner as RetentionRunner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Minimal receipts on verified entry-owned attachments.
// phpcs:disable WordPress.DB.SlowDBQuery -- Fixed indexed receipt key with bounded subject batches and exact ownership.

/**
 * Retry physical cleanup without retaining emails or answers.
 */
final class Files {

	/**
	 * Receipt key removed by native attachment deletion.
	 *
	 * @var string
	 */
	private const META = '_lforms_privacy_subject';

	/**
	 * Minimal file cleanup receipt independent of deleted entry answers.
	 *
	 * @var string
	 */
	private const RETENTION = '_lforms_retention_file';

	/**
	 * Derive a site-scoped, non-bearer subject digest.
	 *
	 * @param string $email Normalized requested address.
	 * @return string Keyed digest.
	 */
	private static function subject( string $email ): string {
		return hash_hmac( 'sha256', 'privacy-file:' . get_current_blog_id() . ':' . $email, wp_salt( 'auth' ) );
	}

	/**
	 * Tag verified current files inside the owning entry transaction.
	 *
	 * @param array  $entry Locked entry.
	 * @param array  $form Current definitions.
	 * @param string $email Requested address.
	 * @return true|\WP_Error Write outcome.
	 */
	public static function prepare( array $entry, array $form, string $email ) {
		return self::prepare_receipts( $entry, $form, [ self::META => self::subject( $email ) ] );
	}

	/**
	 * Preserve retry discovery after unattended entry deletion.
	 *
	 * @param array $entry Locked entry.
	 * @param array $form Current form.
	 * @return true|\WP_Error Preparation result.
	 */
	public static function prepare_retention( array $entry, array $form ) {
		$receipts = [ self::RETENTION => '1' ];
		$policy   = Settings::values( $form );
		$email    = '';

		if ( $policy && 'user' === $policy['subject'] ) {
			$user  = get_userdata( (int) $entry['user_id'] );
			$email = $user ? Requests::email( $user->user_email ) : '';
		} elseif ( $policy && isset( Settings::email_choices( $form )[ $policy['email_field'] ] ) ) {
			$value = $entry['field_values'][ $policy['email_field'] ] ?? '';
			$email = is_string( $value ) ? Requests::email( $value ) : '';
		}

		if ( is_email( $email ) ) {
			$receipts[ self::META ] = self::subject( $email );
		}

		return self::prepare_receipts( $entry, $form, $receipts );
	}

	/**
	 * Write only verified original-file receipts in the owning transaction.
	 *
	 * @param array $entry Locked entry.
	 * @param array $form Current form.
	 * @param array $receipts Fixed server-owned keys/values.
	 * @return true|\WP_Error Preparation result.
	 */
	private static function prepare_receipts( array $entry, array $form, array $receipts ) {
		global $wpdb;

		foreach ( $entry['field_values'] as $field => $value ) {
			if ( 'file_upload' !== ( $form['definition']['fields'][ $field ]['type'] ?? '' ) ) {
				continue;
			}

			foreach ( (array) $value as $id ) {
				if ( ! Uploads::entry_file( (int) $id, $entry['id'], $entry['form_id'] ) ) {
					return Requests::error();
				}

				foreach ( $receipts as $key => $value ) {
					$identity = [
						'post_id'  => (int) $id,
						'meta_key' => $key,
					];

					if ( false === $wpdb->delete( $wpdb->postmeta, $identity ) || false === $wpdb->insert( $wpdb->postmeta, $identity + [ 'meta_value' => $value ] ) ) {
						return Requests::error();
					}
				}
			}
		}

		return true;
	}

	/**
	 * Retry a bounded batch of original files after committed retention deletion.
	 *
	 * @param int $cursor Previous attachment ID for this daily cycle.
	 * @return array|\WP_Error Cursor and checked removed/failed counts.
	 * @internal
	 */
	public static function retain_cleanup( int $cursor ) {
		if ( ! RetentionRunner::authorized() ) {
			return Requests::error();
		}

		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE meta_key=%s AND meta_value=%s AND post_id>%d ORDER BY post_id LIMIT 25', $wpdb->postmeta, self::RETENTION, '1', $cursor ) );

		if ( $wpdb->last_error ) {
			return Requests::error();
		}

		$result = [
			'cursor'        => $cursor,
			'done'          => count( $ids ) < 25,
			'files_removed' => 0,
			'files_pending' => 0,
		];

		foreach ( $ids as $id ) {
			$result['cursor'] = (int) $id;
			$removed          = Uploads::remove( (int) $id, null, 'retention' );

			if ( is_wp_error( $removed ) || get_post( (int) $id ) ) {
				++$result['files_pending'];
			} else {
				++$result['files_removed'];
			}
		}

		return $result;
	}

	/**
	 * Capture attachment identities before new cleanup receipts are written.
	 *
	 * @return int|\WP_Error High-water mark.
	 */
	public static function upper() {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT MAX(ID) FROM %i WHERE post_type='attachment'", $wpdb->posts ) );
		return $wpdb->last_error ? Requests::error() : (int) $id;
	}

	/**
	 * Page failed files, including receipts from earlier requests.
	 *
	 * @param string $email Requested address.
	 * @param int    $cursor Prior attachment ID.
	 * @param int    $upper Attachment high-water mark.
	 * @param bool   $erase Whether to retry deletion.
	 * @return array|\WP_Error Stream result.
	 */
	public static function scan( string $email, int $cursor, int $upper, bool $erase ) {
		if ( ! Requests::allowed( $erase ) || ! is_email( $email ) || $cursor < 0 || $upper < 0 ) {
			return Requests::error();
		}

		global $wpdb;
		$result = Requests::result( $cursor );
		$ids    = $wpdb->get_col( $wpdb->prepare( 'SELECT DISTINCT post_id FROM %i WHERE meta_key=%s AND meta_value=%s AND post_id>%d AND post_id<=%d ORDER BY post_id LIMIT 25', $wpdb->postmeta, self::META, self::subject( $email ), $cursor, $upper ) );

		if ( $wpdb->last_error ) {
			return Requests::error();
		}

		foreach ( $ids as $id ) {
			$result['cursor'] = (int) $id;

			if ( ! $erase ) {
				$result['data'][] = Projection::item(
					'files',
					(string) $id,
					[
						[
							'name'  => __( 'Pending entry file cleanup', 'logical-forms' ),
							'value' => (string) $id,
						],
					]
				);
				continue;
			}

			$removed = Uploads::remove( (int) $id, null, 'privacy' );

			if ( is_wp_error( $removed ) || get_post( (int) $id ) ) {
				$result['items_retained'] = true;
				$result['messages'][]     = __( 'An entry file remains restricted or could not be deleted. Resolve permissions/references and run a new privacy request. Its keyed subject receipt remains available for retry.', 'logical-forms' );
			} else {
				$result['items_removed'] = true;
			}
		}

		$result['done'] = count( $ids ) < 25 || $result['cursor'] >= $upper;
		return $result;
	}
}
