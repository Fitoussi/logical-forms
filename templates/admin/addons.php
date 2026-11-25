<?php
/**
 * Suite licensing and official add-on management in one screen.
 *
 * @package LogicalForms\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<section class="logical-forms-addons" aria-labelledby="logical-forms-addons-title" data-logical-forms-addons>
	<h1 id="logical-forms-addons-title"><?php esc_html_e( 'Add-ons', 'logical-forms' ); ?></h1>
	<p class="logical-forms-addons-intro"><?php esc_html_e( 'Extend your forms with advanced fields and connected workflows.', 'logical-forms' ); ?></p>
	<div id="logical-forms-license" class="logical-forms-addons-license">
		<?php $this->render_license(); ?>
	</div>
	<div class="notice <?php echo is_wp_error( $data['error'] ) ? 'notice-error' : 'notice-success'; ?> inline" data-logical-forms-addons-feedback role="status" aria-live="polite" tabindex="-1" <?php echo is_wp_error( $data['error'] ) ? '' : 'hidden'; ?>><p><?php echo is_wp_error( $data['error'] ) ? esc_html( wp_strip_all_tags( $data['error']->get_error_message() ) ) : ''; ?></p></div>
	<div data-logical-forms-addons-cards>
		<?php require LFORMS_PATH . 'templates/admin/addons-cards.php'; ?>
	</div>
</section>
