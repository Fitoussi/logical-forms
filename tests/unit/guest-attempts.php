<?php
/**
 * Exercise cookie-independent attempts, native actor binding and account origins.
 *
 * @package LogicalForms\Tests
 */

if ( 'cli' !== PHP_SAPI || defined( 'WPINC' ) ) {
	exit;
}

require dirname( __DIR__ ) . '/bootstrap.php';
require dirname( __DIR__, 5 ) . '/wp-includes/class-wp-error.php';

// phpcs:disable WordPress.Security.EscapeOutput -- CLI assertions and exceptions have no HTML output context.

define( 'HOUR_IN_SECONDS', 3600 );
$GLOBALS['guest_test_user']         = 0;
$GLOBALS['guest_test_token']        = '';
$GLOBALS['guest_test_home']         = 'https://forms.example.test/subsite/';
$GLOBALS['guest_test_cookie_actor'] = 0;

/**
 * Return untranslated fixture messages.
 *
 * @param string $text Message.
 * @param string $domain Text domain.
 * @return string Message.
 */
function __( string $text, string $domain ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WordPress translation signature.
	return $text;
}

/**
 * Supply the current synthetic native actor.
 *
 * @return int Actor identity.
 */
function get_current_user_id(): int {
	return $GLOBALS['guest_test_user'];
}

/**
 * Resolve the synthetic native login state.
 *
 * @return bool Whether signed in.
 */
function is_user_logged_in(): bool {
	return 0 !== get_current_user_id();
}

/**
 * Read the synthetic native session.
 *
 * @return string Session token.
 */
function wp_get_session_token(): string {
	return $GLOBALS['guest_test_token'];
}

/**
 * Model REST's user reset while a valid native cookie remains present.
 *
 * @param string $cookie Cookie override.
 * @param string $scheme Native cookie scheme.
 * @return int Native cookie actor, or zero.
 */
function wp_validate_auth_cookie( string $cookie, string $scheme ): int { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Native validation signature.
	return $GLOBALS['guest_test_cookie_actor'];
}

/**
 * Scope credentials to one synthetic site.
 *
 * @return int Site identity.
 */
function get_current_blog_id(): int {
	return 7;
}

/**
 * Supply a deterministic test-only secret.
 *
 * @param string $scheme Salt type.
 * @return string Test secret.
 */
function wp_salt( string $scheme ): string {
	return 'guest-test-secret-' . $scheme;
}

/**
 * Leave real HTTP headers outside this standalone test.
 *
 * @return void
 */
function nocache_headers(): void {}

/**
 * Leave issuance observers outside this standalone test.
 *
 * @param mixed ...$arguments Hook values.
 * @return void
 */
function do_action( ...$arguments ): void {}

/**
 * Resolve only the configured target, independent of request Host.
 *
 * @param string $path Requested path.
 * @return string Configured site.
 */
function home_url( string $path ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- WordPress URL signature.
	return $GLOBALS['guest_test_home'];
}

/**
 * Delegate URL parsing without loading WordPress.
 *
 * @param string $url URL.
 * @return array|false Parsed components.
 */
function wp_parse_url( string $url ) {
	return parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- This fixture supplies wp_parse_url itself without loading the runtime.
}

/**
 * Recognize actual WordPress errors.
 *
 * @param mixed $value Result.
 * @return bool Whether an error.
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Keep synthetic header fixtures unchanged.
 *
 * @param mixed $value Fixture header.
 * @return mixed Same value.
 */
function wp_unslash( $value ) {
	return $value;
}

/**
 * Preserve the fixture method for its exact comparison.
 *
 * @param string $value HTTP method.
 * @return string Method.
 */
function sanitize_text_field( string $value ): string {
	return $value;
}

use LogicalForms\Submissions\Browser;
use LogicalForms\Submissions\Origin;

