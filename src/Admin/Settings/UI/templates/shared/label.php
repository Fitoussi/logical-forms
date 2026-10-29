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
<label for="<?php echo esc_attr( $control['id'] ); ?>"<?php echo $control['label_hidden'] ? ' class="screen-reader-text"' : ''; ?>><?php echo esc_html( $control['label'] ); ?></label>
