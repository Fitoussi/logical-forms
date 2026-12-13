<?php
/**
 * Protected run query, cancellation, retry and current-data resend commands.
 *
 * @package LogicalForms\Actions
 */

namespace LogicalForms\Actions;

use LogicalForms\Database\Installer;
use LogicalForms\Database\Transaction;
use LogicalForms\Entries\Storage;
use LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Versioned run commands and owner-first transaction locks.

/**
 * Keep management authorization separate from private worker claims.
 */
final class Runs {

	/**
	 * Protected forms API.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Task catalog.
	 *
	 * @var Registry
	 */
	private Registry $registry;

	/**
	 * Receive current owner services and providers.
	 *
	 * @param Forms    $forms Protected forms API.
	 * @param Registry $registry Task catalog.
	 */
	public function __construct( Forms $forms, Registry $registry ) {
		$this->forms    = $forms;
		$this->registry = $registry;
	}

	/**
	 * Require normal management authorization and current storage.
	 *
	 * @return true|\WP_Error Readiness.
	 */
	private function ready() {
		return ! current_user_can( 'manage_options' ) ? Storage::error( 'logical_forms_forbidden', __( 'You cannot manage action runs.', 'logical-forms' ), 403 ) : ( Installer::VERSION !== get_option( 'lforms_db_version' ) ? Storage::error() : true );
	}

