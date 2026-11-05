<?php
/**
 * Display-only and Hidden lifecycle acceptance on an owned disposable form.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$registry = Loader::fields();
$content = $ok( $registry->create( 4, [ 'type' => 'content' ] ) );
$hidden = $ok( $registry->create( 5, [
	'type'     => 'hidden',
	'settings' => [ 'default' => '0' ]
] ) );
$assert( ! $registry->errors() && $content->is_display_only() && ! $hidden->is_display_only(), 'Registered providers declare different value participation' );
$assert( [] === $content->get_condition_inputs() && isset( $hidden->get_condition_inputs()[''] ), 'Content cannot be a source; Hidden can' );
$assert( is_wp_error( $content->process( 'forged' ) ) && '0' === $hidden->default_value(), 'Display-only processing rejects a value; zero default survives' );
$assert( is_wp_error( $hidden->process( [] ) ) && 'changed' === $ok( $hidden->process( '<b>changed</b>' ) )['value'], 'Hidden rejects arrays and uses ordinary text normalization' );
$unsafe = '<h2>Instructions</h2><p><strong>Read</strong> <a href="javascript:alert(1)" onclick="bad()">link</a><img src="https://example.com/image.jpg" onerror="bad()"></p><form><input name="evil"><button>Bad</button></form><script>bad()</script><iframe src="https://example.com"></iframe>[foreign] {unknown}';
$configured = $ok( $registry->create( 4, [
	'type'     => 'content',
	'settings' => [ 'content' => $unsafe ]
] ) );
$sanitized = $configured->get_setting( 'content' );
$assert( str_contains( $sanitized, '<h2>' ) && ! preg_match( '/<(form|input|button|iframe|script)\b|onclick|onerror|javascript:/i', $sanitized ), 'PHP preserves presentation HTML and strips executable/form markup' );
$assert( str_contains( $sanitized, '[foreign]' ) && str_contains( $sanitized, '{unknown}' ), 'Unknown shortcodes and brace tokens remain literal' );
$oversized = $registry->create( 4, [
	'type'     => 'content',
	'settings' => [ 'content' => str_repeat( 'x', 65537 ) ]
] );
$assert( is_wp_error( $oversized ), 'Content size is bounded during settings validation' );
$calls = 0;
add_shortcode( 'qa_content_foreign', static function () use ( &$calls ) {
	++$calls;
	return '<p>Executed</p><form><input name="injected"></form><script>bad()</script>';
} );
$shortcode = $ok( $registry->create( 4, [
	'type'     => 'content',
	'settings' => [ 'content' => '[qa_content_foreign]' ]
] ) );
$html = $ok( $shortcode->render( '', [ 'id_prefix' => 'logical-forms-qa' ] ) );
$assert( 0 === $calls && str_contains( $html, '[qa_content_foreign]' ), 'Arbitrary shortcodes do not run by default' );
add_filter( 'logical_forms_content_shortcodes', '__return_true' );
try {
	$html = $ok( $shortcode->render( '', [ 'id_prefix' => 'logical-forms-qa' ] ) );
	$preview = $ok( $shortcode->render( '', [
		'id_prefix' => 'logical-forms-qa',
		'surface'   => 'builder_preview'
	] ) );
} finally {
	remove_filter( 'logical_forms_content_shortcodes', '__return_true' );
	remove_shortcode( 'qa_content_foreign' );
}
$assert( 1 === $calls && str_contains( $html, 'Executed' ) && ! str_contains( $html, '<form' ) && ! str_contains( $html, '<script' ), 'Opt-in shortcode output is filtered; builder never runs foreign callbacks' );
$caption = $ok( $registry->create( 4, [
	'type'     => 'content',
	'settings' => [ 'content' => '[caption width="100"]<img src="https://example.com/a.jpg" width="100">Caption text[/caption]' ]
] ) );
$assert( str_contains( $ok( $caption->render( '', [ 'id_prefix' => 'logical-forms-qa' ] ) ), 'wp-caption' ), 'WordPress image captions render without enabling arbitrary shortcodes' );
$hidden_html = $ok( $hidden->render( '', [
	'id_prefix' => 'logical-forms-qa',
	'initial'   => true
] ) );
$assert( str_contains( $hidden_html, 'type="hidden"' ) && str_contains( $hidden_html, 'value="0"' ) && ! str_contains( $hidden_html, '<label' ), 'Hidden emits a predictable named native control without a label' );
$assert( ! str_contains( $html, '<label' ) && ! str_contains( $html, 'logical-forms-control' ) && ! str_contains( $html, 'name=' ), 'Content has no input presentation or submission name' );
$fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $fixture_path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $form['title'] === $fixture['title'], 'Fixture ownership verified' );
$logic = Conditions::defaults();
$logic['enabled'] = true;
$logic['rules'] = [
	[
		'field'    => 3,
		'input'    => '',
		'operator' => 'is',
		'value'    => 'show',
	],
];
$added = $ok( API::add_field( $form['id'], [
	'type'              => 'content',
	'settings'          => [
		'label'   => 'Instructions',
		'content' => '<h2>Welcome</h2><p>Start here.</p>'
	],
	'conditional_logic' => $logic
], [], $form['version'] ) );
$content_id = $added['field_id'];
$form = $added['form'];
$added = $ok( API::add_field( $form['id'], [
	'type'     => 'hidden',
	'settings' => [
		'label'   => 'Campaign',
		'default' => 'autumn'
	]
], [], $form['version'] ) );
$hidden_id = $added['field_id'];
$form = $added['form'];
$added = $ok( API::add_field( $form['id'], [
	'type'              => 'hidden',
	'settings'          => [
		'label'   => 'Conditional hidden',
		'default' => 'included'
	],
	'conditional_logic' => $logic
], [], $form['version'] ) );
$conditional_id = $added['field_id'];
$form = $added['form'];
$fixture['content_hidden'] = [
	'content'     => $content_id,
	'hidden'      => $hidden_id,
	'conditional' => $conditional_id
];
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
$assert( 'content' === $ok( API::get_field( $form['id'], $content_id ) )['type'], 'Field API gets the configured Content instance' );
$assert( is_wp_error( API::update_field( $form['id'], $hidden_id, [ 'settings' => [ 'default' => 'wrong' ] ], $form['version'] - 1 ) ), 'Field API rejects a stale version' );
$values = [
	1               => 'design',
	3               => 'show',
	$hidden_id      => '0',
	$conditional_id => 'included'
];
$prepared = $ok( FieldValues::prepare( $registry, $values + [ $content_id => [ 'forged' ] ], $form, false, true ) );
$assert( ! isset( $prepared['field_values'][ $content_id ], $prepared['values'][ $content_id ] ) && '0' === $prepared['field_values'][ $hidden_id ], 'Browser preparation ignores forged Content and keeps Hidden zero' );
$values[3] = 'other';
$prepared = $ok( FieldValues::prepare( $registry, $values, $form, false, true ) );
$assert( ! isset( $prepared['field_values'][ $conditional_id ] ), 'Inactive Hidden values are excluded by PHP conditions' );
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$assert( ! isset( $entry['field_values'][ $content_id ] ) && '0' === $entry['field_values'][ $hidden_id ], 'Entry API persists only value-bearing fields' );
$error = API::update_entry( $entry['id'], [ 'field_values' => [ $content_id => 'forged' ] ], $entry['version'], $form['version'] );
$assert( is_wp_error( $error ) && 'logical_forms_display_only' === $error->get_error_code(), 'Explicit Entry API Content writes have a clear error' );
$assert( '' === LogicalForms\MergeTags\Resolver::value( 'field:' . $content_id, $entry, $form ) && '0' === LogicalForms\MergeTags\Resolver::value( 'field:' . $hidden_id, $entry, $form ), 'Merge tags omit Content and retain stored Hidden values' );
$assert( ! in_array( $content_id, LogicalForms\Admin\Entries\Screen::columns( $form ), true ), 'Summary columns omit display-only fields' );
$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ $hidden_id => 'updated' ] ], $entry['version'], $form['version'] ) );
$assert( 'updated' === $entry['field_values'][ $hidden_id ], 'Hidden supports normal versioned answer updates' );
$query = $ok( API::query_entries( [
	'form_id'     => $form['id'],
	'field_query' => [
		'clauses' => [
			[
				'field'   => $hidden_id,
				'compare' => '=',
				'value'   => 'updated',
			],
		],
	],
] ) );
$assert( $query['total'] >= 1, 'Hidden values use the existing searchable text index' );
$entry = $ok( API::trash_entry( $entry['id'], $entry['version'] ) );
$ok( API::delete_entry( $entry['id'], $entry['version'] ) );
$deletion = $ok( API::add_field( $form['id'], [ 'type' => 'content' ], [], $form['version'] ) );
$deleted = $ok( API::delete_field( $form['id'], $deletion['field_id'], $deletion['form']['version'] ) );
$assert( ! isset( $deleted['form']['definition']['fields'][ $deletion['field_id'] ] ), 'Content deletes through the normal Field API without entry cleanup' );
file_put_contents( LFORMS_PATH . 'artifacts/content-hidden/php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Content/Hidden PHP checks passed.\n";
