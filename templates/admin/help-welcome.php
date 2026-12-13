<?php
/**
 * Getting-started section and handoff to the existing form chooser.
 *
 * Included by help.php within HelpPage::render().
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared getting-started steps with validated guide links.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>
<section class="logical-forms-welcome" id="logical-forms-help-getting-started" aria-labelledby="logical-forms-welcome-title">
	<div class="logical-forms-welcome-panel">
		<div class="logical-forms-welcome-hero">
			<div class="logical-forms-welcome-intro">
				<p class="logical-forms-welcome-kicker"><?php esc_html_e( 'Getting started', 'logical-forms' ); ?></p>
				<h2 id="logical-forms-welcome-title"><?php esc_html_e( 'Welcome to Logical Forms', 'logical-forms' ); ?></h2>
				<p class="logical-forms-welcome-description"><?php esc_html_e( 'Create a form, test a submission, and add it to your site.', 'logical-forms' ); ?></p>
				<div class="logical-forms-welcome-actions">
					<a class="button button-primary logical-forms-button" href="<?php echo esc_url( NewForm::url() ); ?>">
						<span><?php esc_html_e( 'Create a form', 'logical-forms' ); ?></span>
						<span class="logical-forms-icon logical-forms-icon-arrow-up logical-forms-welcome-arrow" aria-hidden="true"></span>
					</a>
					<a class="logical-forms-welcome-skip" href="<?php echo esc_url( FormsScreen::list_url() ); ?>"><?php esc_html_e( 'Go to Forms', 'logical-forms' ); ?></a>
				</div>
			</div>

			<div class="logical-forms-welcome-example" aria-hidden="true">
				<div class="logical-forms-welcome-paper">
					<div class="logical-forms-welcome-paper-heading">
						<span class="logical-forms-welcome-paper-icon"><span class="logical-forms-icon logical-forms-icon-mail"></span></span>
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
			<?php foreach ( $data['steps'] as $step ) : ?>
				<li>
					<span class="logical-forms-welcome-number" aria-hidden="true"></span>
					<h3><?php echo esc_html( $step['title'] ); ?></h3>
					<p><?php echo esc_html( $step['description'] ); ?></p>
					<?php HelpLinks::render( [ $step['guide'] ] ); ?>
				</li>
			<?php endforeach; ?>
		</ol>
	</div>
</section>
