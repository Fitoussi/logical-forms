<?php
/**
 * Shared Form Settings heading; the owning view supplies optional title actions.
 *
 * @var array $heading Plain text inputs and an optional trusted render callback.
 *
 * @package LogicalForms\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="logical-forms-settings-heading">
	<div class="logical-forms-settings-heading-row">
		<h1><?php echo esc_html( $heading['title'] ); ?></h1>
		<?php if ( isset( $heading['actions'] ) ) { ?>
		<div class="logical-forms-settings-heading-actions">
			<?php $heading['actions'](); ?>
		</div>
		<?php } ?>
	</div>
	<p class="logical-forms-general-description"><?php echo esc_html( $heading['description'] ); ?></p>
</div>
