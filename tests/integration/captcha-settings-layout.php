<?php
/**
 * Read-only CAPTCHA settings markup with configured and missing credentials.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Settings\CaptchaTab;
use LogicalForms\Captcha\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$checks   = 0;
$original = get_option( 'logical_forms_captcha' );
$ui       = new Controls(
	[
		'prefix'   => LFORMS_SLUG,
		'instance' => 'captcha-layout-test',
	]
);
$assert   = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$render   = static function () use ( $ui ): string {
	ob_start();
	CaptchaTab::render( [ 'data' => [] ], $ui );
	return ob_get_clean();
};
$html     = $render();
$settings = Settings::get();
$provider = Settings::provider();

$assert( 2 === substr_count( $html, 'class="logical-forms-plugin-section"' ), 'Two labelled sections are rendered' );
$assert( 1 === substr_count( $html, '<form ' ) && 1 === substr_count( $html, '</form>' ), 'The native credentials form remains complete' );
$assert( str_contains( $html, 'name="_captcha_nonce"' ), 'The existing save nonce is retained' );
$assert( str_contains( $html, 'autocomplete="new-password"' ), 'Secret entry retains its password autocomplete policy' );
$assert( '' === $settings['secret_key'] || ! str_contains( $html, esc_attr( $settings['secret_key'] ) ), 'Saved secret is not disclosed in markup' );

if ( ! is_wp_error( $provider ) ) {
	$assert( strpos( $html, '</form>' ) < strpos( $html, 'data-captcha-test ' ), 'Configured verification remains outside the save form' );
}

$empty_credentials = static function (): array {
	return [];
};
add_filter( 'pre_option_logical_forms_captcha', $empty_credentials );

try {
	$html = $render();
	$assert( str_contains( $html, 'Save both keys to test verification.' ), 'Missing credentials retain setup feedback' );
	$assert( ! str_contains( $html, 'data-captcha-test ' ), 'Missing credentials do not render a verification widget' );
	$assert( 3 === substr_count( $html, '<section ' ) && 3 === substr_count( $html, '</section>' ), 'The missing-credentials branch closes the tab and its two sections' );
	$assert( str_ends_with( $html, '</div></section></div></section>' ), 'The missing-credentials branch closes its layout wrappers' );
} finally {
	remove_filter( 'pre_option_logical_forms_captcha', $empty_credentials );
}

$assert( false === has_filter( 'pre_option_logical_forms_captcha', $empty_credentials ), 'The temporary read filter is removed' );
$assert( $original === get_option( 'logical_forms_captcha' ), 'Rendering leaves saved credentials unchanged' );
echo $checks . " CAPTCHA settings layout checks passed.\n";
