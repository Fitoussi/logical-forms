<?php
/**
 * Local blank/starter chooser with explicit card creation actions.
 *
 * Included by NewForm::render() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared starter definitions, submitted title and validation error.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Forms\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$categories = Templates::categories();
?>
<div class="logical-forms-forms logical-forms-new-form">
	<div class="logical-forms-forms-heading"><h1><?php esc_html_e( 'New form', 'logical-forms' ); ?></h1></div>
	<p class="logical-forms-new-form-intro"><?php esc_html_e( 'Start blank or choose a starter. Everything can be edited in the builder.', 'logical-forms' ); ?></p>
	<?php if ( $data['error'] ) : ?>
		<div class="logical-forms-forms-feedback" role="alert"><p><?php echo esc_html( $data['error']->get_error_message() ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( NewForm::url() ); ?>" class="logical-forms-forms-create" data-new-form>
		<?php wp_nonce_field( 'lforms_create_form', 'lforms_create_nonce', false ); ?>
		<div class="logical-forms-new-form-name">
			<label for="logical-forms-new-form-title"><?php esc_html_e( 'Form name', 'logical-forms' ); ?> <span><?php esc_html_e( '(optional)', 'logical-forms' ); ?></span></label>
			<input id="logical-forms-new-form-title" name="title" type="text" maxlength="255" value="<?php echo esc_attr( $data['title'] ); ?>" placeholder="<?php esc_attr_e( 'Untitled form', 'logical-forms' ); ?>" aria-describedby="logical-forms-new-form-name-description">
			<div id="logical-forms-new-form-name-description"><?php esc_html_e( 'Leave blank to use the starter’s name.', 'logical-forms' ); ?></div>
		</div>
		<fieldset class="logical-forms-form-templates">
			<legend><?php esc_html_e( 'Choose a starting point', 'logical-forms' ); ?></legend>
			<div class="logical-forms-template-filters" data-template-filters hidden>
				<div class="logical-forms-template-search">
					<label class="screen-reader-text" for="logical-forms-template-search"><?php esc_html_e( 'Search starters', 'logical-forms' ); ?></label>
					<input id="logical-forms-template-search" type="search" placeholder="<?php esc_attr_e( 'Search starters…', 'logical-forms' ); ?>" data-template-search>
				</div>
				<div class="logical-forms-template-categories" role="group" aria-label="<?php esc_attr_e( 'Starter categories', 'logical-forms' ); ?>">
					<button type="button" data-template-category="all" aria-pressed="true"><?php esc_html_e( 'All', 'logical-forms' ); ?></button>
					<?php foreach ( $categories as $category_id => $category_title ) : ?>
						<button type="button" data-template-category="<?php echo esc_attr( $category_id ); ?>" aria-pressed="false"><?php echo esc_html( $category_title ); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="logical-forms-template-empty" data-template-empty role="status" hidden><?php esc_html_e( 'No matching starters. Try another search or start with Blank form.', 'logical-forms' ); ?></div>
			</div>
			<div class="logical-forms-form-template-grid">
			<?php foreach ( $data['templates'] as $template_id => $template ) : ?>
				<?php
				$labels = [];

				foreach ( $template['definition']['fields'] as $field ) {
					$labels[] = $field['settings']['label'] ?? $field['type'];
				}
				?>
				<article class="logical-forms-form-template" data-template-card="<?php echo esc_attr( $template_id ); ?>" data-category="<?php echo esc_attr( $template['category'] ?? 'business' ); ?>">
					<div class="logical-forms-form-template-content">
						<h2 class="logical-forms-form-template-title" id="logical-forms-template-title-<?php echo esc_attr( $template_id ); ?>"><?php echo esc_html( $template['title'] ); ?></h2>
						<p class="logical-forms-form-template-description"><?php echo esc_html( $template['description'] ); ?></p>
						<p class="logical-forms-form-template-fields"><?php echo esc_html( $labels ? implode( ' · ', $labels ) : __( 'No fields added', 'logical-forms' ) ); ?></p>
					</div>
					<div class="logical-forms-form-template-actions">
						<button type="submit" name="template" value="<?php echo esc_attr( $template_id ); ?>" class="button button-primary logical-forms-button logical-forms-template-create" data-template-create data-creating-label="<?php esc_attr_e( 'Creating…', 'logical-forms' ); ?>" aria-describedby="logical-forms-template-title-<?php echo esc_attr( $template_id ); ?>"><?php echo esc_html( 'blank' === $template_id ? __( 'Create blank form', 'logical-forms' ) : __( 'Use starter', 'logical-forms' ) ); ?></button>
					</div>
				</article>
			<?php endforeach; ?>
			</div>
		</fieldset>
		<div class="logical-forms-new-form-actions">
			<a href="<?php echo esc_url( FormsScreen::list_url() ); ?>"><?php esc_html_e( 'Cancel', 'logical-forms' ); ?></a>
		</div>
	</form>
</div>
