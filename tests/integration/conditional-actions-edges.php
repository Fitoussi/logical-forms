<?php
/**
 * Response failures, typed adapters and shared extension eligibility boundaries.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Action;
use LogicalForms\Actions\Dispatcher;
use LogicalForms\Actions\Planner;
use LogicalForms\Actions\Registry;
use LogicalForms\Actions\Responses;
use LogicalForms\Actions\Providers\Confirmation;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Fail preparation after selection to prove accepted-entry fallback behavior.
 */
class LogicalFormsBrokenResponseQa extends Confirmation {

	/**
	 * Disposable catalog identity.
	 *
	 * @var string
	 */
	protected string $type = 'broken_response_qa';

	/**
	 * Throw only when this response is prepared.
	 *
	 * @param array $entry Accepted entry.
	 * @param array $form Accepted form snapshot.
	 *
	 * @return array Unreachable response.
	 */
	public function prepare( array $entry, array $form ) {
		throw new RuntimeException( 'Expected QA response failure.' );
	}
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/conditional-actions-fixture.json' ), true );
$form = API::get_form( $fixture['form_id'] );
$checks = [];
$assert = static function ( $value, $label ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$assert( ! is_wp_error( $form ) && str_starts_with( $form['title'], 'LF Conditional QA ' ), 'Owned fixture verified' );
$entry = [
	'id'           => 1,
	'version'      => 1,
	'field_values' => [
		1 => 'vip',
		3 => '0',
		5 => 'later'
	]
];
$registry = Registry::core();
$registry->register( new LogicalFormsBrokenResponseQa() );
$dispatcher = new Dispatcher( $registry );
$actions = $form['definition']['actions'];
$first = $fixture['one'];
$actions['items'][ $first ]['type'] = 'broken_response_qa';
$response = $dispatcher->after_submission( $entry, $form, [], $actions );
$assert( 'Default fallback' === $response['message'], 'Alternative preparation failure falls back to configured default' );
$actions['items'][1]['type'] = 'broken_response_qa';
$assert( Responses::fallback() === $dispatcher->after_submission( $entry, $form, [], $actions ), 'Failed alternative and default still return generic successful acceptance' );
$actions = $form['definition']['actions'];
$filter = static function () use ( $actions, $fixture ) { return $actions['items'][ $fixture['two'] ]; };
add_filter( 'logical_forms_confirmation_selected', $filter );
$assert( 'Default fallback' === $dispatcher->after_submission( $entry, $form, [], $actions )['message'], 'Selection filter cannot activate a disabled alternative' );
remove_filter( 'logical_forms_confirmation_selected', $filter );
$filter = static function () { throw new RuntimeException( 'Expected selection hook failure.' ); };
add_filter( 'logical_forms_confirmation_selected', $filter );
$assert( 'Default fallback' === $dispatcher->after_submission( $entry, $form, [], $actions )['message'], 'Selection observer exception preserves default acceptance' );
remove_filter( 'logical_forms_confirmation_selected', $filter );
$group = [
	'enabled'  => true,
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 3,
			'input'    => '',
			'operator' => 'is',
			'value'    => '0',
		],
	],
];
$candidate = $actions['items'][ $first ];
$candidate['conditional_logic'] = $group;
$provider = $registry->create( $candidate );
$fields = Action::condition_fields( $form );
$assert( $provider->matches_conditions( $entry['field_values'], $fields, $form ), 'Numeric zero is a value and matches its canonical operand' );
$empty = $entry['field_values'];
$empty[3] = '';
$assert( ! $provider->matches_conditions( $empty, $fields, $form ), 'Blank numeric value does not match zero' );

$temporal_values = [
	'date' => '2026-11-02',
	'time' => '13:30',
];

foreach ( $temporal_values as $type => $value ) {
	$fields[100] = \LogicalForms\Loader::fields()->create( 100, [
		'type'     => $type,
		'settings' => []
	] );
	$candidate['conditional_logic']['rules'][0] = [
		'field'    => 100,
		'input'    => '',
		'operator' => 'is',
		'value'    => $value
	];
	$provider = $registry->create( $candidate );
	$assert( ! is_wp_error( $fields[100] ) && true === $provider->validate_conditions( $fields ) && $provider->matches_conditions( [ 100 => $value ], $fields, $form ), 'Date/Time use canonical scalar adapters for action conditions' );
}

$fields[100] = \LogicalForms\Loader::fields()->create( 100, [
	'type'     => 'address',
	'settings' => []
] );
$candidate['conditional_logic']['rules'][0] = [
	'field'    => 100,
	'input'    => 'country',
	'operator' => 'is',
	'value'    => 'us'
];
$provider = $registry->create( $candidate );
$assert( true === $provider->validate_conditions( $fields ) && $provider->matches_conditions( [ 100 => [ 'country' => 'us' ] ], $fields, $form ), 'Address country input compares saved country codes' );
$seen = [];
$gate = static function ( $eligible, $action ) use ( &$seen ) {
	$seen[] = $eligible;
	return 2 === $action['id'] ? ! $eligible : $eligible;
};
add_filter( 'logical_forms_action_should_run', $gate, 10, 2 );
$planner = new Planner( $registry );
$entry['id'] = API::query_entries( [
	'form_id'  => $form['id'],
	'per_page' => 1
] )['items'][0]['id'];
$form['definition']['actions']['items'][2]['conditional_logic']['rules'][0]['value'] = 'never';
$runs = $planner->save( $entry, $form, [
	'reason' => 'resend',
	'key'    => wp_generate_uuid4()
], [], 2 );
remove_filter( 'logical_forms_action_should_run', $gate );
$assert( [ false ] === $seen && 'queued' === $runs[0]['status'], 'Existing action_should_run hook receives computed eligibility and may explicitly override it' );
$form['definition']['actions']['items'][2]['enabled'] = false;
$assert( [] === $planner->save( $entry, $form, [
	'reason' => 'resend',
	'key'    => wp_generate_uuid4()
], [], 2 ), 'Disabled actions cannot be activated by the predicate gate' );
$default = $registry->create( $actions['items'][1] );
$assert( ! isset( $default->to_array()['conditional_logic'] ), 'Unconfigured Action object round trip retains the absent optional predicate' );
file_put_contents( LFORMS_PATH . 'artifacts/conditional-actions/edges.json', wp_json_encode( [
	'passed' => count( $checks ),
	'checks' => $checks
], JSON_PRETTY_PRINT ) );
echo count( $checks ) . " conditional action edge checks passed.\n";
