<?php
/**
 * Radio clear opt-in and native Rating contracts with owned browser fixtures.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Loader;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/radio-rating/';
wp_mkdir_p( $directory );
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_RADIO_QA' );
$checks = [];
$ok = static function ( $value ) {
	if ( is_wp_error( $value ) ) {
		throw new RuntimeException( $value->get_error_message() );
	}

	return $value;
};
$assert = static function ( $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$snapshot = static function (): array {
	global $wpdb;
	$result = [];

	foreach ( Installer::tables() as $table ) {
		$hashes = [];

		foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ), ARRAY_A ) as $row ) {
			$hashes[] = hash( 'sha256', wp_json_encode( $row ) );
		}

		sort( $hashes );
		$result[ $table ] = $hashes;
	}

	return $result;
};

if ( 'setup' === $mode ) {
	if ( file_exists( $path ) ) {
		throw new RuntimeException( 'Owned Radio/Rating fixture already exists.' );
	}

	file_put_contents( $directory . 'before.json', wp_json_encode( $snapshot() ) );
	$form = $ok( API::create_form( [ 'title' => 'Radio Rating QA ' . wp_generate_uuid4() ] ) );
	$fixture = [
		'form_id' => $form['id'],
		'title'   => $form['title']
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$fields = [
		[ 'type' => 'radio' ],
		[
			'type'     => 'radio',
			'settings' => [ 'show_clear_selection' => true ]
		],
		[
			'type'     => 'radio',
			'settings' => [
				'show_clear_selection' => true,
				'required'             => true
			]
		],
		[ 'type' => 'rating' ],
		[ 'type' => 'image_choices' ],
		[
			'type'     => 'image_choices',
			'settings' => [ 'show_clear_selection' => true ]
		],
		[
			'type'     => 'image_choices',
			'settings' => [
				'show_clear_selection' => true,
				'selection_mode'       => 'multiple'
			]
		],
		[
			'type'     => 'image_choices',
			'settings' => [
				'show_clear_selection' => true,
				'required'             => true
			]
		],
	];

	foreach ( $fields as $field ) {
		$form = $ok( API::add_field( $form['id'], $field, [], $form['version'] ) )['form'];
	}

	$definition = $form['definition'];
	$definition['actions']['items'][2]['enabled'] = false;
	$ok( API::update_form( $form['id'], [ 'definition' => $definition ], $form['version'] ) );
	$fixture['page'] = $ok( wp_insert_post( [
		'post_type'    => 'page',
		'post_status'  => 'publish',
		'post_title'   => $form['title'],
		'post_content' => '[logical_forms id="' . $form['id'] . '"][logical_forms id="' . $form['id'] . '"]',
	], true ) );
	$fixture['url'] = get_permalink( $fixture['page'] );
	$fixture['user_id'] = get_current_user_id();
	$expiration = time() + HOUR_IN_SECONDS;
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
	file_put_contents( $path, wp_json_encode( $fixture ) );
	echo 'Created owned Radio/Rating fixture.';
	return;
}

$fixture = json_decode( file_get_contents( $path ), true );
$form = $ok( API::get_form( $fixture['form_id'] ) );
$assert( $form['title'] === $fixture['title'] && str_starts_with( $form['title'], 'Radio Rating QA ' ), 'Fixture ownership verified' );

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$entries = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE form_id=%d', Installer::entries_table(), $form['id'] ) );

	foreach ( $entries as $id ) {
		$entry = $ok( API::get_entry( (int) $id ) );
		$ok( API::delete_entry( (int) $id, $entry['version'] ) );
	}

	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	wp_delete_post( $fixture['page'], true );
	WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	unlink( $path );
	$after = $snapshot();
	$unchanged = $after === json_decode( file_get_contents( $directory . 'before.json' ), true );
	file_put_contents( $directory . 'preservation.json', wp_json_encode( [
		'unchanged' => $unchanged,
		'counts'    => array_map( 'count', $after )
	], JSON_PRETTY_PRINT ) );
	$assert( $unchanged, 'Existing form/entry/index/action rows are unchanged' );
	echo 'Owned fixture removed; owner table hashes unchanged.';
	return;
}

$model = $ok( API::get_form_object( $form['id'] ) );
$off = $ok( $model->get_field( 1 ) );
$on = $ok( $model->get_field( 2 ) );
$required = $ok( $model->get_field( 3 ) );
$rating = $ok( $model->get_field( 4 ) );
$setting = $off->get_settings_fields()['show_clear_selection'];
$assert( 'checkbox' === $setting['type'] && false === $setting['default'] && 'general' === $setting['group'], 'Radio clear selection is an opt-in General checkbox' );
$assert( ! str_contains( $ok( $off->render( 'first' ) ), 'data-clear-choice' ), 'Optional Radio does not force a clear control by default' );
$assert( str_contains( $ok( $on->render( 'first' ) ), 'data-clear-choice' ), 'Enabled optional Radio renders its clear control' );
$assert( ! str_contains( $ok( $required->render( 'first' ) ), 'data-clear-choice' ), 'Required Radio suppresses clearing even with the preference retained' );
$assert( '' === $ok( $on->process( '' ) )['value'] && 'second' === $ok( $on->process( 'second' ) )['value'], 'Radio keeps its scalar value contract' );
$assert( '4' === $ok( $rating->process( '4' ) )['value'] && 'number' === $ok( $rating->process( '4' ) )['query_values'][0]['kind'], 'Rating retains canonical numeric storage and indexing' );
$assert( is_wp_error( $rating->process( '6' ) ) && is_wp_error( $required->process( '' ) ), 'Rating bounds and Required validation remain enforced' );
$html = $ok( $rating->render( '3' ) );
$assert( 5 === substr_count( $html, 'type="radio"' ) && 1 === substr_count( $html, ' checked' ), 'Rating still renders native labeled radios with one committed value' );
$assert( ! str_contains( $html, 'data-clear-choice' ), 'Rating has no separate Clear selection control' );
$image_off = $ok( $model->get_field( 5 ) );
$image_on = $ok( $model->get_field( 6 ) );
$image_multiple = $ok( $model->get_field( 7 ) );
$image_required = $ok( $model->get_field( 8 ) );
$assert( false === $image_off->get_setting( 'show_clear_selection' ) && 'checkbox' === $image_off->get_settings_fields()['show_clear_selection']['type'], 'Image Choices has the same default-off checkbox' );
$assert( ! str_contains( $ok( $image_off->render( [ 'first' ] ) ), 'data-clear-choice' ), 'Single Image Choices does not force clearing by default' );
$assert( str_contains( $ok( $image_on->render( [ 'first' ] ) ), 'data-clear-choice' ), 'Optional single Image Choices renders opted-in clearing' );
$assert( ! str_contains( $ok( $image_multiple->render( [ 'first' ] ) ), 'data-clear-choice' ), 'Multiple Image Choices does not render the single-selection clear button' );
$assert( ! str_contains( $ok( $image_required->render( [ 'first' ] ) ), 'data-clear-choice' ), 'Required Image Choices suppresses the retained preference' );
$assert( [] === $ok( $image_on->process( [] ) )['value'] && [ 'first' ] === $ok( $image_on->process( [ 'first' ] ) )['value'], 'Image clearing retains the string-list value contract' );
$assert( is_wp_error( API::update_field( $form['id'], 1, [ 'settings' => [ 'show_clear_selection' => 'yes' ] ], $form['version'] ) ), 'The existing settings API rejects a nonboolean clear preference' );
file_put_contents( $directory . 'php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' Radio/Rating PHP checks passed.';
