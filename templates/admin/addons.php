<?php
/**
 * Suite licensing and official add-on management in one screen.
 *
 * @package LogicalForms\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$feedback_class   = 'notice-success';
$feedback_message = '';

if ( is_wp_error( $data['error'] ) ) {
	$feedback_class   = 'notice-error';
	$feedback_message = wp_strip_all_tags( $data['error']->get_error_message() );
} elseif ( ! empty( $data['notice'] ) ) {
	$feedback_class   = '';
	$feedback_message = $data['notice'];
}

?>
<section class="logical-forms-addons" aria-labelledby="logical-forms-addons-title" data-logical-forms-addons>
	<h1 id="logical-forms-addons-title"><?php esc_html_e( 'Add-ons', 'logical-forms' ); ?></h1>
	<p class="logical-forms-addons-intro"><?php esc_html_e( 'Extend your forms with advanced fields and connected workflows.', 'logical-forms' ); ?></p>
	<?php if ( ! empty( $data['handoff'] ) ) : ?>
		<form data-logical-forms-installation-handoff method="post" action="<?php echo esc_url( $data['handoff']['url'] ); ?>" autocomplete="off">
			<?php foreach ( $data['handoff']['fields'] as $name => $value ) : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endforeach; ?>
			<p><?php esc_html_e( 'Continue to the store to approve this first paid add-on installation.', 'logical-forms' ); ?></p>
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Continue to approval', 'logical-forms' ); ?></button>
		</form>
	<?php endif; ?>
	<div id="logical-forms-license" class="logical-forms-addons-license">
		<?php $this->render_license(); ?>
	</div>
	<div class="notice <?php echo esc_attr( $feedback_class ); ?> inline" data-logical-forms-addons-feedback role="status" aria-live="polite" tabindex="-1" <?php echo '' === $feedback_message ? 'hidden' : ''; ?>><p><?php echo esc_html( $feedback_message ); ?></p></div>
	<div data-logical-forms-addons-cards>
		<?php require LFORMS_PATH . 'templates/admin/addons-cards.php'; ?>
	</div>
</section>
