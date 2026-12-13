<?php
/**
 * Native site-wide sending preference on the plugin Settings page.
 *
 * @package LogicalForms\Admin\Settings
 */

namespace LogicalForms\Admin\Settings;

use LogicalForms\Http\RequestFields;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\HelpLinks;
use LogicalForms\Entries\Storage;
use LogicalForms\Notifications\Delivery;
use LogicalForms\Actions\RunStorage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Separate the site preference from form-action saves and their edit versions.
 */
final class EmailTab {

	/**
	 * Owned controls for delivery preference commands.
	 *
	 * @var string[]
	 */
	private const COMMAND_KEYS = [
		'nonce',
		'command',
		'mode',
		'version',
		'complete',
	];

	/**
	 * Verify an explicit site setting command independently of any form.
	 *
	 * @param array $input Unslashed native POST command.
	 *
	 * @return array|\WP_Error Committed preference or guarded error.
	 */
	public function process( array $input ) {
		$allowed_input_keys = self::COMMAND_KEYS;

		if (
			array_diff( array_keys( $input ), $allowed_input_keys )
			|| 'delivery' !== ( $input['command'] ?? null )
			|| '1' !== ( $input['complete'] ?? null )
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( sanitize_text_field( $input['nonce'] ), 'lforms_email_delivery' )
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
	 * @return array Native page state.
	 */
	public function load(): array {
		Page::enqueue();
		$file = 'build/js/email-delivery.min.js';
		wp_enqueue_script( 'logical-forms-email-delivery', LFORMS_URL . $file, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );

		$settings = Delivery::settings();
		$data     = [
			'settings' => is_wp_error( $settings ) ? [] : $settings,
			'error'    => is_wp_error( $settings ) ? $settings : null,
			'saved'    => false,
			'delayed'  => (bool) get_transient( 'lforms_worker_dispatch_error' ),
		];

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Fixed native method comparison.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- process() checks capability, command, nonce and held version.
			$unexpected_keys = array_diff( array_keys( $_POST ), self::COMMAND_KEYS );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native processor verifies proof and permissions before any command.
			$input = wp_unslash( array_intersect_key( $_POST, array_flip( self::COMMAND_KEYS ) ) );

			if ( 'delivery' === ( $input['command'] ?? null ) ) {
				$result = $unexpected_keys
					? Storage::error( 'logical_forms_delivery_request', __( 'This email sending request could not be verified. Reload before saving.', 'logical-forms' ), 403 )
					: $this->process( $input );

				if ( ! is_wp_error( $result ) ) {
					$token = bin2hex( random_bytes( 16 ) );
					set_transient(
						'lforms_delivery_receipt_' . hash( 'sha256', $token ),
						[
							'user'    => get_current_user_id(),
							'version' => $result['version'],
						],
						MINUTE_IN_SECONDS
					);
					wp_safe_redirect( add_query_arg( 'delivery_receipt', $token, self::url() ), 303 );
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
		$token = RequestFields::query_text( 'delivery_receipt' );

		if ( ! $data['error'] && preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			$proof         = get_transient( 'lforms_delivery_receipt_' . hash( 'sha256', $token ) );
			$data['saved'] = is_array( $proof ) && get_current_user_id() === $proof['user'] && $data['settings']['version'] === $proof['version'];
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read only a bounded delayed-work flag, never mail content or recipients.
		$data['delayed'] = $data['delayed'] || (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i WHERE type='email' AND status='queued' AND next_attempt_at<%s LIMIT 1", RunStorage::table(), gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) ) );
		return [ 'data' => $data ];
	}

	/**
	 * Return the single site-wide email settings destination.
	 *
	 * @return string Global Email tab URL.
	 */
	public static function url(): string {
		return add_query_arg(
			[
				'page'       => 'logical-forms-settings',
				'lforms_tab' => 'email',
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Render the native sending form on the global Email tab.
	 *
	 * @param array    $view Prepared state.
	 * @param Controls $ui Existing shared controls.
	 *
	 * @return void
	 */
	public static function render( array $view, Controls $ui ): void {
		$data = $view['data'];
		echo '<section class="logical-forms-plugin-settings logical-forms-email-settings" aria-label="' . esc_attr__( 'Email', 'logical-forms' ) . '">';
		echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'Email', 'logical-forms' ) . '</h2>';
		echo '<p>' . esc_html__( 'Applies to notifications from every form on this site. Changing this setting does not send existing queued emails.', 'logical-forms' ) . '</p>';
		HelpLinks::render(
			[
				[
					'label' => __( 'About email sending', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/email-sending-settings/',
				],
			]
		);

		if ( $data['error'] ) {
			$ui->notice( $data['error']->get_error_message(), 'error' );
		}

		if ( $data['saved'] ) {
			$ui->notice( __( 'Email sending settings saved.', 'logical-forms' ) );
		}

		if ( $data['delayed'] ) {
			$ui->notice( __( 'Background sending is delayed. Check site loopback requests and cron, or choose During submission for new emails. To process queued emails, go to Tools → Maintenance and choose Process pending actions.', 'logical-forms' ), 'warning' );
			HelpLinks::render(
				[
					[
						'label' => __( 'Troubleshoot delayed notifications', 'logical-forms' ),
						'url'   => 'https://logicalforms.io/docs/troubleshoot-notification-email/#queue',
					],
				]
			);
		}

		if ( $data['settings'] ) {
			echo '<div class="logical-forms-plugin-sections"><section class="logical-forms-plugin-section" aria-labelledby="logical-forms-email-delivery-title"><h3 id="logical-forms-email-delivery-title">' . esc_html__( 'Delivery', 'logical-forms' ) . '</h3><div>';
			echo '<form method="post" action="' . esc_url( self::url() ) . '" data-email-delivery data-saved="' . ( $data['saved'] ? 'true' : 'false' ) . '" data-has-error="' . ( $data['error'] ? 'true' : 'false' ) . '">';

			$key_values = [
				'command'  => 'delivery',
				'version'  => $data['settings']['version'],
				'complete' => 1,
			];

			foreach ( $key_values as $key => $value ) {
				echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
			}

			wp_nonce_field( 'lforms_email_delivery', 'nonce', false );
			$ui->select(
				[
					'id'          => 'logical-forms-email-delivery-mode',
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
			echo '<div class="logical-forms-save"><button type="submit" class="button button-primary logical-forms-button">' . esc_html__( 'Save settings', 'logical-forms' ) . '</button></div></form>';
			echo '</div></section></div>';
		}

		echo '</section>';
	}
}
