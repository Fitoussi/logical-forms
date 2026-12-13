<?php
/**
 * Entry-level notification status and protected native recovery commands.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Http\RequestFields;
use LogicalForms\API;
use LogicalForms\Actions\Events;
use LogicalForms\Admin\HelpLinks;
use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep run controls out of field value editing and entry GET side effects.
 */
final class ActionRuns {

	/**
	 * Owned controls for action-run commands.
	 *
	 * @var string[]
	 */
	private const COMMAND_KEYS = [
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

	/**
	 * Register the authenticated native command endpoint.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_logical_forms_action_run', [ $this, 'handle' ] );
	}

	/**
	 * Validate exact ownership, command nonce and native versions.
	 *
	 * @param array $input Unslashed native POST.
	 *
	 * @return array|\WP_Error Safe command receipt.
	 */
	public function process( array $input ) {
		$allowed_input_keys = self::COMMAND_KEYS;

		if ( ! current_user_can( 'manage_options' ) || array_diff( array_keys( $input ), $allowed_input_keys ) ) {
			return Storage::error( 'logical_forms_run_forbidden', __( 'This action request could not be verified.', 'logical-forms' ), 403 );
		}

		if ( ! self::valid_command_ids( $input ) ) {
			return Storage::error( 'logical_forms_run_arguments', __( 'This action request is incomplete.', 'logical-forms' ), 400 );
		}

		$operation          = $input['operation'] ?? '';
		$allowed_operations = [
			'retry',
			'resend',
			'cancel',
		];

		if (
			! in_array( $operation, $allowed_operations, true )
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( sanitize_text_field( $input['nonce'] ), self::nonce( $input ) )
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
		} else {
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
		}

		return is_wp_error( $result ) ? $result : [
			'operation' => $operation,
			'run_id'    => $result['id'] ?? null,
			'status'    => $result['status'] ?? null,
			'entry_id'  => $entry['id'],
			'form_id'   => $entry['form_id'],
		];
	}

	/**
	 * Validate string IDs and versions before building a command nonce.
	 *
	 * @param array $input Unslashed native command fields.
	 *
	 * @return bool Whether every ID and version has the required shape.
	 */
	private static function valid_command_ids( array $input ): bool {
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
				return false;
			}
		}

		return true;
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
		$unexpected_keys = array_diff( array_keys( $_POST ), self::COMMAND_KEYS );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native processor verifies proof and permissions before any command.
		$input  = wp_unslash( array_intersect_key( $_POST, array_flip( self::COMMAND_KEYS ) ) );
		$result = $unexpected_keys
			? Storage::error( 'logical_forms_run_forbidden', __( 'This action request could not be verified.', 'logical-forms' ), 403 )
			: $this->process( $input );

