<?php
/**
 * Optional configured labels, advisory markup and disposable builder acceptance.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Database\Installer;
use LogicalForms\Admin\Forms\Builder\Fields;
use LogicalForms\Admin\Entries\Display;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

umask( 0077 );
$directory = LFORMS_PATH . '.cache/optional-labels/';
wp_mkdir_p( $directory );
$mode = getenv( 'LFORMS_LABEL_QA' );
$checks = [];
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};
$assert = static function ( $valid, $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};

if ( 'cleanup' === $mode ) {
	$fixture = json_decode( file_get_contents( $directory . 'fixture.json' ), true );
	$form = $ok( API::get_form( $fixture['form_id'] ) );
	$assert( $form['title'] === $fixture['title'] && str_starts_with( $form['title'], 'Optional labels QA ' ), 'Owned fixture verified' );
	global $wpdb;
	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	unlink( $directory . 'fixture.json' );
	echo 'Owned optional-label fixture and browser session removed.';
	return;
}

$registry = Loader::fields();
$display = new Display( $registry );
$builder = new Fields( Loader::forms(), $registry );

foreach ( $registry->definitions() as $type => $definition ) {
	$field = $ok( $registry->create( 12, [
		'type'     => $type,
		'settings' => [ 'label' => '' ]
	] ) );
	$assert( '' === $field->get_setting( 'label' ), $type . ' accepts an empty primary label' );
	$assert( $field->get_title() . ' #12' === $field->get_admin_label(), $type . ' has a readable admin fallback without modifying its label' );
	$assert( '#12' === $display->label( $field->to_array(), '#12' ), $type . ' uses the entry caller fallback' );
	$result = $ok( $builder->markup( 1, 12, $field->to_array(), [
		'title'      => 'Label QA',
		'definition' => [ 'fields' => [] ]
	] ) );
	$has_hint = str_contains( $result['options'], 'data-empty-label-hint' );
	$expected = ! $field->is_display_only() && 'hidden' !== $type;
	$assert( $expected === $has_hint, $type . ' receives only applicable input-label guidance' );
}

$text = $ok( $registry->create( 12, [
	'type'     => 'text',
	'settings' => [
		'label'    => '',
		'required' => true
	]
] ) );
$assert( is_wp_error( $text->process( '' ) ), 'Required still validates submitted values independently of the label' );
$assert( is_wp_error( $registry->create( 12, [
	'type'     => 'text',
	'settings' => [ 'label' => [] ]
] ) ), 'Labels still require a string' );
$assert( is_wp_error( $registry->create( 12, [
	'type'     => 'text',
	'settings' => [ 'label' => str_repeat( 'a', 256 ) ]
] ) ), 'Existing label length bounds remain enforced' );
$form = $ok( API::create_form( [ 'title' => 'Optional labels QA ' . wp_generate_uuid4() ] ) );
$keep_fixture = false;

try {
	$added = $ok( API::add_field( $form['id'], [ 'type' => 'text' ], [], $form['version'] ) );
	$form = $added['form'];
	$id = $added['field_id'];
	$updated = $ok( API::update_field( $form['id'], $id, [ 'settings' => [ 'label' => '' ] ], $form['version'] ) );
	$form = $updated['form'];
	$assert( '' === $ok( API::get_field( $form['id'], $id ) )['settings']['label'], 'A cleared label survives versioned Save and reload' );
	$assert( is_wp_error( API::update_field( $form['id'], $id, [ 'settings' => [ 'label' => 'Stale' ] ], $form['version'] - 1 ) ), 'Version checks remain enforced' );
	$entry = $ok( API::create_entry( $form['id'], [ $id => 'Saved value' ], $form['version'] ) );
	$assert( 'Saved value' === $entry['field_values'][ $id ], 'An unlabeled field stores values through the normal Entry API' );
	$ok( API::delete_entry( $entry['id'], $entry['version'] ) );

	if ( 'setup' === $mode ) {
		$user_id = get_current_user_id();
		$expiration = time() + HOUR_IN_SECONDS;
		$session = WP_Session_Tokens::get_instance( $user_id )->create( $expiration );
		$fixture = [
			'form_id'  => $form['id'],
			'field_id' => $id,
			'title'    => $form['title'],
			'user_id'  => $user_id,
			'session'  => $session,
			'cookies'  => [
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
		file_put_contents( $directory . 'fixture.json', wp_json_encode( $fixture ) );
		$keep_fixture = true;
	}
} finally {
	if ( ! $keep_fixture ) {
		global $wpdb;
		$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );
	}
}

file_put_contents( $directory . 'php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . ' optional label checks passed.';
