<?php
/**
 * Fixed PHP editor markup, extension presentation and builder-only truncation.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\API;
use LogicalForms\Loader;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$fixture = json_decode( file_get_contents( LFORMS_PATH . '.cache/choices/fixtures.json' ), true );
$form = API::get_form( $fixture['form_id'] );
$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$choices = [];

for ( $index = 0; $index < 19; ++$index ) {
	$choices[] = [
		'label' => 'Choice ' . $index,
		'value' => (string) $index,
	];
}

$types = [
	'radio',
	'checkboxes',
];

foreach ( $types as $type ) {
	$definition = $form['definition']['fields'][2];
	$definition['type'] = $type;
	$definition['settings']['choices'] = $choices;
	$definition['settings']['defaults'] = [ '18' ];
	$field = Loader::fields()->create( 2, $definition );
	$before = $field->to_array();
	$preview = $field->render( '', [ 'surface' => 'builder_preview' ] );
	$frontend = $field->render( '', [ 'initial' => true ] );
	$assert( 5 === substr_count( $preview, 'type="' . ( 'radio' === $type ? 'radio' : 'checkbox' ) . '"' ) && str_contains( $preview, '+14 more choices' ), $type . ' PHP canvas preview shows five with the remaining count' );
	$assert( 19 === substr_count( $frontend, 'type="' . ( 'radio' === $type ? 'radio' : 'checkbox' ) . '"' ) && ! str_contains( $frontend, 'data-choice-more' ), $type . ' frontend retains every choice without a preview summary' );
	$assert( 1 === preg_match( '/<input[^>]*value="18"[^>]*checked="checked"/', $frontend ), $type . ' defaults beyond the preview limit still render on the frontend' );
	$assert( $before === $field->to_array(), $type . ' preview never changes configured choices or defaults' );
}

$filter = static function ( $html, $field_id, $option ) {
	if ( '2' !== $field_id || 'choices' !== $option['type'] ) {
		throw new RuntimeException( 'Missing presentation filter context.' );
	}

	return str_replace( 'data-choice-manage', 'data-choice-manage data-qa-php="retained"', $html );
};
add_filter( 'logical_forms_choices_editor_html', $filter, 10, 3 );
ob_start();
try {
	$field->render_builder_settings(
		new Controls(
			[
				'prefix'   => LFORMS_PREFIX,
				'instance' => 'choices-modal-qa',
			]
		)
	);
	$html = ob_get_contents();
} finally {
	ob_end_clean();
	remove_filter( 'logical_forms_choices_editor_html', $filter, 10 );
}

$assert( str_contains( $html, 'data-qa-php="retained"' ), 'PHP presentation filter receives field and setting context' );
$assert( str_contains( $html, '19 choices' ) && str_contains( $html, 'Manage choices' ), 'PHP supplies the compact count and manage button before JavaScript runs' );
$assert( 2 === substr_count( $html, '<dialog ' ) && str_contains( $html, 'data-choice-done' ) && str_contains( $html, 'data-choice-preset-close' ), 'PHP supplies both complete fixed dialog shells and their controls' );
$assert( str_contains( $html, 'Label || value' ) && str_contains( $html, 'data-choice-show-values' ), 'PHP supplies bulk help and fixed value/default controls' );
$assert( ! str_contains( $html, 'data-choice-row=' ) && str_contains( $html, 'data-choice-rows' ), 'Only repeatable rows remain for JavaScript to generate' );
wp_mkdir_p( LFORMS_PATH . 'artifacts/choices-modal' );
file_put_contents( LFORMS_PATH . 'artifacts/choices-modal/php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " choices modal PHP checks passed.\n";
