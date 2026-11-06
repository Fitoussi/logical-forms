<?php
/**
 * Optional associated error for a complete type template.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' !== $control['error'] ) {
	?>
	<p class="<?php echo esc_attr( $this->css_class( 'config-help' ) ); ?>" id="<?php echo esc_attr( $control['id'] . '-error' ); ?>" role="alert"><?php echo esc_html( $control['error'] ); ?></p>
	<?php
}
