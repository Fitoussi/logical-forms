<?php
/**
 * Verify native early/late appearance delivery without writing site data.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Forms\Appearance;
use LogicalForms\Frontend\Renderer;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit;
}

$checks = 0;
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	++$checks;
};
Renderer::enqueue_styles();
$values = Appearance::prepare( [ 'accent' => '#123456' ] );
$early = Appearance::enqueue( 2147483001, $values );
$assert( '' === $early, 'Early appearance waits for native stylesheet printing' );
ob_start();
wp_print_styles();
$output = ob_get_clean();
$assert( false !== strpos( $output, 'logical-forms-appearance-2147483001-' ) && false !== strpos( $output, '-inline-css' ), 'Native early appearance uses its own registered handle' );
$assert( false !== strpos( $output, '--logical-forms-accent:#123456;' ), 'Native early output retains the prepared declaration' );
$late = Appearance::enqueue( 2147483002, Appearance::prepare( [ 'accent' => '#654321' ] ) );
$assert( false !== strpos( $late, 'logical-forms-appearance-2147483002-' ) && false !== strpos( $late, '-inline-css' ), 'Late appearance is printed through its own native handle' );
$assert( false !== strpos( $late, '--logical-forms-accent:#654321;' ), 'Late output retains independent declarations' );
$assert( false === strpos( $late, 'logical-forms-frontend-css' ), 'Late printing does not duplicate the base stylesheet' );
$assert( '' === Appearance::enqueue( 2147483001, $values ), 'Repeated form declarations do not duplicate output' );
$changed = Appearance::enqueue( 2147483001, Appearance::prepare( [ 'accent' => '#abcdef' ] ) );
$assert( false !== strpos( $changed, '--logical-forms-accent:#abcdef;' ), 'Changed declarations for the same form still print once' );
$link = '<link rel="stylesheet" href="example.css">';
$assert( $link === Renderer::nojs_style_tag( $link, 'unrelated-style' ), 'No-JavaScript filter leaves unrelated links unchanged' );
$assert( '<noscript>' . $link . '</noscript>' === Renderer::nojs_style_tag( $link, 'logical-forms-frontend-nojs' ), 'Only the pending-form stylesheet is wrapped' );
echo $checks . ' native style delivery checks passed.';
