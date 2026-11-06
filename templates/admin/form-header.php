<?php
/**
 * Minimal selected-form identity, centered navigation and page-owned actions.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Admin\Forms\Embed;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="lforms-form-header" data-form-header>
	<div class="lforms-form-header-identity">
		<a class="lforms-form-header-brand" href="<?php echo esc_url( FormsScreen::list_url() ); ?>" aria-label="<?php esc_attr_e( 'Logical Forms — back to forms', 'logical-forms' ); ?>"><img src="<?php echo esc_url( LFORMS_URL . 'build/images/settings-symbol.svg' ); ?>" width="25" height="25" alt=""><span><?php esc_html_e( 'Logical Forms', 'logical-forms' ); ?></span></a>
		<?php if ( 'build' === $page ) : ?>
			<label class="lforms-form-header-name" for="lforms-builder-name">
				<span class="screen-reader-text"><?php esc_html_e( 'Form name', 'logical-forms' ); ?></span>
				<?php echo Icons::render( 'logical-forms-icon-edit' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons escapes the decorative markup. ?>
				<input id="lforms-builder-name" class="lforms-form-header-title" type="text" maxlength="255" value="<?php echo esc_attr( $form['title'] ); ?>" data-builder-title>
			</label>
		<?php endif; ?>
		<details class="lforms-form-switcher">
			<summary aria-label="<?php esc_attr_e( 'Switch form', 'logical-forms' ); ?>" title="<?php esc_attr_e( 'Switch form', 'logical-forms' ); ?>">
				<?php if ( 'build' !== $page ) : ?>
					<span class="lforms-form-header-title" data-general-title><?php echo esc_html( $form['title'] ); ?></span>
				<?php endif; ?>
				<span class="lforms-form-switcher-arrow" aria-hidden="true"></span>
			</summary>
			<nav class="lforms-form-switcher-menu" aria-label="<?php esc_attr_e( 'Switch form', 'logical-forms' ); ?>">
				<?php foreach ( $choices as $choice_id => $choice_title ) : ?>
					<a href="<?php echo esc_url( FormHeader::switch_url( $choice_id, $page, $section ) ); ?>"<?php echo $choice_id === $form['id'] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $choice_title ); ?></a>
				<?php endforeach; ?>
				<a class="lforms-form-switcher-all" href="<?php echo esc_url( FormsScreen::list_url() ); ?>"><?php esc_html_e( 'All forms', 'logical-forms' ); ?></a>
			</nav>
		</details>
	</div>
	<nav class="lforms-form-header-tabs" aria-label="<?php esc_attr_e( 'Form pages', 'logical-forms' ); ?>">
		<?php foreach ( $pages as $key => $item ) : ?>
			<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $page === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="lforms-form-header-actions">
		<?php call_user_func( $actions ); ?>
		<?php if ( 'build' === $page ) : ?>
			<a class="lforms-form-header-close" href="<?php echo esc_url( FormsScreen::list_url() ); ?>" aria-label="<?php esc_attr_e( 'Close form', 'logical-forms' ); ?>" title="<?php esc_attr_e( 'Back to forms', 'logical-forms' ); ?>">
				<?php echo Icons::render( 'logical-forms-icon-close' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons escapes the decorative markup. ?>
			</a>
		<?php endif; ?>
	</div>
</header>
<?php
if ( 'trash' !== $form['status'] ) {
	echo '<template data-embed-template>';
	Embed::render( $form['id'] );
	echo '</template>';
}
