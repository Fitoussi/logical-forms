<?php
/**
 * Daily, bounded and resumable retention maintenance.
 *
 * @package LogicalForms\Retention
 */

namespace LogicalForms\Retention;

use LogicalForms\Database\AdvisoryLock;
use LogicalForms\Database\Installer;
use LogicalForms\Entries\Storage;
use LogicalForms\Loader;
use LogicalForms\Privacy\Contributors;
use LogicalForms\Privacy\Files;
use LogicalForms\Privacy\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Prepared bounded cursor reads.

/**
 * Keep automatic retention separate from subject-authorized privacy requests.
 */
final class Runner {

	/**
	 * Connect only named cron and form-cleanup adapters.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', [ self::class, 'schedule' ], 30 );
		add_action( 'logical_forms_retention_daily', [ self::class, 'tick' ] );
		add_action( 'logical_forms_retention_wake', [ self::class, 'tick' ] );
		add_action( 'logical_forms_form_deleted', [ self::class, 'form_deleted' ] );
	}

	/**
	 * Start one daily schedule without running maintenance during settings Save.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'logical_forms_retention_daily' ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'logical_forms_retention_daily' );
		}
	}

	/**
	 * Remove only this feature's schedules when Core is deactivated.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( 'logical_forms_retention_daily' );
		wp_clear_scheduled_hook( 'logical_forms_retention_wake' );
	}

	/**
	 * Allow native cron or explicit administrator CLI maintenance, never a web query.
	 *
	 * @return bool Trusted execution context.
	 */
	public static function authorized(): bool {
		return wp_doing_cron() || ( defined( 'WP_CLI' ) && WP_CLI && current_user_can( 'manage_options' ) );
	}