	/**
	 * Query bounded metadata, never addressing or message content.
	 *
	 * @param array $args Optional form_id, entry_id, status, order_by, page and per_page.
	 *
	 * @return array|\WP_Error Metadata page.
	 */
	public function query( array $args = [] ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$defaults = [
			'form_id'  => 0,
			'entry_id' => 0,
			'status'   => 'all',
			'order_by' => 'id',
			'page'     => 1,
			'per_page' => 20,
		];

		if ( array_diff_key( $args, $defaults ) ) {
			return self::arguments();
		}

		$args         = array_replace( $defaults, $args );
		$keys         = [
			'form_id',
			'entry_id',
			'page',
			'per_page',
		];
		$allowed_keys = [
			'page',
			'per_page',
		];

		foreach ( $keys as $key ) {
			if ( ! is_int( $args[ $key ] ) || $args[ $key ] < ( in_array( $key, $allowed_keys, true ) ? 1 : 0 ) ) {
				return self::arguments();
			}
		}

		$allowed_status = [
			'all',
			'queued',
			'running',
			'sent',
			'failed',
			'unknown',
			'blocked',
			'skipped',
			'canceled',
			'expired',
		];
		$order_columns  = [
			'id',
			'updated_at',
		];

		if ( $args['per_page'] > 100 || $args['page'] > 100000 || ! in_array( $args['status'], $allowed_status, true ) || ! in_array( $args['order_by'], $order_columns, true ) ) {
			return self::arguments();
		}

		global $wpdb;
		$where  = '1=1';
		$keys_2 = [
			'form_id',
			'entry_id',
		];

		foreach ( $keys_2 as $key ) {
			if ( $args[ $key ] ) {
				$where .= $wpdb->prepare( ' AND %i=%d', $key, $args[ $key ] );
			}
		}

		if ( 'all' !== $args['status'] ) {
			$where .= $wpdb->prepare( ' AND status=%s', $args['status'] );
		}

		$order = 'updated_at' === $args['order_by'] ? ' ORDER BY updated_at DESC, id DESC' : ' ORDER BY id DESC';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- WHERE consists only of a fixed base plus prepared form/entry/status conditions.
		$total = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ', RunStorage::table() ) . $where );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared WHERE and pagination; ORDER BY is selected from two fixed literals.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE ', RunStorage::table() ) . $where . $order . $wpdb->prepare( ' LIMIT %d OFFSET %d', $args['per_page'], ( $args['page'] - 1 ) * $args['per_page'] ), ARRAY_A );

		if ( $wpdb->last_error ) {
			return Storage::error();
		}

		$items = [];

		foreach ( $rows as $key => $row ) {
			$items[ $key ] = RunStorage::public_record( RunStorage::decode( $row ) );
		}

		return [
			'items'    => $items,
			'total'    => (int) $total,
			'page'     => $args['page'],
			'per_page' => $args['per_page'],
		];
	}

	/**
	 * Read one safe run projection.
	 *
	 * @param int $id Run identity.
	 *
	 * @return array|\WP_Error Metadata.
	 */
	public function get( int $id ) {
		$ready = $this->ready();
		$run   = is_wp_error( $ready ) ? $ready : RunStorage::get( $id );
		return is_wp_error( $run ) ? $run : RunStorage::public_record( $run );
	}

	/**
	 * Retry a retained envelope without recomposing or automatically repeating effects.
	 *
	 * @param int   $id Run identity.
	 * @param int   $version Held run version.
	 * @param array $options Request key and optional duplicate acknowledgement.
	 *
	 * @return array|\WP_Error Updated run.
	 */
	public function retry( int $id, int $version, array $options ) {
		$allowed_options_keys = [
			'request_key',
			'acknowledge_possible_duplicate',
		];

		if (
			array_diff( array_keys( $options ), $allowed_options_keys )
			|| ! self::valid_key( $options['request_key'] ?? null )
			|| ( isset( $options['acknowledge_possible_duplicate'] ) && ! is_bool( $options['acknowledge_possible_duplicate'] ) )
		) {
			return self::arguments();
		}

		return $this->command( $id, $version, false, $options );
	}

	/**
	 * Cancel queued work; in-progress work receives an honest cancellation request.
	 *
	 * @param int $id Run identity.
	 * @param int $version Held run version.
	 *
	 * @return array|\WP_Error Updated metadata.
	 */
	public function cancel( int $id, int $version ) {
		return $this->command( $id, $version, true, [] );
	}

	/**
	 * Apply one protected run command under owning record locks.
	 *
	 * @param int   $id Run identity.
	 * @param int   $version Held run version.
	 * @param bool  $cancel Cancel instead of retry.
	 * @param array $options Retry controls.
	 *
	 * @return array|\WP_Error Safe result.
	 */
	private function command( int $id, int $version, bool $cancel, array $options ) {
		$ready   = $this->ready();
		$initial = is_wp_error( $ready ) ? $ready : RunStorage::get( $id );

		if ( is_wp_error( $initial ) ) {
			return $initial;
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		global $wpdb;
		$committed = false;
		try {
			$form  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $initial['form_id'] ), ARRAY_A );
			$entry = $wpdb->get_row( $wpdb->prepare( 'SELECT form_id,status FROM %i WHERE id=%d FOR UPDATE', Installer::entries_table(), $initial['entry_id'] ), ARRAY_A );
			$run   = RunStorage::get( $id, true );

			if ( $wpdb->last_error || is_wp_error( $run ) || ! $form || ! $entry || (int) $entry['form_id'] !== $run['form_id'] ) {
				return Storage::error();
			}

			$key = $cancel ? '' : hash( 'sha256', get_current_user_id() . '|retry|' . $id . '|' . $options['request_key'] );

			if ( ! $cancel && $run['last_command_key'] === $key ) {
				return RunStorage::public_record( $run );
			}

			if ( $run['version'] !== $version || $version < 1 ) {
				return self::conflict();
			}

			if ( $cancel ) {
				$allowed_status_2 = [
					'queued',
					'running',
					'blocked',
					'failed',
					'unknown',
				];

				if ( ! in_array( $run['status'], $allowed_status_2, true ) ) {
					return self::arguments();
				}

				$in_flight = 'running' === $run['status'] && $run['execution_started_at'];
				$data      = [
					'cancel_requested'   => 1,
					'payload'            => null,
					'status'             => $in_flight ? 'running' : 'canceled',
					'version'            => $in_flight ? $run['version'] : $run['version'] + 1,
					'last_error_code'    => 'manual_cancel',
					'last_error_summary' => RunStorage::summary( 'manual_cancel' ),
					'updated_at'         => gmdate( 'Y-m-d H:i:s' ),
					'finished_at'        => $in_flight ? null : gmdate( 'Y-m-d H:i:s' ),
				];
			} else {
				$document   = json_decode( $form['definition'], true );
				$action     = $document['actions']['items'][ $run['action_id'] ] ?? null;
				$provider   = $this->registry->get( $run['type'] );
				$run_record = RunStorage::public_record( $run );

				if (
					'accepted' !== $entry['status']
					|| 'trash' === $form['status']
					|| ! $action
					|| ! $action['enabled']
					|| $action['type'] !== $run['type']
					|| ! $provider instanceof TaskAction
					|| ! $provider->can_retry( $run_record )
					|| true !== $provider->validate_payload( $run['payload'] )
				) {
					return Storage::error( 'logical_forms_run_retry', __( 'This run cannot be retried. Review current settings and use Resend where appropriate.', 'logical-forms' ), 400 );
				}

				if ( empty( $options['acknowledge_possible_duplicate'] ) && 'unknown' === $run['status'] ) {
					return Storage::error( 'logical_forms_run_duplicate_risk', __( 'Check whether the earlier attempt succeeded and acknowledge that retrying may create a duplicate.', 'logical-forms' ), 409 );
				}

				if ( empty( $options['acknowledge_possible_duplicate'] ) && $provider->retry_requires_acknowledgement( $run_record ) ) {
					return self::duplicate_warning();
				}

				/**
				 * Gate retry after protected eligibility checks and before any retry mutation.
				 *
				 * Hooks: logical_forms_action_retry_allowed and
				 * logical_forms_action_retry_allowed_{$form_id}; global first.
				 * A global WP_Error skips the scoped filter, including for form ID zero.
				 *
				 * @param bool|\WP_Error $allowed Only true permits retry.
				 * @param array $run Public run record.
				 * @param array $context Reserved empty context.
				 */
				$allowed = Hooks::apply_filters( 'logical_forms_action_retry_allowed', true, $run['form_id'], $run_record, [] );

				if ( true !== $allowed ) {
					return Storage::error( 'logical_forms_run_retry', __( 'An extension stopped this retry.', 'logical-forms' ), 400 );
				}

				$data = [
					'status'               => 'queued',
					'version'              => $run['version'] + 1,
					'claim_token'          => null,
					'lease_expires_at'     => null,
					'execution_started_at' => null,
					'finished_at'          => null,
					'last_command_key'     => $key,
					'next_attempt_at'      => gmdate( 'Y-m-d H:i:s' ),
					'updated_at'           => gmdate( 'Y-m-d H:i:s' ),
					'last_error_code'      => '',
					'last_error_summary'   => '',
				];
			}

			$expected_run = [
				'id'      => $id,
				'version' => $version,
			];

			if ( false === $wpdb->update( RunStorage::table(), $data, $expected_run ) ) {
				return Storage::error();
			}

			$saved     = RunStorage::get( $id );
			$committed = Transaction::commit();

			if ( ! $committed || is_wp_error( $saved ) ) {
				return Storage::error();
			}
		} catch ( \Throwable $failure ) {
			return Storage::error();
		} finally {
			if ( ! $committed ) {
				Transaction::rollback();
			}
		}

		if ( $cancel && 'running' !== $saved['status'] ) {
			Hooks::run_finished( $saved );
		} elseif ( ! $cancel ) {
			Runner::wake(
				[
					$saved,
				]
			);
		}

		$current = RunStorage::get( $id );
		return RunStorage::public_record( is_wp_error( $current ) ? $saved : $current );
	}

	/**
	 * Compose a new explicit email/task from current field values and settings.
	 *
	 * @param int    $entry_id Entry identity.
	 * @param int    $action_id Action identity.
	 * @param int    $entry_version Held entry version.
	 * @param int    $form_version Held form version.
	 * @param string $request_key Command deduplication token.
	 * @param array  $options Optional parent and duplicate acknowledgement.
	 *
	 * @return array|\WP_Error Newly queued or existing command run.
	 */
	public function resend( int $entry_id, int $action_id, int $entry_version, int $form_version, string $request_key, array $options = [] ) {
		$ready = $this->ready();

		if ( is_wp_error( $ready ) ) {
			return $ready;
		}

		$allowed_options_keys_2 = [
			'parent_run_id',
			'acknowledge_possible_duplicate',
		];

		if (
			! self::valid_key( $request_key )
			|| array_diff( array_keys( $options ), $allowed_options_keys_2 )
			|| ( isset( $options['parent_run_id'] ) && ( ! is_int( $options['parent_run_id'] ) || $options['parent_run_id'] < 1 ) )
			|| ( isset( $options['acknowledge_possible_duplicate'] ) && ! is_bool( $options['acknowledge_possible_duplicate'] ) )
		) {
			return self::arguments();
		}

		global $wpdb;
		$form_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT form_id FROM %i WHERE id=%d', Installer::entries_table(), $entry_id ) );

		if ( ! $form_id ) {
			return Storage::error( 'logical_forms_entry_not_found', __( 'Entry not found.', 'logical-forms' ), 404 );
		}

		$started = Transaction::begin();

		if ( is_wp_error( $started ) ) {
			return $started;
		}

		$committed = false;
		try {
			$wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d FOR UPDATE', Installer::table(), $form_id ) );
			$form     = $this->forms->get( $form_id );
			$row      = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d FOR UPDATE', Installer::entries_table(), $entry_id ), ARRAY_A );
			$entry    = $row ? Storage::decode( $row ) : Storage::error();
			$key      = hash( 'sha256', get_current_user_id() . '|resend|' . $request_key );
			$existing = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE entry_id=%d AND action_id=%d AND trigger_key=%s', RunStorage::table(), $entry_id, $action_id, $key ) );

			if ( $existing ) {
				return RunStorage::public_record( RunStorage::get( (int) $existing ) );
			}

			if ( is_wp_error( $form ) || is_wp_error( $entry ) || $entry['version'] !== $entry_version || $form['version'] !== $form_version ) {
				return self::conflict();
			}

			$action = $form['definition']['actions']['items'][ $action_id ] ?? null;

			if ( 'accepted' !== $entry['status'] || 'trash' === $form['status'] || ! $action || ! $action['enabled'] || ! $this->registry->get( $action['type'] ) instanceof TaskAction ) {
				return self::arguments();
			}

			if ( $this->registry->get( $action['type'] ) instanceof RequestAction ) {
				return Storage::error( 'logical_forms_request_only', __( 'Use the integration’s registration controls. Account creation cannot be replayed from an entry.', 'logical-forms' ), 400 );
			}

			if ( Events::SUBMISSION !== $action['event'] ) {
				return Storage::error( 'logical_forms_run_event_required', __( 'This notification runs when its configured event occurs. Retry a failed attempt from its run history.', 'logical-forms' ), 400 );
			}

			$running = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id=%d AND action_id=%d AND status='running' LIMIT 1", RunStorage::table(), $entry_id, $action_id ) );

			if ( $running ) {
				return Storage::error( 'logical_forms_run_running', __( 'An attempt is still running. Wait for its outcome before resending.', 'logical-forms' ), 409 );
			}

			$ambiguous = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE entry_id=%d AND action_id=%d AND (status='unknown' OR (status='failed' AND execution_started_at IS NOT NULL)) LIMIT 1", RunStorage::table(), $entry_id, $action_id ) );

			if ( $ambiguous && empty( $options['acknowledge_possible_duplicate'] ) ) {
				return self::duplicate_warning();
			}

			$parent = $options['parent_run_id'] ?? 0;

			if ( $parent ) {
				$parent_run = RunStorage::get( $parent );

				if ( is_wp_error( $parent_run ) || $parent_run['entry_id'] !== $entry_id || $parent_run['action_id'] !== $action_id ) {
					return self::arguments();
				}
			}

			$runs = ( new Planner( $this->registry ) )->save(
				$entry,
				$form,
				[
					'key'           => $key,
					'reason'        => 'resend',
					'parent_run_id' => $parent,
				],
				[
					'origin' => 'resend',
					'actor'  => get_current_user_id(),
				],
				$action_id
			);

			if ( is_wp_error( $runs ) || ! $runs ) {
				return is_wp_error( $runs ) ? $runs : self::arguments();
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
		$current = RunStorage::get( $runs[0]['id'] );
		return RunStorage::public_record( is_wp_error( $current ) ? $runs[0] : $current );
	}

	/**
	 * Run a bounded pending batch only for authorized maintenance.
	 *
	 * @return array|\WP_Error Counts.
	 */
	public function process_pending() {
		$ready = $this->ready();
		return is_wp_error( $ready ) ? $ready : ( new Runner( $this->registry ) )->drain();
	}

	/**
	 * Validate opaque operation tokens, separate from object identities.
	 *
	 * @param mixed $key Candidate token.
	 *
	 * @return bool Whether a bounded ASCII token is supported.
	 */
	private static function valid_key( $key ): bool {
		return is_string( $key ) && 1 === preg_match( '/^[A-Za-z0-9_-]{16,128}$/D', $key );
	}

	/**
	 * Return a bounded argument error.
	 *
	 * @return \WP_Error Invalid command.
	 */
	private static function arguments(): \WP_Error {
		return Storage::error( 'logical_forms_run_arguments', __( 'Check the action run command and current owning entry.', 'logical-forms' ), 400 );
	}

	/**
	 * Return a held-version conflict.
	 *
	 * @return \WP_Error Conflict.
	 */
	private static function conflict(): \WP_Error {
		return Storage::error( 'logical_forms_run_conflict', __( 'This entry, form or action run changed. Reload before trying again.', 'logical-forms' ), 409 );
	}

	/**
	 * Require a deliberate acknowledgement after ambiguous transport effects.
	 *
	 * @return \WP_Error Duplicate warning.
	 */
	private static function duplicate_warning(): \WP_Error {
		return Storage::error( 'logical_forms_run_duplicate_risk', __( 'The earlier attempt may already have sent mail. Acknowledge the possible duplicate before continuing.', 'logical-forms' ), 409 );
	}
}
