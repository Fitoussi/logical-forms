<?php
/**
 * Optional native label for a complete type template.
 *
 * Included by Controls::label() or a type template within Controls::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $control Normalized label and tooltip metadata.
 * @var string $shared_templates Fixed shared-partial directory.
 * @var object $this Controls instance providing private label helpers.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$has_tooltip = '' !== $control['tooltip'] || '' !== $control['tooltip_html'];

if ( $has_tooltip ) {
	echo '<div class="' . esc_attr( $this->css_class( 'settings-label-row' ) ) . '">';
}

if ( 'group' === ( $control['label_mode'] ?? 'control' ) ) {
	echo '<span id="' . esc_attr( $control['id'] . '-label' ) . '" class="' . esc_attr( $this->css_class( 'field-label' ) . ( $control['label_hidden'] ? ' screen-reader-text' : '' ) ) . '">';
	$this->label_text( $control );
	echo '</span>';

	if ( $has_tooltip ) {
		require $shared_templates . '/tooltip.php';
		echo '</div>';
	}

	return;
}
?>
<label for="<?php echo esc_attr( $control['id'] ); ?>"<?php echo $control['label_hidden'] ? ' class="screen-reader-text"' : ''; ?>><?php $this->label_text( $control ); ?></label>
<?php
if ( $has_tooltip ) {
	require $shared_templates . '/tooltip.php';
	echo '</div>';
}