$checks                    = 0;
$check                     = static function ( bool $passed, string $label ) use ( &$checks ): void {
	if ( ! $passed ) {
		throw new RuntimeException( $label );
	}

	++$checks;
};
$form                      = [
	'id'      => 12,
	'version' => 3,
];
$_SERVER['REQUEST_METHOD'] = 'GET';
$check( is_wp_error( Browser::issue( $form ) ), 'Shared GET responses cannot issue a private guest attempt.' );
$_SERVER['REQUEST_METHOD'] = 'POST';
$_COOKIE                   = [];
$first                     = Browser::issue( $form );
$first['complete']         = $first['token'];
$second                    = Browser::issue( $form );
$second['complete']        = $second['token'];
$check( [] === $_COOKIE && is_array( Browser::verify( $first ) ), 'Guests need no cookie.' );
$check( $first['attempt'] !== $second['attempt'] && Browser::key( $first['attempt'] ) !== Browser::key( $second['attempt'] ), 'Separate issuance has separate replay/upload identity.' );
$_COOKIE['lforms_browser'] = str_repeat( 'b', 64 );
$check( is_array( Browser::verify( $first ) ), 'An intervening cookie replacement is irrelevant.' );
unset( $_COOKIE['lforms_browser'] );
$check( is_array( Browser::verify( $first ) ), 'Stripped GET cookies do not invalidate the original attempt.' );

$control_names = [ 'form_id', 'version', 'attempt', 'expires', 'token', 'complete' ];

foreach ( $control_names as $name ) {
	$forged          = $first;
	$forged[ $name ] = 'attempt' === $name ? str_repeat( 'c', 32 ) : '1';
	$check( is_wp_error( Browser::verify( $forged ) ), 'Reject modified ' . $name );
	$forged[ $name ] = [];
	$check( is_wp_error( Browser::verify( $forged ) ), 'Reject nonscalar ' . $name );
}

$expired            = $first;
$expired['expires'] = (string) ( time() - 1 );
$check( is_wp_error( Browser::verify( $expired ) ), 'Reject expired controls.' );
$GLOBALS['guest_test_user']  = 9;
$GLOBALS['guest_test_token'] = 'native-A';
$check( is_wp_error( Browser::verify( $first ) ), 'Guest controls cannot act as a signed-in user.' );
$native             = Browser::issue( $form );
$native['complete'] = $native['token'];
$check( is_array( Browser::verify( $native ) ), 'Native session controls verify.' );
$GLOBALS['guest_test_token'] = 'native-B';
$check( is_wp_error( Browser::verify( $native ) ), 'A different native session cannot use the controls.' );
$GLOBALS['guest_test_token'] = '';
$check( is_wp_error( Browser::issue( $form ) ), 'An authenticated actor never falls back to guest issuance.' );
$GLOBALS['guest_test_user']         = 0;
$GLOBALS['guest_test_cookie_actor'] = 9;
$check( is_wp_error( Browser::verify( $first ) ), 'A REST nonce failure cannot turn a valid native account cookie into a guest actor.' );
$GLOBALS['guest_test_cookie_actor'] = 0;

$cases = [
	[ 'https://forms.example.test', null, true ],
	[ 'https://forms.example.test:443', 'https://forms.example.test/form?x=1', true ],
	[ null, 'https://forms.example.test/form', true ],
	[ 'https://attacker.test', 'https://forms.example.test/form', false ],
	[ 'https://forms.example.test', 'https://attacker.test/form', false ],
	[ 'https://forms.example.test.attacker.test', null, false ],
	[ 'https://sibling.forms.example.test', null, false ],
	[ 'http://forms.example.test', null, false ],
	[ 'https://forms.example.test:444', null, false ],
	[ 'https://forms.example.test/path', null, false ],
	[ 'https://forms.example.test@attacker.test', null, false ],
	[ 'null', null, false ],
	[ '', 'https://forms.example.test/form', false ],
	[ [], null, false ],
	[ null, null, false ],
];

foreach ( $cases as $index => $case ) {
	unset( $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_REFERER'] );

	if ( null !== $case[0] ) {
		$_SERVER['HTTP_ORIGIN'] = $case[0];
	}

	if ( null !== $case[1] ) {
		$_SERVER['HTTP_REFERER'] = $case[1];
	}

	$_SERVER['HTTP_HOST']      = 'attacker.test';
	$_POST['_wp_http_referer'] = 'https://forms.example.test/form';
	$check( ( true === Origin::verify() ) === $case[2], 'Origin policy case ' . $index );
}

$_SERVER['HTTP_ORIGIN']    = 'https://forms.example.test';
$_SERVER['REQUEST_METHOD'] = 'GET';
$check( is_wp_error( Origin::verify() ), 'GET cannot trigger account effects.' );
echo $checks . " guest attempt/origin checks passed.\n";
