<?php
/**
 * Embed choices for the saved form.
 *
 * @package LogicalForms\Admin\Forms
 */

use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<dialog id="logical-forms-embed-dialog" class="logical-forms-embed-dialog" aria-labelledby="logical-forms-embed-title" data-embed-dialog data-posts-page="<?php echo esc_attr( (string) get_option( 'page_for_posts' ) ); ?>">
	<header class="logical-forms-embed-header">
		<h2 id="logical-forms-embed-title"><?php esc_html_e( 'Embed form', 'logical-forms' ); ?></h2>
		<form method="dialog">
			<button type="submit"><?php esc_html_e( 'Close', 'logical-forms' ); ?></button>
		</form>
	</header>
	<div class="logical-forms-embed-body">
		<p data-embed-unsaved hidden><?php esc_html_e( 'Save your form changes before opening a page editor.', 'logical-forms' ); ?></p>
		<?php
		HelpLinks::render(
			[
				[
					'label' => __( 'Embedding guide', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/embed-a-form/',
				],
			]
		);
		?>
		<?php if ( $can_edit || $can_create ) : ?>
			<div data-embed-page-options>
				<?php if ( $can_edit ) : ?>
					<details data-embed-existing>
						<summary><?php esc_html_e( 'Select an existing page', 'logical-forms' ); ?></summary>
						<p><?php esc_html_e( 'Review and move the form in the editor before saving the page.', 'logical-forms' ); ?></p>
						<form data-embed-search-form role="search">
							<label class="screen-reader-text" for="logical-forms-embed-search"><?php esc_html_e( 'Search pages', 'logical-forms' ); ?></label>
							<div class="logical-forms-embed-controls">
								<input type="search" id="logical-forms-embed-search" placeholder="<?php esc_attr_e( 'Search pages', 'logical-forms' ); ?>">
								<button type="submit"><?php esc_html_e( 'Search', 'logical-forms' ); ?></button>
							</div>
						</form>
						<p class="logical-forms-embed-status" data-embed-page-status role="status"
							data-loading="<?php esc_attr_e( 'Loading pages…', 'logical-forms' ); ?>"
							data-empty="<?php esc_attr_e( 'No editable pages found. Try another search.', 'logical-forms' ); ?>"
							data-error="<?php esc_attr_e( 'Pages could not be loaded. Try searching again.', 'logical-forms' ); ?>"
							data-more="<?php esc_attr_e( 'Search to find more pages.', 'logical-forms' ); ?>"></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-embed-action>
							<input type="hidden" name="lforms_embed_nonce" value="<?php echo esc_attr( $nonce ); ?>">
							<input type="hidden" name="action" value="lforms_embed">
							<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form_id ); ?>">
							<input type="hidden" name="intent" value="existing">
							<label class="screen-reader-text" for="logical-forms-embed-page"><?php esc_html_e( 'Page', 'logical-forms' ); ?></label>
							<div class="logical-forms-embed-controls">
								<select name="page_id" id="logical-forms-embed-page" required disabled>
									<option value=""><?php esc_html_e( 'Choose a page', 'logical-forms' ); ?></option>
								</select>
								<button type="submit" class="button button-primary" disabled><?php esc_html_e( 'Insert form', 'logical-forms' ); ?></button>
							</div>
						</form>
					</details>
				<?php endif; ?>
				<?php if ( $can_create ) : ?>
					<details>
						<summary><?php esc_html_e( 'Create a new page', 'logical-forms' ); ?></summary>
						<p><?php esc_html_e( 'Open a draft with the form already inserted.', 'logical-forms' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-embed-action>
							<input type="hidden" name="lforms_embed_nonce" value="<?php echo esc_attr( $nonce ); ?>">
							<input type="hidden" name="action" value="lforms_embed">
							<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form_id ); ?>">
							<input type="hidden" name="intent" value="new">
							<label class="screen-reader-text" for="logical-forms-embed-title-input"><?php esc_html_e( 'Page title', 'logical-forms' ); ?></label>
							<div class="logical-forms-embed-controls">
								<input type="text" name="title" id="logical-forms-embed-title-input" placeholder="<?php esc_attr_e( 'Page title', 'logical-forms' ); ?>" required>
								<button type="submit" class="button button-primary"><?php esc_html_e( 'Create draft', 'logical-forms' ); ?></button>
							</div>
						</form>
					</details>
				<?php endif; ?>
			</div>
		<?php endif; ?>
		<div class="logical-forms-embed-copy">
			<label for="logical-forms-embed-shortcode"><?php esc_html_e( 'Shortcode', 'logical-forms' ); ?></label>
			<div class="logical-forms-embed-controls">
				<input type="text" id="logical-forms-embed-shortcode" value="<?php echo esc_attr( $shortcode ); ?>" readonly>
				<button type="button" data-embed-copy><?php esc_html_e( 'Copy shortcode', 'logical-forms' ); ?></button>
			</div>
			<p class="logical-forms-embed-status" data-embed-copy-status role="status"
				data-copied="<?php esc_attr_e( 'Shortcode copied.', 'logical-forms' ); ?>"
				data-manual="<?php esc_attr_e( 'Shortcode selected. Use your keyboard or browser menu to copy it.', 'logical-forms' ); ?>"></p>
		</div>
	</div>
</dialog>
