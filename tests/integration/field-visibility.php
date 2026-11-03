<?php
/**
 * Static visibility, internal value ownership and unchanged typed Entry APIs.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Conditions;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Submissions\Browser;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$registry = Loader::fields();
$normal = $ok( $registry->create( 1, [ 'type' => 'text' ] ) );
$assert( 'visible' === $normal->get_visibility(), 'Missing visibility defaults to Visible without a migration' );
$assert( is_wp_error( $registry->create( 1, [
	'type'     => 'text',
	'settings' => [ 'visibility' => 'unknown' ]
] ) ), 'Invalid mode is rejected by the existing settings contract' );
$hidden = $ok( $registry->create( 1, [
	'type'     => 'email',
	'settings' => [
		'visibility'   => 'hidden',
		'confirmation' => true
	]
] ) );
$html = $hidden->render( 'hidden@example.com', [ 'id_prefix' => 'visibility-qa' ] );
$assert( str_contains( $html, ' hidden="hidden"' ) && str_contains( $html, 'logical_forms[fields][1]' ) && ! str_contains( $html, 'logical_forms[confirmations]' ), 'Hidden Email retains its typed primary control and skips the interactive repeat' );
$internal = $ok( $registry->create( 1, [
	'type'     => 'text',
	'settings' => [
		'visibility' => 'internal',
		'default'    => 'private-default-token',
		'required'   => true
	]
] ) );
$assert( '' === $internal->render( '', [
	'id_prefix' => 'visibility-qa',
	'initial'   => true
] ), 'Internal renders no public markup or default' );
$assert( str_contains( $internal->render( '', [
	'id_prefix' => 'visibility-qa',
	'surface'   => 'builder_preview',
	'initial'   => true
] ), 'private-default-token' ), 'Internal remains editable in the private builder' );
$assert( is_wp_error( $internal->process( '' ) ) && ! is_wp_error( $internal->process( '', [], [ 'submission' => true ] ) ), 'Only Internal browser submission context skips staff Required checks' );
$fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $fixture_path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( $form['title'] !== $fixture['title'] ) {
	throw new RuntimeException( 'Disposable form ownership mismatch.' );
}

$name_inputs = $ok( $registry->create( 10, [ 'type' => 'name' ] ) )->get_setting( 'inputs' );

foreach ( $name_inputs as &$input ) {
	if ( 'first' === $input['key'] || 'last' === $input['key'] ) {
		$input['required'] = true;
		$input['default'] = 'first' === $input['key'] ? 'Ada' : 'Lovelace';
	}
}

unset( $input );
$address_inputs = $ok( $registry->create( 12, [ 'type' => 'address' ] ) )->get_setting( 'inputs' );

foreach ( $address_inputs as &$input ) {
	$input['required'] = true;
}

unset( $input );
$definitions = [
	[
		'type'     => 'text',
		'settings' => [
			'label'      => 'Campaign',
			'visibility' => 'hidden',
			'default'    => 'campaign',
			'required'   => true
		]
	],
	[
		'type'     => 'select',
		'settings' => [
			'label'      => 'Private workflow',
			'visibility' => 'internal',
			'required'   => true,
			'choices'    => [
				[
					'label' => 'Internal New',
					'value' => 'private-default-token'
				],
				[
					'label' => 'Reviewed',
					'value' => 'reviewed',
				],
			],
			'defaults'   => [ 'private-default-token' ]
		]
	],
	[
		'type'     => 'number',
		'settings' => [
			'label'      => 'Internal score',
			'visibility' => 'internal',
			'required'   => true
		]
	],
	[
		'type'     => 'text',
		'settings' => [ 'label' => 'Campaign details' ]
	],
	[
		'type'     => 'text',
		'settings' => [ 'label' => 'Unavailable internal dependency' ]
	],
	[
		'type'     => 'email',
		'settings' => [
			'label'        => 'Hidden email',
			'visibility'   => 'hidden',
			'confirmation' => true,
			'required'     => true,
			'default'      => 'hidden@example.com'
		]
	],
	[
		'type'     => 'name',
		'settings' => [
			'label'      => 'Hidden name',
			'visibility' => 'hidden',
			'inputs'     => $name_inputs
		]
	],
	[
		'type'     => 'checkboxes',
		'settings' => [
			'label'      => 'Hidden choices',
			'visibility' => 'hidden',
			'choices'    => [
				[
					'label' => 'Alpha',
					'value' => 'a'
				],
				[
					'label' => 'Beta',
					'value' => 'b',
				],
			],
			'defaults'   => [ 'a', 'b' ]
		]
	],
	[
		'type'     => 'address',
		'settings' => [
			'label'      => 'Internal address',
			'visibility' => 'internal',
			'inputs'     => $address_inputs
		]
	],
];

foreach ( $definitions as $definition ) {
	$result = $ok( API::add_field( $form['id'], $definition, [], $form['version'] ) );
	$form = $result['form'];
}

$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 4,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'campaign',
		],
	],
];
$result = $ok( API::update_field( $form['id'], 7, [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$logic['rules'][0]['field'] = 5;
$logic['rules'][0]['value'] = 'private-comparison-marker';
$result = $ok( API::update_field( $form['id'], 8, [ 'conditional_logic' => $logic ], $form['version'] ) );
$form = $result['form'];
$rows = [];
$shared_fields = [ 4, 5, 7 ];

foreach ( $form['definition']['layout']['rows'] as $row ) {
	if ( ! in_array( $row['fields'][0], $shared_fields, true ) ) {
		$rows[] = $row;
	}
}

$rows[] = [
	'id'     => 'visibility_shared_row',
	'fields' => [ 4, 5, 7 ],
	'spans'  => [
		4 => 4,
		5 => 4,
		7 => 4
	]
];
$definition = $form['definition'];
$definition['layout']['rows'] = $rows;
$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
$fixture['visibility'] = true;
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
$model = $ok( API::get_form_object( $form['id'] ) );
$fields = $ok( $model->get_fields() );
$manifest = wp_json_encode( Conditions::manifest( $fields ) );
$assert( ! str_contains( $manifest, 'private-default-token' ) && ! str_contains( $manifest, 'private-comparison-marker' ) && ! str_contains( $manifest, 'Private workflow' ), 'Browser metadata excludes Internal configuration and reference operands' );
$values = [
	1  => 'support',
	2  => '0',
	3  => 'Visibility PHP',
	4  => 'campaign',
	5  => 'private-default-token',
	6  => '',
	7  => 'kept',
	8  => 'forged',
	9  => 'hidden@example.com',
	10 => [
		'first'  => 'Ada',
		'middle' => '',
		'last'   => 'Lovelace'
	],
	11 => [ 'a', 'b' ],
	12 => $fields[12]->empty_value()
];
$prepared = $ok( FieldValues::prepare( $registry, $values, $form, submission: true ) );
$assert( 'kept' === $prepared['field_values'][7] && ! isset( $prepared['field_values'][8] ), 'Hidden sources remain functional while Internal source references cannot match' );
$assert( '' === $prepared['field_values'][6] && $prepared['field_values'][12] === $fields[12]->empty_value(), 'Blank Internal Number and required Compound parts do not block the visitor' );
$assert( is_array( $prepared['field_values'][10] ) && [ 'a', 'b' ] === $prepared['field_values'][11], 'Hidden Compound and multiple-choice fields keep native shapes' );
$bad = $values;
$bad[9] = 'invalid';
$assert( is_wp_error( FieldValues::prepare( $registry, $bad, $form, submission: true ) ), 'Hidden Email retains type validation without requiring a repeated address' );
$bad[9] = '';
$assert( is_wp_error( FieldValues::prepare( $registry, $bad, $form, submission: true ) ), 'Hidden Required remains a data requirement' );
$cookie = $_COOKIE[ Browser::COOKIE ] ?? null;
$_COOKIE[ Browser::COOKIE ] = str_repeat( 'f', 64 );
$hook = null;

try {
	$request = $ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	$request['website'] = '';
	$public = $values;
	$public[5] = 'forged-status';
	$public[6] = [ 'forged-shape' ];
	$public[12] = 'forged-address';
	$seen = [];
	$hook = static function ( $candidate ) use ( &$seen ) {
		$seen = $candidate;
		$candidate[6] = '12.5';
		return $candidate;
	};
	add_filter( 'logical_forms_submission_values', $hook );
	$workflow = Loader::submissions();
	$ok( $workflow->submit( $request, $public, [ 9 => 'mismatch@example.com' ] ) );
	$assert( 'private-default-token' === $seen[5] && '' === $seen[6] && is_array( $seen[12] ), 'Public Internal candidates are replaced before the trusted server hook' );
	$ok( $workflow->submit( $request, $public, [ 9 => 'mismatch@example.com' ] ) );
	$changed = $public;
	$changed[5] = 'different-forgery';
	$assert( is_wp_error( $workflow->submit( $request, $changed, [ 9 => 'mismatch@example.com' ] ) ), 'Raw changed-payload retry conflict remains intact' );
	remove_filter( 'logical_forms_submission_values', $hook );
	$hook = null;
	$entries = $ok( API::query_entries( [
		'form_id' => $form['id'],
		'include' => 'full'
	] ) );
	$entry = $entries['items'][0];
	$assert( 1 === $entries['total'] && 'private-default-token' === $entry['field_values'][5] && '12.5' === $entry['field_values'][6], 'One entry stores the server default and trusted hook result after identical replay' );
	$assert( ! isset( $entry['field_values'][8] ) && is_array( $entry['field_values'][12] ), 'No forged inactive or Internal shape reaches durable entry values' );
	$api_failure = API::create_entry( $form['id'], $values, $form['version'] );
	$assert( is_wp_error( $api_failure ), 'Privileged Entry create still applies Internal Required and per-input requirements' );
	$edited = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 5 => 'reviewed' ] ], $entry['version'], $form['version'] ) );
	$assert( 'reviewed' === $edited['field_values'][5], 'Guarded partial Entry editing can change the Internal status' );
	$assert( is_wp_error( API::update_entry( $entry['id'], [ 'field_values' => [ 5 => 'private-default-token' ] ], $entry['version'], $form['version'] ) ), 'Internal editing retains optimistic Entry versions' );
	$mail = ( new LogicalForms\Actions\Providers\Email() )->defaults();
	$mail['message'] = '{all_fields}';
	$payload = $ok( ( new LogicalForms\Actions\Providers\Email( [ 'settings' => $mail ] ) )->prepare( $edited, $form ) );
	$assert( ! str_contains( $payload['message'], 'Private workflow' ) && ! str_contains( $payload['message'], 'Internal score' ) && str_contains( $payload['message'], 'hidden@example.com' ), 'Automatic all_fields omits Internal while retaining Hidden values' );
	$mail['message'] = '{field:5}';
	$payload = $ok( ( new LogicalForms\Actions\Providers\Email( [ 'settings' => $mail ] ) )->prepare( $edited, $form ) );
	$assert( str_contains( $payload['message'], 'Reviewed' ), 'Explicit field tags can deliberately include Internal values' );
	$next = $ok( Browser::issue( $form ) );
	$next['complete'] = $next['token'];
	$next['website'] = '';
	$bad = $public;
	$bad[9] = 'invalid';
	$rejected = $workflow->submit( $next, $bad );
	$assert( is_wp_error( $rejected ) && str_contains( $rejected->get_error_message(), 'site administrator' ), 'Invisible validation failures use general submission feedback' );
	global $wpdb;
	$assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d', LogicalForms\Actions\RunStorage::table(), $form['id'] ) ), 'Fixture notifications remain disabled; no owner mail jobs are created' );
} finally {
	if ( null !== $hook ) {
		remove_filter( 'logical_forms_submission_values', $hook );
	}

	if ( null === $cookie ) {
		unset( $_COOKIE[ Browser::COOKIE ] );
	} else {
		$_COOKIE[ Browser::COOKIE ] = $cookie;
	}
}

file_put_contents( LFORMS_PATH . 'artifacts/field-visibility/integration.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " field visibility integration checks passed.\n";
