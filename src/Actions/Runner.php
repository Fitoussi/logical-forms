<?php
/**
 * Shared immediate, synchronous and cron execution with fenced claims and honest outcomes.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Captcha\AttemptBudget;
use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Storage;
use LogicalForms\Forms\Definition;
use LogicalForms\Notifications\RecipientThrottle;
use LogicalForms\Loader;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Private worker claims, leases and owner locks.

/**
 * Execute claimed tasks outside database locks; never automatically replay effects.
 *
 * @internal
 */
final class Runner {

	/**
	 * Reuse one immediate-request coordinator per runner.
	 *
	 * @var BackgroundRequest
	 */
	private BackgroundRequest $background;

	/**
	 * Shared provider catalog.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Receive registered task implementations.
	 *
	 * @param Registry $registry Shared provider catalog.
	 */
	public function __construct( Registry $registry ) {
		$this->registry   = $registry;
		$this->background = new BackgroundRequest( $this );
	}

	/**
	 * Share the dispatch coordinator with the worker's HTTP adapter.
	 *
	 * @return BackgroundRequest Internal ticket and dispatch service.
	 */
	public function background(): BackgroundRequest {
		return $this->background;
	}

	/**
	 * Register standard WordPress cron and its recurring due-run fallback.
	 *
	 * @return void
	 */
	public function register(): void {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Approved minute fallback with bounded claims.
		add_filter( 'cron_schedules', [ $this, 'cron_schedules' ] );
		add_action(
			'logical_forms_action_tick',
			[
				$this,
				'drain',
			]
		);
		add_action(
			'logical_forms_action_wake',
			[
				$this,
				'drain',
			]
		);
		add_action(
			'init',
			[
				self::class,
				'schedule',
			],
			30
		);

		if ( did_action( 'init' ) ) {
			self::schedule();
		}
	}

	/**
	 * Add the existing minute fallback without changing other cron intervals.
	 *
	 * @param array $schedules Registered WordPress intervals.
	 *
	 * @return array Intervals including the Logical Forms worker fallback.
	 */
	public function cron_schedules( $schedules ) {
		// phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Approved minute fallback with bounded claims.
		$schedules['logical_forms_minute'] = [
			'interval' => MINUTE_IN_SECONDS,
			'display'  => __( 'Logical Forms pending actions', 'logical-forms' ),
		];
		return $schedules;
	}

