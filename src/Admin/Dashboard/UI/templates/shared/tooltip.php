<?php
/**
 * Native help disclosure, usable without JavaScript and enhanced on hover/focus.
 *
 * @package LogicalForms\Admin\Dashboard\UI
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( '' === $control['tooltip'] && '' === $control['tooltip_html'] ) {
	return;
}
?>
<details class="<?php echo esc_attr( $this->css_class( 'config-tooltip' ) ); ?>" data-settings-tooltip>
	<summary aria-label="<?php echo esc_attr( sprintf( $this->strings['help_for'], $control['label'] ) ); ?>" aria-controls="<?php echo esc_attr( $control['id'] . '-tooltip' ); ?>"><span aria-hidden="true">?</span></summary>
	<div id="<?php echo esc_attr( $control['id'] . '-tooltip' ); ?>" class="<?php echo esc_attr( $this->css_class( 'config-tooltip-text' ) ); ?>"><?php echo '' !== $control['tooltip_html'] ? $control['tooltip_html'] : esc_html( $control['tooltip'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rich help is sanitized with the explicit policy before rendering. ?></div>
</details>
