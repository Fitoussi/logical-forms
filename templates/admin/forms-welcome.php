<?php
/**
 * First-visit guide and handoff to the existing form chooser.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings_url = admin_url( 'admin.php?page=logical-forms-settings' );
?>
<dialog class="logical-forms-forms logical-forms-welcome" aria-labelledby="logical-forms-welcome-title" data-welcome-dialog <?php echo ! empty( $data['welcome'] ) ? 'open' : ''; ?>>
	<a class="logical-forms-welcome-close" href="<?php echo esc_url( FormsScreen::list_url() ); ?>" data-welcome-close aria-label="<?php esc_attr_e( 'Close welcome', 'logical-forms' ); ?>">
		<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( LFORMS_URL . 'assets/icons.svg#close' ); ?>"></use></svg>
	</a>
	<div class="logical-forms-welcome-panel">
		<div class="logical-forms-welcome-hero">
			<div class="logical-forms-welcome-intro">
				<p class="logical-forms-welcome-kicker"><?php esc_html_e( 'Getting started', 'logical-forms' ); ?></p>
				<h2 id="logical-forms-welcome-title"><?php esc_html_e( 'Welcome to Logical Forms', 'logical-forms' ); ?></h2>
				<p class="logical-forms-welcome-description"><?php esc_html_e( 'Create a form, test a submission, and add it to your site.', 'logical-forms' ); ?></p>
				<div class="logical-forms-welcome-actions">
					<a class="button button-primary logical-forms-button" href="<?php echo esc_url( NewForm::url() ); ?>">
						<span><?php esc_html_e( 'Create your first form', 'logical-forms' ); ?></span>
						<svg class="logical-forms-welcome-arrow" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><use href="<?php echo esc_url( LFORMS_URL . 'assets/icons.svg#arrow-up' ); ?>"></use></svg>
					</a>
					<a class="logical-forms-welcome-skip" href="<?php echo esc_url( FormsScreen::list_url() ); ?>" data-welcome-close><?php esc_html_e( 'Go to Forms', 'logical-forms' ); ?></a>
				</div>
			</div>

			<div class="logical-forms-welcome-example" aria-hidden="true">
				<div class="logical-forms-welcome-paper">
					<div class="logical-forms-welcome-paper-heading">
						<span class="logical-forms-welcome-paper-icon"><svg viewBox="0 0 24 24" focusable="false"><use href="<?php echo esc_url( LFORMS_URL . 'assets/icons.svg#mail' ); ?>"></use></svg></span>
						<div><strong><?php esc_html_e( 'Contact us', 'logical-forms' ); ?></strong><span><?php esc_html_e( 'Example form', 'logical-forms' ); ?></span></div>
					</div>
					<div class="logical-forms-welcome-paper-row">
						<div><?php esc_html_e( 'Name', 'logical-forms' ); ?><span class="logical-forms-welcome-paper-input"></span></div>
						<div><?php esc_html_e( 'Email', 'logical-forms' ); ?><span class="logical-forms-welcome-paper-input"></span></div>
					</div>
					<?php esc_html_e( 'Message', 'logical-forms' ); ?>
					<div class="logical-forms-welcome-paper-input logical-forms-welcome-paper-message"></div>
					<span class="logical-forms-welcome-paper-submit"><?php esc_html_e( 'Send message', 'logical-forms' ); ?></span>
				</div>
			</div>
		</div>

		<ol class="logical-forms-welcome-steps" role="list" aria-label="<?php esc_attr_e( 'Steps to your first form', 'logical-forms' ); ?>">
			<li>
				<span class="logical-forms-welcome-number" aria-hidden="true"></span>
				<h3><?php esc_html_e( 'Choose a starting point', 'logical-forms' ); ?></h3>
				<p><?php esc_html_e( 'Use the Contact starter, browse templates, or start with a blank form.', 'logical-forms' ); ?></p>
			</li>
			<li>
				<span class="logical-forms-welcome-number" aria-hidden="true"></span>
				<h3><?php esc_html_e( 'Customize and test it', 'logical-forms' ); ?></h3>
				<p><?php esc_html_e( 'Edit the fields and notification recipient. A test submission in Preview creates a real entry.', 'logical-forms' ); ?></p>
			</li>
			<li>
				<span class="logical-forms-welcome-number" aria-hidden="true"></span>
				<h3><?php esc_html_e( 'Add it to a page', 'logical-forms' ); ?></h3>
				<p><?php esc_html_e( 'Choose a page with Embed or copy the shortcode. View submissions under Entries.', 'logical-forms' ); ?></p>
			</li>
		</ol>
	</div>

	<details class="logical-forms-welcome-optional">
		<summary><?php esc_html_e( 'Optional setup', 'logical-forms' ); ?> <span><?php esc_html_e( 'Email and spam protection', 'logical-forms' ); ?></span></summary>
		<dl>
			<div>
				<dt><a href="<?php echo esc_url( add_query_arg( 'lforms_tab', 'email', $settings_url ) ); ?>"><?php esc_html_e( 'Email settings', 'logical-forms' ); ?></a></dt>
				<dd><?php esc_html_e( 'Choose how notification emails are sent.', 'logical-forms' ); ?></dd>
			</div>
			<div>
				<dt><a href="<?php echo esc_url( add_query_arg( 'lforms_tab', 'captcha', $settings_url ) ); ?>"><?php esc_html_e( 'CAPTCHA settings', 'logical-forms' ); ?></a></dt>
				<dd><?php esc_html_e( 'Configure Turnstile, then add a CAPTCHA field to a form.', 'logical-forms' ); ?></dd>
			</div>
		</dl>
	</details>
</dialog>
