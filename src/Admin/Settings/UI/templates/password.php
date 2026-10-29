<?php
/**
 * Complete password field, with optional shared label, help and error partials.
 *
 * @package LogicalForms\Admin\Settings\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="<?php echo esc_attr( $this->css_class( 'settings-field' ) . ' ' . $this->css_class( 'settings-field--password' ) ); ?>">
	<?php require $shared_templates . '/label.php'; ?>
	<input type="password"<?php $this->attributes( $control['attributes'] ); ?>>
	<?php
	require $shared_templates . '/description.php';
	require $shared_templates . '/error.php';
	?>
</div>
