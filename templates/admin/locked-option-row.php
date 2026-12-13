<?php
/**
 * Display a saved option that requires Pro.
 *
 * Included by Number::render_builder_settings() or action-settings.php within ActionSettings::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var string $editor_class Wrapper presentation class.
 * @var string $trigger_class Trigger class; the partial appends its locked-row class locally.
 * @var string $icon Decorative shared icon class.
 * @var string $label Prepared option label.
 * @var string $preview_key Registered Pro preview dialog key.
 * @var bool $option_saved Whether inactive saved configuration should be indicated.
 *
 * @package LogicalForms
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\UI\Icons;
use LogicalForms\Admin\ProPreview;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$trigger_class .= ' logical-forms-locked-option-row';
echo '<div class="' . esc_attr( $editor_class ) . '">';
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
