<?php
/**
 * Protected storage for internal entry notes.
 *
 * @package LogicalForms\Entries
 */

namespace LogicalForms\Entries;

use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Owned note storage is read fresh and locked for writes.

/**
 * Store bounded private notes independently of submitted values.
 */
final class Notes {

	/**
	 * Maximum notes attached to one entry.
	 *
	 * @var int
	 */
	public const LIMIT = 100;

	/**
	 * Maximum Unicode characters per note.
	 *
	 * @var int
	 */
	public const MAX_LENGTH = 2000;

	/**
	 * Read notes in creation order for an authorized entry.
	 *
	 * @param int $entry_id Entry identity.
	 *
	 * @return array|\WP_Error Notes or protected read failure.
	 */
	public static function for_entry( int $entry_id ) {
		$ready = self::ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,user_id,body,created_at FROM %i WHERE entry_id=%d ORDER BY id LIMIT %d', Installer::notes_table(), $entry_id, self::LIMIT ), ARRAY_A );
		return $wpdb->last_error ? Storage::error() : $rows;
	}

	/**
	 * Append a plain-text note authored by the current administrator.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $form_id Expected owning form.
	 * @param string $body Unslashed note text.
	 * @param string $request_key Stable identity of this Add note submission.
	 *
	 * @return true|\WP_Error Result.
	 */
	public static function add( int $entry_id, int $form_id, string $body, string $request_key ) {
		$submitted_body = trim( str_replace( [ "\r\n", "\r" ], "\n", $body ) );

		if (
			strlen( $submitted_body ) > 4 * self::MAX_LENGTH
			|| ! preg_match( '//u', $submitted_body )
			|| preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $submitted_body )
			|| ! preg_match( '/\A[a-f0-9]{32}\z/', $request_key )
		) {
			return Storage::error( 'logical_forms_note_invalid', __( 'Enter a note of 1 to 2,000 characters.', 'logical-forms' ), 400 );
		}

		$body = sanitize_textarea_field( $submitted_body );

		return self::write(
			$entry_id,
			$form_id,
			static function () use ( $entry_id, $form_id, $body, $submitted_body, $request_key ) {
				global $wpdb;
				$table = Installer::notes_table();
				$prior = $wpdb->get_var( $wpdb->prepare( 'SELECT body FROM %i WHERE entry_id=%d AND request_key=%s', $table, $entry_id, $request_key ) );

				if ( $wpdb->last_error ) {
					return Storage::error();
				}

				if ( null !== $prior ) {
					// An exact retry must not rewrite an existing note or change its outcome.
					return $prior === $submitted_body || $prior === $body ? true : Storage::error( 'logical_forms_note_conflict', __( 'This note was already submitted. Reload the entry and try again.', 'logical-forms' ), 409 );
				}

				if (
					! is_string( $body )
					|| strlen( $body ) > 4 * self::MAX_LENGTH
					|| ! preg_match( '/\A.{1,' . self::MAX_LENGTH . '}\z/us', $body )
					|| preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $body )
				) {
					return Storage::error( 'logical_forms_note_invalid', __( 'Enter a note of 1 to 2,000 characters.', 'logical-forms' ), 400 );
				}

				$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', $table, $entry_id ) );

				if ( $wpdb->last_error ) {
					return Storage::error();
				}

				if ( (int) $count >= self::LIMIT ) {
					return Storage::error( 'logical_forms_note_limit', __( 'This entry already has 100 notes. Delete a note before adding another.', 'logical-forms' ), 409 );
				}

				$note = [
					'entry_id'    => $entry_id,
					'form_id'     => $form_id,
					'user_id'     => get_current_user_id(),
					'body'        => $body,
					'request_key' => $request_key,
					'created_at'  => current_time( 'mysql', true ),
				];
				return 1 === $wpdb->insert( $table, $note ) ? true : Storage::error();
			}
		);
	}

	/**
	 * Remove only the specified note on the verified entry.
	 *
	 * @param int $entry_id Entry identity.
	 * @param int $form_id Expected owning form.
	 * @param int $note_id Note identity.
	 *
	 * @return true|\WP_Error Result.
	 */
	public static function delete( int $entry_id, int $form_id, int $note_id ) {
		return self::write(
			$entry_id,
			$form_id,
			static function () use ( $entry_id, $note_id ) {
				global $wpdb;
				$identity = [
					'id'       => $note_id,
					'entry_id' => $entry_id,
				];
				$deleted  = $wpdb->delete( Installer::notes_table(), $identity );

				return false === $deleted ? Storage::error() : true;
			}
		);
	}

	/**
	 * Use the same form-then-entry lock order as entry and form deletion.
	 *
	 * @param int      $entry_id Entry identity.
	 * @param int      $form_id Expected owning form.
	 * @param callable $operation Note write under both locks.
	 *
	 * @return true|\WP_Error Mutation result.
	 */
	private static function write( int $entry_id, int $form_id, callable $operation ) {
		$ready = self::ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;

		try {
			$form = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $form_id ) );

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			$entry = $form ? $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d AND form_id=%d FOR UPDATE', Installer::entries_table(), $entry_id, $form_id ) ) : null;

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			if ( ! $entry ) {
				return Storage::error( 'logical_forms_note_entry_missing', __( 'The entry could not be found.', 'logical-forms' ), 404 );
			}

			$result = $operation();

			if ( is_wp_error( $result ) ) {
				return $result;
			}

			$committed = Transaction::commit();
			return $committed ? true : Storage::error();
		} catch ( \Throwable $error ) {
			return Storage::error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}
	}

	/**
	 * Require the same permission and storage version as the entry service.
	 *
	 * @return true|\WP_Error Access result.
	 */
	private static function ready() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot manage entry notes.', 'logical-forms' ), 403 );
		}

		return Installer::VERSION === get_option( 'lforms_db_version' ) ? true : Storage::error();
	}
}
