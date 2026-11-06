<?php
/**
 * Optional native label for a complete type template.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$has_tooltip = '' !== $control['tooltip'] || '' !== $control['tooltip_html'];

if ( $has_tooltip ) {
	echo '<div class="' . esc_attr( $this->css_class( 'settings-label-row' ) ) . '">';
}

if ( 'group' === ( $control['label_mode'] ?? 'control' ) ) {
	echo '<span id="' . esc_attr( $control['id'] . '-label' ) . '" class="' . esc_attr( $this->css_class( 'field-label' ) . ( $control['label_hidden'] ? ' screen-reader-text' : '' ) ) . '">' . esc_html( $control['label'] ) . '</span>';

	if ( $has_tooltip ) {
		require $shared_templates . '/tooltip.php';
		echo '</div>';
	}

	return;
}
?>
<label for="<?php echo esc_attr( $control['id'] ); ?>"<?php echo $control['label_hidden'] ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $control['label'] ); ?></label>
<?php
if ( $has_tooltip ) {
	require $shared_templates . '/tooltip.php';
	echo '</div>';
}
