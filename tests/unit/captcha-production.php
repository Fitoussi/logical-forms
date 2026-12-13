<?php
/**
 * Isolated production guard without changing the local site's environment.
 *
 * @package LogicalForms\Tests
 */

define( 'ABSPATH', dirname( __DIR__, 5 ) . '/' );
require ABSPATH . 'wp-includes/class-wp-error.php';

/**
 * No WordPress notification listeners exist in this isolated process.
 *
 * @param mixed ...$args Unused hook arguments.
 *
 * @return void
 */
function do_action( ...$args ): void {
}

/**
 * Supply a production-only test environment.
 *
 * @return string Production.
 */
function wp_get_environment_type(): string {
	return 'production';
}

/**
 * Supply explicit official test credentials to the isolated service.
 *
 * @param string $name Unused option name.
 * @param mixed $default Unused fallback.
 *
 * @return array Official dummy settings.
 */
function get_option( $name, $default = false ): array {
	return [
		'provider'   => 'turnstile',
		'site_key'   => '1x00000000000000000000AA',
		'secret_key' => '1x0000000000000000000000000000000AA',
		'theme'      => 'auto',
	];
}

/**
 * Preserve untranslated test messages.
 *
 * @param string $text Message.
 * @param string $domain Unused domain.
 *
 * @return string Message.
 */
function __( $text, $domain ): string {
	return $text;
}

/**
 * Use the default provider map in this isolated environment.
 *
 * @param string $hook Unused hook.
 * @param mixed $value Default value.
 *
 * @return mixed Unchanged value.
 */
function apply_filters( $hook, $value ) {
	return $value;
}

/**
 * Reject any attempt to contact a provider after the production guard.
 *
 * @param mixed ...$args Unused arguments.
 *
 * @throws RuntimeException For unexpected network use.
 *
 * @return never
 */
function wp_remote_post( ...$args ): never {
	throw new RuntimeException( 'Production dummy keys must fail before HTTP.' );
}

$root = dirname( __DIR__, 2 );
require $root . '/src/Captcha/Provider.php';
require $root . '/src/Captcha/Turnstile.php';
require $root . '/src/Captcha/Settings.php';
$provider = new LogicalForms\Captcha\Turnstile();
$result = $provider->verify( 'XXXX.DUMMY.TOKEN.XXXX', [
	'action'   => 'test',
	'identity' => 'test',
] );

if ( ! $result instanceof WP_Error || ! LogicalForms\Captcha\Settings::provider() instanceof WP_Error ) {
	throw new RuntimeException( 'Production must reject official test credentials.' );
}

echo "2 production CAPTCHA guard checks passed.\n";
