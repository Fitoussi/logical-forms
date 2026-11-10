<?php
/**
 * Read-only Tools feedback, resource review and native command rendering.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Tools;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$checks = 0;
$assert = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$options = [
	'logical_forms_captcha',
	'lforms_email_delivery',
	'lforms_validation_messages',
];
$before = [];

foreach ( $options as $option ) {
	$before[ $option ] = get_option( $option );
}

$bundle = [ 'qa' => '<original> & "payload"' ];
$item   = [
	'index'    => 2,
	'title'    => 'QA <form> & "title"',
	'count'    => 3,
	'errors'   => [ 'QA <dependency> missing' ],
	'warnings' => [ 'QA <image> not downloaded' ],
	'pages'    => [ '42' => 'https://example.test/qa/?x=<page>' ],
];
$data   = [
	'bundle'  => $bundle,
	'review'  => [ 'forms' => [ $item ] ],
	'error'   => 'QA <error> feedback',
	'created' => [
		[
			'id'    => 123,
			'title' => 'QA <created>',
		],
	],
	'failed'  => [ 0 => [ 'QA <failure>' ] ],
];
ob_start();
Tools::render( [ 'data' => $data ] );
$html = ob_get_clean();
$doc  = new DOMDocument();
$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
$xpath = new DOMXPath( $doc );
$form  = $xpath->query( '//form' )->item( 0 );
$assert( 1 === $xpath->query( '//h2[@class="logical-forms-plugin-title"]' )->length && str_contains( $html, 'Review forms' ), 'Review retains one visible shared title' );
$assert( 1 === $xpath->query( '//section[@aria-labelledby="logical-forms-import-forms-title"]//fieldset' )->length, 'Review keeps its form card in an associated Forms section' );
$assert( 1 === $xpath->query( '//input[@name="form_indexes[]" and @value="2" and @checked]' )->length, 'Original selected bundle index is retained' );
$payload = $xpath->query( '//input[@name="payload"]' )->item( 0 );
$assert( $payload && json_decode( $payload->getAttribute( 'value' ), true ) === $bundle, 'Escaped original bundle survives the review form unchanged' );
$assert( $form && 'post' === $form->getAttribute( 'method' ) && admin_url( 'admin-post.php' ) === $form->getAttribute( 'action' ), 'Review retains the native final import destination' );
$nonce = $xpath->query( '//input[@name="nonce"]' )->item( 0 );
$assert( $nonce && wp_verify_nonce( $nonce->getAttribute( 'value' ), 'lforms_tools' ), 'Review retains the original Tools nonce' );
$assert( 1 === $xpath->query( '//input[@name="action" and @value="lforms_tools"]' )->length && 1 === $xpath->query( '//input[@name="command" and @value="import_forms"]' )->length, 'Native final import command fields remain' );
$assert( 1 === $xpath->query( '//select[@id="logical-forms-page-2-42" and @name="pages[2][42]"]' )->length, 'Destination Page mapping keeps its source index and native selector' );
$assert( str_contains( $doc->textContent, $item['errors'][0] ) && str_contains( $doc->textContent, $item['warnings'][0] ), 'Dependency errors and media warnings remain readable' );
$assert( str_contains( $doc->textContent, 'QA <error> feedback' ) && str_contains( $doc->textContent, 'QA <created>' ) && str_contains( $doc->textContent, 'QA <failure>' ), 'Error, created and partial-failure feedback remain visible' );
$assert( ! str_contains( $html, '<form>' ) && ! str_contains( $html, '<dependency>' ) && ! str_contains( $html, '<image>' ) && ! str_contains( $html, '<original>' ), 'Review payload and feedback remain escaped' );
$assert( 1 === $xpath->query( '//div[@class="logical-forms-save"]/button[@type="submit"]' )->length, 'Review keeps one aligned final import action' );

foreach ( $options as $option ) {
	$assert( $before[ $option ] === get_option( $option ), 'Rendering leaves ' . $option . ' unchanged' );
}

echo $checks . " Tools layout PHP checks passed.\n";
