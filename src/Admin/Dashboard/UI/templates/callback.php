<?php
/**
 * Complete field using shared presentation and a caller-owned control.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$wrapper_class = $this->field_classes( $control, 'callback' );

if ( '' !== $control['wrapper_class'] ) {
	$wrapper_class .= ' ' . $control['wrapper_class'];
}

?>
<div class="<?php echo esc_attr( $wrapper_class ); ?>"
<?php
if ( 'group' === $control['label_mode'] ) {
	echo ' role="group" aria-labelledby="' . esc_attr( $control['id'] . '-label' ) . '"';

	if ( ! empty( $control['attributes']['aria-describedby'] ) ) {
		echo ' aria-describedby="' . esc_attr( $control['attributes']['aria-describedby'] ) . '"';
	}
}

$this->visibility_attributes( $control['visible_when'] );
?>
>
	<?php
	require $shared_templates . '/label.php';
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A trusted server-side callback owns its control HTML and escaping.
	echo $callback_html;
	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
