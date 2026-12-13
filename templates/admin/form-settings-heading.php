<?php
/**
 * Shared Form Settings heading with optional back navigation and title actions.
 *
 * @var array $heading Plain text inputs and an optional trusted render callback.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="logical-forms-settings-heading">
	<?php if ( isset( $heading['back'] ) ) { ?>
	<a class="logical-forms-settings-back" href="<?php echo esc_url( $heading['back']['url'] ); ?>"><span aria-hidden="true">←</span> <?php echo esc_html( $heading['back']['label'] ); ?></a>
	<?php } ?>
	<div class="logical-forms-settings-heading-row">
		<h1><?php echo esc_html( $heading['title'] ); ?></h1>
		<?php if ( isset( $heading['actions'] ) ) { ?>
		<div class="logical-forms-settings-heading-actions">
			<?php $heading['actions'](); ?>
		</div>
		<?php } ?>
	</div>
	<p class="logical-forms-general-description"><?php echo esc_html( $heading['description'] ); ?></p>
	<?php HelpLinks::render( $heading['help_links'] ?? [] ); ?>
</div>
