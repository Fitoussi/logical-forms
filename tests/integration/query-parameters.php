<?php
/**
 * Confirmation query templates, native guards and accepted-request behavior.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Action;
use LogicalForms\Admin\Forms\Settings\ActionSettings;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Loader;
use LogicalForms\Actions\Providers\Confirmation;
use LogicalForms\Actions\QueryParameters;
use LogicalForms\Actions\Responses;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.WP.AlternativeFunctions -- Local CLI acceptance and private fixture ledger.
global $wpdb;
$qa_fixture  = json_decode( file_get_contents( LFORMS_PATH . '.cache/query-parameter-fixtures.json' ), true );
$qa_id       = $qa_fixture['form_id'];
$qa_checks   = [];
$qa_assert   = static function ( $condition, $label ) use ( &$qa_checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $label ) ); }

	$qa_checks[] = $label;
};
$qa_ok       = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( esc_html( $value->get_error_code() . ': ' . $value->get_error_message() ) ); }

	return $value;
};
$qa_read     = static fn() => API::get_form( $qa_id );
$qa_update   = static fn( $settings ) => API::update_form_action(
	$qa_id,
	1,
	[
		'settings' => $settings,
	],
	API::get_form( $qa_id )['version']
);
$qa_provider = new Confirmation();
$qa_failure  = null;
// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Preserve and restore the exact CLI cookie, never use it as a command.
$qa_cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
try {
	$qa_form   = $qa_read();
	$qa_fields = $qa_ok( Loader::actions()->fields( $qa_id, 1 ) );
	$qa_assert( isset( $qa_fields['query_parameters'] ) && 'string' === $qa_fields['query_parameters']['value_type'], 'Query templates belong to the shared provider settings schema' );
	$qa_entry   = $qa_ok(
		API::create_entry(
			$qa_id,
			[
				1 => 'Zoë & +#?=% {entry_id}',
				2 => 'qa+tag@example.test',
				3 => "Line one\nLine two",
			],
			$qa_form['version']
		)
	);
	$qa_message = [
		'mode'    => 'message',
		'format'  => 'html',
		'message' => '<p>{custom_tag} {all_fields} {field:01} {field:999} {field:1}</p>',
	];
	$qa_form    = $qa_ok( $qa_update( $qa_message ) )['form'];
	$qa_assert( $qa_message === $qa_form['definition']['actions']['items'][1]['settings'], 'Unknown message placeholders save unchanged through the shared API' );
	$qa_rendered = $qa_ok( ( new Confirmation( [ 'settings' => $qa_message ] ) )->prepare( $qa_entry, $qa_form ) );
	$qa_assert( str_contains( $qa_rendered['message'], '{custom_tag}' ) && str_contains( $qa_rendered['message'], '<table ' ) && str_contains( $qa_rendered['message'], '{field:01}' ) && ! str_contains( $qa_rendered['message'], '{field:999}' ) && str_contains( $qa_rendered['message'], esc_html( $qa_entry['field_values'][1] ) ), 'Confirmation expands the summary, retains unknown tags and escapes known values' );
	$qa_email                     = new \LogicalForms\Actions\Providers\Email();
	$qa_email_settings            = $qa_email->defaults();
	$qa_email_settings['subject'] = '{custom_subject} {entry_id}';
	$qa_email_settings['message'] = '<p>{custom_tag} {field:01}</p>{all_fields}';
	$qa_form                      = $qa_ok(
		API::update_form_action(
			$qa_id,
			2,
			[
				'settings' => $qa_email_settings,
			],
			$qa_form['version']
		)
	)['form'];
	$qa_assert( $qa_form['definition']['actions']['items'][2]['settings'] === $qa_email_settings, 'Email all_fields and unknown body/subject tags save without a tag whitelist' );
	$qa_mail = $qa_ok( ( new \LogicalForms\Actions\Providers\Email( [ 'settings' => $qa_email_settings ] ) )->prepare( $qa_entry, $qa_form ) );
	$qa_assert( str_contains( $qa_mail['message'], '<table ' ) && str_contains( $qa_mail['message'], esc_html( $qa_entry['field_values'][1] ) ) && ! str_contains( $qa_mail['message'], '{all_fields}' ), 'Email all_fields expands to escaped current labels and canonical values without sending mail' );
	$qa_assert( str_contains( $qa_mail['message'], '{custom_tag} {field:01}' ) && '{custom_subject} ' . $qa_entry['id'] === $qa_mail['subject'], 'Unknown email body and subject tags survive for extension filters' );
	$qa_native_email                = new ActionSettings();
	$qa_data                        = $qa_native_email->prepare(
		[
			'form'    => $qa_form,
			'tab'     => Notifications::screen(),
			'section' => 'notifications',
		],
		'2'
	);
	$qa_native_settings            = array_map( 'strval', $qa_email_settings );
	$qa_native_settings['message'] = '{all_fields} <p>{custom_native}</p>';
	$qa_native_result              = $qa_ok(
		$qa_native_email->process(
			[
				'_wpnonce'          => wp_create_nonce( 'lforms_action_settings:' . $qa_id . ':notifications:2:save' ),
				'action_id'         => '2',
				'version'           => (string) $qa_form['version'],
				'command'           => 'save',
				'name'              => 'QA disabled notification',
				'settings'          => $qa_native_settings,
				'conditional_logic' => wp_json_encode( $qa_data['item']['conditional_logic'] ?? Action::condition_defaults() ),
				'complete'          => '1',
			],
			$qa_data
		)
	);
	$qa_assert( $qa_native_result['form']['definition']['actions']['items'][2]['settings']['message'] === $qa_native_settings['message'] && ! $qa_native_result['form']['definition']['actions']['items'][2]['enabled'], 'Native notification save accepts all_fields/custom content while retaining the disabled test action' );
	$qa_bad_mail            = $qa_email_settings;
	$qa_bad_mail['subject'] = "Header\r\nBcc: injected@example.test";
	$qa_assert( is_wp_error( $qa_email->validate_settings( $qa_bad_mail, $qa_form ) ), 'Allowing literal tags does not weaken email header injection checks' );

	$qa_base    = 'https://example.test/thanks?keep=a%2Bb&replace=old&replace=older#result';
	$qa_form    = $qa_ok(
		$qa_update(
			[
				'mode'             => 'redirect',
				'url'              => $qa_base,
				'query_parameters' => 'replace={field:1}&reference={entry_id}&form={form_title}&literal=a%26b+%2B&tags[]=a&tags[]=b&dotted.key=yes',
			]
		)
	)['form'];
	$qa_payload = $qa_ok( ( new Confirmation( [ 'settings' => $qa_form['definition']['actions']['items'][1]['settings'] ] ) )->prepare( $qa_entry, $qa_form ) );
	$qa_url     = $qa_payload['url'];
	$qa_assert( str_starts_with( $qa_url, 'https://example.test/thanks?keep=a%2Bb&replace=' ) && str_ends_with( $qa_url, '#result' ), 'Existing unrelated query bytes and fragment are preserved' );
	$qa_assert( ! str_contains( $qa_url, 'replace=old' ) && str_contains( $qa_url, 'replace=' . rawurlencode( $qa_entry['field_values'][1] ) ), 'Explicit keys replace all old occurrences and canonical values are encoded once' );
	$qa_assert( str_contains( $qa_url, 'reference=' . $qa_entry['id'] ) && str_contains( $qa_url, 'form=' . rawurlencode( $qa_form['title'] ) ), 'Entry ID and form title resolve with query-value encoding' );
	$qa_assert( str_contains( $qa_url, 'literal=a%26b%20%2B' ) && ! str_contains( $qa_url, '&amp;' ), 'Encoded static text and plus/spaces use URL encoding rather than HTML escaping' );
	$qa_assert( str_contains( $qa_url, 'tags%5B%5D=a&tags%5B%5D=b&dotted.key=yes' ), 'Repeated/bracket/dotted names retain their intended spelling and order' );
	$qa_assert( str_contains( $qa_url, '%7Bentry_id%7D' ), 'Merge tag text inside a value remains literal and is never recursively expanded' );
	$qa_assert( Responses::validate( $qa_payload ) === $qa_payload, 'Final redirect descriptor passes the existing transport validator' );
	$qa_assert( QueryParameters::append( $qa_base, '', static fn() => '' ) === $qa_base, 'An omitted query template preserves the exact original static URL' );
	$qa_assert( QueryParameters::append( $qa_base, '?source=contact&flag', static fn() => '' ) === 'https://example.test/thanks?keep=a%2Bb&replace=old&replace=older&source=contact&flag=#result', 'Optional leading question mark and empty flag values are handled' );
	$qa_assert( QueryParameters::append( 'https://example.test/?%61=old', 'a=new', static fn() => '' ) === 'https://example.test/?a=new', 'Replacement compares decoded parameter names without PHP key normalization' );
	$qa_assert( QueryParameters::append( 'https://example.test/', 'x=%7Bunknown%7D', static fn() => '' ) === 'https://example.test/?x=%7Bunknown%7D', 'Encoded literal braces remain literal rather than becoming hidden merge tags' );

	$qa_resolve = static fn( string $tag ): string => \LogicalForms\MergeTags\Resolver::value( $tag, $qa_entry, $qa_form, [ 'surface' => 'query_parameters' ] );
	$qa_assert( QueryParameters::append( 'https://example.test/', 'x={unknown}&y={field:01}&z={all_fields}', $qa_resolve ) === 'https://example.test/?x=%7Bunknown%7D&y=%7Bfield%3A01%7D&z=%7Ball_fields%7D', 'The shared resolver leaves unknown and unsupported tags literal in query values' );

	$qa_bads = [
		'{field:1}=value',
		'x=%0D%0AInjected',
		"x=one\ntwo",
		'=missing',
		'&&',
		str_repeat( 'x', 2049 ),
		str_repeat( 'x=a&', 50 ) . 'x=a',
		"x=\xFF",
		'x=%FF',
	];

	foreach ( $qa_bads as $qa_bad ) {
		$qa_held  = $qa_read()['version'];
		$qa_error = $qa_update(
			[
				'query_parameters' => $qa_bad,
			]
		);
		$qa_assert( is_wp_error( $qa_error ) && $qa_held === $qa_read()['version'], 'Invalid query is rejected without a write: ' . count( $qa_checks ) );
	}

	$qa_bads_2 = [
		[],
		null,
		true,
		7,
	];

	foreach ( $qa_bads_2 as $qa_bad ) {
		$qa_assert(
			is_wp_error(
				$qa_update(
					[
						'query_parameters' => $qa_bad,
					]
				)
			),
			'Query settings reject non-string native values'
		);
	}

	$qa_form    = $qa_ok(
		$qa_update(
			[
				'mode'             => 'page',
				'page_id'          => $qa_fixture['pages'][1],
				'query_parameters' => 'reference={entry_id}&missing={field:999}&email={field:2}',
			]
		)
	)['form'];
	$qa_payload = $qa_ok( ( new Confirmation( [ 'settings' => $qa_form['definition']['actions']['items'][1]['settings'] ] ) )->prepare( $qa_entry, $qa_form ) );
	$qa_assert( $qa_fixture['target_url'] . '?reference=' . $qa_entry['id'] . '&missing=&email=qa%2Btag%40example.test' === $qa_payload['url'], 'Page selection supports query tags and missing field tags render empty' );
	$qa_ok(
		wp_update_post(
			[
				'ID'        => $qa_fixture['pages'][1],
				'post_name' => 'query-qa-target-updated',
			],
			true
		)
	);
	$qa_fixture['target_url'] = get_permalink( $qa_fixture['pages'][1] );
	file_put_contents( LFORMS_PATH . '.cache/query-parameter-fixtures.json', wp_json_encode( $qa_fixture ) );
	$qa_payload = $qa_ok( ( new Confirmation( [ 'settings' => $qa_form['definition']['actions']['items'][1]['settings'] ] ) )->prepare( $qa_entry, $qa_form ) );
	$qa_assert( str_starts_with( $qa_payload['url'], $qa_fixture['target_url'] . '?' ), 'Page redirects resolve the current permalink from the stored page ID' );
	$qa_held = $qa_form['version'];
	$qa_form = $qa_ok(
		$qa_update(
			[
				'query_parameters' => '',
			]
		)
	)['form'];
	$qa_assert( ! isset( $qa_form['definition']['actions']['items'][1]['settings']['query_parameters'] ), 'Clearing query parameters returns to the canonical optional-property shape' );
	$qa_assert(
		is_wp_error(
			API::update_form_action(
				$qa_id,
				1,
				[
					'settings' => [
						'query_parameters' => 'x=stale',
					],
				],
				$qa_held
			)
		),
		'Stale query edits cannot overwrite current settings'
	);
	$qa_form = $qa_ok(
		$qa_update(
			[
				'query_parameters' => 'notes={field:3}',
			]
		)
	)['form'];
	$qa_assert( is_wp_error( ( new Confirmation( [ 'settings' => $qa_form['definition']['actions']['items'][1]['settings'] ] ) )->prepare( $qa_entry, $qa_form ) ), 'Resolved control characters cannot bypass existing redirect safety guards' );
	$qa_form                = $qa_ok(
		$qa_update(
			[
				'query_parameters' => 'text={field:1}',
			]
		)
	)['form'];
	$qa_large               = $qa_entry;
	$qa_large['field_values'][1] = str_repeat( 'x', 3000 );
	$qa_assert( is_wp_error( ( new Confirmation( [ 'settings' => $qa_form['definition']['actions']['items'][1]['settings'] ] ) )->prepare( $qa_large, $qa_form ) ), 'Resolved destinations remain bounded to the existing 2048-byte URL limit' );
	$qa_held = $qa_form['version'];
	$qa_assert(
		is_wp_error(
			$qa_update(
				[
					'mode'             => 'redirect',
					'url'              => 'https://example.test/' . str_repeat( 'a', 1900 ),
					'query_parameters' => 'x=' . str_repeat( 'a', 300 ),
				]
			)
		) && $qa_held === $qa_read()['version'],
		'Static query assembly overflow is rejected before persistence'
	);

	$qa_form       = $qa_ok(
		$qa_update(
			[
				'mode'             => 'redirect',
				'url'              => $qa_fixture['target_url'] . '?keep=1#done',
				'query_parameters' => 'reference={entry_id}&visitor={field:1}',
			]
		)
	)['form'];
	$qa_controller = new ActionSettings();
	$qa_data       = $qa_controller->prepare(
		[
			'form'    => $qa_form,
			'section' => 'confirmations',
			'tab'     => Confirmations::screen(),
		],
		'1'
	);
	$qa_input      = [
		'action_id' => '1',
		'version'   => (string) $qa_form['version'],
		'complete'  => '1',
		'_wpnonce'  => wp_create_nonce( 'lforms_action_settings:' . $qa_id . ':confirmations:1:save' ),
		'command'   => 'save',
		'name'      => $qa_data['item']['name'],
		'enabled'   => '1',
		'settings'  => [
			'mode'             => 'redirect',
			'url'              => $qa_fixture['target_url'],
			'query_parameters' => 'source=native&reference={entry_id}',
		],
	];
	$qa_saved      = $qa_ok( $qa_controller->process( $qa_input, $qa_data ) );
	$qa_assert( 'source=native&reference={entry_id}' === $qa_saved['form']['definition']['actions']['items'][1]['settings']['query_parameters'], 'Native/no-JS query input uses the shared Action settings writer' );
	$qa_data['form'] = $qa_saved['form'];
	$qa_assert( is_wp_error( $qa_controller->process( $qa_input, $qa_data ) ), 'Native query editor retains held-version conflict protection' );
	$qa_input['_wpnonce'] = 'invalid';
	$qa_assert( is_wp_error( $qa_controller->process( $qa_input, $qa_data ) ), 'Forged native query save is rejected' );
	$qa_form                    = $qa_ok(
		$qa_update(
			[
				'mode'             => 'page',
				'page_id'          => $qa_fixture['pages'][1],
				'query_parameters' => 'reference={entry_id}&visitor={field:1}',
			]
		)
	)['form'];
	$_COOKIE[ Browser::COOKIE ] = str_repeat( 'b', 64 );
	$qa_issue                   = static function ( $form ) {
		$request             = Browser::issue( $form );
		$request['complete'] = $request['token'];
		$request['website']  = '';
		return $request;
	};
	$qa_submitted_id            = 0;
	$qa_capture                 = static function ( $entry ) use ( &$qa_submitted_id ) {
		$qa_submitted_id = $entry['id'];
	};
	add_action( 'logical_forms_submission_accepted_' . $qa_id, $qa_capture );

	$qa_user = get_current_user_id();
	wp_set_current_user( 0 );
	$qa_request = $qa_issue( $qa_form );
	$qa_error   = Loader::submissions()->submit(
		$qa_request,
		[
			2 => 'visitor@example.test',
		]
	);
	$qa_assert( is_wp_error( $qa_error ) && 'logical_forms_entry_validation' === $qa_error->get_error_code(), 'Validation errors produce no redirect or entry acceptance' );
	$qa_result = $qa_ok(
		Loader::submissions()->submit(
			$qa_request,
			[
				1 => 'A & B',
				2 => 'visitor@example.test',
			]
		)
	);
	$qa_assert( $qa_fixture['target_url'] . '?reference=' . $qa_submitted_id . '&visitor=A%20%26%20B' === $qa_result['confirmation']['url'], 'Winning accepted submission resolves the actual entry and encoded canonical values' );
	$qa_retry = $qa_ok(
		Loader::submissions()->submit(
			$qa_request,
			[
				1 => 'A & B',
				2 => 'visitor@example.test',
			]
		)
	);
	$qa_assert( Responses::fallback() === $qa_retry['confirmation'], 'Accepted retry does not re-dispatch a configured redirect' );
	$qa_assert(
		is_wp_error(
			API::update_form_action(
				$qa_id,
				1,
				[
					'settings' => [
						'query_parameters' => 'x=unauthorized',
					],
				],
				$qa_form['version']
			)
		),
		'Anonymous query configuration remains forbidden'
	);
	wp_set_current_user( $qa_user );
	$qa_assert(
		0 === API::query_action_runs(
			[
				'form_id' => $qa_id,
			]
		)['total'],
		'Query acceptance tests create no notification work or outbound email'
	);
	$qa_form = $qa_ok( $qa_update( ( new Confirmation() )->defaults() ) )['form'];
	$qa_assert( 1 === count( $qa_form['definition']['actions']['order']['confirmations'] ), 'The required single-confirmation boundary remains unchanged' );
} catch ( Throwable $qa_error ) {
	$qa_failure = $qa_error->getMessage();
} finally {
	if ( isset( $qa_capture ) ) {
		remove_action( 'logical_forms_submission_accepted_' . $qa_id, $qa_capture ); }

	if ( isset( $qa_user ) ) {
		wp_set_current_user( $qa_user ); }

	if ( null === $qa_cookie ) {
		unset( $_COOKIE[ Browser::COOKIE ] );
	} else {
		$_COOKIE[ Browser::COOKIE ] = $qa_cookie; }

	file_put_contents(
		LFORMS_PATH . 'artifacts/query-parameters/integration.json',
		wp_json_encode(
			[
				'passed'  => count( $qa_checks ),
				'checks'  => $qa_checks,
				'failure' => $qa_failure,
			],
			JSON_PRETTY_PRINT
		)
	);
}

if ( $qa_failure ) {
	WP_CLI::error( $qa_failure ); }

echo wp_json_encode(
	[
		'passed' => count( $qa_checks ),
	]
) . PHP_EOL;
