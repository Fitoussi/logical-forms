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

		$from_name = static fn() => $message['from_name'];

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