	/**
	 * Keep a recurring fallback even when an early wake request is lost.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( 'logical_forms_action_tick' ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, 'logical_forms_minute', 'logical_forms_action_tick' );
		}
	}

	/**
	 * Remove only owned cron hooks when the plugin is deactivated.
	 *
	 * @return void
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( 'logical_forms_action_tick' );
		wp_clear_scheduled_hook( 'logical_forms_action_wake' );
	}

	/**
	 * Preserve cron recovery and immediately dispatch only newly committed work.
	 *
	 * @param array $runs Just-committed internal run records.
	 *
	 * @return void
	 */
	public static function wake( array $runs = [] ): void {
		if ( ! wp_next_scheduled( 'logical_forms_action_wake' ) ) {
			wp_schedule_single_event( time() + 1, 'logical_forms_action_wake' );
		}

		try {
			$runner = Loader::runner();

			if ( null !== $runner ) {
				$runner->dispatch( $runs );
			}
		} catch ( \Throwable $failure ) {
			// The entry/intents already committed. Leave queued work for recovery.
			set_transient( 'lforms_worker_dispatch_error', 'dispatch_exception', 10 * MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Send selected email runs inline, leaving other task types asynchronous.
	 *
	 * @param array $runs Newly committed or explicitly retried records only.
	 *
	 * @return void
	 */
	public function dispatch( array $runs ): void {
		$background = [];
		$mode       = Delivery::mode();

		foreach ( $runs as $run ) {
			if ( 'queued' !== ( $run['status'] ?? null ) ) {
				continue;
			}

			if ( 'email' === $run['type'] && 'synchronous' === $mode ) {
				$this->run( $run['id'] );
			} else {
				$background[] = $run['id'];
			}
		}

		$this->background->queue( $background );
	}

	/**
	 * Cron recovery discovers due work and starts the same bounded worker chain.
	 *
	 * @return array Safe processed count, never payloads.
	 */
	public function drain(): array {
		global $wpdb;

		if ( Installer::VERSION !== get_option( 'lforms_db_version' ) ) {
			return [
				'processed' => 0,
			];
		}

		$this->maintain();
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status='queued' AND next_attempt_at<=%s AND payload_expires_at>%s ORDER BY id LIMIT 100", RunStorage::table(), gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s' ) ) );
		return $this->batch( array_map( 'intval', $ids ) );
	}

	/**
	 * Process a bounded set of server-selected jobs, then continue asynchronously.
	 *
	 * @param array $ids Server-owned run IDs.
	 *
	 * @return array Safe count. One transport call may exceed the loop budget.
	 */
	public function batch( array $ids ): array {
		$processed = 0;
		$deadline  = microtime( true ) + 10;

		if ( Installer::VERSION !== get_option( 'lforms_db_version' ) ) {
			return [
				'processed' => 0,
			];
		}

		foreach ( array_values( $ids ) as $index => $id ) {
			if ( $index >= 10 || microtime( true ) >= $deadline ) {
				$this->background->queue( array_slice( $ids, $index ) );
				break;
			}

			if ( is_int( $id ) && $id > 0 && $this->run( $id ) ) {
				++$processed;
			}
		}

		return [
			'processed' => $processed,
		];
	}

	/**
	 * Claim once, verify current owners, then execute using the frozen payload.
	 *
	 * @param int $id Due run identity.
	 *
	 * @return bool Whether this worker claimed the run.
	 */
	public function run( int $id ): bool {
		global $wpdb;
		$token = bin2hex( random_bytes( 32 ) );
		$now   = gmdate( 'Y-m-d H:i:s' );

		if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET status='running',claim_token=%s,claimed_at=%s,lease_expires_at=%s,execution_started_at=NULL,version=version+1,updated_at=%s WHERE id=%d AND status='queued' AND next_attempt_at<=%s AND payload_expires_at>%s", RunStorage::table(), $token, $now, gmdate( 'Y-m-d H:i:s', time() + 5 * MINUTE_IN_SECONDS ), $now, $id, $now, $now ) ) ) {
			return false;
		}

		$run = RunStorage::get( $id );

		if ( is_wp_error( $run ) || $run['claim_token'] !== $token ) {
			return true;
		}

		Hooks::run_started( $run );
		$prepared = $this->enter( $run );

		if ( is_wp_error( $prepared ) ) {
			RunStorage::finish( $run, 'failed', 'execution_veto' );
			return true;
		}

		if ( isset( $prepared['stop'] ) ) {
			RunStorage::finish( $run, $prepared['stop'], $prepared['code'] );
			return true;
		}

		$run          = $prepared['run'];
		$failure_code = 'email' === $run['type'] ? 'mail_handoff_failed' : 'provider_execution_failed';
		$unknown_code = 'email' === $run['type'] ? 'execution_unknown' : 'provider_execution_unknown';

		try {
			$outcome        = $prepared['provider']->execute(
				$run['payload'],
				[
					'run_id'    => $run['id'],
					'form_id'   => $run['form_id'],
					'entry_id'  => $run['entry_id'],
					'action_id' => $run['action_id'],
					'attempt'   => $run['attempt_count'],
					'reason'    => $run['reason'],
				]
			);
			$allowed_status = [
				'sent',
				'failed',
			];

			if ( is_array( $outcome ) && in_array( $outcome['status'] ?? null, $allowed_status, true ) ) {
				RunStorage::finish( $run, $outcome['status'], 'sent' === $outcome['status'] ? '' : $failure_code );
			} elseif ( is_wp_error( $outcome ) ) {
				RunStorage::finish( $run, 'failed', $failure_code );
			} else {
				RunStorage::finish( $run, 'unknown', $unknown_code );
			}
		} catch ( \Throwable $failure ) {
			RunStorage::finish( $run, 'unknown', $unknown_code );
		}
		return true;
	}

	/**
	 * Guard execution under form → entry → run locks; release before external I/O.
	 *
	 * @param array $claimed Private claimed run.
	 *
	 * @return array|\WP_Error Entered run/provider or safe stop state.
	 */
	private function enter( array $claimed ) {
		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		try {
			$form  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $claimed['form_id'] ), ARRAY_A );
			$entry = $wpdb->get_row( $wpdb->prepare( 'SELECT form_id,status FROM %i WHERE id=%d FOR UPDATE', Installer::entries_table(), $claimed['entry_id'] ), ARRAY_A );
			$run   = RunStorage::get( $claimed['id'], true );

			if ( $wpdb->last_error || is_wp_error( $run ) || $run['claim_token'] !== $claimed['claim_token'] || $run['version'] !== $claimed['version'] || 'running' !== $run['status'] ) {
				return Storage::error();
			}

			$document = $form ? json_decode( $form['definition'], true ) : null;
			$action   = $document['actions']['items'][ $run['action_id'] ] ?? null;

			if (
				! $form
				|| ! $entry
				|| (int) $entry['form_id'] !== $run['form_id']
				|| 'accepted' !== $entry['status']
				|| 'trash' === $form['status']
				|| ! Definition::readable( $document )
				|| ! $action
				|| ! $action['enabled']
				|| $action['type'] !== $run['type']
				|| $run['cancel_requested']
			) {
				return [
					'stop' => 'canceled',
					'code' => 'owner_changed',
				];
			}

			if ( $run['payload_expires_at'] <= gmdate( 'Y-m-d H:i:s' ) ) {
				return [
					'stop' => 'expired',
					'code' => 'payload_expired',
				];
			}

			$provider = $this->registry->get( $run['type'] );

			if ( ! $provider instanceof TaskAction || $provider instanceof RequestAction || ( $this->registry->all()[ $run['type'] ]['payload_version'] ?? 0 ) !== $run['payload_version'] ) {
				return [
					'stop' => 'blocked',
					'code' => 'provider_unavailable',
				];
			}

			if ( ! is_array( $run['payload'] ) || true !== $provider->validate_payload( $run['payload'] ) ) {
				return [
					'stop' => 'failed',
					'code' => 'preparation_failed',
				];
			}

			/**
			 * Gate external execution before its execution marker; true proceeds and false skips.
			 *
			 * Hooks: logical_forms_action_before_execute and
			 * logical_forms_action_before_execute_{$form_id}; global first.
			 * A global WP_Error skips the scoped filter, including for form ID zero.
			 *
			 * @param bool|\WP_Error $gate Execution decision.
			 * @param array $run Public run record.
			 * @param array $context Reserved empty context.
			 */
			$gate = Hooks::apply_filters( 'logical_forms_action_before_execute', true, $run['form_id'], RunStorage::public_record( $run ), [] );

			if ( true !== $gate ) {
				return [
					'stop' => false === $gate ? 'skipped' : 'failed',
					'code' => 'execution_veto',
				];
			}

			if ( 1 !== $wpdb->query( $wpdb->prepare( "UPDATE %i SET execution_started_at=%s,attempt_count=attempt_count+1,version=version+1,updated_at=%s WHERE id=%d AND claim_token=%s AND version=%d AND status='running'", RunStorage::table(), gmdate( 'Y-m-d H:i:s' ), gmdate( 'Y-m-d H:i:s' ), $run['id'], $run['claim_token'], $run['version'] ) ) ) {
				return Storage::error();
			}

			$run       = RunStorage::get( $run['id'] );
			$committed = Transaction::commit();
			return $committed && ! is_wp_error( $run ) ? [
				'run'      => $run,
				'provider' => $provider,
			] : Storage::error();
		} catch ( \Throwable $failure ) {
			return Storage::error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}
	}

