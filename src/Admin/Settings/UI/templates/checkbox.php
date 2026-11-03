<?php
/**
 * Checkbox with an explicit unchecked value and help beneath its label text.
 *
 * @package LogicalForms\Admin\Settings\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="<?php echo esc_attr( $this->css_class( 'settings-field' ) . ' ' . $this->css_class( 'settings-field--checkbox' ) . ( 'toggle' === $control['type'] ? ' ' . $this->css_class( 'settings-field--toggle' ) : '' ) ); ?>">
	<?php
	if ( null !== $control['unchecked_value'] ) {
		?>
		<input type="hidden" name="<?php echo esc_attr( $control['name'] ); ?>" value="<?php echo esc_attr( $control['unchecked_value'] ); ?>"<?php disabled( true === ( $control['attributes']['disabled'] ?? false ) ); ?>>
		<?php
	}
	?>
	<?php if ( '' !== $control['tooltip'] ) { ?>
	<div class="<?php echo esc_attr( $this->css_class( 'settings-label-row' ) . ' ' . $this->css_class( 'settings-label-row--boolean' ) ); ?>">
	<?php } ?>
	<label class="<?php echo esc_attr( $this->css_class( 'config-check' ) ); ?>" for="<?php echo esc_attr( $control['id'] ); ?>">
		<input type="checkbox"<?php $this->attributes( $control['attributes'] ); ?>>
		<span id="<?php echo esc_attr( $control['id'] . '-label' ); ?>"><?php echo esc_html( $control['label'] ); ?></span>
	</label>
	<?php
	if ( '' !== $control['tooltip'] ) {
		require $shared_templates . '/tooltip.php';
		echo '</div>';
	}

	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
