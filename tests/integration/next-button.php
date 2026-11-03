<?php
/**
 * Versioned Next-button rules, independent page conditions and owned fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Conditions;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/next-button/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_NEXT_QA' );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $valid, $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$logic = static function ( int $id, string $value = 'yes', string $action = 'show' ): array {
	return [
		'enabled'  => true,
		'action'   => $action,
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => $id,
				'input'    => '',
				'operator' => 'is',
				'value'    => $value,
			],
		],
	];
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Owned Next-button fixture already exists.' );
	}

	$form = $ok( API::create_form( [ 'title' => 'Next button QA ' . wp_generate_uuid4() ] ) );
    $labels = [
		'Gate one',
		'Required one',
		'Gate two',
		'Required two',
		'Last answer',
	];

	foreach ( $labels as $label ) {
		$added = $ok( API::add_field( $form['id'], [
			'type'     => 'text',
			'settings' => [ 'label' => $label ]
		], [], $form['version'] ) );
		$form = $added['form'];
	}

	$second = $ok( API::add_field( $form['id'], [
		'type'     => 'page_break',
		'settings' => [
			'label'             => 'Second',
			'next_label'        => 'Continue first',
			'next_button_logic' => $logic( 1 )
		]
	], [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][2]['id']
	], $form['version'] ) );
	$form = $second['form'];
	$third = $ok( API::add_field( $form['id'], [
		'type'     => 'page_break',
		'settings' => [
			'label'             => 'Last',
			'next_label'        => 'Continue second',
			'next_button_logic' => $logic( 3, 'block', 'hide' )
		]
	], [
		'kind'   => 'row',
		'before' => $form['definition']['layout']['rows'][5]['id']
	], $form['version'] ) );
	$form = $third['form'];
	$definition = $form['definition'];
	$definition['fields'][2]['settings']['required'] = true;
	$definition['fields'][4]['settings']['required'] = true;
	$definition['settings']['pagination'] = LogicalForms\Forms\Pages::settings();
	$definition['actions']['items'][2]['enabled'] = false;
	$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$page = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $form['title'],
		'post_content' => '[logical_forms id="' . $form['id'] . '"]'
	], true ) );
	$user_id = get_current_user_id();
	$expiration = time() + 2 * HOUR_IN_SECONDS;
	$session = WP_Session_Tokens::get_instance( $user_id )->create( $expiration );
	$fixture = [
		'form_id' => $form['id'],
		'title'   => $form['title'],
		'page'    => $page,
		'url'     => get_permalink( $page ),
		'breaks'  => [ $second['field_id'], $third['field_id'] ],
		'user_id' => $user_id,
		'session' => $session,
		'cookies' => [
			[
				'name'   => LOGGED_IN_COOKIE,
				'value'  => wp_generate_auth_cookie( $user_id, $expiration, 'logged_in', $session ),
				'domain' => 'gmwdev.local',
				'path'   => '/',
				'secure' => true
			],
			[
				'name'   => SECURE_AUTH_COOKIE,
				'value'  => wp_generate_auth_cookie( $user_id, $expiration, 'secure_auth', $session ),
				'domain' => 'gmwdev.local',
				'path'   => '/wp-admin',
				'secure' => true
			],
		],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Created owned Next-button fixture.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $form['title'] === $fixture['title'] && str_starts_with( $form['title'], 'Next button QA ' ), 'Fixture ownership verified' );

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $entries as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	wp_delete_post( $fixture['page'], true );
	WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	unlink( $path );
	echo 'Removed owned Next-button form, page, entries and session.';
	return;
}

$model = $ok( API::get_form_object( $form['id'] ) );
$pages = $ok( $model->get_pages() );
$second = $fixture['breaks'][0];
$third = $fixture['breaks'][1];
$assert( $logic( 1 ) === $pages[0]['next_button_logic'], 'First Page Break controls the preceding first-page Next button' );
$assert( $logic( 3, 'block', 'hide' ) === $pages[ $second ]['next_button_logic'], 'Second Page Break controls the preceding second-page Next button' );
$assert( Conditions::defaults() === $pages[ $third ]['next_button_logic'], 'The final page has no Next group copied from its opening boundary' );
$assert( 'Continue first' === $pages[0]['next_label'] && 'Continue second' === $pages[ $second ]['next_label'], 'Next text and rules map to the same preceding button' );
$assert( ! $form['definition']['fields'][ $second ]['conditional_logic']['enabled'], 'Navigation rules do not enable page-skipping rules' );
$bad = $form['definition']['settings']['pagination'];
$bad['next_button_logic'] = $logic( 3 );
$assert( is_wp_error( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => $bad ] ], $form['version'] ) ), 'Obsolete first-page navigation setting is no longer accepted' );
$assert( is_wp_error( API::update_field( $form['id'], $second, [ 'settings' => [ 'next_button_logic' => $logic( 3 ) ] ], $form['version'] ) ), 'A boundary Next rule cannot depend on fields after that boundary' );
$assert( is_wp_error( API::update_field( $form['id'], $third, [ 'settings' => [ 'next_button_logic' => $logic( 5 ) ] ], $form['version'] ) ), 'Later buttons cannot depend on a future page' );
$bad = $logic( 1 );
$bad['rules'][0]['operator'] = 'greater';
$assert( is_wp_error( API::update_field( $form['id'], $second, [ 'settings' => [ 'next_button_logic' => $bad ] ], $form['version'] ) ), 'Unsupported typed comparisons are rejected' );
$assert( is_wp_error( API::update_field( $form['id'], $second, [ 'settings' => [ 'next_button_logic' => [ 'enabled' => true ] ] ], $form['version'] ) ), 'Malformed rule groups are rejected' );
$assert( is_wp_error( API::update_form_settings( $form['id'], [ 'settings' => [ 'pagination' => $form['definition']['settings']['pagination'] ] ], $form['version'] - 1 ) ), 'Version checks remain enforced' );
$assert( $form === $ok( API::get_form( $form['id'] ) ), 'Rejected commands preserve the complete saved form' );
$html = $ok( Loader::renderer()->preview( $form['id'] ) );
\LogicalForms\Frontend\Renderer::localize_conditions();
$script = wp_scripts()->get_data( 'logical-forms-frontend', 'data' );
$assert( str_contains( $html, ' data-conditions' ) && ! str_contains( $html, 'data-page-next-logic=' ) && str_contains( $script, 'logicalFormsConditions' ), 'Navigation-only rules use localized data without JSON attributes' );
$fields = $ok( $model->get_fields() );
$private = $ok( Loader::fields()->create( 1, [
	'type'     => 'text',
	'settings' => [ 'visibility' => 'internal' ]
] ) );
$safe = Conditions::public_group( $logic( 1, 'private-operand' ), [ 1 => $private ] );
$assert( ! str_contains( wp_json_encode( $safe ), 'private-operand' ), 'Internal operands are not exported with navigation groups' );
$assert( is_wp_error( API::create_entry( $form['id'], [
	1 => 'no',
	3 => 'block'
], $form['version'] ) ), 'Final PHP Required validation remains authoritative' );
$entry = $ok( API::create_entry( $form['id'], [
	1 => 'no',
	2 => 'A',
	3 => 'block',
	4 => 'B',
	5 => 'C'
], $form['version'] ) );
$assert( 'block' === $entry['field_values'][3], 'Navigation-only groups do not change Entry API acceptance or stored values' );
$ok( API::delete_entry( $entry['id'], $entry['version'] ) );
file_put_contents( $directory . 'php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' Next-button checks passed.';
