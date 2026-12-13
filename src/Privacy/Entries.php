<?php
/**
 * Subject-scoped saved-entry export and checked permanent erasure.
 *
 * @package LogicalForms\Privacy
 */

namespace LogicalForms\Privacy;

use LogicalForms\Actions\RunStorage;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\Storage;
use LogicalForms\Loader;
use LogicalForms\Uploads;
use LogicalForms\Retention\Runner as RetentionRunner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bounded prepared privacy selection; mutations use the existing writer.

/**
 * Preserve native accounts and destinations independently of entry lifecycle.
 */
final class Entries {

	/**
	 * Capture the entry high-water mark once per privacy request.
	 *
	 * @return int|\WP_Error Last existing identity.
	 */
	public static function upper() {
		global $wpdb;
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Installer::entries_table() ) );
		return $wpdb->last_error ? Requests::error() : (int) $id;
	}

	/**
	 * Read at most 25 email/account candidates; final subject policy is exact.
	 *
	 * @param string $email Normalized address.
	 * @param int    $cursor Prior identity.
	 * @param int    $upper Request high-water mark.
	 * @param bool   $erase Explicit erasure instead of export.
	 * @return array|\WP_Error Checked stream result.
	 */
	public static function scan( string $email, int $cursor, int $upper, bool $erase ) {
		if ( ! Requests::allowed( $erase ) || ! is_email( $email ) || $cursor < 0 || $upper < 0 ) {
			return Requests::error();
		}

		global $wpdb;
		$result  = Requests::result( $cursor );
		$user    = get_user_by( 'email', $email );
		$user_id = $user && Requests::email( $user->user_email ) === $email ? (int) $user->ID : 0;
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT e.* FROM %i e WHERE e.id>%d AND e.id<=%d AND ((e.user_id=%d AND e.user_id>0) OR EXISTS (SELECT 1 FROM %i i WHERE i.entry_id=e.id AND i.value_text=%s)) ORDER BY e.id LIMIT 25',
				Installer::entries_table(),
				$cursor,
				$upper,
				$user_id,
				Installer::index_table(),
				$email
			),
			ARRAY_A
		);

		if ( $wpdb->last_error ) {
			return Requests::error();
		}

		$forms = [];

		foreach ( $rows as $row ) {
			$result['cursor']  = (int) $row['id'];
			$entry             = Storage::decode( $row );
			$form_id           = (int) $row['form_id'];
			$forms[ $form_id ] = $forms[ $form_id ] ?? Loader::forms()->get( $form_id );
			$form              = $forms[ $form_id ];

			if ( is_wp_error( $entry ) || is_wp_error( $form ) ) {
				$result['items_retained'] = true;
				$result['messages'][]     = __( 'Some candidate data could not be identified safely. Review unavailable forms or malformed entries.', 'logical-forms' );
				continue;
			}

			$policy = Settings::values( $form );

			if ( ! $policy && ! empty( $form['definition']['settings']['privacy'] ) ) {
				$result['items_retained'] = true;
				$result['messages'][]     = __( 'A saved privacy policy or subject identifier is unavailable. Review the form before exporting or erasing its candidate records.', 'logical-forms' );
				continue;
			}

			if ( ! self::matches( $entry, $form, $policy, $email, $user_id ) ) {
				continue;
			}

			if ( ! $erase ) {
				if ( $policy['export'] ) {
					$result['data'][] = Projection::entry( $entry, $form, $policy );

					foreach ( Contributors::all() as $owner ) {
						if ( ! isset( $owner['export'] ) ) {
							continue;
						}

						$items = call_user_func( $owner['export'], $entry );

						if ( ! is_array( $items ) ) {
							return Requests::error();
						}

						$result['data'] = array_merge( $result['data'], $items );
					}
				}

				continue;
			}

			$outcome                  = self::erase( $entry, $form, $policy, $email, $user_id );
			$result['items_removed']  = $result['items_removed'] || $outcome['items_removed'];
			$result['items_retained'] = $result['items_retained'] || $outcome['items_retained'];
			$result['messages']       = array_merge( $result['messages'], $outcome['messages'] );
		}

		$result['done'] = count( $rows ) < 25 || $result['cursor'] >= $upper;

		if ( ! $erase && $result['messages'] ) {
			$result['data'][] = Projection::item(
				'review',
				'entries-' . $cursor,
				[
					[
						'name'  => __( 'Manual review', 'logical-forms' ),
						'value' => implode( ' ', array_unique( $result['messages'] ) ),
					],
				]
			);
		}

		return $result;
	}

	/**
	 * Check the declared subject independently of query collation and actors.
	 *
	 * @param array  $entry Canonical entry.
	 * @param array  $form Saved form.
	 * @param array  $policy Saved policy.
	 * @param string $email Requested address.
	 * @param int    $user_id Current-email native account.
	 * @return bool Whether this entry's subject matches.
	 */
	public static function matches( array $entry, array $form, array $policy, string $email, int $user_id ): bool {
		if ( ! $policy ) {
			return false;
		}

		if ( 'user' === $policy['subject'] ) {
			return $user_id > 0 && (int) $entry['user_id'] === $user_id;
		}

		$id    = (int) $policy['email_field'];
		$value = $entry['field_values'][ $id ] ?? null;
		return $id > 0 && isset( Settings::email_choices( $form )[ $id ] ) && is_string( $value ) && Requests::email( $value ) === $email;
	}

	/**
	 * Delete only after live policy and every contributor are rechecked under lock.
	 *
	 * @param array  $entry Candidate entry.
	 * @param array  $form Current form.
	 * @param array  $policy Explicit policy.
	 * @param string $email Requested address.
	 * @param int    $user_id Matched current-email account.
	 * @return array Removed/retained flags and safe messages.
	 */
	private static function erase( array $entry, array $form, array $policy, string $email, int $user_id ): array {
		$result = Requests::result( 0 );

		if ( 'delete' !== $policy['erasure'] ) {
			$result['items_retained'] = true;
			$result['messages'][]     = __( 'Matching entries were retained by their form privacy policy.', 'logical-forms' );
			return $result;
		}

		return self::erase_checked(
			$entry,
			$form,
			static function ( array $locked ) use ( $email, $user_id ) {
				$form   = Loader::forms()->get( $locked['form_id'] );
				$policy = is_wp_error( $form ) ? [] : Settings::values( $form );
				return ! is_wp_error( $form ) && self::matches( $locked, $form, $policy, $email, $user_id ) && 'delete' === $policy['erasure'];
			},
			$email,
			$user_id > 0
		);
	}

	/**
	 * Share checked permanent deletion with the trusted scheduled retention service.
	 *
	 * @param array       $entry Candidate entry.
	 * @param array       $form Candidate form.
	 * @param callable    $guard Live policy guard inside the entry transaction.
	 * @param string|null $email Explicit subject request, or null for scheduled retention.
	 * @param bool        $native_retained Whether a matched native account remains.
	 * @return array Checked removal, retention flags and safe messages.
	 * @internal
	 */
	public static function erase_checked( array $entry, array $form, callable $guard, ?string $email = null, bool $native_retained = false ): array {
		$result                   = Requests::result( 0 );
		$result['cleanup_failed'] = false;

		if ( null === $email ? ! RetentionRunner::authorized() : ! Requests::allowed( true ) ) {
			$result['items_retained'] = true;
			return $result;
		}

		$owners   = Contributors::all();
		$prepared = [];
		$files    = [];

		foreach ( $entry['field_values'] as $field => $value ) {
			if ( 'file_upload' === ( $form['definition']['fields'][ $field ]['type'] ?? '' ) ) {
				$files = array_merge( $files, array_map( 'intval', (array) $value ) );
			}
		}

		try {
			$deleted = Loader::entries()->erase_personal_data(
				$entry['id'],
				$entry['version'],
				static function ( array $locked ) use ( $email, $guard, $owners, &$prepared ) {
					$form = null === $email ? Loader::forms()->get_configuration( $locked['form_id'] ) : Loader::forms()->get( $locked['form_id'] );

					if ( is_wp_error( $form ) || true !== $guard( $locked ) || Contributors::unavailable( $locked ) ) {
						return Requests::error();
					}

					global $wpdb;
					$busy = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id=%d AND status IN ('running','unknown') LIMIT 1 FOR UPDATE", RunStorage::table(), $locked['id'] ) );

					if ( $busy || $wpdb->last_error ) {
						return Requests::error();
					}

					foreach ( $owners as $owner => $callbacks ) {
						if ( isset( $callbacks['prepare'] ) ) {
							$prepared[ $owner ] = call_user_func( $callbacks['prepare'], $locked );

							if ( is_wp_error( $prepared[ $owner ] ) ) {
								return $prepared[ $owner ];
							}
						}
					}

					return null === $email ? Files::prepare_retention( $locked, $form ) : Files::prepare( $locked, $form, $email );
				}
			);

			if ( is_wp_error( $deleted ) ) {
				$result['cleanup_failed'] = 'logical_forms_entry_storage' === $deleted->get_error_code();
				$result['items_retained'] = true;
				$result['messages'][]     = __( 'An entry was retained because its policy, integration, version or account/action operation requires review. Retry after that operation is resolved.', 'logical-forms' );
				return $result;
			}

			$result['items_removed']  = true;
			$result['items_retained'] = $native_retained;
			$result['messages'][]     = __( 'Entry data was removed. This operation does not erase native accounts/profiles, posts, copied media, locations, external messages or backups. Review applicable destinations separately.', 'logical-forms' );

			foreach ( $prepared as $owner => $context ) {
				if ( isset( $owners[ $owner ]['finish'] ) ) {
					$outcome = call_user_func( $owners[ $owner ]['finish'], $entry, $context );

					if ( is_wp_error( $outcome ) ) {
						$result['cleanup_failed'] = true;
						$result['items_retained'] = true;
						$result['messages'][]     = __( 'Integration cleanup is incomplete. Reactivate or repair the integration and retry journal cleanup.', 'logical-forms' );
					} else {
						$result['messages']       = array_merge( $result['messages'], (array) $outcome );
						$result['items_retained'] = $result['items_retained'] || (bool) $outcome;
					}
				}
			}

			foreach ( $files as $file ) {
				if ( get_post( $file ) ) {
					$result['cleanup_failed'] = true;
					$result['items_retained'] = true;
					$result['messages'][]     = __( 'An owned file remains pending verified cleanup. Retry after resolving filesystem permissions or retained references.', 'logical-forms' );
				}
			}
		} finally {
			foreach ( $owners as $callbacks ) {
				if ( isset( $callbacks['release'] ) ) {
					call_user_func( $callbacks['release'] );
				}
			}
		}

		return $result;
	}
}
