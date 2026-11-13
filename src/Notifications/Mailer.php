<?php
/**
 * WordPress mail handoff with typed headers and bounded outcomes.
 *
 * @package LogicalForms\Notifications
 */

namespace LogicalForms\Notifications;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Leave SMTP transport to WordPress and its configured mail plugins.
 */
final class Mailer {

	/**
	 * Validated sender name for this handoff.
	 *
	 * @var string
	 */
	private string $sender_name;

	/**
	 * Capture one handoff's sender without shared mutable filter state.
	 *
	 * @param string $sender_name Validated sender name for this handoff.
	 */
	private function __construct( string $sender_name ) {
		$this->sender_name = $sender_name;
	}

	/**
	 * Supply the captured sender name through a removable WordPress callback.
	 *
	 * @return string Sender name for this handoff only.
	 */
	public function filter_from_name(): string {
		return $this->sender_name;
	}

	/**
	 * Hand off one envelope; true is not inbox delivery.
	 *
	 * @param array $message Validated typed mail data.
	 * @param array $context Run identity.
	 *
	 * @return array Safe sent/failed outcome.
	 */
	public static function send( array $message, array $context ): array {
		$headers = [
			'Content-Type: text/html; charset=UTF-8',
			'X-Logical-Forms-Run: ' . $context['run_id'],
		];

		if ( $message['from_email'] ) {
			$headers[] = 'From: ' . ( $message['from_name'] ? $message['from_name'] . ' <' . $message['from_email'] . '>' : $message['from_email'] );
		}

		if ( $message['reply_to'] ) {
			$headers[] = 'Reply-To: ' . $message['reply_to'];
		}

		$key_labels = [
			'cc'  => 'Cc',
			'bcc' => 'Bcc',
		];

		foreach ( $key_labels as $key => $label ) {
			if ( $message[ $key ] ) {
				$headers[] = $label . ': ' . implode( ',', $message[ $key ] );
			}
		}

		$sender    = new self( $message['from_name'] );
		$from_name = [ $sender, 'filter_from_name' ];

		if ( $message['from_name'] ) {
			add_filter( 'wp_mail_from_name', $from_name );
		}

		try {
			$sent = wp_mail( $message['to'], $message['subject'], $message['message'], $headers );
		} finally {
			if ( $message['from_name'] ) {
				remove_filter( 'wp_mail_from_name', $from_name );
			}
		}

		return [
			'status' => $sent ? 'sent' : 'failed',
			'code'   => $sent ? '' : 'mail_handoff_failed',
		];
	}
}
