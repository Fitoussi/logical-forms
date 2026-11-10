<?php
/**
 * Read-only rendering checks for grouped Messages controls and invalid drafts.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Settings\MessagesTab;
use LogicalForms\Messages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$original = get_option( Messages::OPTION );
$settings = Messages::settings();
$ui       = new Controls( [ 'prefix' => LFORMS_SLUG ] );
$checks   = 0;
$assert   = static function ( bool $condition, string $label ) use ( &$checks ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label );
	}

	++$checks;
	echo 'PASS ' . $label . "\n";
};
$seen = [];
$expected_groups = [
	'general'     => [ 'Required', 'Formats', 'Input masks' ],
	'limits'      => [ 'Characters', 'Selections', 'Numbers' ],
	'date-time'   => [ 'Date', 'Time' ],
	'file-upload' => [ 'File Upload' ],
];

foreach ( Messages::groups() as $route => $title ) {
	$fields = Messages::group_fields( $route );
	$values = array_intersect_key( $settings['values'], $fields );
	$first  = array_key_first( $fields );
	$values[ $first ] = 'QA <message> & "quoted"';
	$view = [
		'route'  => [ 'tabs' => [ 'messages', $route ] ],
		'values' => $values,
		'errors' => [ $first => 'QA invalid draft' ],
	];
	ob_start();
	MessagesTab::render( $view, $ui );
	$html = ob_get_clean();
	$doc  = new DOMDocument();
	$doc->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NOERROR | LIBXML_NOWARNING );
	$xpath  = new DOMXPath( $doc );
	$inputs = $xpath->query( '//input[starts-with(@name,"settings[")]' );
	$names  = [];
	$intact = true;

	foreach ( $inputs as $input ) {
		$key     = substr( $input->getAttribute( 'name' ), 9, -1 );
		$names[] = $key;
		$intact  = $intact && isset( $fields[ $key ] ) && $input->getAttribute( 'value' ) === $values[ $key ] && $input->getAttribute( 'placeholder' ) === $fields[ $key ]['example'];
	}

	$assert( $names === array_keys( $fields ) && $intact, $route . ': native field order, values and placeholders are retained' );
	$assert( 1 === substr_count( $html, 'class="logical-forms-plugin-title"' ) && str_contains( $html, esc_html( $title ) ), $route . ': visible category title is retained' );
	$assert( ! str_contains( $html, '<form' ), $route . ': product content adds no nested form' );
	$assert( ! str_contains( $html, '<message>' ), $route . ': draft values remain escaped' );
	$invalid = $xpath->query( '//input[@aria-invalid="true"]' )->item( 0 );
	$linked  = false;

	foreach ( explode( ' ', $invalid ? $invalid->getAttribute( 'aria-describedby' ) : '' ) as $id ) {
		$error  = $doc->getElementById( $id );
		$linked = $linked || ( $error && str_contains( $error->textContent, 'QA invalid draft' ) );
	}

	$assert( $linked, $route . ': field-level errors retain their input association' );
	$sections = $xpath->query( '//section[contains(concat(" ",normalize-space(@class)," ")," logical-forms-plugin-section ")]' );
	$grouped  = true;
	$headings = [];

	foreach ( $sections as $section ) {
		$heading = $doc->getElementById( $section->getAttribute( 'aria-labelledby' ) );
		$grouped = $grouped && $heading && 'h3' === $heading->tagName && $section->contains( $heading );
		$headings[] = $heading ? $heading->textContent : '';
	}

	$assert( $grouped && $headings === $expected_groups[ $route ], $route . ': distinct message groups have accessible section headings' );

	if ( 'file-upload' === $route ) {
		$assert( 1 === $xpath->query( '//h3[@class="screen-reader-text"]' )->length, 'File Upload omits its repeated visual caption while retaining the section name' );
	}

	$seen = array_merge( $seen, $names );
}

$assert( count( $seen ) === 28 && count( array_unique( $seen ) ) === 28, 'All 28 messages are rendered exactly once across the four categories' );
$assert( $original === get_option( Messages::OPTION ), 'Rendering never changes the saved Messages option' );
echo $checks . " Messages layout PHP checks passed.\n";
