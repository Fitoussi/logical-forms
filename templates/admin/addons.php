<?php
/**
 * Suite licensing and official add-on management in one screen.
 *
 * Included by AddOnsPage::render() in its instance scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared license, catalog, feedback and optional handoff state.
 * @var object $this AddOnsPage instance providing its native license renderer.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$feedback_class    = 'notice-success';
$feedback_message  = '';
$show_upload_links = false;

if ( is_wp_error( $data['error'] ) ) {
	$feedback_class    = 'notice-error';
	$feedback_message  = wp_strip_all_tags( $data['error']->get_error_message() );
	$error_data        = $data['error']->get_error_data( 'logical_forms_addon_installation' );
	$show_upload_links = is_array( $error_data ) && ! empty( $error_data['show_upload_links'] );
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
	<div class="notice <?php echo esc_attr( $feedback_class ); ?> inline" data-logical-forms-addons-feedback role="status" aria-live="polite" tabindex="-1" <?php echo '' === $feedback_message ? 'hidden' : ''; ?>>
		<p><?php echo esc_html( $feedback_message ); ?>
			<?php if ( $show_upload_links ) : ?>
				<a href="<?php echo esc_url( 'https://geomywp.com/your-account/' ); ?>"><?php esc_html_e( 'Download the add-on ZIP from your account', 'logical-forms' ); ?></a>
				<a href="<?php echo esc_url( network_admin_url( 'plugin-install.php?tab=upload' ) ); ?>"><?php esc_html_e( 'Upload the ZIP in WordPress', 'logical-forms' ); ?></a>
			<?php endif; ?>
		</p>
	</div>
	<form class="logical-forms-catalog-preference" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="lforms_save_catalog_preference">
		<?php wp_nonce_field( 'lforms_save_catalog_preference' ); ?>
		<input type="hidden" name="lforms_online_catalog" value="<?php echo empty( $data['online_catalog'] ) ? '1' : '0'; ?>">
		<button type="submit" role="switch" aria-checked="<?php echo empty( $data['online_catalog'] ) ? 'false' : 'true'; ?>" aria-describedby="lforms-online-catalog-description">
			<span class="logical-forms-catalog-switch-track" aria-hidden="true"></span>
			<?php esc_html_e( 'Include the online add-on catalog', 'logical-forms' ); ?>
		</button>
		<p class="description" id="lforms-online-catalog-description"><?php esc_html_e( 'Allow this site to contact geomywp.com for the latest add-on listings when you visit this page. You can turn this off here at any time.', 'logical-forms' ); ?></p>
	</form>
	<?php if ( current_user_can( 'install_plugins' ) && wp_is_file_mod_allowed( 'plugins' ) ) : ?>
		<p><a href="<?php echo esc_url( network_admin_url( 'plugin-install.php?tab=upload' ) ); ?>"><?php esc_html_e( 'Upload an add-on ZIP from your account', 'logical-forms' ); ?></a></p>
	<?php endif; ?>
	<div data-logical-forms-addons-cards>
		<?php require LFORMS_PATH . 'templates/admin/addons-cards.php'; ?>
	</div>
</section>
