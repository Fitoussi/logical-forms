<?php
/**
 * Compound sources, missing references, normalization timing and extension hooks.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Conditions;
use LogicalForms\Loader;
use LogicalForms\Entries\FieldValues;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

/**
 * Count provider normalization without adding database-dependent behavior.
 */
class LogicalFormsConditionsProbe extends \LogicalForms\Fields\Text {

	/**
	 * Test-only provider type.
	 *
	 * @var string
	 */
	protected string $type = 'conditions_probe';

	/**
	 * Observed calls for this request.
	 *
	 * @var int
	 */
	public static int $calls = 0;

	/**
	 * Count one real normalization before delegating to Text.
	 *
	 * @param mixed $raw Candidate native value.
	 *
	 * @return mixed Normalized value or error.
	 */
	public function normalize_value( $raw ) {
		// Configuration validation also normalizes defaults; count submitted probes only.
		if ( '' !== $raw ) {
			++self::$calls;
		}

		return parent::normalize_value( $raw );
	}

}

$checks = [];
$assert = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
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
$group = static function ( $id, $input = '', $operator = 'is', $value = 'x' ) {
	return [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $id,
				'input'    => $input,
				'operator' => $operator,
				'value'    => $value,
			],
		],
	];
};
$registry = Loader::fields();
$ok( $registry->register( new LogicalFormsConditionsProbe() ) );
$source = $ok( $registry->create( 1, [ 'type' => 'conditions_probe' ] ) );
$target = $ok( $registry->create( 2, [
	'type'              => 'conditions_probe',
	'conditional_logic' => $group( 1 ),
] ) );
$form = [
	'id'         => 9999,
	'definition' => [
		'fields' => [
			1 => $source->to_array(),
			2 => $target->to_array(),
		],
	],
];
LogicalFormsConditionsProbe::$calls = 0;
$prepared = $ok( FieldValues::prepare( $registry, [
	1 => 'x',
	2 => 'active'
], $form, submission: true ) );
$assert( 2 === LogicalFormsConditionsProbe::$calls && 'active' === $prepared['field_values'][2], 'Each active source/target is normalized exactly once' );
LogicalFormsConditionsProbe::$calls = 0;
$ok( FieldValues::prepare( $registry, [
	1 => 'other',
	2 => 'stale'
], $form, submission: true ) );
$assert( 1 === LogicalFormsConditionsProbe::$calls, 'A hidden provider is not normalized or validated' );
$assert( is_wp_error( FieldValues::prepare( $registry, [ 987 => 'unknown' ], $form, submission: true ) ), 'Applicability does not accept unknown submitted field identities' );

$name = $ok( $registry->create( 3, [ 'type' => 'name' ] ) );
$address = $ok( $registry->create( 4, [
	'type'     => 'address',
	'settings' => [ 'allowed_countries' => [ 'us', 'ca' ] ]
] ) );
$inputs = $address->get_condition_inputs();
$assert( 'compound' === $name->get_condition_inputs()['']['type'] && ! isset( $name->get_condition_inputs()['middle'] ), 'Whole compound emptiness and enabled part sources are explicit' );
$assert( 'choice' === $inputs['country']['type'] && [ 'ca', 'us' ] === array_column( $inputs['country']['choices'], 'value' ), 'Country source choices use allowed canonical codes' );
$part_target = $ok( $registry->create( 5, [
	'type'              => 'text',
	'conditional_logic' => $group( 3, 'first', 'is', 'ADA' )
] ) );
$fields = [
	3 => $name,
	4 => $address,
	5 => $part_target,
];
$name_values = [
	3 => [
		'first' => 'Ada',
		'last'  => '',
	],
];
$resolved = $ok( Conditions::resolve( $fields, $name_values ) );
$assert( $resolved['visibility'][5], 'Name parts use case-insensitive stable-input comparisons' );
$country_target = $ok( $registry->create( 5, [
	'type'              => 'text',
	'conditional_logic' => $group( 4, 'country', 'is', 'us' )
] ) );
$fields[5] = $country_target;
$assert( $ok( Conditions::resolve( $fields, [ 4 => [ 'country' => 'US' ] ] ) )['visibility'][5], 'Country rule sees the normalized code rather than its label' );
$missing_part = $ok( $registry->create( 5, [
	'type'              => 'text',
	'conditional_logic' => $group( 3, 'middle', 'is_empty', '' )
] ) );
$fields[5] = $missing_part;
$assert( ! $ok( Conditions::resolve( $fields, [] ) )['visibility'][5], 'Disabled parts are unavailable even for empty rules' );

$hidden_number = $ok( $registry->create( 2, [
	'type'              => 'number',
	'settings'          => [ 'required' => true ],
	'conditional_logic' => $group( 1 )
] ) );
$form['definition']['fields'][2] = $hidden_number->to_array();
$assert( ! is_wp_error( FieldValues::prepare( $registry, [
	1 => 'other',
	2 => 'not a number'
], $form, submission: true ) ), 'Hidden numeric contents are discarded before provider validation' );
$dependent = $ok( $registry->create( 5, [
	'type'              => 'text',
	'conditional_logic' => $group( 2, '', 'is_not_empty', '' )
] ) );
$fields = [
	1 => $source,
	2 => $hidden_number,
	5 => $dependent,
];
$assert( ! $ok( Conditions::resolve( $fields, [
	1 => 'x',
	2 => 'bad number'
] ) )['visibility'][5], 'Invalid numeric sources are unavailable rather than nonempty or zero' );
$hide = $group( 1 );
$hide['action'] = 'hide';
$fields[2] = $ok( $registry->create( 2, [
	'type'              => 'text',
	'conditional_logic' => $hide
] ) );
$assert( ! $ok( Conditions::resolve( $fields, [ 1 => 'x' ] ) )['visibility'][2] && $ok( Conditions::resolve( $fields, [ 1 => 'other' ] ) )['visibility'][2], 'Hide inverts a rule match consistently' );

$operator_filter = static function ( $operators ) {
	$operators['longer_than'] = [
		'label' => 'Longer than',
		'types' => [ 'text' ],
		'value' => true,
	];
	return $operators;
};
$match_filter = static function ( $matches, $rule, $value ) {
	return 'longer_than' === $rule['operator'] ? strlen( $value ) > (int) $rule['value'] : $matches;
};
add_filter( 'logical_forms_condition_operators', $operator_filter );
add_filter( 'logical_forms_condition_match', $match_filter, 10, 3 );
try {
	$fields[2] = $ok( $registry->create( 2, [
		'type'              => 'text',
		'conditional_logic' => $group( 1, '', 'longer_than', '2' )
	] ) );
	$assert( $ok( Conditions::resolve( $fields, [ 1 => 'abcd' ] ) )['visibility'][2], 'Declared custom operators validate and run through the match hook' );
} finally {
	remove_filter( 'logical_forms_condition_operators', $operator_filter );
	remove_filter( 'logical_forms_condition_match', $match_filter, 10 );
}

file_put_contents( LFORMS_PATH . 'artifacts/conditions/extensions.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " conditional extension/compound checks passed.\n";
