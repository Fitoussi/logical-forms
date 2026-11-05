<?php
/**
 * Verify retired demo code and prepare an owned saved-form browser fixture.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Admin\PluginSettings;
use LogicalForms\Database\Installer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

/**
 * Fingerprint product records without including private values in the report.
 *
 * @return array Row fingerprints keyed by table and primary identity.
 */
function logical_forms_cleanup_snapshot(): array {
	global $wpdb;
	$tables = Installer::tables();
	$profiles = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'lprofiles_' ) . '%' ) );
	$snapshot = [];

	foreach ( array_merge( $tables, $profiles ) as $table ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $table ), ARRAY_A );
		$fingerprints = [];

		foreach ( $rows as $row ) {
			$fingerprints[ (string) ( $row['id'] ?? hash( 'sha256', wp_json_encode( $row ) ) ) ] = hash( 'sha256', wp_json_encode( $row ) );
		}

		ksort( $fingerprints );
		$snapshot[ $table ] = $fingerprints;
	}

	$prefixes = [ 'lforms_', 'logical_forms_', 'logical_profiles_', 'lprofiles_' ];
	$options = [];

	foreach ( $prefixes as $prefix ) {
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( $prefix ) . '%' ), ARRAY_A );

		foreach ( $rows as $row ) {
			$options[ $row['option_name'] ] = hash( 'sha256', $row['option_value'] );
		}
	}

	ksort( $options );
	$snapshot['options'] = $options;
	return $snapshot;
}

$directory = LFORMS_PATH . '.cache/demo-cleanup/';
$path = $directory . 'fixture.json';
$mode = getenv( 'LFORMS_CLEANUP_QA_MODE' );
$checks = [];
$assert = static function ( bool $valid, string $message ) use ( &$checks ): void {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_code() . ': ' . $result->get_error_message() );
	}

	return $result;
};

if ( 'setup' === $mode ) {
	$assert( ! file_exists( $path ), 'No existing fixture is overwritten' );
	wp_mkdir_p( $directory );
	$baseline = logical_forms_cleanup_snapshot();
	file_put_contents( $directory . 'before.json', wp_json_encode( $baseline ) );
	$settings = new PluginSettings();
	$method = new ReflectionMethod( $settings, 'configuration' );
	$config = $method->invoke( $settings );
	$assert( [ 'forms', 'entries', 'settings', 'tools' ] === array_keys( $config['pages'] ), 'Only production pages are registered' );
	$assert( 'forms' === $config['default_page'], 'Forms is the default page' );
	$retired_classes = [
		'LogicalForms\\Admin\\DemoStore',
		'LogicalForms\\Admin\\Builder\\FieldDemo',
		'LogicalForms\\Admin\\Builder\\FieldDemoStore',
		'LogicalForms\\Admin\\Builder\\DragPrototype',
	];

	foreach ( $retired_classes as $class ) {
		$assert( ! class_exists( $class ), 'Retired class is absent: ' . $class );
	}

	$retired_callbacks = [ 'load_drag', 'render_drag', 'load_fields', 'render_fields', 'save_settings', 'load_isolation', 'render_isolation', 'render_overview' ];

	foreach ( $retired_callbacks as $callback ) {
		$assert( ! method_exists( $settings, $callback ), 'Retired callback is absent: ' . $callback );
	}

	$title = 'Demo cleanup QA ' . wp_generate_uuid4();
	$form = $ok( API::create_form( [ 'title' => $title ] ) );
	$fixture = [
		'form_id' => $form['id'],
		'title'   => $title,
	];
	file_put_contents( $path, wp_json_encode( $fixture ) );
	$types = [ 'text', 'email', 'select', 'section', 'rating' ];

	foreach ( $types as $type ) {
		$result = $ok( API::add_field( $form['id'], [ 'type' => $type ], [], $form['version'] ) );
		$form = $result['form'];
	}

	$expiration = time() + HOUR_IN_SECONDS;
	$user_id = get_current_user_id();
	$token = WP_Session_Tokens::get_instance( $user_id )->create( $expiration );
	$fixture['user_id'] = $user_id;
	$fixture['session'] = $token;
	$fixture['url'] = home_url();
	$fixture['cookies'] = [];
	$schemes = [
		'logged_in'   => LOGGED_IN_COOKIE,
		'secure_auth' => SECURE_AUTH_COOKIE,
	];

	foreach ( $schemes as $scheme => $name ) {
		$fixture['cookies'][] = [
			'name'   => $name,
			'value'  => wp_generate_auth_cookie( $user_id, $expiration, $scheme, $token ),
			'url'    => home_url(),
			'secure' => true,
		];
	}

	file_put_contents( $path, wp_json_encode( $fixture ) );
	chmod( $path, 0600 );
	file_put_contents( $directory . 'integration.json', wp_json_encode( [ 'checks' => $checks ], JSON_PRETTY_PRINT ) );
	WP_CLI::success( count( $checks ) . ' route/class checks passed; disposable form #' . $form['id'] . ' prepared.' );
	return;
}

if ( 'cleanup' === $mode ) {
	global $wpdb;
	$fixture = json_decode( file_get_contents( $path ), true );
	$form = $ok( API::get_form( $fixture['form_id'] ) );
	$assert( $fixture['title'] === $form['title'], 'Disposable form identity matches its ledger' );
	$entries = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id = %d', Installer::entries_table(), $form['id'] ) );
	$assert( 0 === (int) $entries, 'No entries were created by browser acceptance' );
	$wpdb->delete( Installer::table(), [ 'id' => $form['id'] ] );

	if ( isset( $fixture['session'] ) ) {
		WP_Session_Tokens::get_instance( $fixture['user_id'] )->destroy( $fixture['session'] );
	}

	$after = logical_forms_cleanup_snapshot();
	$before = json_decode( file_get_contents( $directory . 'before.json' ), true );
	// The owner authorized deleting these two obsolete demo stores, not product settings.
	$retired_options = [ 'lforms_settings_demo', 'lforms_field_api_demo' ];

	foreach ( $retired_options as $option ) {
		unset( $before['options'][ $option ] );
		$assert( false === get_option( $option, false ), 'Retired demo option is absent: ' . $option );
	}

	$assert( $before === $after, 'All original Forms, Entries, indexes, runs, product options and Profiles records are unchanged' );
	file_put_contents( $directory . 'preservation.json', wp_json_encode( [ 'checks' => $checks ], JSON_PRETTY_PRINT ) );
	unlink( $path );
	WP_CLI::success( count( $checks ) . ' preservation checks passed; owned form and session removed.' );
	return;
}

throw new RuntimeException( 'Set LFORMS_CLEANUP_QA_MODE to setup or cleanup.' );
