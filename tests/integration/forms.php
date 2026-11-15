<?php
/**
 * Real form persistence checks using only test-owned records.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

global $wpdb;
$checks              = [];
$ids                 = [];
$user                = get_current_user_id();
$assert              = static function ( $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$create              = static function ( array $args = [] ) use ( &$ids ) {
	$result = API::create_form(
		array_replace(
			[ 'title' => 'LForms QA ' . wp_generate_uuid4() ],
			$args
		)
	);

	if ( ! is_wp_error( $result ) ) {
		$ids[] = $result['id'];
	}

	return $result;
};
$failed              = static function ( $result, int $status = 400 ): bool {
	return is_wp_error( $result ) && $status === $result->get_error_data()['status'];
};
$document            = [
	'fields' => [
		1 => [
			'type'     => 'email',
			'settings' => [
				'label'    => 'Your email',
				'required' => true,
			],
		],
		2 => [
			'type'     => 'acme_reference',
			'settings' => [
				'prefix' => 'JOB-',
			],
		],
	],
	'layout' => [
		'rows' => [
			[
				'id'     => 'r_first',
				'fields' => [
					1,
					2,
				],
			],
		],
	],
];
$document['actions'] = \LogicalForms\Actions\Configuration::defaults();
$table               = Installer::table();

try {
	$assert( true === Installer::install(), 'Installer verifies its own table' );
	$empty = $create();
	$assert( ! is_wp_error( $empty ) && 1 === $empty['version'], 'Create returns a saved record at version one' );
	$id = $empty['id'];
	$assert( [] === $empty['definition']['fields'] && [] === $empty['definition']['layout']['rows'], 'Empty layout is valid' );
	$raw = $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', $table, $id ) );
	$assert( is_object( json_decode( $raw )->fields ), 'Empty field map is stored as a JSON object' );
	$assert( $empty == API::get_form( $id ), 'Saved and reopened records agree exactly' );
	$assert( true === Installer::install() && $empty == API::get_form( $id ), 'Repeated installation preserves saved rows' );
	$tokens = [];
    $numbers = [
		1,
		2,
	];

	foreach ( $numbers as $number ) {
		$allocation                        = \LogicalForms\Loader::forms()->allocate_field_id( $id, 1 );
		$tokens[ $allocation['field_id'] ] = $allocation['token'];
	}

	$save = API::update_form(
		$id,
		[
			'definition'   => $document,
			'field_tokens' => $tokens,
			'title'        => 'LForms QA Café 日本語',
		],
		1
	);
	$assert( ! is_wp_error( $save ) && 2 === $save['version'], 'A full definition and title save atomically' );
	$assert( 'JOB-' === $save['definition']['fields'][2]['settings']['prefix'] && true === $save['definition']['fields'][1]['settings']['required'], 'External settings and native booleans survive persistence' );
	$assert( 'Submit' === $save['definition']['settings']['submit_label'] && 'Email address' !== $save['definition']['fields'][1]['settings']['label'], 'Shared validation resolves native field and form defaults' );
	$assert(
		$failed(
			API::update_form(
				$id,
				[
					'title' => 'Stale',
				],
				1
			),
			409
		) && $save == API::get_form( $id ),
		'A stale editor cannot overwrite the saved form'
	);
	$assert( $save == API::update_form( $id, [], 2 ), 'No-op save retains version and timestamps' );
	$assert( $failed( API::get_form( 0 ), 404 ) && $failed( API::get_form( PHP_INT_MAX ), 404 ), 'Invalid and missing IDs return not found' );

	$invalids = [
		[
			'title' => '',
		],
		[
			'title' => str_repeat( 'é', 256 ),
		],
		[
			'status' => 'unknown',
		],
		[
			'extra' => 1,
		],
		[
			'id' => $id,
		],
		[
			'definition' => null,
		],
	];

	foreach ( $invalids as $invalid ) {
		$assert( $failed( API::update_form( $id, $invalid, 2 ) ) && $save == API::get_form( $id ), 'Invalid metadata leaves the entire saved record unchanged' );
	}

	$invalid_documents                        = [];
	$invalid_documents[]                      = array_replace(
		$document,
		[ 'settings' => null ]
	);
	$invalid_documents[]                      = array_replace(
		$document,
		[ 'extra' => 'x' ]
	);
	$invalid_documents[]                      = array_replace(
		$document,
		[ 'layout' => [ 'rows' => [] ] ]
	);
	$bad                                      = $document;
	$bad['fields'][1]['settings']['required'] = '1';
	$invalid_documents[]                      = $bad;
	$bad                                      = $document;
	$bad['fields'][1]['settings']['label']    = [ 'Invalid label type' ];
	$invalid_documents[]                      = $bad;
	$bad                                      = $document;
	$bad['fields'][1]['type']                 = 'absent';
	$invalid_documents[]                      = $bad;
	$bad                                      = $document;
	$bad['layout']['rows'][0]['fields']       = [
		1,
		1,
	];
	$invalid_documents[]                      = $bad;
	$bad['layout']['rows'][0]['fields']       = [
		1,
		'missing',
	];
	$invalid_documents[]                      = $bad;
	$bad                                      = $document;
	$bad['layout']['rows'][]                  = $bad['layout']['rows'][0];
	$invalid_documents[]                      = $bad;
	$bad                                      = $document;
	$bad['layout']['rows'][0]['fields']       = [];
	$invalid_documents[]                      = $bad;
	$bad                                      = $document;
	$bad['layout']['rows'][0]['fields']       = [
		1,
		2,
		1,
		2,
		1,
	];
	$invalid_documents[]                      = $bad;

	foreach ( $invalid_documents as $invalid ) {
		$assert(
			$failed(
				API::update_form(
					$id,
					[
						'definition' => $invalid,
					],
					2
				)
			) && $save == API::get_form( $id ),
			'Invalid field or layout definition leaves the previous document intact'
		);
	}

	$error = API::update_form(
		$id,
		[
			'definition' => $invalid_documents[4],
		],
		2
	);
	$assert( isset( $error->get_error_data()['fields'][1]['settings']['label'] ), 'Validation associates messages with field and option identities' );
	$query = API::query_forms(
		[
			'search'   => 'LForms QA Café',
			'per_page' => 1,
		]
	);
	$assert( 1 === $query['total'] && $id === $query['items'][0]['id'] && ! isset( $query['items'][0]['definition'] ), 'Bounded title queries return metadata only' );
	$assert(
		0 === API::query_forms(
			[
				'search' => 'no-match_%',
			]
		)['total'],
		'Search wildcards are treated literally'
	);

	$args_2 = [
		[
			'per_page' => 101,
		],
		[
			'page' => 0,
		],
		[
			'page' => '1',
		],
		[
			'unknown' => true,
		],
	];

	foreach ( $args_2 as $args ) {
		$assert( $failed( API::query_forms( $args ) ), 'Queries reject unknown or unbounded arguments' );
	}

	$filter = static function ( $candidate ) {
		$candidate['title'] = '';
		return $candidate;
	};
	add_filter( 'logical_forms_form_before_save', $filter );
	$assert(
		$failed(
			API::update_form(
				$id,
				[
					'title' => 'Filtered',
				],
				2
			)
		),
		'Extension-filter output is validated before writing'
	);
	remove_filter( 'logical_forms_form_before_save', $filter );
	$filter = static function () {
		throw new RuntimeException( 'Private extension diagnostic' );
	};
	add_filter( 'logical_forms_form_before_save', $filter );
	$assert(
		$failed(
			API::update_form(
				$id,
				[
					'title' => 'Throw',
				],
				2
			)
		) && $save == API::get_form( $id ),
		'A throwing prepare extension cannot partially write'
	);
	remove_filter( 'logical_forms_form_before_save', $filter );
	$called = false;
	$hook   = static function ( $saved, $previous ) use ( &$called, $id ) {
		$called = $saved['id'] === $id && $previous['version'] === 2 && $saved['version'] === 3;
	};
	add_action( 'logical_forms_form_updated', $hook, 10, 2 );
	$save = API::update_form(
		$id,
		[
			'title' => 'LForms QA Hook saved',
		],
		2
	);
	remove_action( 'logical_forms_form_updated', $hook );
	$assert( $called && 3 === $save['version'], 'Post-save hooks receive the saved and prior records' );

	// Force a genuine failed SQL write, restricted to this one test-owned row.
	$sql_filter      = static function ( $sql ) use ( $table, $id ) {
		return str_starts_with( $sql, "UPDATE `$table` SET title=" ) && str_contains( $sql, 'id=' . $id . ' AND version=3' ) ? str_replace( 'SET title=', 'SET missing_test_column=', $sql ) : $sql;
	};
	$old_suppression = $wpdb->suppress_errors( true );
	add_filter( 'query', $sql_filter );
	$failure = API::update_form(
		$id,
		[
			'title' => 'Failed write',
		],
		3
	);
	remove_filter( 'query', $sql_filter );
	$wpdb->suppress_errors( $old_suppression );
	$assert( $failed( $failure, 503 ) && $save == API::get_form( $id ), 'A failed database statement preserves the complete prior record' );

	$original                     = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', $table, $id ), ARRAY_A );
	$missing                      = $save['definition'];
	$missing['fields'][1]['type'] = 'missing_provider';
	$wpdb->update(
		$table,
		[
			'definition' => LogicalForms\Forms\Definition::json( $missing ),
		],
		[
			'id' => $id,
		]
	);
	$assert( 'missing_provider' === API::get_form( $id )['definition']['fields'][1]['type'], 'Read preserves configuration when its provider is unavailable' );
	$edited = API::update_form( $id, [ 'title' => 'Rename while provider is inactive' ], 3 );
	$assert( ! is_wp_error( $edited ) && 4 === $edited['version'] && $missing === $edited['definition'], 'Renaming a form retains the entire definition when its provider is unavailable' );

	$forged                       = $edited['definition'];
	$forged['fields'][1]['type'] = 'email';
	$assert(
		$failed( API::update_form( $id, [ 'definition' => $forged ], 4 ) ) && $edited === API::get_form( $id ),
		'Save cannot change the type of an unavailable field under its existing ID'
	);
	$forged                      = $edited['definition'];
	$forged['fields'][2]['type'] = 'missing_provider';
	$assert(
		$failed( API::update_form( $id, [ 'definition' => $forged ], 4 ) ) && $edited === API::get_form( $id ),
		'Save cannot introduce a new unavailable field configuration'
	);
	$wpdb->update(
		$table,
		[
			'definition' => '{broken',
		],
		[
			'id' => $id,
		]
	);
	$assert( $failed( API::get_form( $id ), 422 ), 'Corrupt JSON returns a controlled retained-data error' );
	$bad                                  = $save['definition'];
	$bad['layout']['rows'][0]['fields'][] = 'orphan';
	$wpdb->update(
		$table,
		[
			'definition' => LogicalForms\Forms\Definition::json( $bad ),
		],
		[
			'id' => $id,
		]
	);
	$assert( $failed( API::get_form( $id ), 422 ), 'Malformed saved references cannot crash the editor' );
	$wpdb->update(
		$table,
		[
			'definition'     => $original['definition'],
			'schema_version' => 999,
		],
		[
			'id' => $id,
		]
	);
	$assert( $failed( API::get_form( $id ), 422 ), 'A future document format is retained and refused' );
	$wpdb->update(
		$table,
		[
			'schema_version' => \LogicalForms\Forms\Definition::VERSION,
		],
		[
			'id' => $id,
		]
	);

	$expected          = API::get_form( $id );
	$expected_settings = API::get_form_settings( $id );
	wp_set_current_user( 0 );
	$assert( $expected === API::get_form( $id ), 'Anonymous PHP reads return the complete saved record' );
	$assert( is_array( $expected_settings ) && $expected_settings === API::get_form_settings( $id ), 'Anonymous PHP reads return the same resolved form settings as administrators' );
	$assert( $expected === API::get_form_object( $id )->to_array(), 'Anonymous PHP reads return the same configured Form snapshot' );
	$assert( $expected['definition']['fields'][1] === API::get_field( $id, 1 ), 'Anonymous PHP reads return the saved field configuration' );
	$assert( $failed( API::get_form( PHP_INT_MAX ), 404 ) && $failed( API::get_field( $id, 999999 ), 404 ), 'Missing forms and fields retain their PHP read errors' );
	$assert( $failed( API::query_forms(), 403 ) && $failed( API::create_form(), 403 ) && $failed( API::update_form( $id, [], 3 ), 403 ), 'Form administration still requires manage_options' );
	$assert( $failed( API::get_form_settings( PHP_INT_MAX ), 404 ), 'Missing forms retain their PHP settings read error' );
	$assert( $failed( API::get_form_actions( $id ), 403 ), 'Administrative action reads remain protected' );
	$assert( $failed( \LogicalForms\Loader::forms()->allocate_field_id( $id, 3 ), 403 ), 'Anonymous PHP cannot allocate field IDs' );
	$server = rest_get_server();
	$route = '/logical-forms/v1/forms/' . $id;
	$read_request = new WP_REST_Request( 'GET', $route );
	$request = new WP_REST_Request( 'PUT', $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body(
		wp_json_encode(
			[
				'version' => 3,
				'title'   => 'Unauthorized change',
			]
		)
	);
	$assert( 401 === $server->dispatch( $read_request )->get_status() && 401 === $server->dispatch( $request )->get_status(), 'REST denies anonymous reads and writes' );
	wp_set_current_user( $user );

	$deny_management = static function ( $caps ) {
		$caps['manage_options'] = false;
		return $caps;
	};
	add_filter( 'user_has_cap', $deny_management );

	try {
		$assert( $expected === API::get_form( $id ) && $failed( API::update_form( $id, [], 3 ), 403 ), 'A logged-in PHP caller without manage_options can read configuration but cannot save it' );
		$assert( $expected_settings === API::get_form_settings( $id ) && $failed( API::update_form_settings( $id, [], $expected_settings['version'] ), 403 ), 'A logged-in PHP caller without manage_options can read form settings but cannot save them' );
		$assert( 403 === $server->dispatch( $read_request )->get_status() && 403 === $server->dispatch( $request )->get_status(), 'REST denies authenticated users without manage_options' );
	} finally {
		remove_filter( 'user_has_cap', $deny_management );
	}

	$assert( $expected === API::get_form( $id ), 'Unauthorized requests leave the saved form unchanged' );
	$get = $server->dispatch( $read_request );
	$assert( 200 === $get->get_status() && is_object( $get->get_data()['definition']['fields'] ), 'REST returns native records with object field maps' );
	$request = new WP_REST_Request( 'PUT', $route );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body(
		wp_json_encode(
			[
				'version' => '3',
				'title'   => 'Bad version',
			]
		)
	);
	$assert( 400 === $server->dispatch( $request )->get_status(), 'REST requires a native integer edit version' );
	$request->set_body( '{broken' );
	$assert( 400 === $server->dispatch( $request )->get_status(), 'Malformed JSON returns a transport error' );
	$request->set_body(
		wp_json_encode(
			[
				'version' => $expected['version'],
				'title'   => 'LForms QA REST saved',
			]
		)
	);
	$assert( 200 === $server->dispatch( $request )->get_status() && $expected['version'] + 1 === API::get_form( $id )['version'], 'REST writes use the same validated versioned service' );
	update_option( 'lforms_db_version', '999', false );
	$assert( $failed( Installer::install(), 503 ) && '999' === get_option( 'lforms_db_version' ), 'An older installer never downgrades a newer schema' );
	update_option( 'lforms_db_version', Installer::VERSION, false );
} finally {
	wp_set_current_user( $user );

	foreach ( $ids as $owned_id ) {
		$wpdb->delete(
			$table,
			[
				'id' => $owned_id,
			],
			[
				'%d',
			]
		);
	}
}

file_put_contents(
	LFORMS_PATH . 'artifacts/working-builder/integration.json',
	wp_json_encode(
		[
			'passed' => count( $checks ),
			'checks' => $checks,
		],
		JSON_PRETTY_PRINT
	)
);
WP_CLI::success( count( $checks ) . ' form checks passed; test-owned records removed.' );
