<?php
/**
 * Local blank/starter chooser; selecting a card never creates a form.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Forms\Templates;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$categories = Templates::categories();
$selection  = $data['templates'][ $data['selected'] ]['title'] ?? __( 'Choose a starter', 'logical-forms' );
?>
<div class="lforms-forms lforms-new-form">
	<div class="lforms-forms-heading"><h1><?php esc_html_e( 'New form', 'logical-forms' ); ?></h1></div>
	<p class="lforms-new-form-intro"><?php esc_html_e( 'Start blank or choose a starter. Everything can be edited in the builder.', 'logical-forms' ); ?></p>
	<?php if ( $data['error'] ) : ?>
		<div class="lforms-forms-feedback" role="alert"><p><?php echo esc_html( $data['error']->get_error_message() ); ?></p></div>
	<?php endif; ?>
	<form method="post" action="<?php echo esc_url( NewForm::url() ); ?>" class="lforms-forms-create" data-new-form>
		<?php wp_nonce_field( 'lforms_create_form', 'lforms_create_nonce', false ); ?>
		<div class="lforms-new-form-name">
			<label for="lforms-new-form-title"><?php esc_html_e( 'Form name', 'logical-forms' ); ?> <span><?php esc_html_e( '(optional)', 'logical-forms' ); ?></span></label>
			<input id="lforms-new-form-title" name="title" type="text" maxlength="255" value="<?php echo esc_attr( $data['title'] ); ?>" placeholder="<?php esc_attr_e( 'Untitled form', 'logical-forms' ); ?>" aria-describedby="lforms-new-form-name-description">
			<div id="lforms-new-form-name-description"><?php esc_html_e( 'Leave blank to use the selected starter’s name.', 'logical-forms' ); ?></div>
		</div>
		<fieldset class="lforms-form-templates">
			<legend><?php esc_html_e( 'Choose a starting point', 'logical-forms' ); ?></legend>
			<div class="lforms-template-filters" data-template-filters hidden>
				<div class="lforms-template-search">
					<label class="screen-reader-text" for="lforms-template-search"><?php esc_html_e( 'Search starters', 'logical-forms' ); ?></label>
					<input id="lforms-template-search" type="search" placeholder="<?php esc_attr_e( 'Search starters…', 'logical-forms' ); ?>" data-template-search>
				</div>
				<div class="lforms-template-categories" role="group" aria-label="<?php esc_attr_e( 'Starter categories', 'logical-forms' ); ?>">
					<button type="button" data-template-category="all" aria-pressed="true"><?php esc_html_e( 'All', 'logical-forms' ); ?></button>
					<?php foreach ( $categories as $category_id => $category_title ) : ?>
						<button type="button" data-template-category="<?php echo esc_attr( $category_id ); ?>" aria-pressed="false"><?php echo esc_html( $category_title ); ?></button>
					<?php endforeach; ?>
				</div>
				<div class="lforms-template-empty" data-template-empty role="status" hidden><?php esc_html_e( 'No matching starters. Try another search or start with Blank form.', 'logical-forms' ); ?></div>
			</div>
			<div class="lforms-form-template-grid">
			<?php foreach ( $data['templates'] as $template_id => $template ) : ?>
				<?php
				$labels = [];

				foreach ( $template['definition']['fields'] as $field ) {
					$labels[] = $field['settings']['label'] ?? $field['type'];
				}
				?>
				<label class="lforms-form-template" data-template-card="<?php echo esc_attr( $template_id ); ?>" data-category="<?php echo esc_attr( $template['category'] ?? 'business' ); ?>">
					<input type="radio" name="template" value="<?php echo esc_attr( $template_id ); ?>" data-suggested-name="<?php echo esc_attr( $template['name'] ); ?>" <?php checked( $data['selected'], $template_id ); ?> required>
					<span class="lforms-form-template-content">
						<span class="lforms-form-template-title"><?php echo esc_html( $template['title'] ); ?></span>
						<span class="lforms-form-template-description"><?php echo esc_html( $template['description'] ); ?></span>
						<span class="lforms-form-template-fields"><?php echo esc_html( $labels ? implode( ' · ', $labels ) : __( 'No fields added', 'logical-forms' ) ); ?></span>
					</span>
				</label>
			<?php endforeach; ?>
			</div>
		</fieldset>
		<div class="lforms-new-form-actions">
			<button type="submit" class="button button-primary lforms-button" data-creating-label="<?php esc_attr_e( 'Creating…', 'logical-forms' ); ?>"><?php esc_html_e( 'Create form', 'logical-forms' ); ?></button>
			<a href="<?php echo esc_url( FormsScreen::list_url() ); ?>"><?php esc_html_e( 'Cancel', 'logical-forms' ); ?></a>
			<span class="lforms-template-selection"><?php esc_html_e( 'Selected:', 'logical-forms' ); ?> <span data-template-selection aria-live="polite"><?php echo esc_html( $selection ); ?></span></span>
		</div>
	</form>
</div>
