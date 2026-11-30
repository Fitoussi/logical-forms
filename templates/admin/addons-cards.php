<?php
/**
 * Replaceable official cards with native form fallbacks.
 *
 * @package LogicalForms\Admin
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$show_installation_notice = false;

if ( 'valid' !== $data['license'] && ! empty( $data['has_license_key'] ) ) {
	foreach ( $data['cards'] as $card ) {
		if ( 'missing' === $card['state'] ) {
			$show_installation_notice = true;
			break;
		}
	}
}
?>
	<?php if ( is_wp_error( $data['catalog_error'] ) ) : ?>
		<div class="notice notice-warning inline" role="status"><p><?php echo esc_html( $data['catalog_error']->get_error_message() ); ?></p></div>
	<?php endif; ?>
	<?php if ( $show_installation_notice ) : ?>
		<div id="logical-forms-addons-installation-note" class="logical-forms-addons-installation-notice" role="note">
			<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
			<p><?php esc_html_e( 'An active license is required to install add-ons. See your license status above.', 'logical-forms' ); ?></p>
		</div>
	<?php endif; ?>
	<div class="logical-forms-addons-grid">
		<?php foreach ( $data['cards'] as $slug => $card ) : ?>
			<?php
			$pending  = $data['pending'] ?? null;
			$missing  = 'missing' === $card['state'];
			$resuming = $missing && 'valid' === $data['license'] && is_array( $pending ) && $card['product_id'] === $pending['product_id'];
			?>
			<article id="<?php echo esc_attr( $slug ); ?>" tabindex="-1" class="logical-forms-addon-card" data-state="<?php echo esc_attr( $card['state'] ); ?>" aria-labelledby="<?php echo esc_attr( $slug . '-title' ); ?>">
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
					<?php if ( $missing && ! $resuming ) : ?>
						<a class="button" href="<?php echo esc_url( $card['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'logical-forms' ); ?> <span class="logical-forms-icon logical-forms-icon-external-link" aria-hidden="true"></span><span class="screen-reader-text"><?php /* translators: %s: Add-on name. */ echo esc_html( sprintf( __( ' about %s (opens in a new tab)', 'logical-forms' ), $card['name'] ) ); ?></span></a>
					<?php endif; ?>
					<?php if ( ! $missing || $resuming || 'valid' === $data['license'] || ! empty( $data['has_license_key'] ) ) { ?>
						<?php
						$operation = 'active' === $card['state'] ? 'deactivate' : 'activate';
						$label     = 'active' === $card['state'] ? __( 'Deactivate', 'logical-forms' ) : __( 'Activate', 'logical-forms' );
						$blocked   = is_wp_error( $card['blocked'] );

						if ( $resuming ) {
							$operation = 'complete_install';
							$label     = __( 'Complete installation', 'logical-forms' );
							$blocked   = false;
						} elseif ( 'missing' === $card['state'] ) {
							$operation = 'install';
							$label     = __( 'Install', 'logical-forms' );
							$blocked   = ! $card['can_install'] || 'valid' !== $data['license'];
						}

						/* translators: 1: Install, Activate or Deactivate, 2: Add-on name. */
						$accessible_label = sprintf( __( '%1$s %2$s', 'logical-forms' ), $label, $card['name'] );
						$nonce_action     = 'lforms_addon:' . $operation . ':' . $slug;

						if ( $resuming ) {
							$nonce_action .= ':' . $pending['intent_id'];
						}
						?>
						<form data-logical-forms-addon-form <?php echo $resuming ? 'data-logical-forms-installation-resume' : ''; ?> method="post" action="<?php echo esc_url( \LogicalForms\Admin\AddOnsPage::url() ); ?>">
							<input type="hidden" name="lforms_addon" value="<?php echo esc_attr( $slug ); ?>">
							<input type="hidden" name="lforms_addon_action" value="<?php echo esc_attr( $operation ); ?>">
							<?php if ( $resuming ) : ?>
								<input type="hidden" name="lforms_installation_intent" value="<?php echo esc_attr( $pending['intent_id'] ); ?>">
							<?php endif; ?>
							<?php wp_nonce_field( $nonce_action, 'lforms_addon_nonce' ); ?>
							<button type="submit" class="<?php echo esc_attr( 'active' === $card['state'] ? 'button' : 'button button-primary' ); ?>" aria-label="<?php echo esc_attr( $accessible_label ); ?>" <?php echo $missing && $show_installation_notice ? 'aria-describedby="logical-forms-addons-installation-note"' : ''; ?> <?php disabled( $blocked ); ?>><?php echo esc_html( $label ); ?></button>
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
