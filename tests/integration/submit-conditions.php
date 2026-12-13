<?php
/**
 * Submit button configuration, applicability and signed submission acceptance.
 *
 * Run only on an isolated loopback WordPress installation removed after testing.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Actions\Configuration;
use LogicalForms\Conditions;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;
use LogicalForms\Submissions\Browser;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$actions = Configuration::defaults();
$actions['items'][2]['enabled'] = false;

/**
 * Stop on a failed result so fixture creation cannot mask a regression.
 *
 * @param mixed $result Result from the native API.
 *
 * @return mixed Successful result.
 */
function logical_forms_submit_qa_ok( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
}

/**
 * Record one observable acceptance requirement.
 *
 * @param bool   $passed Whether the requirement holds.
 * @param string $message Requirement description.
 *
 * @return void
 */
function logical_forms_submit_qa_assert( bool $passed, string $message ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $message );
	}

	echo 'PASS ' . $message . "\n";
}

/**
 * Supply the same complete envelope as the browser's native form.
 *
 * @param array $form Current saved form.
 *
 * @return array Signed visitor controls.
 */
function logical_forms_submit_qa_request( array $form ): array {
	$request             = logical_forms_submit_qa_ok( Browser::issue( $form ) );
	$request['complete'] = $request['token'];
	return $request;
}

$logic = [
	'enabled'  => true,
	'action'   => 'show',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 1,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'yes',
		],
	],
];
$definition = [
	'fields'   => [
		1 => [
			'type'     => 'select',
			'settings' => [
				'label'   => 'Ready to submit?',
				'choices' => [
					[
						'value' => 'yes',
						'label' => 'Yes',
					],
					[
						'value' => 'no',
						'label' => 'No',
					],
				],
			],
		],
		2 => [
			'type'     => 'text',
			'settings' => [
				'label'    => 'Summary',
				'required' => true,
			],
		],
		3 => [
			'type'              => 'section',
			'settings'          => [ 'label' => 'Details' ],
			'conditional_logic' => $logic,
		],
		4 => [
			'type'     => 'text',
			'settings' => [ 'label' => 'Section detail' ],
		],
		5 => [ 'type' => 'file_upload' ],
	],
	'layout'   => [
		'rows'   => [
			[
				'id'     => 'ready',
				'fields' => [ 1 ],
			],
			[
				'id'     => 'summary',
				'fields' => [ 2 ],
			],
			[
				'id'     => 'details',
				'fields' => [ 3 ],
			],
			[
				'id'     => 'upload',
				'fields' => [ 5 ],
			],
		],
		'groups' => [
			3 => [
				'rows' => [
					[
						'id'     => 'detail',
						'fields' => [ 4 ],
					],
				],
			],
		],
	],
	'settings' => [
		'honeypot'            => false,
		'submit_button_logic' => $logic,
	],
	'actions'  => $actions,
];
$forms = [];
$kinds = [ 'single', 'multi', 'multi_reload', 'multi_js', 'hide', 'child', 'disabled' ];

foreach ( $kinds as $kind ) {
	$draft = $definition;

	if ( 'single' === $kind ) {
		unset( $draft['fields'][3]['conditional_logic'] );
	}

	if ( 0 === strpos( $kind, 'multi' ) ) {
		$draft['fields'][6] = [ 'type' => 'page_break' ];
		$boundary = [
			[
				'id'     => 'second_page',
				'fields' => [ 6 ],
			],
		];
		array_splice( $draft['layout']['rows'], 1, 0, $boundary );
		$draft['settings']['submission_method'] = 'multi_reload' === $kind ? 'reload' : ( 'multi_js' === $kind ? 'js' : 'ajax' );
	}

	if ( 'hide' === $kind ) {
		$draft['settings']['submit_button_logic']['action'] = 'hide';
	}

	if ( 'child' === $kind ) {
		$draft['settings']['submit_button_logic']['rules'][0] = [
			'field'    => 4,
			'input'    => '',
			'operator' => 'is_not_empty',
			'value'    => '',
		];
	}

	if ( 'disabled' === $kind ) {
		$draft['settings']['submit_button_logic'] = Conditions::defaults();
	}

	$forms[ $kind ] = logical_forms_submit_qa_ok( API::create_form( [
		'title'      => 'Submit conditions QA ' . $kind,
		'definition' => $draft,
	] ) );
}

