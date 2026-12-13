<?php
/**
 * Complete date field, with optional shared label, help and error partials.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="<?php echo esc_attr( $this->field_classes( $control, 'date' ) ); ?>"<?php $this->visibility_attributes( $control['visible_when'] ); ?>>
	<?php require $shared_templates . '/label.php'; ?>
	<input type="date"<?php $this->attributes( $control['attributes'] ); ?>>
	<?php
	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
