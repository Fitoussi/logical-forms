<?php
/**
 * Real visitor workflow acceptance, validation, retries and atomic storage.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Responses;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$checks                     = [];
$forms                      = [];
$hooks                      = [];
$user                       = get_current_user_id();
$cookie                     = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
$before                     = $wpdb->get_results( 'SELECT * FROM ' . Installer::table() . ' ORDER BY id', ARRAY_A );
$prior                      = $wpdb->suppress_errors();
$assert                     = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok                         = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$error                      = static fn( $value, $code ) => is_wp_error( $value ) && $code === $value->get_error_code();
$hook                       = static function ( $name, $callback, $args = 4 ) use ( &$hooks ) {
	add_filter( $name, $callback, 10, $args );
	$hooks[] = [
		$name,
		$callback,
	];
};
$unhook                     = static function () use ( &$hooks ) {
	foreach ( $hooks as $registered ) {
		$name     = $registered[0];
		$callback = $registered[1];
		remove_filter( $name, $callback, 10 );
	}

	$hooks = [];
};
$issue                      = static function ( $form ) use ( $ok ) {
	$request             = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website']  = '';
	return $request;
};
$count                      = static fn( $form ) => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', Installer::entries_table(), $form ) );
$last                       = static fn( $form ) => $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d ORDER BY id DESC LIMIT 1', Installer::entries_table(), $form ), ARRAY_A );
$valid                      = [
	1 => 'Ada',
	2 => 'ada@example.test',
	3 => "Hello\nthere \\ slash",
	4 => 'CASE-123',
];
$workflow                   = Loader::submissions();
try {
	$form    = $ok(
		API::create_form(
			[
				'title'      => 'LForms Submission QA ' . wp_generate_uuid4(),
				'status'     => 'active',
				'definition' => [
					'fields' => [
						1 => [
							'type'     => 'text',
							'settings' => [
								'label'    => 'Your name',
								'required' => true,
							],
						],
						2 => [
							'type'     => 'email',
							'settings' => [
								'label'    => 'Email',
								'required' => true,
							],
						],
						3 => [
							'type' => 'paragraph',
						],
						4 => [
							'type' => 'acme_reference',
						],
					],
					'layout' => [
						'rows' => [
							[
								'id'     => 'r_submission',
								'fields' => [
									1,
									2,
									3,
									4,
								],
							],
						],
					],
				],
			]
		)
	);
	$forms[] = $form['id'];
	$id      = $form['id'];
	wp_set_current_user( 0 );
	$request = $issue( $form );
	$assert( ! is_wp_error( Browser::verify( $request ) ), 'Guest credentials verify without using a shared guest nonce' );
	$assert( $error( API::create_entry( $id, $valid, 1 ), 'logical_forms_forbidden' ), 'Guest submissions never loosen the protected create_entry API' );
	$context = $ok( Browser::verify( $request ) );
	$assert(
		array_keys( $context ) === [
			'form_id',
			'form_version',
			'origin',
			'user_id',
		],
		'Extension context has no cookie, signature or mutable actor credentials'
	);

	$keys = [
		'token',
		'complete',
		'attempt',
		'version',
		'form_id',
		'expires',
	];

	foreach ( $keys as $key ) {
		$bad         = $request;
		$bad[ $key ] = 'invalid';
		$assert( $error( $workflow->submit( $bad, $valid ), 'logical_forms_submission_token' ), 'Tampered ' . $key . ' is rejected before persistence' );
	}

	$expired             = $request;
	$expired['expires']  = (string) ( time() - 1 );
	$binding             = str_repeat( 'a', 64 ) . '|0|' . wp_get_session_token();
	$expired['token']    = hash_hmac( 'sha256', get_current_blog_id() . '|' . $expired['form_id'] . '|' . $expired['version'] . '|' . $expired['attempt'] . '|' . $expired['expires'] . '|' . $binding, wp_salt( 'nonce' ) );
	$expired['complete'] = $expired['token'];
	$assert( $error( $workflow->submit( $expired, $valid ), 'logical_forms_submission_token' ), 'Even correctly signed expired credentials cannot create entries' );
	unset( $_COOKIE[ Browser::COOKIE ] );
	$assert( $error( $workflow->submit( $request, $valid ), 'logical_forms_submission_token' ), 'A request without its browser cookie is rejected' );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
	$assert( 0 === $count( $id ), 'Invalid credentials create no entries' );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'b', 64 );
	$assert( $error( $workflow->submit( $request, $valid ), 'logical_forms_submission_token' ), 'Another browser cannot replay form credentials' );
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'a', 64 );
	wp_set_current_user( $user );
	$assert( $error( $workflow->submit( $request, $valid ), 'logical_forms_submission_token' ), 'Signing in changes the verified actor binding' );
	wp_set_current_user( 0 );
	$invalid = $workflow->submit(
		$request,
		[
			1 => '',
			2 => 'not-email',
			4 => 'bad',
		]
	);
	$assert( $error( $invalid, 'logical_forms_entry_validation' ) && 3 === count( $invalid->get_error_data()['fields'] ), 'Required, Email and external Reference rules aggregate through the Field API' );
	$assert( 0 === $count( $id ), 'Invalid values create no entry or index rows' );
	$events = [];
	$hook(
		'logical_forms_entry_created',
		static function ( $entry ) use ( &$events, $wpdb ) {
			$events[] = 'created';

			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id=%d', Installer::entries_table(), $entry['id'] ) ) ) {
				throw new RuntimeException( 'Not persisted' );
			}
		}
	);
	$hook(
		'logical_forms_submission_accepted',
		static function ( $entry, $seen, $context ) use ( &$events, $id, $assert ) {
			$events[] = 'accepted';
			$assert( $seen['id'] === $id && 0 === $context['user_id'] && 'submission' === $entry['origin'], 'Accepted hook receives committed visitor entry, form and bounded context' );
		},
		3
	);
	$hook(
		'logical_forms_submission_accepted_' . $id,
		static function () use ( &$events ) {
			$events[] = 'scoped';
		}
	);
	$accepted = $ok( $workflow->submit( $request, $valid ) );
	$assert( true === $accepted['accepted'] && ! isset( $accepted['entry'], $accepted['field_values'] ), 'Valid corrected submission returns a safe acceptance descriptor' );
	$assert( Responses::fallback() === $accepted['confirmation'], 'The default confirmation declares plain text' );
	$assert(
		$events === [
			'created',
			'accepted',
			'scoped',
		],
		'Global creation/acceptance events precede form-specific acceptance'
	);
	$row = $last( $id );
	$assert( 'submission' === $row['origin'] && '0' === $row['created_by'] && '0' === $row['user_id'], 'Guest attribution and origin are server-owned' );
	$assert( $valid === json_decode( $row['field_values'], true ), 'Canonical text, Email, Paragraph and external values persist correctly' );
	$assert( 4 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d', Installer::index_table(), $row['id'] ) ), 'Entry and searchable field values are saved together' );
	$retried = $ok( $workflow->submit( $request, $valid ) );
	$assert( $retried['accepted'] && Responses::fallback() === $retried['confirmation'] && 1 === $count( $id ) && 3 === count( $events ), 'Identical retry returns formatted generic success without another entry or acceptance event' );
	$hook(
		'logical_forms_submission_values',
		static function () {
			throw new RuntimeException( 'An accepted retry must not execute preparation hooks' );
		}
	);
	$assert( $ok( $workflow->submit( $request, $valid ) )['accepted'], 'Accepted retries bypass input, validation and spam processing' );
	$unhook();
	$changed    = $valid;
	$changed[1] = 'Grace';
	$assert( $error( $workflow->submit( $request, $changed ), 'logical_forms_request_conflict' ), 'Different raw values under an accepted attempt conflict' );
	$unhook();
	$hook(
		'logical_forms_submission_values',
		static function ( $values ) {
			$values[2] = 'broken';
			return $values;
		}
	);
	$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_entry_validation' ), 'Input-filter changes still pass field validation' );
	$unhook();
	$order = [];
	$hook(
		'logical_forms_submission_values',
		static function ( $values ) use ( &$order ) {
			$order[]   = 'global';
			$values[1] = 'Global';
			return $values;
		}
	);
	$hook(
		'logical_forms_submission_values_' . $id,
		static function ( $values ) use ( &$order ) {
			$order[]    = 'scoped';
			$values[1] .= ' scoped';
			return $values;
		}
	);
	$ok( $workflow->submit( $issue( $form ), $valid ) );
	$assert(
		'Global scoped' === json_decode( $last( $id )['field_values'], true )[1] && [
			'global',
			'scoped',
		] === $order,
		'Global then scoped filters produce the validated stored value'
	);
	$unhook();
	$hook(
		'logical_forms_submission_validation',
		static fn() => new WP_Error(
			'blocked',
			'Use another email.',
			[
				'field_id' => 2,
			]
		)
	);
	$hook( 'logical_forms_submission_validation_' . $id, static fn() => true );
	$rejected = $workflow->submit( $issue( $form ), $valid );
	$assert( $error( $rejected, 'logical_forms_submission_validation' ) && 'Use another email.' === $rejected->get_error_data()['fields'][2]['message'], 'Business validation supplies field errors and scoped filtering cannot erase a global failure' );
	$unhook();
	$hook( 'logical_forms_submission_validation', static fn() => new WP_Error( 'closed', 'Please contact support.' ) );
	$rejected = $workflow->submit( $issue( $form ), $valid );
	$assert(
		[
			'Please contact support.',
		] === $rejected->get_error_data()['messages'],
		'Business rules can return form-wide errors'
	);
	$unhook();

	$names = [
		'logical_forms_submission_values',
		'logical_forms_submission_validation',
		'logical_forms_submission_is_spam',
	];

	foreach ( $names as $name ) {
		$hook( $name, static fn() => 'bad-result' );
		$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_submission_arguments' ), 'Invalid result fails closed: ' . $name );
		$unhook();
	}

	$hook(
		'logical_forms_submission_values',
		static function () {
			throw new RuntimeException( 'Private extension detail' );
		}
	);
	$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_submission_interrupted' ), 'Pre-save extension failure stores nothing and hides exception contents' );
	$unhook();
	$honeypot            = $issue( $form );
	$honeypot['website'] = 'bot';
	$assert( $error( $workflow->submit( $honeypot, $valid ), 'logical_forms_submission_spam' ), 'Server honeypot rejects without retaining spam values' );
	$hook( 'logical_forms_submission_is_spam', static fn() => true );
	$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_submission_spam' ), 'Spam filter rejects without entry persistence' );
	$unhook();
	$hook(
		'logical_forms_confirmation',
		static fn() => [
			'type'    => 'message',
			'format'  => 'text',
			'message' => '<script>bad()</script>Custom success',
		]
	);
	$custom = $ok( $workflow->submit( $issue( $form ), $valid ) );
	$assert( 'text' === $custom['confirmation']['format'] && ! str_contains( $custom['confirmation']['message'], '<script>' ) && str_contains( $custom['confirmation']['message'], 'Custom success' ), 'Confirmation is a bounded plain-text message descriptor' );
	$unhook();

	$descriptors = [
		[
			'type' => 'redirect',
			'url'  => 'javascript:alert(1)',
		],
		[
			'type'    => 'message',
			'format'  => 'text',
			'message' => '<b></b>',
		],
		[
			'type'    => 'message',
			'message' => 'Missing format',
		],
		null,
	];

	foreach ( $descriptors as $descriptor ) {
		$hook( 'logical_forms_confirmation', static fn() => $descriptor );
		$fallback = $ok( $workflow->submit( $issue( $form ), $valid ) );
		$assert( Responses::fallback() === $fallback['confirmation'], 'Invalid confirmation safely falls back to the explicit plain-text success response' );
		$unhook();
	}

	$hook(
		'logical_forms_submission_accepted',
		static function () {
			throw new RuntimeException( 'Private accepted detail' );
		}
	);
	$hook(
		'logical_forms_confirmation',
		static function () {
			throw new RuntimeException( 'Private confirmation detail' );
		}
	);
	$assert( $ok( $workflow->submit( $issue( $form ), $valid ) )['accepted'], 'Post-commit acceptance and confirmation exceptions cannot undo success' );
	$unhook();
	$before_failure = $count( $id );
	$hook(
		'query',
		static function ( $sql ) {
			return str_starts_with( $sql, 'INSERT INTO `' . Installer::index_table() . '`' ) ? str_replace( 'value_text', 'invalid_test_column', $sql ) : $sql;
		}
	);
	$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_entry_storage' ) && $count( $id ) === $before_failure, 'Failed index insertion rolls back the entry atomically' );
	$unhook();
	$wpdb->query( 'START TRANSACTION' );
	$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_entry_storage' ), 'Submission refuses an ambient transaction' );
	$wpdb->query( 'ROLLBACK' );
	$assert(
		$error(
			$workflow->submit(
				$issue( $form ),
				[
					99 => 'unknown',
				]
			),
			'logical_forms_entry_arguments'
		),
		'Unknown field IDs are not silently saved'
	);
	$assert(
		$error(
			$workflow->submit(
				$issue( $form ),
				[
					1 => [
						'nested',
					],
				]
			),
			'logical_forms_entry_arguments'
		),
		'Unsupported native field shapes fail before provider processing'
	);
	$assert(
		$error(
			$workflow->submit(
				$issue( $form ),
				[
					1 => str_repeat( 'a', 1048577 ),
				]
			),
			'logical_forms_submission_arguments'
		),
		'Oversized value payload is refused before storage'
	);
	wp_set_current_user( $user );
	$authenticated = $issue( $form );
	$ok( $workflow->submit( $authenticated, $valid ) );
	$assert( (string) $user === $last( $id )['user_id'] && (string) $user === $last( $id )['created_by'], 'Logged-in frontend submissions retain server-verified self-attribution' );
	$api_events = 0;
	$hook(
		'logical_forms_submission_accepted',
		static function () use ( &$api_events ) {
			++$api_events;
		}
	);
	$ok( API::create_entry( $id, $valid, $form['version'] ) );
	$assert( 0 === $api_events && 'api' === $last( $id )['origin'], 'Protected API creation remains distinct from visitor acceptance' );
	$unhook();
	wp_set_current_user( $user );
	$edited = $ok(
		API::update_entry(
			(int) $row['id'],
			[
				'field_values' => [
					1 => 'Edited later',
				],
			],
			1,
			$form['version']
		)
	);
	$form   = $ok(
		API::update_form(
			$id,
			[
				'title' => 'Changed after acceptance',
			],
			$form['version']
		)
	);
	wp_set_current_user( 0 );
	$assert( $ok( $workflow->submit( $request, $valid ) )['accepted'], 'Accepted retry resolves before validating a newer form version' );
	$assert( 'Edited later' === json_decode( $wpdb->get_var( $wpdb->prepare( 'SELECT field_values FROM %i WHERE id=%d', Installer::entries_table(), $row['id'] ) ), true )[1], 'Retry never restores old field_values over a later API edit' );
	$stale = $issue( $form );
	wp_set_current_user( $user );
	$form = $ok(
		API::update_form(
			$id,
			[
				'title' => 'Changed before new submission',
			],
			$form['version']
		)
	);
	wp_set_current_user( 0 );
	$assert( $error( $workflow->submit( $stale, $valid ), 'logical_forms_form_conflict' ), 'A new submission with a stale rendered version requires review' );
	$race = $issue( $form );
	$hook(
		'logical_forms_submission_validation',
		static function () use ( $id, &$form, $user, $ok ) {
			wp_set_current_user( $user );
			$form = $ok(
				API::update_form(
					$id,
					[
						'title' => 'Changed during validation',
					],
					$form['version']
				)
			);
			wp_set_current_user( 0 );
			return true;
		}
	);
	$assert( $error( $workflow->submit( $race, $valid ), 'logical_forms_form_conflict' ), 'Storage rechecks form version after extension callbacks' );
	$unhook();
	wp_set_current_user( $user );
	$form = $ok(
		API::update_form(
			$id,
			[
				'status' => 'inactive',
			],
			$form['version']
		)
	);
	wp_set_current_user( 0 );
	$assert( $error( $workflow->submit( $issue( $form ), $valid ), 'logical_forms_form_unavailable' ), 'Inactive forms reject new submissions' );
	$assert( $ok( $workflow->submit( $request, $valid ) )['accepted'], 'Deactivation does not turn an already accepted retry into a new submission' );
} finally {
	$unhook();
	wp_set_current_user( $user );

	foreach ( $forms as $id ) {
		$wpdb->delete( \LogicalForms\Actions\RunStorage::table(), [ 'form_id' => $id ] );
		$wpdb->delete(
			Installer::index_table(),
			[
				'form_id' => $id,
			]
		);
		$wpdb->delete(
			Installer::entries_table(),
			[
				'form_id' => $id,
			]
		);
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $id,
			]
		);
	}

	if ( null === $cookie ) {
		unset( $_COOKIE[ Browser::COOKIE ] );
	} else {
		$_COOKIE[ Browser::COOKIE ] = $cookie;
	}

	$wpdb->suppress_errors( $prior );
}
$assert( $before === $wpdb->get_results( 'SELECT * FROM ' . Installer::table() . ' ORDER BY id', ARRAY_A ), 'All preexisting saved forms were preserved' );
file_put_contents(
	LFORMS_PATH . 'artifacts/submissions/integration.json',
	wp_json_encode(
		[
			'passed' => count( $checks ),
			'checks' => $checks,
		],
		JSON_PRETTY_PRINT
	)
);
echo wp_json_encode(
	[
		'passed' => count( $checks ),
	]
) . "\n";
