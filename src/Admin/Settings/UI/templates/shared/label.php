<?php
/**
 * Optional native label for a complete type template.
 *
 * @package LogicalForms\Admin\Settings\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<?php if ( '' !== $control['tooltip'] ) { ?>
<div class="<?php echo esc_attr( $this->css_class( 'settings-label-row' ) ); ?>">
<?php } ?>
<label for="<?php echo esc_attr( $control['id'] ); ?>"<?php echo $control['label_hidden'] ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $control['label'] ); ?></label>
<?php
if ( '' !== $control['tooltip'] ) {
	require $shared_templates . '/tooltip.php';
	echo '</div>';
}
