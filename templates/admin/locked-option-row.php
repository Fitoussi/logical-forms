<?php
/**
 * Display a saved option that requires Pro.
 *
 * @package LogicalForms
 */

use LogicalForms\UI\Icons;
use LogicalForms\Admin\ProPreview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$trigger_class .= ' logical-forms-locked-option-row';
echo '<div class="' . esc_attr( $editor_class . ( 'pro-action_conditions' === $preview_key ? ' logical-forms-locked-action-option' : '' ) ) . '">';
echo '<a href="' . esc_url( ProPreview::action()['url'] ) . '" class="' . esc_attr( $trigger_class ) . '" data-logical-forms-modal="' . esc_attr( $preview_key ) . '" aria-haspopup="dialog" aria-controls="logical-forms-modal">';
?>
		<?php echo Icons::render( $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped icon markup. ?>
		<span>
			<?php echo esc_html( $label ); ?>
			<span class="logical-forms-locked-option-saved" data-locked-option-saved <?php echo $option_saved ? '' : 'hidden'; ?>>· <?php esc_html_e( 'Saved', 'logical-forms' ); ?></span>
		</span>
		<span class="logical-forms-locked-option-pro"><?php esc_html_e( 'Pro', 'logical-forms' ); ?></span>
<?php
echo '</a></div>';
