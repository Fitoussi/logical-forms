<?php
/**
 * Complete multiline field with optional shared label, help and error partials.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="<?php echo esc_attr( $this->field_classes( $control, 'textarea' ) ); ?>"<?php $this->visibility_attributes( $control['visible_when'] ); ?>>
	<?php require $shared_templates . '/label.php'; ?>
	<textarea<?php $this->attributes( $control['attributes'] ); ?>><?php echo esc_textarea( $control['value'] ); ?></textarea>
	<?php
	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
