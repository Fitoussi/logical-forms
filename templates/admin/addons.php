<?php
/**
 * Minimal official add-on cards.
 *
 * @package LogicalForms\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$license_url = admin_url( 'admin.php?page=logical-forms-settings&lforms_tab=general#logical-forms-license' );
$messages    = [
	'unconfigured' => __( 'License activation and add-on downloads are not available yet. Installed add-ons remain available.', 'logical-forms' ),
	'unavailable'  => __( 'License management is currently unavailable. Installed add-ons remain available.', 'logical-forms' ),
	'inactive'     => __( 'Enter your Logical Forms license key for add-on downloads, updates and support. Installed add-ons remain available.', 'logical-forms' ),
	'invalid'      => __( 'Your Logical Forms license needs attention. Review it in General Settings. Installed add-ons remain available.', 'logical-forms' ),
	'expired'      => __( 'Your Logical Forms license has expired. Renew it for add-on downloads, updates and support. Installed add-ons remain available.', 'logical-forms' ),
	'valid'        => __( 'Your Logical Forms license is active. You can install and manage add-ons below.', 'logical-forms' ),
];
?>
<section class="logical-forms-addons" aria-labelledby="logical-forms-addons-title">
	<h1 id="logical-forms-addons-title"><?php esc_html_e( 'Add-ons', 'logical-forms' ); ?></h1>
	<p class="logical-forms-addons-intro"><?php esc_html_e( 'Extend your forms with advanced fields and connected workflows.', 'logical-forms' ); ?></p>
	<div id="logical-forms-addons-license" class="logical-forms-addons-license" role="status">
		<p><?php echo esc_html( $messages[ $data['license'] ] ); ?> <a href="<?php echo esc_url( $license_url ); ?>"><?php esc_html_e( 'License settings', 'logical-forms' ); ?></a></p>
	</div>
	<?php if ( is_wp_error( $data['catalog_error'] ) ) : ?>
		<div class="notice notice-warning" role="status"><p><?php echo esc_html( $data['catalog_error']->get_error_message() ); ?></p></div>
	<?php endif; ?>
	<?php if ( is_wp_error( $data['error'] ) ) : ?>
		<div class="notice notice-error" role="alert"><p><?php echo esc_html( wp_strip_all_tags( $data['error']->get_error_message() ) ); ?></p></div>
	<?php endif; ?>
	<div class="logical-forms-addons-grid">
		<?php foreach ( $data['cards'] as $slug => $card ) : ?>
			<article class="logical-forms-addon-card" aria-labelledby="<?php echo esc_attr( $slug . '-title' ); ?>">
				<div class="logical-forms-addon-body">
				<div class="logical-forms-addon-artwork">
					<?php echo \LogicalForms\UI\Icons::render( $card['icon'], 'logical-forms-addon-icon' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared helper escapes classes and produces decorative markup. ?>
				</div>
				<div class="logical-forms-addon-content">
				<h2 id="<?php echo esc_attr( $slug . '-title' ); ?>"><?php echo esc_html( $card['name'] ); ?></h2>
				<?php if ( '' !== $card['version'] ) : ?>
					<p class="logical-forms-addon-version"><?php /* translators: %s: Installed plugin version. */ echo esc_html( sprintf( __( 'Version %s', 'logical-forms' ), $card['version'] ) ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $card['update_available'] ) : ?>
					<p class="logical-forms-addon-version"><?php /* translators: %s: New store version. */ echo esc_html( sprintf( __( 'Update available: %s', 'logical-forms' ), $card['update_available'] ) ); ?></p>
				<?php endif; ?>
				<p class="logical-forms-addon-description"><?php echo esc_html( $card['description'] ); ?></p>
				</div>
				</div>
				<div class="logical-forms-addon-footer">
				<div class="logical-forms-addon-actions">
					<?php if ( 'missing' === $card['state'] && 'valid' !== $data['license'] ) { ?>
							<a class="button" href="<?php echo esc_url( $card['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'logical-forms' ); ?> <span class="logical-forms-icon logical-forms-icon-external-link" aria-hidden="true"></span><span class="screen-reader-text"><?php /* translators: %s: Add-on name. */ echo esc_html( sprintf( __( ' about %s (opens in a new tab)', 'logical-forms' ), $card['name'] ) ); ?></span></a>
					<?php } else { ?>
						<?php
						$operation = 'active' === $card['state'] ? 'deactivate' : 'activate';
						$label     = 'active' === $card['state'] ? __( 'Deactivate', 'logical-forms' ) : __( 'Activate', 'logical-forms' );
						$blocked   = is_wp_error( $card['blocked'] );

						if ( 'missing' === $card['state'] ) {
							$operation = 'install';
							$label     = __( 'Install', 'logical-forms' );
							$blocked   = ! $card['can_install'];
						}

						/* translators: 1: Install, Activate or Deactivate, 2: Add-on name. */
						$accessible_label = sprintf( __( '%1$s %2$s', 'logical-forms' ), $label, $card['name'] );
						?>
						<form method="post" action="<?php echo esc_url( \LogicalForms\Admin\AddOnsPage::url() ); ?>">
							<input type="hidden" name="lforms_addon" value="<?php echo esc_attr( $slug ); ?>">
							<input type="hidden" name="lforms_addon_action" value="<?php echo esc_attr( $operation ); ?>">
							<?php wp_nonce_field( 'lforms_addon:' . $operation . ':' . $slug, 'lforms_addon_nonce' ); ?>
							<button type="submit" class="<?php echo esc_attr( 'active' === $card['state'] ? 'button' : 'button button-primary' ); ?>" aria-label="<?php echo esc_attr( $accessible_label ); ?>" <?php disabled( $blocked ); ?>><?php echo esc_html( $label ); ?></button>
						</form>
					<?php } ?>
				</div>
				<?php if ( is_wp_error( $card['blocked'] ) ) : ?>
					<p class="logical-forms-addon-requirement"><?php echo esc_html( wp_strip_all_tags( $card['blocked']->get_error_message() ) ); ?></p>
				<?php endif; ?>
				</div>
			</article>
		<?php endforeach; ?>
	</div>
</section>
