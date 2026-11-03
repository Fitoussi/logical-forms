<?php
/**
 * Central REST composition and feature permissions against disposable fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Http\ActionWorkerController;
use LogicalForms\Http\FormsController;
use LogicalForms\Http\Routes;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- Private fixture ledger and acceptance evidence.
$qa_path    = LFORMS_PATH . '.cache/immediate-worker-fixtures.json';
$qa_fixture = json_decode( file_get_contents( $qa_path ), true );
$qa_checks  = [];
$qa_failure = null;
$qa_user    = get_current_user_id();
$qa_assert  = static function ( $value, $label ) use ( &$qa_checks ) {
	if ( ! $value ) {
		throw new RuntimeException( esc_html( $label ) );
	}

	$qa_checks[] = $label;
};
$qa_request = static function ( $method, $route, $body = null ) {
	$request = new WP_REST_Request( $method, '/logical-forms/v1' . $route );

	if ( null !== $body ) {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( $body ) );
	}

	return rest_do_request( $request );
};
try {
	$qa_routes = rest_get_server()->get_routes();
	$qa_owned  = array_filter( array_keys( $qa_routes ), static fn( $route ) => str_starts_with( $route, '/logical-forms/v1/' ) );
	$qa_assert( 8 === count( $qa_owned ), 'One REST namespace exposes form, worker, upload and submission route paths' );
	$qa_assert( $qa_routes['/logical-forms/v1/forms'][0]['callback'][0] instanceof FormsController && $qa_routes['/logical-forms/v1/actions/worker'][0]['callback'][0] instanceof ActionWorkerController, 'Central bootstrap binds separate feature controllers to their routes' );
	$qa_assert( Routes::url( ActionWorkerController::PATH ) === $qa_fixture['worker_url'], 'Dispatch and fixture clients resolve the same WordPress REST worker URL' );
	$qa_assert( $qa_routes['/logical-forms/v1/actions/worker'][0]['callback'][0]->permission( new WP_REST_Request( 'POST' ) ) instanceof WP_Error, 'The worker controller does not inherit administrator form permissions' );
	$qa_hooks      = $GLOBALS['wp_filter']['rest_api_init']->callbacks;
	$qa_bootstraps = [];

	foreach ( $qa_hooks as $qa_callbacks ) {
		foreach ( $qa_callbacks as $qa_callback ) {
			$qa_function = $qa_callback['function'];

			if ( is_array( $qa_function ) && $qa_function[0] instanceof Routes ) {
				$qa_bootstraps[] = $qa_function[0];
			}
		}
	}

	$qa_assert( 1 === count( $qa_bootstraps ), 'The composed plugin connects one central REST lifecycle callback' );
	$qa_bootstraps[0]->register();
	$qa_assert( $qa_hooks === $GLOBALS['wp_filter']['rest_api_init']->callbacks, 'Registering the composed REST bootstrap again does not add another lifecycle callback' );
	$qa_form = API::get_form( $qa_fixture['forms'][0] );
	$qa_id   = $qa_form['id'];
	$qa_assert( 200 === $qa_request( 'GET', '/forms' )->get_status() && 200 === $qa_request( 'GET', '/forms/' . $qa_id )->get_status(), 'Authorized form listing and retrieval work through central registration' );
	wp_set_current_user( 0 );

	$qa_commands = [
		[
			'GET',
			'/forms/' . $qa_id,
		],
		[
			'PUT',
			'/forms/' . $qa_id,
		],
		[
			'POST',
			'/forms/' . $qa_id . '/builder/fields',
		],
		[
			'POST',
			'/forms/' . $qa_id . '/builder/render',
		],
	];

	foreach ( $qa_commands as $qa_command ) {
		$qa_assert( 401 === $qa_request( $qa_command[0], $qa_command[1], [] )->get_status(), 'Anonymous requests retain form capability protection: ' . $qa_command[1] . ' ' . $qa_command[0] );
	}

	wp_set_current_user( $qa_user );
	$qa_assert( API::get_form( $qa_id ) === $qa_form, 'Denied REST requests leave saved form state unchanged' );
	$qa_create = $qa_request(
		'POST',
		'/forms',
		[
			'title' => 'Worker QA REST creation',
		]
	);
	$qa_assert( 201 === $qa_create->get_status(), 'Form creation still uses its protected feature controller' );
	$qa_fixture['forms'][] = $qa_create->get_data()['id'];
	file_put_contents( $qa_path, wp_json_encode( $qa_fixture ) );
	$qa_assert(
		400 === $qa_request(
			'PUT',
			'/forms/' . $qa_id,
			[
				'version' => (string) $qa_form['version'],
				'title'   => 'Invalid native version',
			]
		)->get_status(),
		'Form updates still require native integer edit versions'
	);
	$qa_update = $qa_request(
		'PUT',
		'/forms/' . $qa_id,
		[
			'version' => $qa_form['version'],
			'title'   => 'Worker QA REST saved',
		]
	);
	$qa_assert( 200 === $qa_update->get_status() && $qa_form['version'] + 1 === $qa_update->get_data()['version'], 'Validated form updates commit through the existing versioned service' );
	$qa_assert(
		409 === $qa_request(
			'PUT',
			'/forms/' . $qa_id,
			[
				'version' => $qa_form['version'],
				'title'   => 'Stale overwrite',
			]
		)->get_status(),
		'Stale form writes remain rejected after centralization'
	);
	$qa_form  = API::get_form( $qa_id );
	$qa_field = $qa_request(
		'POST',
		'/forms/' . $qa_id . '/builder/fields',
		[
			'version' => $qa_form['version'],
			'field'   => [
				'type' => 'paragraph',
			],
		]
	);
	$qa_assert( 201 === $qa_field->get_status() && $qa_field->get_data()['field_id'] > 1 && str_contains( $qa_field->get_data()['preview'], 'textarea' ), 'Builder creation still allocates a numeric identity and renders its PHP provider' );
	$qa_after = API::get_form( $qa_id );
	$qa_assert( $qa_form['definition'] === $qa_after['definition'] && $qa_form['version'] === $qa_after['version'], 'Draft field allocation does not rewrite the saved definition or edit version' );
	$qa_candidate                      = $qa_after['definition']['fields'][1];
	$qa_candidate['settings']['label'] = 'Unsaved REST label';
	$qa_render                         = $qa_request(
		'POST',
		'/forms/' . $qa_id . '/builder/render',
		[
			'version'    => $qa_after['version'],
			'field_id'   => 1,
			'field'      => $qa_candidate,
			'definition' => $qa_after['definition'],
		]
	);
	$qa_assert( 200 === $qa_render->get_status() && str_contains( $qa_render->get_data()['preview'], 'Unsaved REST label' ), 'Builder render accepts current unsaved settings through the original feature service' );
	$qa_assert( API::get_form( $qa_id ) === $qa_after, 'Rendering remains free of saved-form mutations' );
	$qa_assert( 404 === $qa_request( 'DELETE', '/forms/' . $qa_id )->get_status(), 'Central registration does not expose unimplemented form methods' );
	$qa_assert( 403 === $qa_request( 'POST', ActionWorkerController::PATH, [] )->get_status(), 'The separately composed worker retains ticket-only authorization' );
} catch ( Throwable $qa_error ) {
	$qa_failure = $qa_error->getMessage();
} finally {
	wp_set_current_user( $qa_user );
	file_put_contents(
		LFORMS_PATH . 'artifacts/rest-bootstrap/integration.json',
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

echo wp_json_encode(
	[
		'passed'  => count( $qa_checks ),
		'failure' => $qa_failure,
	]
) . PHP_EOL;

if ( $qa_failure ) {
	throw new RuntimeException( esc_html( $qa_failure ) );
}
