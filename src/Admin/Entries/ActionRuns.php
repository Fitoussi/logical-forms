<?php
/**
 * Entry-level notification status and protected native recovery commands.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\API;
use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep run controls out of field value editing and entry GET side effects.
 */
final class ActionRuns {

	/**
	 * Register the authenticated native command endpoint.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action(
			'admin_post_logical_forms_action_run',
			[
				$this,
				'handle',
			]
		);
	}

	/**
	 * Validate exact ownership, command nonce and native versions.
	 *
	 * @param array $input Unslashed native POST.
	 *
	 * @return array|\WP_Error Safe command receipt.
	 * @throws \UnhandledMatchError If dispatch is reached with an operation outside the verified allowlist.
	 */
	public function process( array $input ) {
		$allowed_input_keys = [
			'action',
			'nonce',
			'operation',
			'entry_id',
			'form_id',
			'entry_version',
			'form_version',
			'action_id',
			'run_id',
			'run_version',
			'request_key',
			'acknowledge_possible_duplicate',
		];

		if ( ! current_user_can( 'manage_options' ) || array_diff( array_keys( $input ), $allowed_input_keys ) ) {
			return Storage::error( 'logical_forms_run_forbidden', __( 'This action request could not be verified.', 'logical-forms' ), 403 );
		}

		$keys = [
			'entry_id',
			'form_id',
			'entry_version',
			'form_version',
			'action_id',
			'run_id',
			'run_version',
		];

		foreach ( $keys as $key ) {
			if ( ! is_string( $input[ $key ] ?? null ) || ! ctype_digit( $input[ $key ] ) ) {
				return Storage::error( 'logical_forms_run_arguments', __( 'This action request is incomplete.', 'logical-forms' ), 400 );
			}
		}

		$operation          = $input['operation'] ?? '';
		$allowed_operations = [
			'retry',
			'resend',
			'cancel',
			'process',
		];

		if (
			! in_array( $operation, $allowed_operations, true )
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( $input['nonce'], self::nonce( $input ) )
			|| ( isset( $input['acknowledge_possible_duplicate'] ) && '1' !== $input['acknowledge_possible_duplicate'] )
		) {
			return Storage::error( 'logical_forms_run_forbidden', __( 'This action request could not be verified. Reload before trying again.', 'logical-forms' ), 403 );
		}

		$entry = API::get_entry( (int) $input['entry_id'] );

		if ( is_wp_error( $entry ) || $entry['form_id'] !== (int) $input['form_id'] ) {
			return Storage::error( 'logical_forms_run_owner', __( 'The entry does not belong to this form.', 'logical-forms' ), 400 );
		}

		$allowed_operations_2 = [
			'retry',
			'cancel',
		];

		if ( in_array( $operation, $allowed_operations_2, true ) ) {
			$run = API::get_action_run( (int) $input['run_id'] );

			if ( is_wp_error( $run ) || $run['entry_id'] !== $entry['id'] || $run['action_id'] !== (int) $input['action_id'] ) {
				return Storage::error( 'logical_forms_run_owner', __( 'The run does not belong to this entry and action.', 'logical-forms' ), 400 );
			}
		}

		$options = [
			'acknowledge_possible_duplicate' => isset( $input['acknowledge_possible_duplicate'] ),
		];

		if ( 'cancel' === $operation ) {
			$result = API::cancel_action_run( (int) $input['run_id'], (int) $input['run_version'] );
		} elseif ( 'retry' === $operation ) {
			$result = API::retry_action_run(
				(int) $input['run_id'],
				(int) $input['run_version'],
				$options + [
					'request_key' => $input['request_key'] ?? '',
				]
			);
		} elseif ( 'resend' === $operation ) {
			$result = API::resend_entry_action(
				$entry['id'],
				(int) $input['action_id'],
				(int) $input['entry_version'],
				(int) $input['form_version'],
				$input['request_key'] ?? '',
				$options + ( (int) $input['run_id'] ? [
					'parent_run_id' => (int) $input['run_id'],
				] : [] )
			);
		} elseif ( 'process' === $operation ) {
			$result = API::process_pending_actions();
		} else {
			throw new \UnhandledMatchError();
		}

		return is_wp_error( $result ) ? $result : [
			'operation' => $operation,
			'run_id'    => $result['id'] ?? null,
			'status'    => $result['status'] ?? null,
			'processed' => $result['processed'] ?? null,
			'entry_id'  => $entry['id'],
			'form_id'   => $entry['form_id'],
		];
	}

