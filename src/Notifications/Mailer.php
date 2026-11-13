<?php
/**
 * WordPress mail handoff with typed headers and bounded outcomes.
 *
 * @package LogicalForms\Notifications
 */

namespace LogicalForms\Notifications;

use LogicalForms\Uploads;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Leave SMTP transport to WordPress and its configured mail plugins.
 */
final class Mailer {

	/**
	 * Maximum raw file size in one message, before mail transport encoding.
	 */
	private const MAX_ATTACHMENT_BYTES = 10000000;

	/**
	 * Maximum number of files handed off in one message.
	 */
	private const MAX_ATTACHMENTS = 50;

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
		$files     = self::attachments( $message['attachment_ids'] ?? [], $context );

		if ( $message['from_name'] ) {
			add_filter( 'wp_mail_from_name', $from_name );
		}

		try {
			$sent = wp_mail( $message['to'], $message['subject'], $message['message'], $headers, $files );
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

	/**
	 * Resolve still-owned files for WordPress mail using their submitted names.
	 *
	 * @param int[] $ids Attachment IDs from the prepared email.
	 * @param array $context Run identity.
	 *
	 * @return array Display filenames mapped to local paths.
	 */
	private static function attachments( array $ids, array $context ): array {
		$files     = [];
		$remaining = self::MAX_ATTACHMENT_BYTES;

		foreach ( array_unique( $ids ) as $id ) {
			if ( count( $files ) >= self::MAX_ATTACHMENTS || $remaining <= 0 ) {
				break;
			}

			$file = Uploads::entry_file( $id, $context['entry_id'], $context['form_id'] );

			if ( ! $file ) {
				continue;
			}

			// The file can be removed after the ownership and readability checks.
			$size = @filesize( $file['path'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A vanished attachment is skipped.

			if ( false === $size || $size < 1 || $size > $remaining ) {
				continue;
			}

			$name = $file['name'];
			$stem = pathinfo( $name, PATHINFO_FILENAME );
			$ext  = pathinfo( $name, PATHINFO_EXTENSION );

			for ( $suffix = 2; isset( $files[ $name ] ); ++$suffix ) {
				$name = $stem . '-' . $suffix . '.' . $ext;
			}

			$files[ $name ] = $file['path'];
			$remaining     -= $size;
		}

		return $files;
	}
}
