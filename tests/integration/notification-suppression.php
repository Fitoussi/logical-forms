<?php
/**
 * Exercise notification availability with accepted public merge values.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Action;
use LogicalForms\Actions\Providers\Email;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Definition;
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
$quota_addresses = [];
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
	$form    = $ok( API::add_field( $form_id, [ 'type' => 'text' ], [], $form['version'] ) )['form'];
	$hook    = 'logical_forms_email_message_' . $form_id;
	add_filter( $hook, $observe );
	$settings = static function ( array $patch ) use ( &$form, $form_id, $ok ): void {
		$form = $ok( API::update_form_action( $form_id, 2, [ 'settings' => $patch ], $form['version'] ) )['form'];
	};
	$submit = static function ( string $value, string $address = '' ) use ( &$form, $form_id, $ok, $assert, &$mails, $wpdb, $admin ): array {
		$before = count( $mails );
		wp_set_current_user( 0 );
		$_COOKIE[ Browser::COOKIE ] = str_repeat( 'b', 64 );

		try {
			$request             = $ok( Browser::issue( $form ) );
			$request['complete'] = $request['token'];
			$request['website']  = '';
			$request['fields']   = [
				1 => $value,
				3 => $address,
			];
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
			'to'  => 'qa@example.test',
			'cc'  => 'copy@example.test',
			'bcc' => 'blind@example.test',
		]
	);
	$normal = $submit( 'Normal & readable' );
	$assert( 'sent' === $normal['run']['status'] && [ 'qa@example.test' ] === $normal['mail']['to'], 'Ordinary mail keeps its configured recipient.' );
	$assert( str_contains( $normal['mail']['message'], '<table ' ) && str_contains( $normal['mail']['message'], 'Normal &amp; readable' ), 'Normal all-fields mail keeps its table and HTML escaping.' );
	$assert( in_array( 'Cc: copy@example.test', $normal['mail']['headers'], true ) && in_array( 'Bcc: blind@example.test', $normal['mail']['headers'], true ), 'Configured CC and BCC survive ordinary handoff.' );

	$addon_fields = static function ( array $fields, string $type, array $form ) use ( $form_id ): array {
		if ( 'email' === $type && $form_id === $form['id'] ) {
			$fields['qa_subject_prefix'] = [
				'type'       => 'text',
				'value_type' => 'string',
				'label'      => 'QA subject prefix',
				'max_bytes'  => 20,
			];
		}

		return $fields;
	};
	$addon_message = static function ( array $message, array $action ): array {
		$message['subject'] = $action['settings']['qa_subject_prefix'] . ' ' . $message['subject'];
		return $message;
	};
	add_filter( 'logical_forms_action_settings_fields', $addon_fields, 10, 3 );
	add_filter( $hook, $addon_message, 15, 2 );

	try {
		$settings( [
			'qa_subject_prefix' => '[Add-on]',
			'subject'           => 'QA notification',
		] );
		$active = $submit( 'With add-on' );
		$assert( 'sent' === $active['run']['status'] && '[Add-on] QA notification' === $active['mail']['subject'], 'An active add-on can save and use a declared setting on an Email notification.' );
		$invalid = API::update_form_action( $form_id, 2, [ 'settings' => [ 'qa_subject_prefix' => str_repeat( 'x', 21 ) ] ], $form['version'] );
		$assert( is_wp_error( $invalid ) && $form === $ok( API::get_form( $form_id ) ), 'The active add-on setting still follows its declared validation rules.' );

		remove_filter( 'logical_forms_action_settings_fields', $addon_fields );
		remove_filter( $hook, $addon_message, 15 );
		$fields = $ok( Loader::actions()->type_fields( $form_id, 'email' ) );
		$assert( ! isset( $fields['qa_subject_prefix'] ), 'The add-on control is unavailable when its declaration is removed.' );

		$document = $form['definition'];
		$document['actions']['items'][2]['settings']['to_field_id'] = 2;
		$assert( 1 === $wpdb->update( Installer::table(), [ 'definition' => Definition::json( $document ) ], [ 'id' => $form_id ] ), 'Seed an unused older setting beside a valid current recipient.' );
		$form = $ok( API::get_form( $form_id ) );
		$core = array_intersect_key( $form['definition']['actions']['items'][2]['settings'], $fields );
		$core['subject'] = 'Edited without add-on';
		$editor = new ActionSettings();
		$data   = $editor->prepare(
			[
				'form'    => $form,
				'tab'     => Notifications::screen(),
				'section' => 'notifications',
			],
			'2'
		);
		$post   = [
			'_wpnonce'          => wp_create_nonce( 'lforms_action_settings:' . $form_id . ':notifications:2:save' ),
			'action_id'         => '2',
			'version'           => (string) $form['version'],
			'command'           => 'save',
			'name'              => 'QA notification',
			'enabled'           => '1',
			'settings'          => $core,
			'conditional_logic' => wp_json_encode( $data['item']['conditional_logic'] ?? Action::condition_defaults() ),
			'complete'          => '1',
		];
		$form = $ok( $editor->process( $post, $data ) )['form'];
		$saved = $form['definition']['actions']['items'][2]['settings'];
		$assert( '[Add-on]' === $saved['qa_subject_prefix'] && 2 === $saved['to_field_id'], 'Native Save preserves both unavailable saved values.' );

		$inactive = $submit( 'Without add-on' );
		$assert( 'sent' === $inactive['run']['status'] && 'Edited without add-on' === $inactive['mail']['subject'] && [ 'qa@example.test' ] === $inactive['mail']['to'], 'An inactive add-on and an unused key do not block the current email.' );

		$undeclared_keys = [
			'qa_subject_prefix',
			'qa_undeclared',
		];

		foreach ( $undeclared_keys as $key ) {
			$invalid = API::update_form_action( $form_id, 2, [ 'settings' => [ $key => 'Forged' ] ], $form['version'] );
			$assert( is_wp_error( $invalid ) && $form === $ok( API::get_form( $form_id ) ), 'The settings patch cannot add or modify an undeclared value.' );
		}

		$document = $form['definition'];
		$document['actions']['items'][2]['settings'] = array_replace( $core, [ 'subject' => 'Full definition edit' ] );
		$form = $ok( API::update_form( $form_id, [ 'definition' => $document ], $form['version'] ) );
		$assert( '[Add-on]' === $form['definition']['actions']['items'][2]['settings']['qa_subject_prefix'], 'A full definition edit also preserves an omitted unavailable value.' );

		add_filter( 'logical_forms_action_settings_fields', $addon_fields, 10, 3 );
		add_filter( $hook, $addon_message, 15, 2 );
		$fields = $ok( Loader::actions()->type_fields( $form_id, 'email' ) );
		$assert( isset( $fields['qa_subject_prefix'] ), 'Reactivation restores the previously saved control.' );
		$reactivated = $submit( 'With reactivated add-on' );
		$assert( 'sent' === $reactivated['run']['status'] && '[Add-on] Full definition edit' === $reactivated['mail']['subject'], 'A reactivated add-on uses its previously saved value.' );

		$stored = $form['definition']['actions']['items'][2]['settings'];
		unset( $stored['to'] );
		$provider = new Email( [ 'settings' => $stored ] );
		$assert( is_wp_error( $provider->validate( $form ) ), 'An obsolete recipient key cannot stand in for a missing Send to value.' );
	} finally {
		remove_filter( 'logical_forms_action_settings_fields', $addon_fields );
		remove_filter( $hook, $addon_message, 15 );
	}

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
	$assert( 'sent' === $edge['run']['status'] && $edge['mail']['message'] === '<p>' . $boundary . '</p>' && 262144 === strlen( wp_json_encode( $payload ) ), 'An envelope at the exact byte limit is sent intact with paragraph markup.' );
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
	$settings( [ 'to' => '{field:2}' ] );
	$missing = $submit( 'No recipient selected' );
	$assert( 'failed' === $missing['run']['status'] && null === $missing['mail'], 'An empty recipient never redirects to another address.' );

	$recipient         = 'notification-' . wp_generate_uuid4() . '@example.test';
	$other_recipient   = 'notification-' . wp_generate_uuid4() . '@example.test';
	$quota_addresses   = [ $recipient, $other_recipient ];
	$administrator     = get_option( 'admin_email' );
	$address_limit     = defined( 'LFORMS_NOTIFICATION_ADDRESS_HOURLY_LIMIT' ) ? LFORMS_NOTIFICATION_ADDRESS_HOURLY_LIMIT : 3;
	$form_limit        = defined( 'LFORMS_NOTIFICATION_FORM_HOURLY_LIMIT' ) ? LFORMS_NOTIFICATION_FORM_HOURLY_LIMIT : 60;
	$variable_headers  = [ 'to', 'cc', 'bcc' ];
	$fixed_headers     = [
		'to'         => '{admin_email}',
		'cc'         => 'copy@example.test',
		'bcc'        => '',
		'reply_to'   => '{field:3}',
		'from_name'  => '{field:1}',
		'from_email' => '{admin_email}',
	];

	for ( $index = 0; $index < $address_limit; ++$index ) {
		$header = $variable_headers[ $index % count( $variable_headers ) ];
		$settings( [ $header => 'to' === $header ? '{admin_email}, {field:3}' : '{field:3}' ] + $fixed_headers );
		$result = $submit( 'QA sender', $recipient );
		$assert( 'sent' === $result['run']['status'] && in_array( 'Reply-To: ' . $recipient, $result['mail']['headers'], true ), 'A submitted Text field can supply a recipient and Reply-To.' );
		$assert( in_array( 'From: QA sender <' . $administrator . '>', $result['mail']['headers'], true ), 'The configured From name and From email tags resolve at handoff.' );
		$assert( in_array( $administrator, $result['mail']['to'], true ), 'The fixed administrator remains a To recipient.' );
		$assert( in_array( $recipient, $payload[ $header ], true ), 'The tag reaches the selected recipient header.' );
	}

	$settings( [ 'bcc' => '{field:3}' ] + $fixed_headers );
	$limited = $submit( 'QA sender', strtoupper( $recipient ) );
	$assert( 'skipped' === $limited['run']['status'] && 'notification_rate_limited' === $limited['run']['last_error_code'] && null === $limited['mail'], 'To, CC and BCC share the per-address allowance across case variants.' );
	$allowed = $submit( 'QA sender', $other_recipient );
	$assert( 'sent' === $allowed['run']['status'], 'A fixed administrator address does not exhaust the allowance for a different visitor.' );

	$form_counter = 'lforms_notification_quota_' . gmdate( 'YmdH' ) . '_form_' . $form_id;
	$assert( (string) ( $address_limit + 1 ) === $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $wpdb->options, $form_counter ) ), 'Each admitted variable-recipient message reserves one form allowance.' );
	$wpdb->update( $wpdb->options, [ 'option_value' => $form_limit ], [ 'option_name' => $form_counter ] );
	$form_limited = $submit( 'QA sender', $other_recipient );
	$assert( 'skipped' === $form_limited['run']['status'] && 'notification_rate_limited' === $form_limited['run']['last_error_code'] && null === $form_limited['mail'], 'The exhausted form allowance blocks another visitor-derived copy.' );

	$settings( $fixed_headers );
	$admin_mail = $submit( 'QA sender', $recipient );
	$assert( 'sent' === $admin_mail['run']['status'] && [ $administrator ] === $admin_mail['mail']['to'], 'A fixed administrator notification sends after both quotas are exhausted.' );
	$invalid = $submit( 'QA sender', 'invalid-address' );
	$assert( 'failed' === $invalid['run']['status'] && null === $invalid['mail'], 'An invalid resolved Reply-To fails the notification while accepting the entry.' );

	$settings( [ 'bcc' => '{field:1}' ] + $fixed_headers );
	$injected = $submit( "copy@example.test\r\nBcc: injected@example.test" );
	$assert( 'failed' === $injected['run']['status'] && null === $injected['mail'], 'A merge tag cannot inject a new header.' );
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

		$quota_hours = [
			time() - HOUR_IN_SECONDS,
			time(),
		];

		foreach ( $quota_hours as $time ) {
			$window = 'lforms_notification_quota_' . gmdate( 'YmdH', $time ) . '_';
			$wpdb->delete( $wpdb->options, [ 'option_name' => $window . 'form_' . $form_id ] );

			foreach ( $quota_addresses as $address ) {
				$hash = hash_hmac( 'sha256', 'notification-recipient:' . get_current_blog_id() . ':' . $address, wp_salt( 'nonce' ) );
				$wpdb->delete( $wpdb->options, [ 'option_name' => $window . 'to_' . $hash ] );
			}
		}
	}

	remove_filter( 'pre_wp_mail', $capture, PHP_INT_MAX );
	remove_filter( 'pre_option_lforms_email_delivery', $delivery );
	remove_filter( 'pre_schedule_event', $schedule );
	$assert( $baseline === $snapshot(), 'Existing forms, entries, indexes and runs match their original fingerprints.' );
}

echo $checks . " notification and preservation checks passed.\n";
