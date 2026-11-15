<?php
/**
 * Display a saved option that requires Pro.
 *
 * @package LogicalForms
 */

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$trigger_class .= ' logical-forms-locked-option-row';

if ( isset( $notice ) ) {
	echo '<details class="' . esc_attr( $editor_class ) . ' logical-forms-locked-action-option">';
	echo '<summary class="' . esc_attr( $trigger_class ) . '">';
} else {
	echo '<div class="' . esc_attr( $editor_class ) . '">';
	echo '<button type="button" class="' . esc_attr( $trigger_class ) . '" data-builder-pro-calculation>';
}
?>
		<?php echo Icons::render( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped icon markup. ?>
		<span>
			<?php echo esc_html( $label ); ?>
			<span class="logical-forms-locked-option-saved" data-locked-option-saved <?php echo $option_saved ? '' : 'hidden'; ?>>· <?php esc_html_e( 'Saved', 'logical-forms' ); ?></span>
		</span>
		<span class="logical-forms-locked-option-pro"><?php esc_html_e( 'Pro', 'logical-forms' ); ?></span>
<?php
if ( isset( $notice ) ) {
	echo '</summary>';
	echo '<div class="logical-forms-notice logical-forms-notice--info"><p>' . esc_html( $notice ) . '</p></div></details>';
} else {
	echo '</button></div>';
}