$saved = logical_forms_submit_qa_ok( API::get_form_settings( $forms['single']['id'] ) );
logical_forms_submit_qa_assert( $logic === $saved['settings']['submit_button_logic'], 'Submit rules round-trip through the form settings reader' );
$invalid = $definition;
$invalid['settings']['submit_button_logic']['rules'][0]['field'] = 0;
logical_forms_submit_qa_assert( is_wp_error( API::create_form( [ 'definition' => $invalid ] ) ), 'An incomplete Submit rule is rejected on Save' );
$invalid['fields'][7] = [ 'type' => 'number' ];
$invalid['layout']['rows'][] = [
	'id'     => 'quantity',
	'fields' => [ 7 ],
];
$invalid['settings']['submit_button_logic'] = $logic;
$invalid['settings']['submit_button_logic']['rules'][0]['field'] = 7;
$invalid['settings']['submit_button_logic']['rules'][0]['value'] = 'invalid';
logical_forms_submit_qa_assert( is_wp_error( API::create_form( [ 'definition' => $invalid ] ) ), 'Submit rules validate typed operands through the shared condition validator' );

global $wpdb;
$entries = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::entries_table() );
$form    = $forms['single'];
$user    = get_current_user_id();
wp_set_current_user( 0 );
$_COOKIE[ Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
$request = logical_forms_submit_qa_request( $form );
$denied  = Loader::submissions()->submit( $request, [
	1 => 'no',
	2 => 'Complete summary',
] );
logical_forms_submit_qa_assert( is_wp_error( $denied ) && 'logical_forms_submit_unavailable' === $denied->get_error_code(), 'A direct signed submission cannot bypass an unavailable Submit button' );
logical_forms_submit_qa_assert( $entries === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::entries_table() ), 'A blocked submission creates no entry' );
$values = [
	1 => 'yes',
	2 => 'Complete summary',
];
$result = logical_forms_submit_qa_ok( Loader::submissions()->submit( $request, $values ) );
logical_forms_submit_qa_assert( $result['accepted'], 'Correcting the same attempt to meet Submit conditions creates an entry' );
$result = logical_forms_submit_qa_ok( Loader::submissions()->submit( $request, $values ) );
logical_forms_submit_qa_assert( $result['accepted'] && $entries + 1 === (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::entries_table() ), 'An accepted retry keeps the existing single entry' );

$form = $forms['multi'];
$page = logical_forms_submit_qa_ok( API::get_form_object( $form['id'] ) )->get_pages()[0];
logical_forms_submit_qa_assert( true === Loader::submissions()->validate_page( $form, [ 1 => 'no' ], [], $page, [] ), 'Submit conditions allow Next to validate an earlier page' );

$form = $forms['hide'];
$denied = Loader::submissions()->submit( logical_forms_submit_qa_request( $form ), $values );
logical_forms_submit_qa_assert( is_wp_error( $denied ) && 'logical_forms_submit_unavailable' === $denied->get_error_code(), 'Hide rules invert the Submit match on the server' );
$values[1] = 'no';
logical_forms_submit_qa_assert( logical_forms_submit_qa_ok( Loader::submissions()->submit( logical_forms_submit_qa_request( $form ), $values ) )['accepted'], 'Hide permits submission when its rules do not match' );

$form = $forms['child'];
$values[4] = 'Forged hidden detail';
$denied = Loader::submissions()->submit( logical_forms_submit_qa_request( $form ), $values );
logical_forms_submit_qa_assert( is_wp_error( $denied ) && 'logical_forms_submit_unavailable' === $denied->get_error_code(), 'A forged value from an inactive Section child cannot satisfy Submit rules' );

$form = $forms['disabled'];
unset( $values[4] );
logical_forms_submit_qa_assert( logical_forms_submit_qa_ok( Loader::submissions()->submit( logical_forms_submit_qa_request( $form ), $values ) )['accepted'], 'Forms with Submit logic disabled submit normally' );
wp_set_current_user( $user );
$bundle = logical_forms_submit_qa_ok( API::export_forms( [ $forms['single']['id'] ] ) );
logical_forms_submit_qa_assert( $logic === $bundle['forms'][0]['definition']['settings']['submit_button_logic'], 'Form export retains Submit conditions' );

$fixtures = [];

foreach ( $forms as $kind => $form ) {
	$page_id = logical_forms_submit_qa_ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Submit conditions embed QA ' . $kind,
		'post_content' => '[logical_forms id="' . $form['id'] . '"]',
	], true ) );
	$fixtures[ $kind ] = [
		'form' => $form['id'],
		'url'  => get_permalink( $page_id ),
	];
}

file_put_contents( getenv( 'LF_SUBMIT_FIXTURE' ), wp_json_encode( $fixtures ) );
echo "Submit condition integration checks passed.\n";