	/**
	 * Run one bounded maintenance page under a site-specific advisory lock.
	 *
	 * @return array|\WP_Error Current non-personal progress.
	 */
	public static function tick() {
		if ( ! self::authorized() ) {
			return new \WP_Error( 'logical_forms_retention_forbidden', __( 'Retention requires WordPress cron or an authorized CLI administrator.', 'logical-forms' ) );
		}

		global $wpdb;
		$name     = 'lforms-retention:' . substr( hash( 'sha256', $wpdb->prefix . ':' . get_current_blog_id() ), 0, 40 );
		$basename = '.logical-forms-retention-' . hash( 'sha256', $name ) . '.lock';
		$lock     = AdvisoryLock::acquire_independent( $name, 'lforms-retention', 0, $basename );

		if ( '' === $lock ) {
			return new \WP_Error( 'logical_forms_retention_busy', __( 'Another retention batch is already running.', 'logical-forms' ) );
		}

		try {
			$state = self::batch();
			delete_option( 'lforms_retention_error' );
			$more = ! $state['done'];

			foreach ( Contributors::all() as $callbacks ) {
				if ( isset( $callbacks['maintain'] ) ) {
					$more = true !== call_user_func( $callbacks['maintain'] ) || $more;
				}
			}

			if ( $more && ! wp_next_scheduled( 'logical_forms_retention_wake' ) ) {
				wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'logical_forms_retention_wake' );
			}

			return $state;
		} catch ( \Throwable $failure ) {
			update_option( 'lforms_retention_error', [ 'at' => time() ], false );
			return new \WP_Error( 'logical_forms_retention_failed', __( 'Retention was interrupted. The next scheduled run will recheck unfinished work.', 'logical-forms' ) );
		} finally {
			try {
				Entries::release();
			} finally {
				AdvisoryLock::release( $lock );
			}
		}
	}

	/**
	 * Advance at most 25 entry candidates and ten form definitions per batch.
	 *
	 * @throws \RuntimeException When storage or progress cannot be verified.
	 * @return array Numeric progress only.
	 */
	private static function batch(): array {
		global $wpdb;
		$now     = time();
		$started = microtime( true );
		$state   = get_option( 'lforms_retention_progress', [] );

		if ( ! $state || ( ! empty( $state['done'] ) && $state['next'] <= $now ) ) {
			$upper = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', Installer::table() ) );

			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Retention form storage unavailable.' );
			}

			$state = [
				'now'         => $now,
				'next'        => $now + DAY_IN_SECONDS,
				'form'        => 0,
				'upper'       => (int) $upper,
				'active'      => 0,
				'cursor'      => 0,
				'file_cursor' => 0,
				'done'        => false,
			];
		}

		if ( ! empty( $state['done'] ) ) {
			return $state;
		}

		$remaining = 25;
		$forms     = 0;

		while ( $remaining > 0 && $forms < 10 && microtime( true ) - $started < 8 ) {
			if ( ! $state['active'] ) {
				$id = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id>%d AND id<=%d AND status<>'trash' ORDER BY id LIMIT 1", Installer::table(), $state['form'], $state['upper'] ) );

				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Retention form candidates unavailable.' );
				}

				if ( ! $id ) {
					break;
				}

				$state['active'] = (int) $id;
				$upper           = $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id=%d', Installer::entries_table(), $state['active'] ) );

				if ( $wpdb->last_error ) {
					throw new \RuntimeException( 'Retention entry boundary unavailable.' );
				}

				$state['entry_upper'] = (int) $upper;
				$state['cursor']      = 0;
				$state['counts']      = [
					'processed' => 0,
					'removed'   => 0,
					'trashed'   => 0,
					'deferred'  => 0,
					'failed'    => 0,
				];
			}

			++$forms;
			$form   = Loader::forms()->get_configuration( $state['active'] );
			$policy = is_wp_error( $form ) ? [] : Settings::values( $form );

			if ( ! $policy || 'keep' === $policy['retention'] || 'trash' === $form['status'] ) {
				if ( $policy && 'keep' === $policy['retention'] ) {
					$state['form']   = $state['active'];
					$state['active'] = 0;
				} else {
					self::finish_form( $state, ! $policy );
				}

				continue;
			}

			$binding = $policy['retention'] . ':' . $policy['retention_days'];

			if ( isset( $state['binding'] ) && $state['binding'] !== $binding ) {
				$state['cursor'] = 0;
			}

			$state['binding'] = $binding;
			$extra            = 'trash' === $policy['retention'] ? " AND status<>'trash' AND retention_trashed=0" : '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Optional clause is a fixed literal; identity/cursors/cutoff/limit are prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d AND id>%d AND id<=%d AND created_at<%s', Installer::entries_table(), $state['active'], $state['cursor'], $state['entry_upper'], gmdate( 'Y-m-d H:i:s', $state['now'] - $policy['retention_days'] * DAY_IN_SECONDS ) ) . $extra . $wpdb->prepare( ' ORDER BY id LIMIT %d', $remaining ), ARRAY_A );

			if ( $wpdb->last_error ) {
				throw new \RuntimeException( 'Retention entry candidates unavailable.' );
			}

			$complete = count( $rows ) < $remaining;

			foreach ( $rows as $row ) {
				$entry           = Storage::decode( $row );
				$outcome         = is_wp_error( $entry ) ? [ 'failed' => 1 ] : Entries::apply( $entry, $form, $policy, $state['now'] );
				$state['cursor'] = (int) $row['id'];
				++$state['counts']['processed'];
				--$remaining;

				foreach ( $outcome as $key => $count ) {
					$state['counts'][ $key ] += $count;
				}

				if ( microtime( true ) - $started >= 8 ) {
					$complete = false;
					break;
				}
			}

			update_option(
				'lforms_retention_form_' . $state['active'],
				[
					'at'   => $now,
					'done' => $complete,
				] + $state['counts'],
				false
			);

			if ( $complete ) {
				self::finish_form( $state );
			}
		}

		if (
			! $state['active']
			&& ( $state['form'] >= $state['upper'] || ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE id>%d AND id<=%d AND status<>'trash' LIMIT 1", Installer::table(), $state['form'], $state['upper'] ) ) )
		) {
			$files = Files::retain_cleanup( $state['file_cursor'] );

			if ( is_wp_error( $files ) ) {
				throw new \RuntimeException( 'Retention file receipt storage unavailable.' );
			}

			$state['file_cursor'] = $files['cursor'];
			$state['done']        = $files['done'];
			update_option( 'lforms_retention_files', [ 'at' => $now ] + $files, false );
		}

		if ( false === update_option( 'lforms_retention_progress', $state, false ) && get_option( 'lforms_retention_progress' ) !== $state ) {
			throw new \RuntimeException( 'Retention progress could not be recorded.' );
		}

		return $state;
	}

	/**
	 * Finish or skip the current form without retaining entry identities in reports.
	 *
	 * @param array $state Owned progress.
	 * @param bool  $failed Whether configuration was unavailable.
	 * @return void
	 */
	private static function finish_form( array &$state, bool $failed = false ): void {
		if ( $failed ) {
			++$state['counts']['failed'];
		}

		update_option(
			'lforms_retention_form_' . $state['active'],
			[
				'at'   => time(),
				'done' => true,
			] + $state['counts'],
			false
		);
		$state['form']   = $state['active'];
		$state['active'] = 0;
		unset( $state['binding'] );
	}

	/**
	 * Render a compact non-personal cleanup receipt using the current timezone.
	 *
	 * @param array $status Last stored numeric receipt.
	 * @return void
	 */
	public static function render_status( array $status ): void {
		if ( ! $status ) {
			echo '<p>' . esc_html__( 'Cleanup has not run yet. Scheduled cleanup uses the saved policy; previewing never enables it.', 'logical-forms' ) . '</p>';
			return;
		}

		/* translators: 1: time, 2: processed, 3: deleted, 4: trashed, 5: deferred, 6: failures. */
		echo '<p>' . esc_html( sprintf( __( 'Last cleanup: %1$s. Checked: %2$d; deleted: %3$d; trashed: %4$d; deferred: %5$d; failures: %6$d.', 'logical-forms' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $status['at'] ), $status['processed'], $status['removed'], $status['trashed'], $status['deferred'], $status['failed'] ) ) . '</p>';
		echo '<p>' . esc_html__( 'Deferred entries are rechecked next daily cycle. Review pending accounts, unresolved action results or unavailable integrations. Failed original files remain queued for checked cleanup.', 'logical-forms' ) . '</p>';
	}

	/**
	 * Remove only a deleted form's retention status receipt.
	 *
	 * @param array $form Deleted form.
	 * @return void
	 */
	public static function form_deleted( array $form ): void {
		delete_option( 'lforms_retention_form_' . $form['id'] );
	}
}
