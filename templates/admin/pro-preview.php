<?php
/**
 * One accessible Pro dialog with feature-specific inert content.
 *
 * @package LogicalForms
 */

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<div class="logical-forms-pro-preview-example" aria-hidden="true">
	<?php echo Icons::render( 'logical-forms-icon-' . $feature['icon'], 'logical-forms-pro-preview-symbol' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Closed static catalog and shared escaped icon. ?>
	<div class="logical-forms-pro-preview-line"></div>
	<strong><?php echo esc_html( $feature['example'][0] ); ?></strong>
	<div class="logical-forms-pro-preview-value"><?php echo esc_html( $feature['example'][1] ); ?></div>
	<div class="logical-forms-pro-preview-line"></div>
	<div class="logical-forms-pro-preview-line logical-forms-pro-preview-line--short"></div>
	<span class="logical-forms-pro-preview-example-action"><?php echo Icons::render( 'logical-forms-icon-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped decorative icon. ?></span>
</div>
