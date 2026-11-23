<?php
/**
 * Register notification triggers and publish confirmed occurrences.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Storage;
use LogicalForms\Loader;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Trusted PHP API for events that queue notifications on saved entries.
 */
final class Events {

	/**
	 * The built-in trigger, published by the submission transaction.
	 */
	public const SUBMISSION = 'submission.accepted';

	/**
	 * Registered custom event labels.
	 *
	 * @var array
	 */
	private static array $labels = [];

	/**
	 * Events whose owner sends sensitive content in the current request only.
	 *
	 * @var array
	 */
	private static array $immediate = [];

	/**
	 * Register a custom event on logical_forms_register_notification_events.
	 *
	 * @param string $event Unique, namespaced event key.
	 * @param string $label Translated label for the notification editor.
	 * @param bool   $immediate Whether the event owner must send synchronously without queuing content.
	 *
	 * @return true|WP_Error Registration result.
	 */
	public static function register( string $event, string $label, bool $immediate = false ) {
		if ( ! self::valid_key( $event ) || self::SUBMISSION === $event || isset( self::$labels[ $event ] ) || '' === trim( $label ) ) {
			return Storage::error( 'logical_forms_event_registration', __( 'Enter a unique notification event key and label.', 'logical-forms' ), 400 );
		}

		self::$labels[ $event ]    = $label;
		self::$immediate[ $event ] = $immediate;
		return true;
	}

	/**
	 * Check the format independently of which add-ons are active.
	 *
	 * @param mixed $event Candidate event key.
	 *
	 * @return bool Whether the key can be saved.
	 */
	public static function valid_key( $event ): bool {
		return is_string( $event ) && strlen( $event ) <= 64 && 1 === preg_match( '/^[a-z][a-z0-9_]*(?:\.[a-z][a-z0-9_]*)+$/D', $event );
	}

	/**
	 * Get the available notification triggers.
	 *
	 * @return array Event keys and translated labels.
	 */
	public static function choices(): array {
		return [ self::SUBMISSION => __( 'Form is submitted', 'logical-forms' ) ] + self::$labels;
	}

	/**
	 * Publish an occurrence for an accepted entry outside any caller transaction.
	 *
	 * @param string $event Registered custom event.
	 * @param int    $form_id Owning form.
	 * @param int    $entry_id Saved entry.
	 * @param string $occurrence Stable ID for the same occurrence on every retry.
	 * @param array  $data Context for merge-tag resolvers and notification filters.
	 *
	 * @return int|WP_Error Number of notification runs recorded, or an error. A replay returns zero.
	 */
	public static function publish( string $event, int $form_id, int $entry_id, string $occurrence, array $data = [] ) {
		if ( ! empty( self::$immediate[ $event ] ) ) {
			return Storage::error( 'logical_forms_event_immediate', __( 'This notification event must be delivered by its owner in the current request.', 'logical-forms' ), 400 );
		}

		$forms    = Loader::forms();
		$registry = Loader::action_types();

		if ( ! isset( self::$labels[ $event ] ) || $form_id < 1 || $entry_id < 1 || '' === trim( $occurrence ) || strlen( $occurrence ) > 255 || ! $forms || ! $registry ) {
			return Storage::error( 'logical_forms_event_arguments', __( 'Choose a registered notification event and supply an occurrence ID for a saved entry.', 'logical-forms' ), 400 );
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;

		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Lock the form before the entry and its runs.
			$locked_form = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $form_id ) );

			if ( $wpdb->last_error || ! $locked_form ) {
				return Storage::error();
			}

			$form = $forms->get_configuration( $form_id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Serialize publishers for this entry.
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d AND form_id=%d FOR UPDATE', Installer::entries_table(), $entry_id, $form_id ), ARRAY_A );

			if ( is_wp_error( $form ) || $wpdb->last_error || ! $row ) {
				return is_wp_error( $form ) ? $form : Storage::error();
			}

			if ( 'accepted' !== $row['status'] || 'trash' === $form['status'] ) {
				return 0;
			}

			$entry = Storage::decode( $row );

			if ( is_wp_error( $entry ) ) {
				return $entry;
			}

			$key = hash( 'sha256', 'event|' . $event . '|' . $occurrence );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Check the occurrence under the entry lock before planning or reserving quota.
			$existing = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id=%d AND trigger_key=%s AND reason='event' LIMIT 1", RunStorage::table(), $entry_id, $key ) );

			if ( $wpdb->last_error ) {
				return Storage::error();
			}

			if ( $existing ) {
				return 0;
			}

			$runs = ( new Planner( $registry ) )->save(
				$entry,
				$form,
				[
					'key'    => $key,
					'reason' => 'event',
					'event'  => $event,
				],
				[
					'origin'     => $entry['origin'],
					'event'      => $event,
					'event_data' => $data,
				]
			);

			if ( is_wp_error( $runs ) ) {
				return $runs;
			}

			$committed = Transaction::commit();

			if ( ! $committed ) {
				return Storage::error();
			}
		} catch ( \Throwable $failure ) {
			return Storage::error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		Planner::committed( $runs );
		return count( $runs );
	}
}
