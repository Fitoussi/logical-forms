<?php
/**
 * Disposable field-aware Entries filters, canonical queries and PHP rendering.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\Entries\Display;
use LogicalForms\Admin\Entries\ListTable;
use LogicalForms\Admin\Entries\Screen;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path    = LFORMS_PATH . '.cache/entries-admin-fixtures.json';
$fixture = json_decode( file_get_contents( $path ), true );
$checks  = [];
$assert  = static function ( $condition, $message ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok      = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};

if ( 'setup' === getenv( 'LFORMS_ENTRIES_FILTER_MODE' ) ) {
	if ( isset( $fixture['value_filter_form'] ) ) {
		throw new RuntimeException( 'Value-filter fixtures already exist.' );
	}

	$choices = [
		[
			'label' => 'Blue & Gold',
			'value' => 'blue-code',
		],
		[
			'label' => 'Green',
			'value' => 'green-code',
		],
		[
			'label' => 'Zero',
			'value' => '0',
		],
		[
			'label' => 'Literal custom',
			'value' => 'custom',
		],
		[
			'label' => 'Prefixed value',
			'value' => 'value:custom',
		],
		[
			'label' => 'Retired option',
			'value' => 'retired-code',
		],
	];
	$types   = [
		1 => 'select',
		2 => 'radio',
		3 => 'checkboxes',
		4 => 'multiselect',
		5 => 'image_choices',
		6 => 'text',
		7 => 'consent'
	];
	$fields  = [];
	$rows    = [];

	foreach ( $types as $id => $type ) {
		$settings = [ 'label' => 'Filter ' . $type ];

		if ( $id < 6 ) {
			$settings['choices'] = $choices;
		}

		if ( 'consent' === $type ) {
			$settings['required'] = false;
		}

		$fields[ $id ] = [
			'type'     => $type,
			'settings' => $settings,
		];
		$rows[]        = [
			'id'     => 'r_filter_' . $id,
			'fields' => [ $id ],
		];
	}

	$form                         = $ok( API::create_form( [
		'title'      => 'Entries value controls QA',
		'definition' => [
			'fields' => $fields,
			'layout' => [ 'rows' => $rows ],
		]
	] ) );
	$fixture['forms'][]           = $form['id'];
	$fixture['value_filter_form'] = $form['id'];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$values                       = [
		[
			1 => 'blue-code',
			2 => 'green-code',
			3 => [ 'blue-code', 'green-code' ],
			4 => [ 'green-code' ],
			5 => [ 'blue-code' ],
			6 => 'Blue text',
			7 => '1'
		],
		[
			1 => '0',
			2 => 'blue-code',
			3 => [ 'green-code' ],
			4 => [ 'blue-code', 'green-code' ],
			5 => [ '0' ],
			6 => '0',
			7 => ''
		],
		[
			1 => 'retired-code',
			2 => 'blue-code',
			3 => [ 'blue-code' ],
			4 => [ 'blue-code' ],
			5 => [ 'custom' ],
			6 => 'Historic text',
			7 => '1'
		],
	];

	foreach ( $values as $value ) {
		$entry                = $ok( API::create_entry( $form['id'], $value, $form['version'] ) );
		$fixture['entries'][] = $entry['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	array_pop( $choices );
	$ok( API::update_field( $form['id'], 1, [ 'settings' => [ 'choices' => $choices ] ], $form['version'] ) );
	echo "Value-filter fixtures prepared.\n";
	return;
}

$_SERVER['HTTP_HOST']   = wp_parse_url( home_url(), PHP_URL_HOST );
$_SERVER['REQUEST_URI'] = '/wp-admin/admin.php?page=logical-forms-entries';
require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
$form = $ok( API::get_form( $fixture['value_filter_form'] ) );
$base = [
	'form_id' => $form['id'],
	'field'   => 1,
	'compare' => '=',
];
$cases = [
	[
		[
			'search_choice' => 'value:blue-code',
			'choice_field'  => '1',
			'search'        => 'stale',
		],
		'blue-code',
	],
	[
		[
			'search_choice' => 'custom',
			'choice_field'  => '1',
			'search'        => 'retired-code',
		],
		'retired-code',
	],
	[
		[
			'search_choice' => 'value:custom',
			'choice_field'  => '1',
		],
		'custom',
	],
	[
		[
			'search_choice' => 'value:value:custom',
			'choice_field'  => '1',
		],
		'value:custom',
	],
	[
		[
			'search_choice' => 'value:0',
			'choice_field'  => '1',
		],
		'0',
	],
	[
		[
			'search_choice' => '',
			'choice_field'  => '1',
			'search'        => 'stale',
		],
		'',
	],
	[
		[
			'search_choice' => 'value:blue-code',
			'choice_field'  => '2',
			'search'        => 'manual',
		],
		'manual',
	],
	[
		[
			'search_choice' => 'value:blue-code',
			'choice_field'  => '1',
			'compare'       => 'contains',
			'search'        => 'manual',
		],
		'manual',
	],
];

foreach ( $cases as $index => $case ) {
	$state = $ok( Screen::state( array_replace( $base, $case[0] ) ) );
	$assert( $state['search'] === $case[1], 'Canonical value adapter case ' . $index );
	$assert( ! str_contains( Screen::url( $state ), 'search_choice' ), 'Canonical links omit presentation controls ' . $index );
}

$invalid = [
	[
		'search_choice' => [ 'value:blue-code' ],
		'choice_field'  => '1',
	],
	[
		'search_choice' => 'unexpected',
		'choice_field'  => '1',
	],
	[
		'search_choice' => 'value:blue-code',
		'choice_field'  => [],
	],
	[
		'search_choice' => 'value:' . str_repeat( 'x', 501 ),
		'choice_field'  => '1',
	],
	[
		'search_choice' => 'value:<script>bad</script>',
		'choice_field'  => '1',
	],
];

foreach ( $invalid as $index => $input ) {
	$assert( is_wp_error( Screen::state( array_replace( $base, $input ) ) ), 'Malformed choice controls rejected ' . $index );
}

$assert( is_wp_error( Screen::state( [ 'search' => '0' ] ) ), 'Global field-value search cannot bypass form scope with zero' );
$queries = [
	[ 1, 'blue-code', 1 ],
	[ 1, '0', 1 ],
	[ 1, 'retired-code', 1 ],
	[ 3, 'blue-code', 2 ],
	[ 4, 'blue-code', 2 ],
	[ 5, 'custom', 1 ],
];

foreach ( $queries as $query ) {
	$values = [
		'field'  => $query[0],
		'search' => $query[1],
	];
	$state  = $ok( Screen::state( array_replace( $base, $values ) ) );
	$args   = $ok( Screen::query_args( $state, $form ) );
	$result = $ok( API::query_entries( $args ) );
	$assert( $result['total'] === $query[2], 'Saved choice query ' . $query[0] . ': ' . $query[1] );
}

$state = $ok( Screen::state( array_replace( $base, [ 'search' => 'retired-code' ] ) ) );
$data  = [
	'state'        => $state,
	'form'         => $form,
	'result'       => $ok( API::query_entries( $ok( Screen::query_args( $state, $form ) ) ) ),
	'context'      => Screen::context( $state ),
	'feedback'     => null,
	'filters_open' => true,
];
$table = new ListTable( $data, new Display( LogicalForms\Loader::fields() ) );
$table->prepare_items();
ob_start();
$table->render();
$html = ob_get_clean();
$dom  = new DOMDocument();
// libxml's HTML4 parser reports valid HTML5 disclosure/template tags as warnings.
$xml_errors = libxml_use_internal_errors( true );
$dom->loadHTML( '<?xml encoding="utf-8" ?>' . $html );
libxml_clear_errors();
libxml_use_internal_errors( $xml_errors );
$xpath = new DOMXPath( $dom );
$assert( 1 === $xpath->query( '//select[@id="entry-choice"]/option[@value="custom" and @selected]' )->length, 'PHP selects Custom value for a removed historical choice' );
$assert( 1 === $xpath->query( '//input[@id="entry-search" and @value="retired-code"]' )->length, 'PHP retains the historical text value without JavaScript' );
$assert( 1 === $xpath->query( '//select[@id="entry-choice"]/option[@value="value:blue-code" and text()="Blue & Gold"]' )->length, 'PHP options pair the visible label with its saved identity' );
$assert( 0 === $xpath->query( '//select[@id="entry-choice"]/option[@value="value:retired-code"]' )->length, 'Removed choices are not silently added to the current picker' );
$assert( 6 === $xpath->query( '//template[@data-entry-choice-field]' )->length, 'Field metadata supplies five selection providers and Consent' );
$assert( 0 === $xpath->query( '//*[contains(@class,"logical-forms-entry-search")]' )->length, 'The search textbox lives exclusively inside Filters' );
$assert( 1 === $xpath->query( '//details[contains(@class,"logical-forms-entry-filter-more") and @open]' )->length, 'No-JS refresh can reopen the filter panel' );
file_put_contents( LFORMS_PATH . '.cache/entry-value-filters/integration.json', wp_json_encode( [ 'checks' => $checks ], JSON_PRETTY_PRINT ) );
echo wp_json_encode( [ 'passed' => count( $checks ) ] ) . "\n";
