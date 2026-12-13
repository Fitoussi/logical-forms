<?php
/**
 * Conditional rule parity, versioned configuration and submission applicability.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Loader;
use LogicalForms\Entries\FieldValues;
use LogicalForms\Database\Installer;
use LogicalForms\Submissions\Browser;

use function LogicalForms\Tests\javascript_fixture_path;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/support/JavaScriptFixtures.php';

$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$group = static function ( $source, $operator = 'is', $value = 'design', $input = '' ) {
	return [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $source,
				'input'    => $input,
				'operator' => $operator,
				'value'    => $value,
			],
		],
	];
};
$registry = Loader::fields();
$operators = Conditions::operators();
$vectors = [];
$samples = [
	[ 'text', ' John ', 'is', 'JOHN', true ],
	[ 'text', '001', 'is', '1', false ],
	[ 'text', 'Straße', 'is', 'STRASSE', false ],
	[ 'text', 'Straße', 'contains', 'SS', false ],
	[ 'text', 'Été', 'is', 'été', false ],
	[ 'text', 'Été', 'is_not', 'été', true ],
	[ 'text', 'éTé', 'is', 'été', true ],
	[ 'text', 'Café Paris', 'contains', 'CAFÉ', false ],
	[ 'text', 'Café Paris', 'not_contains', 'CAFÉ', true ],
	[ 'text', 'Éric', 'starts_with', 'é', false ],
	[ 'text', 'Café', 'ends_with', 'É', false ],
	[ 'text', 'été', 'is', 'ete', false ],
	[ 'text', 'ABC', 'is_not', 'abc', false ],
	[ 'text', 'A business trip', 'contains', 'BUSINESS', true ],
	[ 'text', 'abc', 'not_contains', 'd', true ],
	[ 'text', 'abc', 'starts_with', 'AB', true ],
	[ 'text', 'abc', 'ends_with', 'BC', true ],
	[ 'text', '0', 'is_empty', '', false ],
	[ 'text', ' ', 'is_not_empty', '', false ],
	[ 'number', '2', 'less', '10', true ],
	[ 'number', '-10', 'less_or_equal', '-2', true ],
	[ 'number', '9007199254740993', 'greater', '9007199254740992', true ],
	[ 'number', '0.000000000000000000000000000001', 'greater_or_equal', '0.000000000000000000000000000001', true ],
	[ 'number', '12.500', 'is', '12.5', true ],
	[ 'number', 'abc', 'is_not', '2', false ],
	[ 'number', '', 'is_not', '0', false ],
	[ 'number', '0', 'is_not_empty', '', true ],
	[ 'multiple', [ 'a', 'b' ], 'is_not', 'a', false ],
	[ 'multiple', [ 'b' ], 'is_not', 'a', true ],
	[ 'multiple', [], 'is_empty', '', true ],
	[ 'choice', 'A', 'is', 'a', false ],
	[ 'choice', 'b', 'is_not', 'removed', false ],
	[
		'compound',
		[
			'first' => '',
			'last'  => '0'
		],
		'is_empty',
		'',
		false,
	],
];

foreach ( $samples as $sample ) {
	$input = [
		'type'    => $sample[0],
		'choices' => [
			[
				'value' => 'a',
				'label' => 'A',
			],
			[
				'value' => 'b',
				'label' => 'B',
			],
		],
	];
	$rule = $group( 1, $sample[2], $sample[3] )['rules'][0];
	$result = Conditions::compare( $sample[1], $rule, $input );
	$assert( $result === $sample[4], 'PHP comparison: ' . wp_json_encode( $sample ) );
	$vectors[] = [
		'value'    => $sample[1],
		'rule'     => $rule,
		'input'    => $input,
		'expected' => $result,
	];
}

$normalizations = [];
$texts = [ '  a  b  ', "A\nB", '<b>A</b>', '1 < 2', '<b title="x>y">z</b>', '<script>ignored</script>A', 'a<!-- comment -->b', 'x %2%300 y', '<b' ];
$modes = [
	'text'      => 'text',
	'paragraph' => 'textarea',
	'email'     => 'trim',
];

foreach ( $modes as $type => $mode ) {
	$instance = $ok( $registry->create( 1, [ 'type' => $type ] ) );

	foreach ( $texts as $text ) {
		$normalizations[] = [
			'raw'      => $text,
			'mode'     => $mode,
			'expected' => $instance->normalize_value( $text ),
		];
	}
}

file_put_contents( javascript_fixture_path( 'artifacts/conditions/vectors.json' ), wp_json_encode( $vectors, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) );
file_put_contents( javascript_fixture_path( 'artifacts/conditions/normalization.json' ), wp_json_encode( $normalizations, JSON_PRETTY_PRINT ) );

if ( defined( 'LFORMS_JS_FIXTURE_ROOT' ) ) {
	return;
}

$fixture_path = LFORMS_PATH . '.cache/choices/fixtures.json';
$fixture = json_decode( file_get_contents( $fixture_path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$form = $ok( API::update_field( $form['id'], 3, [ 'conditional_logic' => $group( 1 ) ], $form['version'] ) )['form'];
$assert( is_wp_error( API::update_field( $form['id'], 3, [ 'conditional_logic' => $group( 2 ) ], $form['version'] - 1 ) ), 'Conditional field updates retain stale-version rejection' );
$assert( is_wp_error( API::update_field( $form['id'], 3, [ 'conditional_logic' => $group( 3 ) ], $form['version'] ) ), 'Self-dependencies are rejected before persistence' );
$assert( is_wp_error( API::update_field( $form['id'], 1, [ 'conditional_logic' => $group( 3 ) ], $form['version'] ) ), 'Cross-field cycles are rejected before persistence' );
$assert( is_wp_error( API::update_field( $form['id'], 3, [ 'conditional_logic' => $group( 1, 'greater', '10' ) ], $form['version'] ) ), 'Choice sources reject numeric comparisons' );
$invalid = $group( 1 );
$invalid['rules'][0]['operator'] = 'execute_php';
$assert( is_wp_error( API::update_field( $form['id'], 3, [ 'conditional_logic' => $invalid ], $form['version'] ) ), 'Undeclared operators fail configuration validation' );

$added = $ok( API::add_field( $form['id'], [
	'type'     => 'number',
	'settings' => [ 'label' => 'Quantity' ],
], [], $form['version'] ) );
$form = $added['form'];
$number = $added['field_id'];
$added = $ok( API::add_field( $form['id'], [
	'type'              => 'text',
	'settings'          => [ 'label' => 'Follow-up' ],
	'conditional_logic' => $group( 3, 'is_not_empty', '' ),
], [], $form['version'] ) );
$form = $added['form'];
$chain = $added['field_id'];
$model = $ok( API::get_form_object( $form['id'] ) );
$visibility = $ok( $model->get_field_visibility( [
	1 => 'support',
	3 => 'stale'
] ) );
$assert( ! $visibility[3] && ! $visibility[ $chain ], 'Hidden sources are unavailable even when the request contains stale content' );
$assert( $ok( $model->get_field_visibility( [
	1 => 'design',
	3 => 'current'
] ) )[ $chain ], 'Acyclic chains follow current visible values' );

$values = [
	1       => 'support',
	2       => '0',
	3       => 'forged hidden content',
	$number => '12.5'
];
$prepared = $ok( FieldValues::prepare( $registry, $values, $form, submission: true ) );
$assert( ! array_key_exists( 3, $prepared['field_values'] ) && ! array_key_exists( 3, $prepared['values'] ), 'Hidden required values produce neither stored values nor query projections' );
$active = $values;
$active[1] = 'design';
unset( $active[3] );
$assert( is_wp_error( FieldValues::prepare( $registry, $active, $form, submission: true ) ), 'Visible required values remain required' );
$assert( is_wp_error( API::create_entry( $form['id'], [
	1 => 'support',
	2 => '0'
], $form['version'] ) ), 'Direct create retains full required validation regardless of frontend conditions' );
$entry = $ok( API::create_entry( $form['id'], $values, $form['version'] ) );
$updated = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => 'design' ] ], $entry['version'], $form['version'] ) );
$assert( 'forged hidden content' === $updated['field_values'][3], 'Direct API values and untouched patch fields are preserved' );

wp_set_current_user( 0 );
$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
$request = $ok( Browser::issue( $form ) );
$request['complete'] = $request['token'];
$request['website'] = '';
$accepted = $ok( Loader::submissions()->submit( $request, $values ) );
$assert( $accepted['accepted'] && $ok( Loader::submissions()->submit( $request, $values ) )['accepted'], 'Valid conditional submission and accepted retry succeed' );
$changed_hidden = $values;
$changed_hidden[3] = 'different hidden content';
$conflict = Loader::submissions()->submit( $request, $changed_hidden );
$assert( is_wp_error( $conflict ) && 'logical_forms_request_conflict' === $conflict->get_error_code(), 'Different raw hidden values retain accepted-attempt conflict checks before pruning' );
wp_set_current_user( $fixture['user'] );
global $wpdb;
$saved = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d AND origin=%s ORDER BY id DESC LIMIT 1', Installer::entries_table(), $form['id'], 'submission' ), ARRAY_A );
$saved_values = json_decode( $saved['field_values'], true );
$assert( ! isset( $saved_values[3] ) && '12.5' === $saved_values[ $number ], 'Authoritative entry JSON excludes forged hidden data and retains Number' );
$assert( '0' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE entry_id=%d AND field_id=3', Installer::index_table(), $saved['id'] ) ), 'Hidden data has no persistent search index rows' );
$assert( '1' === $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND origin=%s', Installer::entries_table(), $form['id'], 'submission' ) ), 'Accepted retries create no duplicate entry' );
$assert( '' === \LogicalForms\MergeTags\Resolver::value( 'field:3', [ 'field_values' => $saved_values ], $form ), 'Hidden content does not reach merge tags' );
$html = $ok( Loader::renderer()->render( $form['id'] ) );
$assert( str_contains( $html, ' data-conditions' ) && ! str_contains( $html, 'data-conditions=' ) && ! str_contains( $html, 'style=' ), 'Frontend marks conditional forms without inline configuration or grid styles' );

$missing = $ok( API::update_field( $form['id'], $chain, [ 'conditional_logic' => $group( 99999, 'is_not', 'anything' ) ], $form['version'] ) );
$assert( ! $ok( $ok( API::get_form_object( $form['id'] ) )->get_field_visibility( $values ) )[ $chain ], 'Missing sources remain readable/nonmatching, including negative rules' );
$form = $ok( API::update_field( $form['id'], $chain, [ 'conditional_logic' => $group( 3, 'is_not_empty', '' ) ], $missing['form']['version'] ) )['form'];
$fixture['conditions_number_id'] = $number;
$fixture['conditions_chain_id'] = $chain;
file_put_contents( $fixture_path, wp_json_encode( $fixture ) );
file_put_contents( javascript_fixture_path( 'artifacts/conditions/integration.json' ), wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " conditional integration checks passed.\n";
