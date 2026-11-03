<?php
/**
 * Verify Messages sidebar routing and section-only native saves.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\DemoStore;
use LogicalForms\Admin\PluginSettings;
use LogicalForms\Admin\Settings\Navigation;
use LogicalForms\Messages;

if ( ! defined( 'WP_CLI' ) || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$path = LFORMS_PATH . '.cache/global-messages/fixture.json';
$fixture = json_decode( file_get_contents( $path ), true );
$original = $fixture['test_values'];
$expected = $original;
$checks = [];
$assert = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}

	$checks[] = $message;
};
$ok = static function ( $result ) {
	if ( is_wp_error( $result ) ) {
		throw new RuntimeException( $result->get_error_message() );
	}

	return $result;
};
$assert( $original === get_option( Messages::OPTION ), 'Subtab tests own the exact recorded temporary settings' );
$host = new PluginSettings( new DemoStore() );
$configuration = ( new ReflectionMethod( $host, 'configuration' ) )->invoke( $host );
$navigation = $ok( Navigation::create( $configuration ) );
$default = $ok( $navigation->resolve( 'settings', [ 'messages' ] ) );
$assert( [ 'messages', 'general' ] === $default['route']['tabs'], 'Messages without a subtab resolves to General' );
$seen = [];
$counts = [
	'general'     => 10,
	'limits'      => 7,
	'date-time'   => 7,
	'file-upload' => 4,
];

try {
	foreach ( $counts as $section => $count ) {
		$route = $ok( $navigation->resolve( 'settings', [ 'messages', $section ] ) )['route'];
		$loaded = $ok( $host->load_messages( $route ) );
		$assert( count( $loaded['values'] ) === $count, $section . ': loads only its native controls' );
		$assert( ! array_intersect_key( $seen, $loaded['values'] ), $section . ': does not overlap another section' );
		$seen += $loaded['values'];
		$key = array_key_first( $loaded['values'] );
		$input = $loaded['values'];
		$input[ $key ] = 'Section test ' . $section;
		$context = $route + [ 'version' => $loaded['version'] ];
		$ok( $host->save_messages( $input, $context ) );
		$expected[ $key ] = $input[ $key ];
		$assert( $expected === Messages::settings()['values'], $section . ': preserves every other message on save' );
		$assert( is_wp_error( $host->save_messages( $loaded['values'], $context ) ), $section . ': stale edit cannot overwrite saved messages' );
		$context['version'] = Messages::settings()['version'];
		unset( $input[ $key ] );
		$assert( is_wp_error( $host->save_messages( $input, $context ) ), $section . ': incomplete controls fail before writing' );
		$input = Messages::settings()['values'];
		$assert( is_wp_error( $host->save_messages( $input, $context ) ), $section . ': foreign-section controls fail before writing' );
	}

	$assert( count( $seen ) === 28 && ! array_diff_key( Messages::settings_fields(), $seen ), 'All 28 messages appear exactly once' );
	$assert( is_wp_error( $navigation->resolve( 'settings', [ 'messages', 'unknown' ] ) ), 'Unknown child routes do not resolve' );
} finally {
	if ( $expected !== Messages::settings()['values'] ) {
		throw new RuntimeException( 'Concurrent Messages edit preserved; test restoration stopped.' );
	}

	$ok( Messages::save( $original, Messages::settings()['version'] ) );
}

file_put_contents( LFORMS_PATH . '.cache/global-messages/group-checks.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " Messages subtab PHP checks passed.\n";
