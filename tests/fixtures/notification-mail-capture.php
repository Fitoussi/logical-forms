<?php
/**
 * Opt-in local QA capture; never loaded by the distributed plugin.
 *
 * @package LogicalForms\Tests
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	return;
}

// phpcs:disable WordPress.WP.AlternativeFunctions, WordPress.DB.DirectDatabaseQuery -- Private fixture capture; no owner email interception.
$notification_qa_ledger = WP_PLUGIN_DIR . '/logical-forms/.cache/notification-fixtures.json';

if ( ! file_exists( $notification_qa_ledger ) ) {
	return;
}

if ( ! defined( 'DISABLE_WP_CRON' ) ) {
	define( 'DISABLE_WP_CRON', true );
}

$notification_qa_owned = static function ( array $ids ) use ( $notification_qa_ledger ): bool {
	global $wpdb;
	$fixture = json_decode( file_get_contents( $notification_qa_ledger ), true );

	foreach ( $ids as $id ) {
		$form_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT form_id FROM {$wpdb->prefix}logical_forms_action_runs WHERE id=%d", $id ) );

		if ( ! in_array( $form_id, $fixture['forms'] ?? [], true ) ) {
			return false;
		}
	}

	return (bool) $ids;
};
add_filter(
	'pre_wp_mail',
	static function ( $result, $mail ) use ( $notification_qa_owned ) {
		$headers = is_array( $mail['headers'] ) ? implode( "\n", $mail['headers'] ) : (string) $mail['headers'];

		if ( preg_match( '/X-Logical-Forms-Run:\s*(\d+)/', $headers, $run_match ) && $notification_qa_owned( [ (int) $run_match[1] ] ) ) {
			file_put_contents( WP_PLUGIN_DIR . '/logical-forms/.cache/notification-mail-capture.log', $run_match[1] . "\n", FILE_APPEND | LOCK_EX );
			return true;
		}

		return $result;
	},
	-10000,
	2
);
add_filter(
	'logical_forms_action_background_request',
	static fn( $allowed, $ids ) => $notification_qa_owned( $ids ) ? false : $allowed,
	10,
	2
);
