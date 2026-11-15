<?php
/**
 * Multi-page acceptance and owned browser fixtures on the development site.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Database\Installer;
use LogicalForms\Forms\Pages;
use LogicalForms\Submissions\Navigation;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$path = LFORMS_PATH . '.cache/multi-page/fixture.json';
$mode = getenv( 'LFORMS_PAGES_QA' );
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() . ' ' . wp_json_encode( $result->get_error_data() ) );
	}

	return $result;
};
$assert = static function ( $valid, $label ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) && empty( json_decode( file_get_contents( $path ), true )['cleaned'] ) ) {
		throw new RuntimeException( 'Owned fixture already exists.' );
	}

	$form = $ok( API::create_form( [ 'title' => 'Multi-page QA 2026-10-31' ] ) );
	$fixture = [ 'form_id' => $form['id'] ];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$types = [ 'text', 'email', 'date', 'time', 'text', 'section', 'text' ];

	foreach ( $types as $type ) {
		$added = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
		$form = $added['form'];
	}

	$first = $ok( API::add_field( $form['id'], [
		'type'     => 'page_break',
		'settings' => [ 'label' => 'Details' ]
	], [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][1]['id']
	], $form['version'] ) );
	$form = $first['form'];
	$second = $ok( API::add_field( $form['id'], [
		'type'     => 'page_break',
		'settings' => [ 'label' => 'Finish' ]
	], [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][5]['id']
	], $form['version'] ) );
	$form = $second['form'];
	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$definition['settings']['pagination'] = Pages::settings( [ 'first_page_title' => 'Start' ] );
	$definition['fields'][1]['settings']['required'] = true;
	$definition['fields'][2]['settings']['required'] = true;
	$definition['fields'][2]['settings']['confirmation'] = true;
	$definition['fields'][3]['settings']['input_style'] = 'dropdowns';
	$definition['fields'][4]['settings']['input_style'] = 'separate';
	$definition['fields'][5]['settings']['required'] = true;
	$definition['fields'][ $first['field_id'] ]['conditional_logic'] = [
		'enabled'  => true,
		'action'   => 'show',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => 1,
				'input'    => '',
				'operator' => 'is',
				'value'    => 'yes'
			],
		],
	];
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$moved = $ok( API::move_field( $form['id'], 7, [
		'kind'   => 'row',
		'before' => null,
		'group'  => 6
	], $form['version'] ) );
	$form = $moved['form'];
	$fixture['breaks'] = [ $first['field_id'], $second['field_id'] ];
	$fixture['page'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Multi-page QA ' . $form['id'],
		'post_name'    => 'lforms-pages-qa-' . $form['id'],
		'post_content' => '[logical_forms id="' . $form['id'] . '"]'
	], true ) );
	$fixture['url'] = get_permalink( $fixture['page'] );
	$fixture['repeat_page'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => 'Repeated Multi-page QA ' . $form['id'],
		'post_content' => '[logical_forms id="' . $form['id'] . '"][logical_forms id="' . $form['id'] . '"]',
	], true ) );
	$fixture['repeat_url'] = get_permalink( $fixture['repeat_page'] );
	$fixture['user_id'] = get_current_user_id();
	$expiration = time() + 3 * HOUR_IN_SECONDS;
	$fixture['session'] = WP_Session_Tokens::get_instance( $fixture['user_id'] )->create( $expiration );
	$fixture['cookies'] = [
		[
			'name'     => LOGGED_IN_COOKIE,
			'value'    => wp_generate_auth_cookie( $fixture['user_id'], $expiration, 'logged_in', $fixture['session'] ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'httpOnly' => true,
			'secure'   => true
		],
		[
			'name'     => SECURE_AUTH_COOKIE,
			'value'    => wp_generate_auth_cookie( $fixture['user_id'], $expiration, 'secure_auth', $fixture['session'] ),
			'domain'   => 'gmwdev.local',
			'path'     => '/wp-admin',
			'httpOnly' => true,
			'secure'   => true
		],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Created owned multi-page fixture #' . $form['id'];
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );

if ( 'Multi-page QA 2026-10-31' !== $form['title'] || ! empty( $fixture['cleaned'] ) ) {
	throw new RuntimeException( 'Fixture ownership check failed.' );
}

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $entries as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	if ( isset( $fixture['page'] ) ) {
		wp_delete_post( $fixture['page'], true );
	}

	if ( isset( $fixture['repeat_page'] ) ) {
		wp_delete_post( $fixture['repeat_page'], true );
	}

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	}

	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	unset( $fixture['session'], $fixture['cookies'] );
	$fixture['cleaned'] = true;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Removed owned multi-page fixtures.';
	return;
}

$model = $ok( API::get_form_object( $form['id'] ) );
$pages = $ok( $model->get_pages() );
$first = $fixture['breaks'][0];
$last = $fixture['breaks'][1];
$assert( [ 0, $first, $last ] === array_keys( $pages ), 'Derived pages retain boundary IDs and visual order' );
$assert( $last === $ok( $model->get_field_page( 7 ) ), 'Section descendants inherit page membership without changing parent or names' );
$assert( $first === $ok( $model->get_field_page( 2 ) ), 'Ordinary fields map to the following page' );
$assert( is_wp_error( $model->get_page( 999999 ) ), 'Unknown page IDs return an API error' );
$with_final_page = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [], $form['version'] ) );
$final_page_id   = $with_final_page['field_id'];
$form            = $with_final_page['form'];
$with_final      = $ok( API::get_form_object( $form['id'] ) );
$final_state     = $ok( Navigation::state( $with_final, [ 1 => 'yes' ] ) );
$assert( [ 1, 2, 3, 4 ] === $final_state['eligible'], 'A saved final page without fields remains navigable' );
$assert( is_wp_error( API::add_field( $form['id'], [ 'type' => 'page_break' ], [], $form['version'] ) ), 'A page between consecutive breaks still requires content' );
$deleted = $ok( API::delete_field( $form['id'], $final_page_id, $form['version'] ) );
$form    = $deleted['form'];
$model   = $ok( API::get_form_object( $form['id'] ) );
$assert( is_wp_error( API::move_field( $form['id'], $first, [
	'kind'   => 'row',
	'group'  => 6,
	'before' => null
], $form['version'] ) ), 'Boundaries cannot be placed inside Sections' );
$assert( is_wp_error( API::move_field( $form['id'], $first, [
	'kind'  => 'beside',
	'field' => 1,
	'side'  => 'right'
], $form['version'] ) ), 'Page Breaks cannot share rows' );
$assert( is_wp_error( Pages::settings( [ 'progress' => 'unknown' ] ) ) && is_wp_error( Pages::settings( [ 'next_label' => '' ] ) ), 'Pagination rejects unsupported progress and blank navigation labels' );
$fields = $ok( $model->get_fields() );
$resolved = $ok( Conditions::resolve( $fields, [
	1 => 'no',
	2 => 'forged',
	3 => 'bad',
	4 => 'bad'
], $form ) );
$assert( false === $resolved['visibility'][ $first ] && false === $resolved['visibility'][2] && ! isset( $resolved['field_values'][2] ), 'Conditional page exclusion suppresses descendant values in PHP' );
$resolved = $ok( Conditions::resolve( $fields, [
	1 => 'yes',
	2 => 'test@example.com'
], $form ) );
$assert( true === $resolved['visibility'][2], 'Eligible offscreen pages remain applicable in PHP' );
$manifest = Conditions::manifest( $fields, $model->get_layout() );
$assert( $first === $manifest[2]['page_id'] && ! isset( $manifest[ $first ]['page_id'] ), 'Manifest declares page dependency without self-cycle or redundant zero' );
$bad = $form['definition'];
$bad['fields'][ $first ]['conditional_logic']['rules'][0]['field'] = 5;
$assert( is_wp_error( API::update_form( $form['id'], [ 'definition' => $bad ], $form['version'] ) ), 'Page rules reject later-page sources' );
$assert( is_wp_error( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => Pages::settings() ] ], $form['version'] - 1 ) ), 'Pagination writes retain version conflict protection' );
$html = $ok( LogicalForms\Loader::renderer()->render( $form['id'] ) );
$assert( 3 === substr_count( $html, 'data-logical-page=' ) && false !== strpos( $html, 'logical_forms[fields][7]' ), 'Renderer includes every page and real Section child controls' );

$form_settings = new LogicalForms\Admin\Forms\Settings\FormSettings();
$native = [
	'form_id'  => (string) $form['id'],
	'version'  => (string) $form['version'],
	'section'  => 'pagination',
	'complete' => '1',
	'nonce'    => wp_create_nonce( 'lforms_pagination:' . $form['id'] ),
	'settings' => [ 'pagination' => array_replace( Pages::settings(), [ 'show_page_titles' => 'invalid' ] ) ],
];
$assert( is_wp_error( $form_settings->process( $native, $form['id'] ) ), 'The removed Pagination page nonce cannot authorize a General Settings write' );
$native['settings']['pagination']['show_page_titles'] = '1';
$native['nonce'] = wp_create_nonce( 'lforms_general:' . $form['id'] );
$assert( is_wp_error( $form_settings->process( $native, $form['id'] ) ), 'General Settings rejects pagination payloads after removing the duplicate editor' );
$calls = [];
$page_attributes = static function ( $attributes, $page, $context_form, $context ) use ( &$calls ) {
	$calls[] = [ $page['id'], $context_form['id'], $context['surface'] ];
	$attributes['data-page-extension'] = 'retained';
	return $attributes;
};
add_filter( 'logical_forms_page_attributes', $page_attributes, 10, 4 );
$filtered_html = $ok( LogicalForms\Loader::renderer()->render( $form['id'] ) );
remove_filter( 'logical_forms_page_attributes', $page_attributes, 10 );
$assert( 3 === count( $calls ) && 3 === substr_count( $filtered_html, 'data-page-extension="retained"' ), 'Page attributes filter receives stable page/form/render context' );
$exclude_page = static function ( $visible, $page ) use ( $last ) {
	return $page['id'] !== $last && $visible;
};
add_filter( 'logical_forms_page_visibility', $exclude_page, 10, 2 );
$filtered = $ok( Conditions::resolve( $fields, [
	1 => 'yes',
	5 => 'forged',
	7 => 'child'
], $form ) );
remove_filter( 'logical_forms_page_visibility', $exclude_page, 10 );
$assert( false === $filtered['visibility'][5] && false === $filtered['visibility'][7], 'Server page policy applies to ordinary and Section descendant fields' );

$user = get_current_user_id();
wp_set_current_user( 0 );
$_COOKIE[ LogicalForms\Submissions\Browser::COOKIE ] = bin2hex( random_bytes( 32 ) );
$request = $ok( LogicalForms\Submissions\Browser::issue( $form ) );
$request['complete'] = $request['token'];
$request['website'] = '';
$values = [
	1 => 'yes',
	2 => 'pages@example.com',
	3 => [
		'day'   => '29',
		'month' => '2',
		'year'  => '2028'
	],
	4 => [
		'hour'   => '13',
		'minute' => '30'
	],
	5 => '',
	7 => 'Section child',
];
$confirmations = [ 2 => 'pages@example.com' ];
$rejected = LogicalForms\Loader::submissions()->submit( $request, $values, $confirmations );
$assert( is_wp_error( $rejected ) && isset( $rejected->get_error_data()['fields'][5] ), 'PHP final submission validates fields on later pages' );
$values[5] = 'Complete';
$accepted = $ok( LogicalForms\Loader::submissions()->submit( $request, $values, $confirmations ) );
$retry = $ok( LogicalForms\Loader::submissions()->submit( $request, $values, $confirmations ) );
wp_set_current_user( $user );
$assert( $accepted['accepted'] && $retry['accepted'], 'Corrected final submission and identical accepted retry succeed' );
global $wpdb;
$stored = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE form_id=%d AND origin=%s ORDER BY id DESC LIMIT 1', Installer::entries_table(), $form['id'], 'submission' ), ARRAY_A );
$saved_values = json_decode( $stored['field_values'], true );
$assert( '2028-02-29' === $saved_values[3] && '13:30' === $saved_values[4] && 'Section child' === $saved_values[7], 'All pages preserve canonical temporal and independent Section values' );
$assert( ! isset( $saved_values[ $first ], $saved_values[ $last ] ), 'Page Breaks create no entry values' );
$assert( 1 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND origin=%s AND request_key_hash=%s', Installer::entries_table(), $form['id'], 'submission', $stored['request_key_hash'] ) ), 'Accepted retry creates exactly one entry' );

if ( 'delete-break' === $mode ) {
	$entry = $ok( API::create_entry( $form['id'], [
		1 => 'yes',
		2 => 'entry@example.com',
		5 => 'saved',
		7 => 'child'
	], $form['version'] ) );
	$before_values = $entry['field_values'];
	$before_fields = $form['definition']['fields'];
	$result = $ok( API::delete_field( $form['id'], $first, $form['version'] ) );
	$form = $result['form'];
	$after = $ok( API::get_entry( $entry['id'] ) );
	$assert( $before_values === $after['field_values'], 'Deleting a Page Break preserves all saved entry values' );
	unset( $before_fields[ $first ] );
	$assert( $before_fields === $form['definition']['fields'], 'Deleting a Page Break retains all following fields and settings' );
	$assert( 2 === count( $ok( API::get_form_object( $form['id'] ) )->get_pages() ), 'Deleting a boundary merges adjacent pages' );
}

file_put_contents( LFORMS_PATH . '.cache/multi-page/php-' . ( $mode ? $mode : 'checks' ) . '.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' multi-page PHP checks passed.';
