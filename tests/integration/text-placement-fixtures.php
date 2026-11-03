<?php
/**
 * Disposable browser acceptance forms; never edit owner records.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/text-placement/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_PLACEMENT_QA' );
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Fixture already exists.' );
	}

	$fixture = [
		'forms' => [],
		'pages' => [],
		'title' => 'Placement QA ' . wp_generate_uuid4(),
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$positions = [ 'above', 'below' ];

	foreach ( $positions as $position ) {
		$form = $ok( API::create_form( [ 'title' => $fixture['title'] . ' ' . $position ] ) );
		$fixture['forms'][ $position ] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );
		$ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) );
		$form = $ok( API::get_form( $fixture['forms'][ $position ] ) );
		$name = Loader::fields()->create( 2, [ 'type' => 'name' ] )->get_setting( 'inputs' );
		$name[0]['required'] = true;
		$name[0]['description'] = 'First name instructions';
		$address = Loader::fields()->create( 3, [ 'type' => 'address' ] )->get_setting( 'inputs' );
		$address[0]['description'] = 'Street instructions';
		$fields = [
			[
				'text',
				[
					'label'    => 'Topic',
					'help'     => 'Topic instructions',
					'required' => true,
					'unique'   => true,
				],
			],
			[
				'name',
				[
					'inputs' => $name,
					'help'   => 'Name instructions',
				],
			],
			[
				'address',
				[
					'inputs' => $address,
					'help'   => 'Address instructions',
				],
			],
			[
				'time',
				[
					'hour_label'   => 'HH',
					'minute_label' => 'MM',
					'help'         => 'Time instructions',
				],
			],
			[
				'date',
				[
					'input_style' => 'dropdowns',
					'help'        => 'Date instructions',
				],
			],
			[
				'email',
				[
					'confirmation' => true,
					'required'     => true,
					'help'         => 'Email instructions',
				],
			],
			[
				'text',
				[
					'label'    => 'Finish',
					'required' => true,
				],
			],
		];

		foreach ( $fields as $field ) {
			$result = $ok( API::add_field( $form['id'], [
				'type'     => $field[0],
				'settings' => $field[1]
			], [], $form['version'] ) );
			$form = $result['form'];
		}

		$result = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
			'kind'   => 'row',
			'before' => $form['definition']['layout']['rows'][5]['id']
		], $form['version'] ) );
		$form = $result['form'];
		$form = $ok( API::update_form_settings( $form['id'], [
			'settings' => [
				'description_position' => $position,
				'validation_position'  => $position,
				'sub_label_position'   => $position,
			],
		], $form['version'] ) );
		$ok( API::create_entry( $form['id'], [
			1 => 'taken',
			2 => [
				'first'  => 'Seed',
				'middle' => '',
				'last'   => ''
			],
			6 => 'seed@example.test',
			7 => 'seed',
		], $form['version'] ) );
		$page = wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $fixture['title'] . ' ' . $position,
			'post_content' => '[logical_forms id="' . $form['id'] . '"]',
		], true );
		$fixture['pages'][ $position ] = $ok( $page );
		$fixture['urls'][ $position ] = get_permalink( $page );
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	$fixture['user'] = get_current_user_id();
	$expiration = time() + HOUR_IN_SECONDS;
	$fixture['session'] = WP_Session_Tokens::get_instance( $fixture['user'] )->create( $expiration );
	$fixture['cookies'] = [
		[
			'name'     => LOGGED_IN_COOKIE,
			'value'    => wp_generate_auth_cookie( $fixture['user'], $expiration, 'logged_in', $fixture['session'] ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'httpOnly' => true,
			'secure'   => true
		],
		[
			'name'     => SECURE_AUTH_COOKIE,
			'value'    => wp_generate_auth_cookie( $fixture['user'], $expiration, 'secure_auth', $fixture['session'] ),
			'domain'   => 'gmwdev.local',
			'path'     => '/',
			'httpOnly' => true,
			'secure'   => true
		],
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Owned placement fixtures ready; email actions disabled.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );

foreach ( $fixture['forms'] as $id ) {
	$form = $ok( API::get_form( $id ) );

	if ( ! str_starts_with( $form['title'], $fixture['title'] ) ) {
		throw new RuntimeException( 'Fixture ownership mismatch.' );
	}
}

if ( 'cleanup' === $mode ) {
	global $wpdb;

	foreach ( $fixture['forms'] as $id ) {
		$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $id ) );

		foreach ( $entries as $entry_id ) {
			$entry = $ok( API::get_entry( (int) $entry_id ) );
			$ok( API::delete_entry( (int) $entry_id, $entry['version'] ) );
		}

		$wpdb->delete( Installer::table(), [ 'id' => $id ] );
	}

	foreach ( $fixture['pages'] as $id ) {
		wp_delete_post( $id, true );
	}

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( $fixture['user'] )->destroy( $fixture['session'] );
	}

	unlink( $path );
	echo 'Owned placement fixtures and session removed.';
	return;
}

$methods = [ 'ajax', 'reload', 'js' ];

if ( 'api' === $mode ) {
	$id = $fixture['forms']['above'];
	$form = $ok( API::get_form( $id ) );
	$invalid = API::update_form_settings( $id, [ 'settings' => [ 'description_position' => 'sideways' ] ], $form['version'] );
	$stale = API::update_form_settings( $id, [ 'settings' => [ 'description_position' => 'below' ] ], $form['version'] - 1 );

	if ( ! is_wp_error( $invalid ) || ! is_wp_error( $stale ) || $form !== $ok( API::get_form( $id ) ) ) {
		throw new RuntimeException( 'Rejected placement settings changed the fixture.' );
	}

	$definition = $form['definition'];
	$definition['fields'][7]['conditional_logic'] = [
		'enabled'  => true,
		'action'   => 'hide',
		'relation' => 'all',
		'rules'    => [
			[
				'field'    => 1,
				'input'    => '',
				'operator' => 'is',
				'value'    => 'skip',
			],
		],
	];
	$ok( API::update_form( $id, [ 'definition' => $definition ], $form['version'] ) );
	echo 'Invalid/stale settings rejected without writes; owned condition fixture enabled.';
	return;
}

if ( in_array( $mode, $methods, true ) ) {
	foreach ( $fixture['forms'] as $id ) {
		$form = $ok( API::get_form( $id ) );
		$ok( API::update_form_settings( $id, [ 'settings' => [ 'submission_method' => $mode ] ], $form['version'] ) );
	}
}
