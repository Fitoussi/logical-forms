<?php
/**
 * Exercise notification availability with accepted public merge values.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$checks = 0;
$assert = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	++$checks;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$snapshot = static function () use ( $wpdb ): array {
	$hashes = [];

	foreach ( Installer::tables() as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );

		if ( $wpdb->last_error ) {
			throw new RuntimeException( 'Could not verify the original records.' );
		}

		$hashes[ $table ] = hash( 'sha256', wp_json_encode( $rows ) );
	}

	return $hashes;
};
$baseline = $snapshot();
$admin    = get_current_user_id();
$form_id  = 0;
$mails    = [];
$payload  = [];
$capture  = static function ( $pre, array $mail ) use ( &$mails ): bool {
	$mails[] = $mail;
	return true;
};
$delivery = static function (): array {
	return [
		'mode'    => 'synchronous',
		'version' => 1,
	];
};
$schedule = static function (): bool {
	return false;
};
$observe  = static function ( array $message ) use ( &$payload ): array {
	$payload = $message;
	return $message;
};
$inject   = static function ( array $message ): array {
	$message['subject'] = "Unsafe\r\nBcc: injected@example.test";
	return $message;
};

add_filter( 'pre_wp_mail', $capture, PHP_INT_MAX, 2 );
add_filter( 'pre_option_lforms_email_delivery', $delivery );
add_filter( 'pre_schedule_event', $schedule );

try {
	$form    = $ok( API::create_form( [ 'title' => 'Notification suppression QA ' . wp_generate_uuid4() ] ) );
	$form_id = $form['id'];
	$form    = $ok( API::add_field( $form_id, [ 'type' => 'paragraph' ], [], $form['version'] ) )['form'];
	$form    = $ok( API::add_field( $form_id, [ 'type' => 'email' ], [], $form['version'] ) )['form'];
	$hook    = 'logical_forms_email_message_' . $form_id;
	add_filter( $hook, $observe );
	$settings = static function ( array $patch ) use ( &$form, $form_id, $ok ): void {
		$form = $ok( API::update_form_action( $form_id, 2, [ 'settings' => $patch ], $form['version'] ) )['form'];
	};
	$submit = static function ( string $value ) use ( &$form, $form_id, $ok, $assert, &$mails, $wpdb, $admin ): array {
		$before = count( $mails );
		wp_set_current_user( 0 );
		$_COOKIE[ Browser::COOKIE ] = str_repeat( 'b', 64 );

		try {
			$request             = $ok( Browser::issue( $form ) );
			$request['complete'] = $request['token'];
			$request['website']  = '';
			$request['fields']   = [ 1 => $value ];
			$result              = Loader::submissions()->request( $request );
			$assert( ! empty( $result['accepted'] ), 'Expected the public submission to be accepted. ' . ( $result['error'] ?? new WP_Error() )->get_error_message() );
		} finally {
			wp_set_current_user( $admin );
		}

		$entry = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i WHERE form_id=%d', Installer::entries_table(), $form_id ) );
		$query = $ok(
			API::query_action_runs(
				[
					'form_id'  => $form_id,
					'entry_id' => $entry,
				]
			)
		);
		$assert( 1 === count( $query['items'] ), 'Each submission produces one notification run.' );
		$assert( count( $mails ) <= $before + 1, 'Each submission can hand off at most one email.' );
		return [
			'entry' => $ok( API::get_entry( $entry ) ),
			'run'   => $query['items'][0],
			'mail'  => $mails[ $before ] ?? null,
		];
	};
	$settings(
		[
			'to_source' => 'static',
			'to_emails' => 'qa@example.test',
			'cc'        => 'copy@example.test',
			'bcc'       => 'blind@example.test',
		]
	);
	$normal = $submit( 'Normal & readable' );
	$assert( 'sent' === $normal['run']['status'] && [ 'qa@example.test' ] === $normal['mail']['to'], 'Ordinary mail keeps its configured recipient.' );
	$assert( str_contains( $normal['mail']['message'], '<table>' ) && str_contains( $normal['mail']['message'], 'Normal &amp; readable' ), 'Normal all-fields mail keeps its table and HTML escaping.' );
	$assert( in_array( 'Cc: copy@example.test', $normal['mail']['headers'], true ) && in_array( 'Bcc: blind@example.test', $normal['mail']['headers'], true ), 'Configured CC and BCC survive ordinary handoff.' );

	$large    = str_repeat( 'x', 280000 );
	$overflow = $submit( $large );
	$assert( 'sent' === $overflow['run']['status'] && str_contains( $overflow['mail']['message'], 'email size limit' ) && str_contains( $overflow['mail']['message'], '#' . $overflow['entry']['id'] ), 'Oversized default all-fields sends a short entry notice.' );
	$assert( $large === $overflow['entry']['field_values'][1] && strlen( $overflow['mail']['message'] ) < 512, 'The full paragraph remains in the entry.' );

	$settings(
		[
			'subject' => 'Subject {field:1}',
			'message' => '<p>Thanks.</p>',
		]
	);
	$lines = $submit( "First\r\nBcc: forged@example.test" );
	$assert( 'sent' === $lines['run']['status'] && 'Subject First Bcc: forged@example.test' === $lines['mail']['subject'], 'Multiline content is folded into a single subject.' );
	$assert( ! in_array( 'Bcc: forged@example.test', $lines['mail']['headers'], true ) && '<p>Thanks.</p>' === $lines['mail']['message'], 'The supplied subject text adds no header and leaves ordinary markup intact.' );
	$wide = $submit( str_repeat( 'é', 200 ) );
	$assert( 'sent' === $wide['run']['status'] && 254 === strlen( $wide['mail']['subject'] ) && 1 === preg_match( '//u', $wide['mail']['subject'] ), 'A long subject ends on a complete UTF-8 character within 255 bytes.' );

	$settings(
		[
			'subject' => 'Fixed subject',
			'message' => '{field:1}',
		]
	);
	$submit( 'a' );
	$boundary = str_repeat( 'x', 262145 - strlen( wp_json_encode( $payload ) ) );
	$edge     = $submit( $boundary );
	$assert( 'sent' === $edge['run']['status'] && $edge['mail']['message'] === $boundary && 262144 === strlen( wp_json_encode( $payload ) ), 'An envelope at the exact byte limit is sent intact.' );
	$over = $submit( $boundary . 'x' );
	$assert( 'sent' === $over['run']['status'] && str_contains( $over['mail']['message'], 'email size limit' ), 'One byte over the limit sends the notice.' );
	$encoded = $submit( str_repeat( 'é', 45000 ) );
	$assert( 'sent' === $encoded['run']['status'] && str_contains( $encoded['mail']['message'], 'email size limit' ), 'The budget includes JSON escaping of multibyte text.' );

	$settings( [ 'message' => str_repeat( '{field:1}', 100 ) ] );
	$expansions = 0;
	$count_tags = static function ( string $value, string $tag, array $entry, array $form, array $context ) use ( &$expansions, $form_id ): string {
		if ( 'field:1' === $tag && 'email_body' === $context['surface'] && $form_id === $form['id'] ) {
			++$expansions;
		}

		return $value;
	};
	add_filter( 'logical_forms_merge_tag_value', $count_tags, 10, 5 );

	try {
		$repeated = $submit( str_repeat( 'x', 120000 ) );
		$assert( 'sent' === $repeated['run']['status'] && 3 === $expansions && str_contains( $repeated['mail']['message'], 'email size limit' ), 'An oversized repeated tag stops expansion as soon as the limit is reached.' );
	} finally {
		remove_filter( 'logical_forms_merge_tag_value', $count_tags );
	}

	$settings(
		[
			'subject' => '{field:1}',
			'message' => '{field:1}',
		]
	);
	$empty = $submit( '' );
	$assert( 'sent' === $empty['run']['status'] && 'New submission' === $empty['mail']['subject'] && str_contains( $empty['mail']['message'], '#' . $empty['entry']['id'] ), 'An empty expansion sends a plain submission notice.' );

	add_filter( $hook, $inject, 20 );
	$blocked = $submit( 'Normal field value' );
	remove_filter( $hook, $inject, 20 );
	$assert( 'failed' === $blocked['run']['status'] && null === $blocked['mail'], 'Strict validation still rejects unsafe headers from an extension.' );
	$settings(
		[
			'to_source'   => 'field',
			'to_field_id' => 2,
		]
	);
	$missing = $submit( 'No recipient selected' );
	$assert( 'failed' === $missing['run']['status'] && null === $missing['mail'], 'An empty recipient never redirects to another address.' );
} finally {
	if ( $form_id ) {
		remove_filter( $hook ?? '', $observe );
		remove_filter( $hook ?? '', $inject, 20 );
		$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form_id ) );

		foreach ( $entries as $id ) {
			$entry = $ok( API::get_entry( (int) $id ) );
			$ok( API::delete_entry( $entry['id'], $entry['version'] ) );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $form_id ] );
	}

	remove_filter( 'pre_wp_mail', $capture, PHP_INT_MAX );
	remove_filter( 'pre_option_lforms_email_delivery', $delivery );
	remove_filter( 'pre_schedule_event', $schedule );
	$assert( $baseline === $snapshot(), 'Existing forms, entries, indexes and runs match their original fingerprints.' );
}

echo $checks . " notification and preservation checks passed.\n";
