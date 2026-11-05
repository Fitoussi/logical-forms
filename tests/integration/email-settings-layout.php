<?php
/**
 * Read-only Email presentation checks using synthetic saved and failed states.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\PluginSettings;
use LogicalForms\Notifications\Delivery;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$original = get_option( Delivery::OPTION );
$host     = new PluginSettings();
$checks   = 0;
$assert   = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$assert( true === $host->register(), 'Native Settings host provides existing Email controls' );
$states = [
	'background'  => [
		'settings' => [
			'mode'    => 'background',
			'version' => 7,
		],
		'error'    => null,
		'saved'    => false,
		'delayed'  => false,
	],
	'synchronous' => [
		'settings' => [
			'mode'    => 'synchronous',
			'version' => 8,
		],
		'error'    => new WP_Error( 'qa', 'QA <invalid> draft' ),
		'saved'    => false,
		'delayed'  => true,
	],
	'saved'       => [
		'settings' => [
			'mode'    => 'background',
			'version' => 9,
		],
		'error'    => null,
		'saved'    => true,
		'delayed'  => false,
	],
	'unavailable' => [
		'settings' => [],
		'error'    => new WP_Error( 'qa', 'QA unavailable' ),
		'saved'    => false,
		'delayed'  => false,
	],
];

try {
	foreach ( $states as $name => $data ) {
		ob_start();
		$host->render_email_settings( [ 'data' => $data ] );
		$html = ob_get_clean();
		$doc  = new DOMDocument();
		$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
		$xpath = new DOMXPath( $doc );
		$forms = $xpath->query( '//form[@data-email-delivery]' );
		$assert( 1 === $xpath->query( '//h2[@class="lforms-plugin-title"]' )->length, $name . ': visible Email title is retained' );
		$assert( ! str_contains( $html, '<invalid>' ), $name . ': feedback remains escaped' );

		if ( ! $data['settings'] ) {
			$assert( 0 === $forms->length && str_contains( $html, 'QA unavailable' ), 'Unavailable settings retain feedback without a misleading Save form' );
			continue;
		}

		$form    = $forms->item( 0 );
		$heading = $doc->getElementById( 'lforms-email-delivery-title' );
		$assert( 1 === $forms->length && 'post' === $form->getAttribute( 'method' ) && str_contains( $form->getAttribute( 'action' ), 'lforms_tab=email' ), $name . ': one native Email POST action remains' );
		$assert( $heading && 'Delivery' === $heading->textContent && 1 === $xpath->query( '//section[@aria-labelledby="lforms-email-delivery-title"]//form' )->length, $name . ': Delivery section owns its aligned form' );
		$assert( 1 === $xpath->query( '//input[@name="command" and @value="delivery"]' )->length && 1 === $xpath->query( '//input[@name="complete" and @value="1"]' )->length, $name . ': command and completeness fields remain' );
		$nonce = $xpath->query( '//input[@name="nonce"]' )->item( 0 );
		$assert( $nonce && wp_verify_nonce( $nonce->getAttribute( 'value' ), 'lforms_email_delivery' ), $name . ': original nonce contract remains' );
		$version = $xpath->query( '//input[@name="version"]' )->item( 0 );
		$option  = $xpath->query( '//select[@name="mode"]/option[@selected]' )->item( 0 );
		$assert( $version && (string) $data['settings']['version'] === $version->getAttribute( 'value' ) && $option && $data['settings']['mode'] === $option->getAttribute( 'value' ), $name . ': held version and selected draft mode remain' );
		$assert( 1 === $xpath->query( '//div[@class="lforms-save"]/button[@type="submit"]' )->length && $form->getAttribute( 'data-saved' ) === ( $data['saved'] ? 'true' : 'false' ) && $form->getAttribute( 'data-has-error' ) === ( $data['error'] ? 'true' : 'false' ), $name . ': one Save and existing lifecycle flags remain' );
	}
} finally {
	remove_action( 'admin_menu', [ $host, 'register_menus' ] );
}

$assert( $original === get_option( Delivery::OPTION ), 'Rendering never changes the sending preference' );
echo $checks . " Email layout PHP checks passed.\n";