	/**
	 * Build an operation/owner/version-bound nonce action.
	 *
	 * @param array $input Native command fields.
	 *
	 * @return string Nonce action.
	 */
	private static function nonce( array $input ): string {
		$command_parameters = [
			'operation',
			'form_id',
			'entry_id',
			'action_id',
			'run_id',
			'run_version',
			'entry_version',
			'form_version',
		];
		$values             = [];

		foreach ( $command_parameters as $key ) {
			$values[] = $input[ $key ] ?? '';
		}

		return 'lforms_run:' . implode( ':', $values );
	}

	/**
	 * Dispatch authenticated POST and redirect to a fixed owning-entry URL.
	 *
	 * @return void
	 */
	public function handle(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process() verifies all ownership, nonce and capability checks.
		$input  = wp_unslash( $_POST );
		$result = $this->process( $input );

		if (
			is_wp_error( $result )
			&& 403 !== (int) ( $result->get_error_data()['status'] ?? 400 )
			&& is_string( $input['nonce'] ?? null )
			&& wp_verify_nonce( $input['nonce'], self::nonce( $input ) )
		) {
			$entry = API::get_entry( (int) ( $input['entry_id'] ?? 0 ) );

			if ( ! is_wp_error( $entry ) && (int) ( $input['form_id'] ?? 0 ) === $entry['form_id'] ) {
				$result = [
					'failed'    => true,
					'operation' => $input['operation'],
					'code'      => $result->get_error_code(),
					'message'   => $result->get_error_message(),
					'entry_id'  => $entry['id'],
					'form_id'   => $entry['form_id'],
				];
			}
		}

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[
					'response'  => (int) ( $result->get_error_data()['status'] ?? 400 ),
					'back_link' => true,
				]
			);
		}

		$key = bin2hex( random_bytes( 16 ) );
		set_transient(
			'lforms_run_' . hash( 'sha256', $key ),
			[
				'user'   => get_current_user_id(),
				'result' => $result,
			],
			MINUTE_IN_SECONDS
		);
		$url = add_query_arg(
			[
				'page'        => 'logical-forms-entries',
				'form_id'     => $result['form_id'],
				'entry_id'    => $result['entry_id'],
				'context'     => 'form',
				'run_receipt' => $key,
			],
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url, 303 );
		exit;
	}

	/**
	 * Render compact metadata and native recovery controls on entry detail.
	 *
	 * @param array $entry Current entry.
	 * @param array $form Current form.
	 *
	 * @return void
	 */
	public static function render( array $entry, array $form ): void {
		$result = API::query_action_runs(
			[
				'entry_id' => $entry['id'],
				'form_id'  => $form['id'],
				'per_page' => 20,
			]
		);

		if ( is_wp_error( $result ) ) {
			echo '<p>' . esc_html__( 'Notification status is unavailable.', 'logical-forms' ) . '</p>';
			return;
		}

		echo '<section class="logical-forms-entry-run-panel" aria-labelledby="logical-forms-run-heading"><h2 id="logical-forms-run-heading">' . esc_html__( 'Notifications', 'logical-forms' ) . '</h2><p>' . esc_html__( 'Sent means accepted by the mail service; inbox delivery is not confirmed. Background sending starts immediately, with cron used for recovery.', 'logical-forms' ) . '</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Safe receipt read, no command or mail on GET.
		$token = isset( $_GET['run_receipt'] ) && is_string( $_GET['run_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['run_receipt'] ) ) : '';

		if ( preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			$receipt = get_transient( 'lforms_run_' . hash( 'sha256', $token ) );

			if ( $receipt && get_current_user_id() === $receipt['user'] && $receipt['result']['entry_id'] === $entry['id'] ) {
				echo '<p role="status" data-action-run-result="' . esc_attr( wp_json_encode( $receipt['result'] ) ) . '">' . esc_html( $receipt['result']['message'] ?? __( 'Action command completed. Review its current status below.', 'logical-forms' ) ) . '</p>';
			}
		}

		$labels           = [
			'queued'   => __( 'Queued', 'logical-forms' ),
			'running'  => __( 'Sending', 'logical-forms' ),
			'sent'     => __( 'Sent to mail service', 'logical-forms' ),
			'unknown'  => __( 'Delivery unknown', 'logical-forms' ),
			'failed'   => __( 'Failed', 'logical-forms' ),
			'blocked'  => __( 'Provider unavailable', 'logical-forms' ),
			'skipped'  => __( 'Skipped', 'logical-forms' ),
			'canceled' => __( 'Canceled', 'logical-forms' ),
			'expired'  => __( 'Expired', 'logical-forms' ),
		];
		$allowed_status   = [
			'queued',
			'running',
			'blocked',
			'failed',
			'unknown',
		];
		$allowed_status_2 = [
			'failed',
			'blocked',
		];

		foreach ( $result['items'] as $run ) {
			$name = $form['definition']['actions']['items'][ $run['action_id'] ]['name'] ?? '#' . $run['action_id'];
			echo '<div class="logical-forms-entry-run" data-run-id="' . esc_attr( (string) $run['id'] ) . '" data-run-status="' . esc_attr( $run['status'] ) . '"><h3>' . esc_html( $name ) . '</h3><p><strong>' . esc_html( $labels[ $run['status'] ] ) . '</strong> · ' . esc_html( $run['updated_at'] . ' UTC' ) . ' · ' . esc_html__( 'Attempts:', 'logical-forms' ) . ' ' . esc_html( (string) $run['attempt_count'] ) . '</p>';

			if ( $run['last_error_summary'] ) {
				echo '<p>' . esc_html( $run['last_error_summary'] ) . '</p>';
			}

			if ( $run['cancel_requested'] && 'running' === $run['status'] ) {
				echo '<p>' . esc_html__( 'Cancellation requested. An in-progress send cannot be recalled.', 'logical-forms' ) . '</p>';
			}

			if ( in_array( $run['status'], $allowed_status, true ) ) {
				self::button( 'cancel', __( 'Cancel', 'logical-forms' ), $entry, $form, $run['action_id'], $run );
			}

			if ( in_array( $run['status'], $allowed_status_2, true ) && $run['payload_available'] && $run['payload_expires_at'] > gmdate( 'Y-m-d H:i:s' ) && ! $run['cancel_requested'] ) {
				self::button( 'retry', __( 'Retry same email', 'logical-forms' ), $entry, $form, $run['action_id'], $run );
			}

			echo '</div>';
		}

		if ( ! $result['items'] ) {
			echo '<p>' . esc_html__( 'No notification attempts recorded for this entry.', 'logical-forms' ) . '</p>';
		}

		if ( $result['total'] > 20 ) {
			echo '<p>' . esc_html__( 'Showing the latest 20 action runs.', 'logical-forms' ) . '</p>';
		}

		if ( 'accepted' === $entry['status'] && 'trash' !== $form['status'] ) {
			foreach ( $form['definition']['actions']['items'] as $item ) {
				if ( 'notifications' === $item['area'] && $item['enabled'] ) {
					$previous = null;

					foreach ( $result['items'] as $candidate ) {
						if ( $candidate['action_id'] === $item['id'] ) {
							$previous = $candidate;
							break;
						}
					}

					self::button( 'resend', __( 'Send using current settings:', 'logical-forms' ) . ' ' . $item['name'], $entry, $form, $item['id'], $previous );
				}
			}
		}

		self::button( 'process', __( 'Process pending actions (site)', 'logical-forms' ), $entry, $form, 0 );
		echo '</section>';
	}

	/**
	 * Render a target/version-bound native command with a fresh request token.
	 *
	 * @param string     $operation Command name.
	 * @param string     $label Button label.
	 * @param array      $entry Current entry.
	 * @param array      $form Current form.
	 * @param int        $action_id Task identity.
	 * @param array|null $run Optional prior run.
	 *
	 * @return void
	 */
	private static function button( string $operation, string $label, array $entry, array $form, int $action_id, ?array $run = null ): void {
		$input = [
			'operation'     => $operation,
			'entry_id'      => $entry['id'],
			'form_id'       => $form['id'],
			'entry_version' => $entry['version'],
			'form_version'  => $form['version'],
			'action_id'     => $action_id,
			'run_id'        => $run['id'] ?? 0,
			'run_version'   => $run['version'] ?? 0,
			'request_key'   => wp_generate_uuid4(),
		];
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-action-run-command><input type="hidden" name="action" value="logical_forms_action_run">';

		foreach ( $input as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}

		wp_nonce_field( self::nonce( $input ), 'nonce', false );

		$allowed_operations_3 = [
			'retry',
			'resend',
		];

		if ( in_array( $operation, $allowed_operations_3, true ) ) {
			echo '<label><input type="checkbox" name="acknowledge_possible_duplicate" value="1"> ' . esc_html__( 'If an earlier attempt has an uncertain outcome, I acknowledge this may send duplicate email.', 'logical-forms' ) . '</label> ';
		}

		echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
	}
}
