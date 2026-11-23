<?php
/**
 * Disposable quote form for calculation integration and browser acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Forms\Screen;
use LogicalForms\API;
use LogicalFormsPro\Calculations\Formula;
use LogicalForms\Forms\Layout;
use LogicalForms\Http\Routes;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/calculations/fixture.json';
$mode = getenv( 'LF_CALCULATIONS_QA' ) ?: 'setup';
$count = 0;
$assert = static function ( $valid, $message ) use ( &$count ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	++$count;
	WP_CLI::log( 'PASS ' . $message );
};
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() . ' ' . wp_json_encode( $value->get_error_data() ) );
	}

	return $value;
};

if ( 'setup' !== $mode ) {
	$fixture = json_decode( file_get_contents( $path ), true );
	$form = $ok( API::get_form( $fixture['form'] ) );
	$id = $form['id'];

	if ( ! str_starts_with( $form['title'], $fixture['title'] ) ) {
		throw new RuntimeException( 'Quote fixture ownership check failed.' );
	}

	if ( 'cleanup' === $mode ) {
		if ( ! empty( $fixture['post'] ) && get_post( $fixture['post'] )?->post_title === $fixture['title'] ) {
			wp_delete_post( $fixture['post'], true );
		}

		if ( ! empty( $fixture['session'] ) ) {
			WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['session'] );
		}

		$form = $ok( API::update_form( $id, [ 'status' => 'trash' ], $form['version'] ) );
		$ok( Loader::forms()->delete_trashed( $id, $form['version'], $ok( Loader::forms()->deletion_entry_count( $id ) ) ) );
		unlink( $path );
		WP_CLI::success( 'Removed only the quote fixture and its owned records.' );
		return;
	}

	$entries = $ok( API::query_entries( [ 'form_id' => $id ] ) )['items'];
	$quotes  = [];

	foreach ( $entries as $summary ) {
		if ( 'submission' === $summary['origin'] ) {
			$entry = $ok( API::get_entry( $summary['id'] ) );
			$quotes[ $entry['field_values'][1] ] = $entry;
		}
	}

	$assert( '65.84' === ( $quotes[3]['field_values'][5] ?? null ), 'Browser quote persists the rounded result instead of the forged value' );
	$assert( '87.78' === ( $quotes[4]['field_values'][5] ?? null ), 'No-JavaScript quote derives the same result on PHP' );
	$assert( '109.73' === ( $quotes[5]['field_values'][5] ?? null ), 'Private Preview creates a normal calculated quote entry' );

	$definition = $form['definition'];
	$definition['actions']['items'][2]['settings']['subject'] = 'Quote {field:5}';
	$definition['actions']['items'][2]['settings']['message'] = 'Total {field:5}';
	$provider = $ok( Loader::action_types()->create( $definition['actions']['items'][2] ) );
	$mail = $ok( $provider->prepare( $quotes[3], $form ) );
	$assert( 'Quote 65.84' === $mail['subject'] && str_contains( $mail['message'], 'Total 65.84' ), 'Notification payload resolves the stored Total without sending email' );
	$stream = fopen( 'php://temp', 'w+' );
	$ok( API::export_entries( $id, [], $stream ) );
	rewind( $stream );
	$csv = stream_get_contents( $stream );
	fclose( $stream );
	$assert( str_contains( $csv, '65.84' ) && str_contains( $csv, '87.78' ) && str_contains( $csv, '109.73' ), 'CSV contains the same canonical quotes' );
	$definition['fields'][5]['settings']['formula'] = '{field:3} * 2';
	$form = $ok( API::update_form( $id, [ 'definition' => $definition ], $form['version'] ) );
	$assert( '65.84' === $ok( API::get_entry( $quotes[3]['id'] ) )['field_values'][5], 'Changing the formula does not rewrite existing quotes' );
	$changes = [
		'field_values' => [
			1 => '3.0',
			4 => 'New note',
		],
	];
	$entry = $ok( API::update_entry( $quotes[3]['id'], $changes, $quotes[3]['version'], $form['version'] ) );
	$assert( '65.84' === $entry['field_values'][5], 'Submitting an unchanged source with an unrelated edit preserves the historical calculation' );

	WP_CLI::success( "$count saved quote checks passed." );
	return;
}

if ( file_exists( $path ) ) {
	throw new RuntimeException( 'Clean up the existing calculation fixture first.' );
}

$cases = [
	'1 + 2 * 3'   => '7',
	'(1 + 2) * 3' => '9',
	'8 / 4 / 2'   => '1',
	'-2.005'      => '-2.01',
	'0.1 + 0.2'   => '0.3',
	'1 / 3'       => '0.33',
	'0 * 0.01'    => '0',
	'1 / -2'      => '-0.5',
	'1.2 - -3.7'  => '4.9',
	'15%'         => '0.15',
	'200 * 15%'   => '30',
	'100 + 15%'   => '100.15',
	'-15%'        => '-0.15',
	'(10 + 5) %'  => '0.15',
	'12.5% * 8'   => '1',
];

foreach ( $cases as $expression => $expected ) {
	$assert( $expected === Formula::evaluate( Formula::compile( $expression ), [], 2 ), 'Exact arithmetic for ' . $expression );
}

$assert( '0.25' === Formula::evaluate( Formula::compile( '{field:1}%' ), [ 1 => '25' ], 2 ), 'Field percentage uses the applicable field value' );
$assert( '' === Formula::evaluate( Formula::compile( '{field:1}%' ), [], 2 ), 'Missing percentage operand leaves the result blank' );

$invalid = [ '', '1 2', '(1 + 2', '1e3', 'sum(1)', '{field:0}', '1 ** 2', '{field:9007199254740991}', '%15', '15%%', '-15%%', '17 % 5' ];

foreach ( $invalid as $expression ) {
	$assert( null === Formula::compile( $expression ), 'Reject invalid expression ' . $expression );
}

$assert( is_wp_error( Formula::evaluate( Formula::compile( '1 / 0' ), [], 2 ) ), 'Division by zero produces a field error' );
$assert( is_wp_error( Formula::evaluate( Formula::compile( str_repeat( '9', 35 ) . ' * 10' ), [], 2 ) ), 'Overflow produces a field error' );

wp_mkdir_p( dirname( $path ) );
$title = 'Calculations QA quote ' . wp_generate_uuid4();
$form = $ok( API::create_form( [ 'title' => $title ] ) );
$id = $form['id'];
$fixture = [
	'title' => $title,
	'form'  => $id,
];
file_put_contents( $path, wp_json_encode( $fixture ) );
$types = [ 'number', 'number', 'number', 'text', 'number' ];

foreach ( $types as $type ) {
	$form = $ok( API::add_field( $id, [ 'type' => $type ], [], $form['version'] ) )['form'];
}

$placement = [
	'kind'   => 'row',
	'before' => $form['definition']['layout']['rows'][4]['id'],
];
$form = $ok( API::add_field( $id, [ 'type' => 'page_break' ], $placement, $form['version'] ) )['form'];
$definition = $form['definition'];
$definition['fields'][1]['settings']['label'] = 'Quantity';
$definition['fields'][2]['settings']['label'] = 'Unit price';
$definition['fields'][2]['conditional_logic'] = [
	'enabled'  => true,
	'action'   => 'hide',
	'relation' => 'all',
	'rules'    => [
		[
			'field'    => 4,
			'input'    => '',
			'operator' => 'is',
			'value'    => 'hide',
		],
	],
];
$definition['fields'][2]['settings']['default'] = '19.95';
$definition['fields'][3]['settings']['label'] = 'Subtotal';
$definition['fields'][3]['settings']['calculation_enabled'] = true;
$definition['fields'][3]['settings']['formula'] = '{field:1} * {field:2}';
$definition['fields'][6]['settings']['label'] = 'Review quote';
$definition['fields'][5]['settings']['label'] = 'Total';
$definition['fields'][5]['settings']['calculation_enabled'] = true;
$definition['fields'][5]['settings']['formula'] = '{field:3} * (1 + 10%)';
$definition['fields'][4]['settings']['label'] = 'Note';
$definition['actions']['items'][1]['settings']['message'] = 'Your quote total is {field:5}.';
$definition['actions']['items'][2]['enabled'] = false;
$form = $ok( API::update_form( $id, [ 'definition' => $definition ], $form['version'] ) );
$assert( true === $form['definition']['fields'][5]['settings']['calculation_enabled'], 'Quote definition saves a cross-page dependent formula with a percentage' );

$validate = static function ( array $draft, int $version ) use ( $id ): WP_REST_Response {
	$request = new WP_REST_Request( 'POST', '/' . Routes::API_NAMESPACE . '/forms/' . $id . '/builder/calculation' );
	$body    = [
		'version'    => $version,
		'field_id'   => 3,
		'definition' => $draft,
	];
	$request->set_header( 'Content-Type', 'application/json' );
	$request->set_body( wp_json_encode( $body ) );
	return rest_do_request( $request );
};

$assert( true === ( $validate( $definition, $form['version'] )->get_data()['valid'] ?? false ), 'Builder REST validates a quote formula' );
$assert( 409 === $validate( $definition, $form['version'] + 1 )->get_status(), 'Builder REST rejects a stale form version' );
$admin_id = get_current_user_id();
wp_set_current_user( 0 );
try {
	$assert( 401 === $validate( $definition, $form['version'] )->get_status(), 'Logged-out visitors cannot validate a builder draft' );
} finally {
	wp_set_current_user( $admin_id );
}

$invalid_formulas = [ '{field:3}', '{field:99}', '{field:5}', '{field:4}', '1 ** 2' ];

foreach ( $invalid_formulas as $expression ) {
	$invalid = $definition;
	$invalid['fields'][3]['settings']['formula'] = $expression;
	$result = API::update_form( $id, [ 'definition' => $invalid ], $form['version'] );
	$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields'] ), 'Builder receives a field-specific error for ' . $expression );
	$validation = $validate( $invalid, $form['version'] );
	$assert( 400 === $validation->get_status() && isset( $validation->get_data()['data']['fields'][3]['settings']['formula'] ), 'Validate formula rejects the selected expression ' . $expression );
}

$unrelated = $definition;
$unrelated['fields'][5]['settings']['formula'] = '';
$assert( 200 === $validate( $unrelated, $form['version'] )->get_status(), 'Validate formula ignores an unrelated empty calculation' );
$result = API::update_form( $id, [ 'definition' => $unrelated ], $form['version'] );
$assert( is_wp_error( $result ) && isset( $result->get_error_data()['fields'][5]['settings']['formula'] ), 'Save still rejects the unrelated calculation on its own field' );

$direct = $definition;
$direct['fields'][1]['settings']['calculation_enabled'] = true;
$direct['fields'][1]['settings']['formula'] = '1 ** 2';
$assert( 200 === $validate( $direct, $form['version'] )->get_status(), 'Direct reference eligibility does not parse the source field formula' );

$values = $definition;
$values['fields'][3]['settings']['formula'] = '1 / ({field:1} - {field:2})';
$assert( 200 === $validate( $values, $form['version'] )->get_status(), 'Formula validation does not substitute or evaluate sample values' );

$grouped = $definition;
$grouped['fields'][7] = [ 'type' => 'section' ];
$grouped['layout'] = Layout::remove( $definition['layout'], 1 );
$grouped['layout']['groups'][7] = [
	'rows' => [
		[
			'id'     => 'r_formula_child',
			'fields' => [ 1 ],
		],
	],
];
$group_row = [
	'id'     => 'r_formula_group',
	'fields' => [ 7 ],
];
array_unshift( $grouped['layout']['rows'], $group_row );
$assert( 200 === $validate( $grouped, $form['version'] )->get_status(), 'Direct references inside a Section are available' );
$grouped['fields'][7]['type'] = 'repeater';
$assert( 200 === $validate( $grouped, $form['version'] )->get_status(), 'Form-level references to a Repeater Number sum its rows' );

$invalid = $definition;
$invalid['fields'][1]['settings']['visibility'] = 'internal';
$assert( is_wp_error( API::update_form( $id, [ 'definition' => $invalid ], $form['version'] ) ), 'A public formula cannot use an internal Number' );
$assert( 400 === $validate( $invalid, $form['version'] )->get_status(), 'Validate formula rejects an internal Number source' );
$entry = $ok( API::create_entry( $id, [
	1 => '2',
	2 => '19.95',
	3 => '9000',
	5 => '9999'
], $form['version'] ) );
$assert( '39.9' === $entry['field_values'][3] && '43.89' === $entry['field_values'][5], 'Management API calculates the quote and ignores caller-supplied totals' );
$entry = $ok( API::update_entry( $entry['id'], [ 'field_values' => [ 1 => '3' ] ], $entry['version'], $form['version'] ) );
$assert( '59.85' === $entry['field_values'][3] && '65.84' === $entry['field_values'][5], 'Changing Quantity recomputes both saved results using the held Unit price' );
$changes = [
	'field_values' => [
		5 => '1',
		4 => 'Note edit',
	],
];
$entry = $ok( API::update_entry( $entry['id'], $changes, $entry['version'], $form['version'] ) );
$assert( '65.84' === $entry['field_values'][5], 'An unrelated entry edit leaves its existing total intact' );
$blank = $ok( API::create_entry( $id, [ 2 => '19.95' ], $form['version'] ) );
$zero = $ok( API::create_entry( $id, [
	1 => '0',
	2 => '19.95'
], $form['version'] ) );
$assert( '' === $blank['field_values'][5] && '0' === $zero['field_values'][5], 'Empty and zero operands remain distinct' );

$hidden_values = [
	1 => '2',
	2 => '19.95',
	4 => 'hide',
];
$hidden = $ok( \LogicalForms\Entries\FieldValues::prepare( Loader::fields(), $hidden_values, $form, submission: true ) );
$assert( '' === $hidden['field_values'][5] && ! isset( $hidden['field_values'][2] ), 'A hidden price is unavailable even if the browser posts it' );
$invalid = $form;
$invalid['definition']['fields'][3]['settings']['formula'] = '1 / {field:1}';
$invalid = \LogicalForms\Entries\FieldValues::prepare( Loader::fields(), [ 1 => '0' ], $invalid, submission: true );
$assert( 'logical_forms_calculation_zero' === ( $invalid->get_error_data()['fields'][3]['code'] ?? null ), 'Submission reports a division error on its calculated field' );

$cyclic = $form['definition'];
$cyclic['fields'][1]['settings']['calculation_enabled'] = true;
$cyclic['fields'][1]['settings']['formula'] = '{field:3}';
$assert( is_wp_error( API::update_form( $id, [ 'definition' => $cyclic ], $form['version'] ) ), 'Mutually dependent calculations fail Save' );
$validation = $validate( $cyclic, $form['version'] );
$assert( 200 === $validation->get_status(), 'Validate formula leaves multi-field cycle detection to Save' );
$assert( $form['version'] === $ok( API::get_form( $id ) )['version'], 'Validate formula does not write or increment the saved form version' );

$bundle = $ok( API::export_forms( [ $id ] ) );
$inspection = $ok( API::inspect_form_import( $bundle ) );
$import = $inspection['forms'][0];
$assert( [] === $import['errors'] && '{field:3} * (1 + 10%)' === $import['candidate']['definition']['fields'][5]['settings']['formula'], 'Quote percentage formula survives portable export and import inspection' );
$bundle['forms'][0]['definition']['fields'][5]['settings']['formula'] = '{field:999}';
$assert( ! empty( $ok( API::inspect_form_import( $bundle ) )['forms'][0]['errors'] ), 'Import rejects a formula with a missing source' );

$fixture['post'] = $ok( wp_insert_post( [
	'post_type'    => 'page',
	'post_status'  => 'publish',
	'post_title'   => $title,
	'post_content' => '[logical_forms id="' . $id . '"]',
], true ) );
$fixture['url'] = get_permalink( $fixture['post'] );
$fixture['builder'] = Screen::editor_url( $id );
$fixture['user'] = get_current_user_id();
$expiration = time() + HOUR_IN_SECONDS;
$fixture['session'] = WP_Session_Tokens::get_instance( $fixture['user'] )->create( $expiration );
$fixture['cookies'] = [];

$schemes = [ 'auth', 'secure_auth', 'logged_in' ];

foreach ( $schemes as $scheme ) {
	$name = 'logged_in' === $scheme ? LOGGED_IN_COOKIE : ( 'secure_auth' === $scheme ? SECURE_AUTH_COOKIE : AUTH_COOKIE );
	$fixture['cookies'][] = [
		'name'  => $name,
		'value' => wp_generate_auth_cookie( $fixture['user'], $expiration, $scheme, $fixture['session'] ),
	];
}

file_put_contents( $path, wp_json_encode( $fixture ) );
chmod( $path, 0600 );
WP_CLI::success( "$count calculation checks passed." );