		if (
			is_wp_error( $result )
			&& 403 !== (int) ( $result->get_error_data()['status'] ?? 400 )
			&& self::valid_command_ids( $input )
			&& is_string( $input['nonce'] ?? null )
			&& wp_verify_nonce( sanitize_text_field( $input['nonce'] ), self::nonce( $input ) )
		) {
			$entry = API::get_entry( (int) ( $input['entry_id'] ?? 0 ) );

			if ( ! is_wp_error( $entry ) && (int) ( $input['form_id'] ?? 0 ) === $entry['form_id'] ) {
				$result = [
					'failed'    => true,
					'operation' => $input['operation'],
					'action_id' => (int) $input['action_id'],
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
	 * Get the current administrator's command receipt for this entry.
	 *
	 * @param array $entry Current entry.
	 *
	 * @return array Safe receipt or an empty array.
	 */
	public static function receipt( array $entry ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Safe receipt read, no command or mail on GET.
		$token = RequestFields::query_text( 'run_receipt' );

		if ( ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			return [];
		}

		$receipt = get_transient( 'lforms_run_' . hash( 'sha256', $token ) );

		return $receipt && get_current_user_id() === $receipt['user'] && $receipt['result']['entry_id'] === $entry['id'] ? $receipt['result'] : [];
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

		echo '<div class="logical-forms-entry-run-panel">';
		HelpLinks::render(
			[
				[
					'label' => __( 'Understand delivery status and retries', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/notification-status-retry-resend/',
				],
			]
		);
		$receipt_result = self::receipt( $entry );
		$groups         = [];
		$actions        = $form['definition']['actions']['items'];
		$can_send       = 'accepted' === $entry['status'] && 'trash' !== $form['status'];
		$has_sent       = false;
		$has_resend     = false;

		foreach ( $result['items'] as $run ) {
			if ( ! self::is_notification( $run, $actions ) ) {
				continue;
			}

			$groups[ $run['action_id'] ][] = $run;
			$has_sent                      = $has_sent || 'sent' === $run['status'];
		}

		if ( $can_send ) {
			foreach ( $actions as $action ) {
				if ( 'notifications' === $action['area'] && $action['enabled'] ) {
					$groups[ $action['id'] ] ??= [];
				}
			}
		}

		foreach ( $groups as $action_id => $runs ) {
			$action     = $actions[ $action_id ] ?? null;
			$latest     = array_shift( $runs );
			$enabled    = $action && 'notifications' === $action['area'] && $action['enabled'];
			$can_resend = $enabled && Events::SUBMISSION === $action['event'];
			/* translators: %s: action ID. */
			$name    = $action['name'] ?? sprintf( __( 'Action #%s', 'logical-forms' ), number_format_i18n( $action_id ) );
			$heading = 'logical-forms-entry-notification-' . $action_id;
			echo '<section class="logical-forms-entry-notification" aria-labelledby="' . esc_attr( $heading ) . '"><div class="logical-forms-entry-notification-main"><div><h3 id="' . esc_attr( $heading ) . '">' . esc_html( $name ) . '</h3>';

			if ( $latest ) {
				self::render_run( $latest, $entry, $form );
			} elseif ( $enabled && ! $can_resend ) {
				$event_label = Events::choices()[ $action['event'] ] ?? __( 'Event unavailable', 'logical-forms' );
				echo '<p class="logical-forms-entry-muted">' . esc_html( $event_label ) . '</p>';
			} else {
				echo '<p class="logical-forms-entry-muted">' . esc_html__( 'No attempts yet.', 'logical-forms' ) . '</p>';
			}

			echo '</div>';

			if ( $can_resend && $can_send ) {
				$duplicate_risk  = 'logical_forms_run_duplicate_risk' === ( $receipt_result['code'] ?? '' )
					&& 'resend' === $receipt_result['operation']
					&& $action_id === $receipt_result['action_id'];
				$label           = $latest ? __( 'Resend', 'logical-forms' ) : __( 'Send notification', 'logical-forms' );
				$acknowledgement = $duplicate_risk ? __( 'I acknowledge this may send a duplicate email.', 'logical-forms' ) : '';
				self::render_command( 'resend', $label, $entry, $form, $action_id, $latest, $acknowledgement );
				$has_resend = $has_resend || null !== $latest;
			} elseif ( $can_resend && $latest && 'accepted' !== $entry['status'] && 'trash' !== $form['status'] ) {
				echo '<div class="logical-forms-entry-notification-unavailable"><button type="button" class="button" disabled>' . esc_html__( 'Resend', 'logical-forms' ) . '</button>';
				echo '<p class="logical-forms-entry-muted">' . esc_html__( 'Move this entry to Inbox to resend.', 'logical-forms' ) . '</p></div>';
			}

			echo '</div>';

			if ( $runs ) {
				/* translators: %s: number of earlier notification attempts shown. */
				echo '<details class="logical-forms-entry-run-history"><summary>' . esc_html( sprintf( __( 'Earlier attempts (%s)', 'logical-forms' ), number_format_i18n( count( $runs ) ) ) ) . '</summary>';

				foreach ( $runs as $run ) {
					self::render_run( $run, $entry, $form );
				}

				echo '</details>';
			}

			echo '</section>';
		}

		if ( ! $groups ) {
			echo '<p>' . esc_html__( 'No notification attempts recorded for this entry.', 'logical-forms' ) . '</p>';
		}

		if ( $result['total'] > 20 ) {
			echo '<p class="logical-forms-entry-muted">' . esc_html__( 'Showing the latest 20 action runs.', 'logical-forms' ) . '</p>';
		}

		if ( $has_resend ) {
			echo '<p class="logical-forms-entry-muted">' . esc_html__( 'Resend uses the current notification settings.', 'logical-forms' ) . '</p>';
		}

		if ( $has_sent ) {
			echo '<p class="logical-forms-entry-muted">' . esc_html__( 'Sent to mail service confirms handoff. Inbox delivery is not confirmed.', 'logical-forms' ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Identify a notification even if its core Email action was removed.
	 *
	 * @param array $run Safe run metadata.
	 * @param array $actions Actions indexed by ID.
	 * @return bool Whether the run belongs to Notifications.
	 */
	public static function is_notification( array $run, array $actions ): bool {
		return 'email' === $run['type'] || 'notifications' === ( $actions[ $run['action_id'] ]['area'] ?? '' );
	}

	/**
	 * Describe a notification's recorded status.
	 *
	 * @param string $status Safe run status.
	 * @return string Translated status.
	 */
	public static function status_label( string $status ): string {
		$labels = [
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

		return $labels[ $status ];
	}

	/**
	 * Render one attempt and its available recovery commands.
	 *
	 * @param array $run Safe attempt metadata.
	 * @param array $entry Current entry.
	 * @param array $form Current form.
	 *
	 * @return void
	 */
	private static function render_run( array $run, array $entry, array $form ): void {
		$cancelable = [
			'queued',
			'running',
			'blocked',
			'failed',
			'unknown',
		];
		$retryable  = [
			'failed',
			'blocked',
		];

		echo '<div class="logical-forms-entry-run" data-run-id="' . esc_attr( (string) $run['id'] ) . '" data-run-status="' . esc_attr( $run['status'] ) . '">';
		echo '<p class="logical-forms-entry-run-summary"><strong>' . esc_html( self::status_label( $run['status'] ) ) . '</strong> <span class="logical-forms-entry-muted">' . esc_html( Display::date( $run['updated_at'] ) ) . '</span></p>';
		/* translators: %s: number of times this notification was attempted. */
		echo '<p class="logical-forms-entry-muted">' . esc_html( sprintf( __( 'Attempts: %s', 'logical-forms' ), number_format_i18n( $run['attempt_count'] ) ) ) . '</p>';

		if ( $run['last_error_summary'] ) {
			echo '<p>' . esc_html( $run['last_error_summary'] ) . '</p>';
		}

		if ( $run['cancel_requested'] && 'running' === $run['status'] ) {
			echo '<p>' . esc_html__( 'Cancellation requested. An in-progress send cannot be recalled.', 'logical-forms' ) . '</p>';
		}

		if ( in_array( $run['status'], $cancelable, true ) ) {
			self::render_command( 'cancel', __( 'Cancel', 'logical-forms' ), $entry, $form, $run['action_id'], $run );
		}

		if ( in_array( $run['status'], $retryable, true ) && $run['payload_available'] && $run['payload_expires_at'] > gmdate( 'Y-m-d H:i:s' ) && ! $run['cancel_requested'] ) {
			$acknowledgement = $run['execution_started_at'] ? __( 'I acknowledge this may send a duplicate email.', 'logical-forms' ) : '';
			self::render_command( 'retry', __( 'Retry same email', 'logical-forms' ), $entry, $form, $run['action_id'], $run, $acknowledgement );
		}

		echo '</div>';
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
	 * @param string     $acknowledgement Optional acknowledgement label.
	 *
	 * @return void
	 */
	public static function render_command( string $operation, string $label, array $entry, array $form, int $action_id, ?array $run = null, string $acknowledgement = '' ): void {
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

		if ( '' !== $acknowledgement ) {
			echo '<label><input type="checkbox" name="acknowledge_possible_duplicate" value="1" required> ' . esc_html( $acknowledgement ) . '</label>';
		}

		echo '<button type="submit" class="button">' . esc_html( $label ) . '</button></form>';
	}
}
