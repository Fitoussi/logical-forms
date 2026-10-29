<?php
/**
 * Native site-wide sending preference alongside form Notifications.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Admin\Settings\UI\Controls;
use LogicalForms\Entries\Storage;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Separate the site preference from form-action saves and their edit versions.
 */
final class EmailDelivery {

	/**
	 * Verify an explicit site setting command from a known form's Notifications page.
	 *
	 * @param array $input Unslashed native POST command.
	 * @param int   $form_id Current protected page context.
	 *
	 * @return array|\WP_Error Committed preference or guarded error.
	 */
	public function process( array $input, int $form_id ) {
		$allowed_input_keys = [
			'nonce',
			'form_id',
			'command',
			'mode',
			'version',
			'complete',
		];

		if (
			array_diff( array_keys( $input ), $allowed_input_keys )
			|| 'delivery' !== ( $input['command'] ?? null )
			|| '1' !== ( $input['complete'] ?? null )
			|| ( $input['form_id'] ?? null ) !== (string) $form_id
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( $input['nonce'], 'lforms_email_delivery:' . $form_id )
			|| ! is_string( $input['mode'] ?? null )
			|| ! is_string( $input['version'] ?? null )
			|| ! ctype_digit( $input['version'] )
		) {
			return Storage::error( 'logical_forms_delivery_request', __( 'This email sending request could not be verified. Reload before saving.', 'logical-forms' ), 403 );
		}

		return Delivery::update( $input['mode'], (int) $input['version'] );
	}

	/**
	 * Load values, retain failed drafts and verify a short-lived user-bound receipt.
	 *
	 * @param int $form_id Protected form page.
	 *
	 * @return array Native page state.
	 */
	public function load( int $form_id ): array {
		$settings = Delivery::settings();
		$data     = [
			'settings' => is_wp_error( $settings ) ? [] : $settings,
			'error'    => is_wp_error( $settings ) ? $settings : null,
			'saved'    => false,
			'delayed'  => (bool) get_transient( 'lforms_worker_dispatch_error' ),
		];

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Fixed native method comparison.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process() checks capability, exact target, nonce and held version.
			$input = wp_unslash( $_POST );

			if ( 'delivery' === ( $input['command'] ?? null ) ) {
				$result = $this->process( $input, $form_id );

				if ( ! is_wp_error( $result ) ) {
					$token = bin2hex( random_bytes( 16 ) );
					set_transient(
						'lforms_delivery_receipt_' . hash( 'sha256', $token ),
						[
							'user'    => get_current_user_id(),
							'form'    => $form_id,
							'version' => $result['version'],
						],
						MINUTE_IN_SECONDS
					);
					wp_safe_redirect( add_query_arg( 'delivery_receipt', $token, Notifications::url( $form_id ) ), 303 );
					exit;
				}

				$data['error'] = $result;

				if ( $data['settings'] ) {
					$data['settings']['mode']    = is_string( $input['mode'] ?? null ) ? $input['mode'] : $data['settings']['mode'];
					$data['settings']['version'] = is_string( $input['version'] ?? null ) && ctype_digit( $input['version'] ) ? (int) $input['version'] : $data['settings']['version'];
				}
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only opaque receipt, independently user/version bound.
		$token = isset( $_GET['delivery_receipt'] ) && is_string( $_GET['delivery_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['delivery_receipt'] ) ) : '';

		if ( ! $data['error'] && preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			$proof         = get_transient( 'lforms_delivery_receipt_' . hash( 'sha256', $token ) );
			$data['saved'] = is_array( $proof ) && get_current_user_id() === $proof['user'] && $form_id === $proof['form'] && $data['settings']['version'] === $proof['version'];
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read only a bounded delayed-work flag, never mail content or recipients.
		$data['delayed'] = $data['delayed'] || (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE type='email' AND status='queued' AND next_attempt_at<%s LIMIT 1", \LogicalForms\Actions\RunStorage::table(), gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) ) );
		return $data;
	}

	/**
	 * Render a small native form without nesting it in the notification editor.
	 *
	 * @param array    $data Prepared state.
	 * @param int      $form_id Current form context.
	 * @param Controls $ui Existing shared controls.
	 *
	 * @return void
	 */
	public static function render( array $data, int $form_id, Controls $ui ): void {
		echo '<section class="lforms-general-advanced"><h2>' . esc_html__( 'Email sending', 'logical-forms' ) . '</h2><p>' . esc_html__( 'Applies to notifications from every form on this site. Changing this setting does not send existing queued emails.', 'logical-forms' ) . '</p>';

		if ( $data['error'] ) {
			$ui->notice( $data['error']->get_error_message(), 'error' );
		}

		if ( $data['saved'] ) {
			$ui->notice( __( 'Email sending settings saved.', 'logical-forms' ) );
		}

		if ( $data['delayed'] ) {
			$ui->notice( __( 'Background sending is delayed. Check site loopback requests and cron, or choose During submission for new emails. Pending emails can be processed from entry details.', 'logical-forms' ), 'warning' );
		}

		if ( $data['settings'] ) {
			echo '<form method="post" action="' . esc_url( Notifications::url( $form_id ) ) . '" data-email-delivery data-saved="' . ( $data['saved'] ? 'true' : 'false' ) . '" data-has-error="' . ( $data['error'] ? 'true' : 'false' ) . '">';

			$key_values = [
				'form_id'  => $form_id,
				'command'  => 'delivery',
				'version'  => $data['settings']['version'],
				'complete' => 1,
			];

			foreach ( $key_values as $key => $value ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
			}

			wp_nonce_field( 'lforms_email_delivery:' . $form_id, 'nonce', false );
			$ui->select(
				[
					'id'          => 'lforms-email-delivery-mode',
					'name'        => 'mode',
					'label'       => __( 'Sending mode', 'logical-forms' ),
					'value'       => $data['settings']['mode'],
					'options'     => [
						'background'  => __( 'Background', 'logical-forms' ),
						'synchronous' => __( 'During submission', 'logical-forms' ),
					],
					'description' => __( 'Background starts a separate request immediately and uses cron for recovery. During submission attempts email before showing the confirmation, which can make submission slower.', 'logical-forms' ),
				]
			);
			echo '<button type="submit" class="button lforms-button">' . esc_html__( 'Save sending settings', 'logical-forms' ) . '</button></form>';
		}

		echo '</section>';
	}
}
