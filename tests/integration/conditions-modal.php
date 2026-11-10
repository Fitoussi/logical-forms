<?php
/**
 * Fixed PHP conditional controls and their presentation extension contract.
 *
 * @package LogicalForms\Tests
 */

use LogicalForms\Admin\ConditionsEditor;
use LogicalForms\Conditions;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI || 'gmwdev.local' !== wp_parse_url( home_url(), PHP_URL_HOST ) ) {
	exit;
}

$checks = [];
$assert = static function ( $valid, $label ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $label );
	}

	$checks[] = $label;
};
$group = Conditions::defaults();
$group['enabled'] = true;
$group['action'] = 'hide';
$group['relation'] = 'any';
$group['rules'] = [
	[
		'field'    => 1,
		'input'    => '',
		'operator' => 'is',
		'value'    => 'design',
	],
	[
		'field'    => 2,
		'input'    => '',
		'operator' => 'is_not_empty',
		'value'    => '',
	],
];
$original = $group;
$filter = static function ( $html, $field_id, $settings ) use ( $group ) {
	if ( 73 !== $field_id || $settings !== $group ) {
		throw new RuntimeException( 'Incorrect conditional presentation context.' );
	}

	return str_replace( 'data-condition-key="action"', 'data-condition-key="action" data-qa-php="retained"', $html );
};
add_filter( 'logical_forms_conditions_editor_html', $filter, 10, 3 );
ob_start();
try {
	ConditionsEditor::render( 73, $group );
	$html = ob_get_contents();
} finally {
	ob_end_clean();
	remove_filter( 'logical_forms_conditions_editor_html', $filter, 10 );
}

$assert( ! str_contains( $html, '<details' ) && str_contains( $html, 'data-condition-manage' ), 'PHP renders a settings trigger instead of a disclosure' );
$assert( str_contains( $html, 'logical-forms-icon-settings' ) && str_contains( $html, 'Enabled · 2 rules' ), 'PHP renders the shared icon and current rule-count summary' );
$assert( str_contains( $html, '<dialog ' ) && str_contains( $html, 'data-condition-close' ) && str_contains( $html, 'data-condition-done' ), 'PHP supplies the dialog, header and footer controls' );
$checkbox = new WP_HTML_Tag_Processor( $html );
$enabled = false;

while ( $checkbox->next_tag( 'INPUT' ) ) {
	if ( 'enabled' === $checkbox->get_attribute( 'data-condition-key' ) ) {
		$enabled = null !== $checkbox->get_attribute( 'checked' );
		break;
	}
}

$assert( $enabled, 'PHP supplies the enabled checkbox with its initial state' );
$assert( 1 === preg_match( '/value="hide"\s+selected=/', $html ) && 1 === preg_match( '/value="any"\s+selected=/', $html ), 'PHP supplies action/relation selectors with configured selections' );
$assert( str_contains( $html, 'data-qa-php="retained"' ), 'Presentation filter receives the current field ID and native conditional group' );
$assert( str_contains( $html, 'logical-forms-condition-columns' ) && str_contains( $html, 'logical-forms-condition-help' ), 'PHP supplies the fixed column headings and explanation' );
$assert( str_contains( $html, 'data-condition-rows' ) && ! str_contains( $html, 'data-condition-row=' ), 'Only repeatable rules remain for JavaScript rendering' );
$assert( $group === $original, 'Rendering never modifies saved conditional settings' );
wp_mkdir_p( LFORMS_PATH . 'artifacts/conditions-modal' );
file_put_contents( LFORMS_PATH . 'artifacts/conditions-modal/fixed-ui.html', $html );
file_put_contents( LFORMS_PATH . 'artifacts/conditions-modal/php.json', wp_json_encode( $checks, JSON_PRETTY_PRINT ) );
echo count( $checks ) . " conditional modal PHP checks passed.\n";