	/**
	 * Recover only stale pre-execution claims, expire payloads and trim metadata.
	 *
	 * @return void
	 */
	public function maintain(): void {
		BackgroundRequest::cleanup();
		RecipientThrottle::cleanup();
		AttemptBudget::cleanup();
		global $wpdb;
		$now = gmdate( 'Y-m-d H:i:s' );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM %i WHERE status='running' AND lease_expires_at<%s ORDER BY id LIMIT 50", RunStorage::table(), $now ) );

		foreach ( $ids as $id ) {
			$run = RunStorage::get( (int) $id );

			if ( is_wp_error( $run ) ) {
				continue;
			}

			if ( $run['execution_started_at'] ) {
				$code = 'email' === $run['type'] ? 'execution_unknown' : 'provider_execution_unknown';
				RunStorage::finish( $run, 'unknown', $code );
			} elseif ( $run['recovery_count'] >= 3 ) {
				RunStorage::finish( $run, 'failed', 'recovery_limit' );
			} else {
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET status='queued',recovery_count=recovery_count+1,version=version+1,claim_token=NULL,lease_expires_at=NULL,next_attempt_at=%s,updated_at=%s WHERE id=%d AND status='running' AND claim_token=%s AND version=%d AND execution_started_at IS NULL", RunStorage::table(), gmdate( 'Y-m-d H:i:s', time() + MINUTE_IN_SECONDS * ( 2 ** $run['recovery_count'] ) ), $now, $run['id'], $run['claim_token'], $run['version'] ) );
			}
		}

		$expired          = $wpdb->get_results( $wpdb->prepare( "SELECT id,status,version FROM %i WHERE payload_expires_at<=%s AND payload IS NOT NULL AND status<>'running' ORDER BY id LIMIT 100", RunStorage::table(), $now ), ARRAY_A );
		$allowed_status_2 = [
			'queued',
			'blocked',
		];

		foreach ( $expired as $row ) {
			$pending = in_array( $row['status'], $allowed_status_2, true );
			$data    = [
				'payload'    => null,
				'version'    => (int) $row['version'] + 1,
				'updated_at' => $now,
			];

			if ( $pending ) {
				$data += [
					'status'             => 'expired',
					'last_error_code'    => 'payload_expired',
					'last_error_summary' => RunStorage::summary( 'payload_expired' ),
					'finished_at'        => $now,
				];
			}

			$expected_run = [
				'id'      => $row['id'],
				'version' => $row['version'],
				'status'  => $row['status'],
			];

			if ( 1 === $wpdb->update( RunStorage::table(), $data, $expected_run ) && $pending ) {
				$saved = RunStorage::get( (int) $row['id'] );

				if ( ! is_wp_error( $saved ) ) {
					Hooks::run_finished( $saved );
				}
			}
		}

		// Keep event run metadata as the receipt for the occurrence.
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE reason<>'event' AND status NOT IN ('queued','running') AND finished_at<%s LIMIT 100", RunStorage::table(), gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) ) );
	}
}
