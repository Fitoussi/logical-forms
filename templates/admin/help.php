<?php
/**
 * Permanent Help page in the native Logical Forms dashboard.
 *
 * Included by HelpPage::render() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared getting-started steps, setup guides and resource links.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$documentation = [
	'label' => __( 'Browse all documentation', 'logical-forms' ),
	'url'   => 'https://logicalforms.io/docs/',
];
?>
<div class="logical-forms-help">
	<h1><?php esc_html_e( 'Help', 'logical-forms' ); ?></h1>
	<p class="logical-forms-help-description"><?php esc_html_e( 'Get started, find a guide, or get in touch.', 'logical-forms' ); ?></p>
	<?php require LFORMS_PATH . 'templates/admin/help-welcome.php'; ?>
	<section class="logical-forms-help-section" id="logical-forms-help-setup" aria-labelledby="logical-forms-help-setup-title">
		<h2 id="logical-forms-help-setup-title"><?php esc_html_e( 'Set things up', 'logical-forms' ); ?></h2>
		<p class="logical-forms-help-description"><?php esc_html_e( 'Optional setup for your forms and connected services.', 'logical-forms' ); ?></p>
		<div class="logical-forms-help-guides">
			<?php foreach ( $data['guides'] as $guide ) : ?>
				<article class="logical-forms-help-guide">
					<span class="logical-forms-icon <?php echo esc_attr( 'logical-forms-icon-' . $guide['icon'] ); ?>" aria-hidden="true"></span>
					<h3><?php echo esc_html( $guide['title'] ); ?></h3>
					<p><?php echo esc_html( $guide['description'] ); ?></p>
					<?php HelpLinks::render( [ $guide['guide'] ] ); ?>
				</article>
			<?php endforeach; ?>
		</div>
	</section>
	<div class="logical-forms-help-resources">
		<section class="logical-forms-help-section logical-forms-help-panel" id="logical-forms-help-docs" aria-labelledby="logical-forms-help-docs-title">
			<h2 id="logical-forms-help-docs-title"><?php esc_html_e( 'Find an answer', 'logical-forms' ); ?></h2>
			<p class="logical-forms-help-description"><?php esc_html_e( 'Practical guides for everyday form tasks.', 'logical-forms' ); ?></p>
			<ul class="logical-forms-help-list">
				<?php foreach ( $data['resources'] as $resource ) : ?>
					<li><?php HelpLinks::render( [ $resource ] ); ?></li>
				<?php endforeach; ?>
			</ul>
			<?php HelpLinks::render( [ $documentation ] ); ?>
		</section>
		<section class="logical-forms-help-section logical-forms-help-panel" id="logical-forms-help-support" aria-labelledby="logical-forms-help-support-title">
			<h2 id="logical-forms-help-support-title"><?php esc_html_e( 'Need a hand?', 'logical-forms' ); ?></h2>
			<p class="logical-forms-help-description"><?php esc_html_e( 'If a guide does not answer your question, contact us for help with Logical Forms.', 'logical-forms' ); ?></p>
			<div class="logical-forms-help-support-note">
				<strong><?php esc_html_e( 'Help us understand the issue', 'logical-forms' ); ?></strong>
				<p><?php esc_html_e( 'Tell us what you expected, what happened, and the steps to reproduce it. A screenshot can help.', 'logical-forms' ); ?></p>
			</div>
			<a class="button logical-forms-button" href="https://logicalforms.io/support/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contact support', 'logical-forms' ); ?> <span class="logical-forms-icon logical-forms-icon-external-link" aria-hidden="true"></span><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'logical-forms' ); ?></span></a>
			<details>
				<summary><?php esc_html_e( 'What should I include?', 'logical-forms' ); ?></summary>
				<p><?php esc_html_e( 'Include your Logical Forms version, the relevant form or add-on, and any error message. Send credentials only if support specifically requests a secure way to share them.', 'logical-forms' ); ?></p>
			</details>
			<p class="logical-forms-help-version"><?php echo esc_html( LFORMS_PLUGIN_NAME . ' ' . LFORMS_VERSION ); ?></p>
		</section>
	</div>
</div>
