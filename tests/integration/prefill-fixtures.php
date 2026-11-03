<?php
/**
 * Owned prefill browser fixtures and protected API acceptance on gmwdev.local.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/prefill/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_PREFILL_QA' );
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_code() . ': ' . $value->get_error_message() );
	}

	return $value;
};
$parameter = static function ( string $name, array $settings = [] ): array {
	return $settings + [
		'prefill_source'    => 'parameter',
		'prefill_parameter' => $name,
	];
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Owned prefill fixture already exists.' );
	}

	$fixture = [
		'forms' => [],
		'pages' => [],
		'title' => 'Prefill QA ' . wp_generate_uuid4(),
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$configurations = [
		'paged'    => [
			[
				'type'     => 'text',
				'settings' => $parameter( 'lf_topic', [
					'default'  => 'fallback',
					'required' => true,
					'unique'   => true
				] ),
			],
			[
				'type'     => 'text',
				'settings' => $parameter( 'lf_optional', [ 'default' => 'sticky fallback' ] ),
			],
			[
				'type'     => 'email',
				'settings' => $parameter( 'lf_email', [
					'confirmation' => true,
					'required'     => true
				] ),
			],
			[
				'type'     => 'date',
				'settings' => $parameter( 'lf_date', [
					'input_style' => 'dropdowns',
					'format'      => 'd/m/Y'
				] ),
			],
			[
				'type'     => 'time',
				'settings' => $parameter( 'lf_time', [
					'input_style' => 'separate',
					'format'      => 'g:i A'
				] ),
			],
			[
				'type'     => 'number',
				'settings' => $parameter( 'lf_number', [
					'step'    => '2',
					'default' => '1'
				] ),
			],
			[
				'type'     => 'text',
				'settings' => [ 'required' => true ]
			],
			[
				'type'     => 'hidden',
				'settings' => $parameter( 'lf_hidden', [ 'default' => 'baseline' ] )
			],
		],
		'repeated' => [
			[
				'type'     => 'text',
				'settings' => $parameter( 'lf_repeat' )
			],
			[
				'type'     => 'select',
				'settings' => $parameter( 'lf_choice', [ 'enhanced' => true ] )
			],
			[
				'type'     => 'multiselect',
				'settings' => $parameter( 'lf_multi' )
			],
			[
				'type'     => 'name',
				'settings' => $parameter( 'lf_name' )
			],
			[
				'type'     => 'number',
				'settings' => $parameter( 'lf_reset', [
					'default' => '1',
					'step'    => '2'
				] ),
			],
			[
				'type'     => 'date',
				'settings' => $parameter( 'lf_date', [ 'default' => '2026-10-01' ] ),
			],
			[
				'type'     => 'time',
				'settings' => $parameter( 'lf_time', [ 'default' => '09:00' ] ),
			],
		],
		'user'     => [
			[
				'type'     => 'email',
				'settings' => [ 'prefill_source' => 'current_user' ]
			],
			[
				'type'     => 'name',
				'settings' => [ 'prefill_source' => 'current_user' ]
			],
			[
				'type'     => 'text',
				'settings' => $parameter( 'lf_private', [
					'visibility' => 'internal',
					'default'    => 'private-static'
				] ),
			],
		],
	];

	foreach ( $configurations as $key => $fields ) {
		$form = $ok( API::create_form( [ 'title' => $fixture['title'] . ' ' . $key ] ) );
		$fixture['forms'][ $key ] = $form['id'];
		file_put_contents( $path, wp_json_encode( $fixture ) );
		// Disable owned mail before creating entries or making any browser requests.
		$form = $ok( API::update_form_action( $form['id'], 2, [ 'enabled' => false ], $form['version'] ) );
		$form = $ok( API::get_form( $fixture['forms'][ $key ] ) );

		foreach ( $fields as $field ) {
			$form = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) )['form'];
		}

		if ( 'paged' === $key ) {
			$rows = $form['definition']['layout']['rows'];
			$form = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
				'kind'   => 'row',
				'before' => $rows[2]['id']
			], $form['version'] ) )['form'];
			$form = $ok( API::add_field( $form['id'], [ 'type' => 'page_break' ], [
				'kind'   => 'row',
				'before' => $rows[5]['id']
			], $form['version'] ) )['form'];
			$definition = $form['definition'];
			$definition['fields'][9]['conditional_logic'] = [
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
			$form = $ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
			$fixture['seed_entry'] = $ok( API::create_entry( $form['id'], [
				1 => 'already-used',
				3 => 'fixture@example.test',
				6 => '1',
				7 => 'fixture'
			], $form['version'] ) )['id'];
			file_put_contents( $path, wp_json_encode( $fixture ) );
		}
	}

	$paged = $fixture['forms']['paged'];
	$repeated = $fixture['forms']['repeated'];
	$user = $fixture['forms']['user'];
	$contents = [
		'paged'    => '[logical_forms id="' . $paged . '"]',
		'repeated' => '[logical_forms id="' . $repeated . '" field_values="lf_repeat=first&lf_choice=second&lf_multi%5B%5D=first&lf_multi%5B%5D=third&lf_name%5Bfirst%5D=Ada&lf_name%5Blast%5D=Lovelace&lf_reset=3&lf_date=2028-02-29&lf_time=13%3A30"]' .
			'[logical_forms id="' . $repeated . '" field_values="lf_repeat=second&lf_choice=third&lf_multi%5B%5D=second&lf_name%5Bfirst%5D=Grace&lf_name%5Blast%5D=Hopper&lf_reset=5&lf_date=2029-03-01&lf_time=15%3A45"]',
		'user'     => '[logical_forms id="' . $user . '"]',
	];

	foreach ( $contents as $key => $content ) {
		$page = $ok( wp_insert_post( [
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_title'   => $fixture['title'] . ' ' . $key,
			'post_content' => $content,
		], true ) );
		$fixture['pages'][ $key ] = $page;
		$fixture['urls'][ $key ] = get_permalink( $page );
		file_put_contents( $path, wp_json_encode( $fixture ) );
	}

	$fixture['user_id'] = get_current_user_id();
	$expiration = time() + 2 * HOUR_IN_SECONDS;
	$fixture['session'] = WP_Session_Tokens::get_instance( $fixture['user_id'] )->create( $expiration );
	$fixture['cookies'] = [
		[
			'name'   => LOGGED_IN_COOKIE,
			'value'  => wp_generate_auth_cookie( $fixture['user_id'], $expiration, 'logged_in', $fixture['session'] ),
			'domain' => 'gmwdev.local',
			'path'   => '/',
			'secure' => true,
		],
		[
			'name'   => SECURE_AUTH_COOKIE,
			'value'  => wp_generate_auth_cookie( $fixture['user_id'], $expiration, 'secure_auth', $fixture['session'] ),
			'domain' => 'gmwdev.local',
			'path'   => '/wp-admin',
			'secure' => true,
		],
	];
	$fixture['user_email'] = wp_get_current_user()->user_email;
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Owned prefill fixtures created; notifications disabled.';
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

	foreach ( $fixture['pages'] as $page ) {
		wp_delete_post( $page, true );
	}

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	}

	unlink( $path );
	echo 'Owned prefill forms, entries, pages and session removed.';
	return;
}

$methods = [ 'ajax', 'reload', 'js' ];

if ( in_array( $mode, $methods, true ) ) {
	$form = $ok( API::get_form( $fixture['forms']['paged'] ) );
	$ok( API::update_form_settings( $form['id'], [ 'settings' => [ 'submission_method' => $mode ] ], $form['version'] ) );
	echo 'Fixture navigation mode: ' . $mode;
	return;
}

if ( 'api' === $mode ) {
	$form = $ok( API::get_form( $fixture['forms']['paged'] ) );
	$invalid = API::update_field( $form['id'], 1, [ 'settings' => [ 'prefill_parameter' => 'bad.name' ] ], $form['version'] );
	$stale = API::update_field( $form['id'], 1, [ 'settings' => [ 'prefill_parameter' => 'lf_changed' ] ], $form['version'] - 1 );

	if ( ! is_wp_error( $invalid ) || ! is_wp_error( $stale ) || $form !== $ok( API::get_form( $form['id'] ) ) ) {
		throw new RuntimeException( 'Invalid or stale field writes changed the fixture.' );
	}

	$entry = API::create_entry( $form['id'], [], $form['version'] );

	if ( ! is_wp_error( $entry ) ) {
		throw new RuntimeException( 'Entry API unexpectedly substituted prefill for missing required values.' );
	}

	$rendered = $ok( API::render_form( $form['id'], [ 'lf_topic' => 'PHP embed' ] ) );

	if ( ! str_contains( $rendered, 'value="PHP embed"' ) ) {
		throw new RuntimeException( 'The PHP render facade did not pass initial values.' );
	}

	echo 'Protected API versions, settings validation, explicit entry values and render argument passed.';
	return;
}

if ( 'entries' === $mode ) {
	global $wpdb;
	$entries = [];

	foreach ( $fixture['forms'] as $key => $id ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT field_values FROM %i WHERE form_id=%d ORDER BY id', Installer::entries_table(), $id ), ARRAY_A );
		$entries[ $key ] = array_map( static function ( $row ) {
			return json_decode( $row['field_values'], true );
		}, $rows );
	}

	file_put_contents( $directory . 'entries.json', wp_json_encode( $entries ) );
	echo 'Owned entry values exported for browser assertions.';
}

if ( 'clear_submissions' === $mode ) {
	global $wpdb;
	$id = $fixture['forms']['paged'];
	$entries = $wpdb->get_results( $wpdb->prepare( 'SELECT id,field_values FROM %i WHERE form_id=%d', Installer::entries_table(), $id ), ARRAY_A );

	foreach ( $entries as $row ) {
		$values = json_decode( $row['field_values'], true );

		if ( 'already-used' === ( $values[1] ?? '' ) ) {
			continue;
		}

		$entry = $ok( API::get_entry( (int) $row['id'] ) );
		$ok( API::delete_entry( (int) $row['id'], $entry['version'] ) );
	}

	echo 'Only owned browser submissions cleared; uniqueness seed retained.';
}
