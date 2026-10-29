<?php
/**
 * Numeric identities, server allocation and real builder REST checks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Definition;
use LogicalForms\Forms\FieldIds;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks  = [];
$ids     = [];
$user    = get_current_user_id();
$assert  = static function ( $value, string $label ) use ( &$checks ): void {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$create  = static function ( array $args = [] ) use ( &$ids ) {
	$form = API::create_form(
		array_merge(
			[ 'title' => 'LForms numeric QA ' . wp_generate_uuid4() ],
			$args
		)
	);

	if ( ! is_wp_error( $form ) ) {
		$ids[] = $form['id'];
	}

	return $form;
};
$request = static function ( int $id, string $path, array $body ) {
	$request = new WP_REST_Request( 'POST', '/logical-forms/v1/forms/' . $id . '/builder/' . $path );
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};
$failure = null;
global $wpdb;
try {
	$assert( true === Installer::install(), 'Current-schema installation is idempotent' );
	$form = $create();
	$assert( ! is_wp_error( $form ) && 1 === $form['next_field_id'], 'Empty forms start with numeric ID one' );
	$id       = $form['id'];
	$original = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $id ), ARRAY_A );
	$first    = $request(
		$id,
		'fields',
		[
			'version' => 1,
			'field'   => [
				'type' => 'email',
			],
		]
	);
	$assert( 201 === $first->get_status(), 'REST prepares a new field without an admin-ajax request' );
	$field = $first->get_data();
	$assert( 1 === $field['field_id'] && 'email' === $field['field']['type'], 'First instance receives a native numeric ID' );
	$assert( str_contains( $field['preview'], 'type="email"' ) && str_contains( $field['options'], 'data-setting-key="label"' ), 'PHP provider preview and settings UI return together' );
	$after = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $id ), ARRAY_A );
	$assert( '2' === $after['next_field_id'] && $after['definition'] === $original['definition'] && $after['version'] === $original['version'] && $after['updated_at'] === $original['updated_at'], 'Allocation only advances its counter; layout/version/timestamp remain saved' );
	$second = $request(
		$id,
		'fields',
		[
			'version' => 1,
			'field'   => [
				'type' => 'paragraph',
			],
		]
	)->get_data();
	$assert( 2 === $second['field_id'], 'Repeated additions before saving allocate distinct IDs' );
	$definition            = [
		'fields' => [
			1 => $field['field'],
			2 => $second['field'],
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
	$definition['actions'] = \LogicalForms\Actions\Configuration::defaults();
	$blocked               = API::update_form(
		$id,
		[
			'definition' => $definition,
		],
		1
	);
	$assert( is_wp_error( $blocked ) && 'logical_forms_field_id' === $blocked->get_error_code(), 'Whole-document writes cannot invent or reuse unproven IDs' );
	$saved = API::update_form(
		$id,
		[
			'definition'   => $definition,
			'field_tokens' => [
				1 => $field['token'],
				2 => $second['token'],
			],
		],
		1
	);
	$assert(
		! is_wp_error( $saved ) && 2 === $saved['version'] && [
			1,
			2,
		] === $saved['definition']['layout']['rows'][0]['fields'],
		'Allocated additions save with numeric layout references'
	);
	$assert( ! str_contains( $wpdb->get_var( $wpdb->prepare( 'SELECT definition FROM %i WHERE id=%d', Installer::table(), $id ) ), 'token' ), 'Allocation proofs are not another stored field identifier' );
	$assert( $saved === API::get_form( $id ), 'Save/reopen record agreement includes its counter' );
	$deleted = API::delete_field( $id, 2, $saved['version'] );
	$assert( ! is_wp_error( $deleted ) && 2 === $deleted['field_id'], 'Field API deletion accepts numeric IDs' );
	$next = API::add_field(
		$id,
		[
			'type' => 'text',
		],
		[],
		$deleted['form']['version']
	);
	$assert( 3 === $next['field_id'], 'Deleted field IDs are never automatically reused' );
	$assert( 'email' === API::get_field( $id, 1 )['type'] && 'email' === API::get_field( $id, '1' )['type'], 'PHP field reads support native integers and canonical numeric transport strings' );
	$assert( is_wp_error( API::get_field( $id, '01' ) ) && is_wp_error( API::get_field( $id, 'f_email' ) ), 'Leading-zero and legacy string identities are not coerced into another field' );
	$current = API::get_form( $id );
	$stale   = $request(
		$id,
		'fields',
		[
			'version' => 1,
			'field'   => [
				'type' => 'text',
			],
		]
	);
	$assert( 409 === $stale->get_status() && $current === API::get_form( $id ), 'Stale creation rejects before advancing the counter' );
	$filter = static function ( $attributes, $candidate, $context_form ) {
		$attributes['data-live-label'] = $candidate['settings']['label'];
		$attributes['data-live-title'] = $context_form['title'];
		return $attributes;
	};
	add_filter( 'logical_forms_field_attributes', $filter, 10, 3 );
	$edited                      = $current['definition']['fields'][1];
	$edited['settings']['label'] = 'Unsaved <label>';
	$refresh                     = $request(
		$id,
		'render',
		[
			'version'    => $current['version'],
			'field_id'   => 1,
			'field'      => $edited,
			'definition' => $current['definition'],
		]
	);
	remove_filter( 'logical_forms_field_attributes', $filter );
	$assert( 200 === $refresh->get_status() && str_contains( $refresh->get_data()['preview'], 'data-live-label="Unsaved"' ), 'Refreshing reruns PHP rendering with normalized unsaved settings' );
	$assert( $current === API::get_form( $id ), 'Markup refresh does not save settings or allocate IDs' );
	$bad = $request(
		$id,
		'render',
		[
			'version'  => $current['version'],
			'field_id' => 999,
			'field'    => $edited,
		]
	);
	$assert( 400 === $bad->get_status(), 'Rendering cannot use an unallocated identity' );
	$before_bad = API::get_form( $id );
	$bad        = $request(
		$id,
		'fields',
		[
			'version' => $current['version'],
			'field'   => [
				'type' => 'missing_provider',
			],
		]
	);
	$assert( 400 === $bad->get_status() && $before_bad === API::get_form( $id ), 'Unknown providers fail before allocation' );
	$before_bad = API::get_form( $id );
	$bad        = $request(
		$id,
		'fields',
		[
			'version' => $current['version'],
			'field'   => [
				'type'     => 'text',
				'settings' => [
					'label' => '',
				],
			],
		]
	);
	$assert( 400 === $bad->get_status() && $before_bad === API::get_form( $id ), 'Invalid settings fail before consuming an ID' );
	$throw = static function () {
		throw new RuntimeException( 'Synthetic rendering failure' );
	};
	add_filter( 'logical_forms_field_attributes', $throw );
	$bad = $request(
		$id,
		'fields',
		[
			'version' => $current['version'],
			'field'   => [
				'type' => 'text',
			],
		]
	);
	remove_filter( 'logical_forms_field_attributes', $throw );
	$after_bad = API::get_form( $id );
	$assert( 400 === $bad->get_status() && $after_bad['next_field_id'] === $before_bad['next_field_id'] + 1 && $after_bad['definition'] === $before_bad['definition'] && $after_bad['version'] === $before_bad['version'], 'Failed PHP rendering consumes only its reserved ID and retains the saved form' );
	$retry = $request(
		$id,
		'fields',
		[
			'version' => $current['version'],
			'field'   => [
				'type' => 'text',
			],
		]
	)->get_data();
	$assert( $retry['field_id'] === $after_bad['next_field_id'], 'Retry after rendering failure receives the next unused ID' );
	wp_set_current_user( 0 );
	$allowed_values = [
		401,
		403,
	];

	$assert(
		in_array(
			$request( $id, 'fields', [] )->get_status(),
			$allowed_values,
			true
		),
		'Anonymous field requests are forbidden'
	);
	wp_set_current_user( $user );
	$other = $create();
	$cross = API::update_form(
		$other['id'],
		[
			'definition'   => $definition,
			'field_tokens' => [
				1 => $field['token'],
				2 => $second['token'],
			],
		],
		1
	);
	$assert( is_wp_error( $cross ), 'Allocation proofs are bound to the owning form' );
	// Old stored schemas are not converted by the current installer.
	$wpdb->update(
		Installer::table(),
		[
			'schema_version' => 1,
		],
		[
			'id' => $other['id'],
		]
	);
	$raw = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $other['id'] ), ARRAY_A );
	$assert( is_wp_error( API::get_form( $other['id'] ) ), 'Obsolete document schema is rejected without numeric conversion' );
	$assert( true === Installer::install() && $raw === $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id=%d', Installer::table(), $other['id'] ), ARRAY_A ), 'Current installer never rewrites obsolete form documents' );
	// Leave only a named fixture for actual concurrent allocator processes and browser tests.
	$race = $create(
		[
			'title' => 'LForms numeric concurrency fixture',
		]
	);
	file_put_contents(
		LFORMS_PATH . 'artifacts/numeric-builder/fixture.json',
		wp_json_encode(
			[
				'id'      => $race['id'],
				'version' => $race['version'],
			]
		)
	);
	$ids = array_values(
		array_diff(
			$ids,
			[ $race['id'] ]
		)
	);
} catch ( Throwable $error ) {
	$failure = $error->getMessage();
} finally {
	wp_set_current_user( $user );

	foreach ( $ids as $owned_id ) {
		$wpdb->delete(
			Installer::table(),
			[
				'id' => $owned_id,
			]
		);
	}

	file_put_contents(
		LFORMS_PATH . 'artifacts/numeric-builder/integration.json',
		wp_json_encode(
			[
				'passed'  => count( $checks ),
				'checks'  => $checks,
				'failure' => $failure,
			],
			JSON_PRETTY_PRINT
		)
	);
}

if ( $failure ) {
	WP_CLI::error( $failure );
}

WP_CLI::success( count( $checks ) . ' numeric builder integration checks passed.' );
