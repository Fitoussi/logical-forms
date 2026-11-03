<?php
/**
 * Fixed choices interface; repeatable choice and preset rows remain client-owned.
 *
 * @package LogicalForms
 */

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="lforms-choice-summary">
	<span class="lforms-settings-heading"><?php echo esc_html( $option['label'] ?? $strings['title'] ); ?></span>
	<span class="lforms-choice-count" data-choice-count><?php echo esc_html( $count_label ); ?></span>
	<button type="button" class="lforms-choice-button" data-choice-manage><?php echo Icons::render( 'logical-forms-icon-settings' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?><span><?php echo esc_html( $strings['manage'] ); ?></span></button>
</div>
<dialog class="lforms-choice-dialog lforms-choice-editor-dialog" aria-label="<?php echo esc_attr( $strings['title'] ); ?>" data-choice-dialog>
	<header class="lforms-choice-dialog-header">
		<h2><?php echo esc_html( $strings['title'] ); ?></h2>
		<button type="button" class="lforms-choice-button" data-choice-close><?php echo esc_html( $strings['close'] ); ?></button>
	</header>
	<div class="lforms-choice-dialog-body">
		<section class="lforms-choice-panel">
			<label class="lforms-choice-values-toggle"><input type="checkbox" data-choice-show-values> <?php echo esc_html( $strings['values'] ); ?></label>
			<p class="lforms-choice-value-help" hidden><?php echo esc_html( $strings['valueHelp'] ); ?></p>
			<div class="lforms-choice-columns" aria-hidden="true"><span class="lforms-choice-label-heading"><?php echo esc_html( $strings['label'] ); ?></span><span class="lforms-choice-value-heading"><?php echo esc_html( $strings['value'] ); ?></span></div>
			<div class="lforms-choice-rows" data-choice-rows></div>
			<div class="lforms-choice-actions">
				<button type="button" class="lforms-choice-button" data-choice-add><?php echo Icons::render( 'logical-forms-icon-plus' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?><span><?php echo esc_html( $strings['add'] ); ?></span></button>
				<button type="button" class="lforms-choice-button" data-choice-clear-defaults><?php echo Icons::render( 'logical-forms-icon-undo' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?><span><?php echo esc_html( $strings['clear'] ); ?></span></button>
				<button type="button" class="lforms-choice-button lforms-choice-presets-button" data-choice-presets><?php echo Icons::render( 'logical-forms-icon-multiselect' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped shared icon markup. ?><span><?php echo esc_html( $strings['presets'] ); ?></span></button>
			</div>
			<p class="lforms-choice-feedback" role="status" data-choice-feedback></p>
			<details class="lforms-choice-bulk">
				<summary><?php echo esc_html( $strings['bulk'] ); ?></summary>
				<label><?php echo esc_html( $strings['bulkHelp'] ); ?><textarea rows="5" data-choice-bulk></textarea></label>
				<button type="button" class="lforms-choice-button" data-choice-bulk-add><?php echo esc_html( $strings['add'] ); ?></button>
			</details>
		</section>
	</div>
	<footer class="lforms-choice-dialog-footer"><button type="button" class="lforms-choice-button" data-choice-done><?php echo esc_html( $strings['done'] ); ?></button></footer>
</dialog>
<dialog class="lforms-choice-dialog lforms-choice-presets" aria-label="<?php echo esc_attr( $strings['presets'] ); ?>" data-choice-preset-dialog>
	<header class="lforms-choice-dialog-header">
		<h2><?php echo esc_html( $strings['presets'] ); ?></h2>
		<button type="button" class="lforms-choice-button" data-choice-preset-close><?php echo esc_html( $strings['close'] ); ?></button>
	</header>
	<div class="lforms-choice-dialog-body">
		<label><?php echo esc_html( $strings['category'] ); ?><select data-choice-preset></select></label>
		<label><?php echo esc_html( $strings['search'] ); ?><input type="search" data-choice-preset-search></label>
		<div class="lforms-choice-actions">
			<button type="button" class="lforms-choice-button" data-choice-preset-all><?php echo esc_html( $strings['all'] ); ?></button>
			<button type="button" class="lforms-choice-button" data-choice-preset-none><?php echo esc_html( $strings['none'] ); ?></button>
		</div>
		<p class="lforms-choice-feedback" role="status" data-choice-preset-count></p>
		<div class="lforms-choice-preset-list"></div>
		<p data-choice-preset-empty hidden><?php echo esc_html( $strings['empty'] ); ?></p>
		<p class="lforms-choice-feedback" role="status" data-choice-preset-feedback></p>
	</div>
	<footer class="lforms-choice-dialog-footer"><button type="button" class="lforms-choice-button" data-choice-preset-add><?php echo esc_html( $strings['add'] ); ?></button></footer>
</dialog>
