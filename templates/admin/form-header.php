<?php
/**
 * Minimal selected-form identity, centered navigation and page-owned actions.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\FormsScreen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<header class="lforms-form-header" data-form-header>
	<div class="lforms-form-header-identity">
		<a class="lforms-form-header-brand" href="<?php echo esc_url( FormsScreen::list_url() ); ?>" aria-label="<?php esc_attr_e( 'Logical Forms — back to forms', 'logical-forms' ); ?>"><img src="<?php echo esc_url( LFORMS_URL . 'build/images/settings-symbol.svg' ); ?>" width="25" height="25" alt=""><span><?php esc_html_e( 'Logical Forms', 'logical-forms' ); ?></span></a>
		<?php
		if ( 'build' === $page ) {
			echo '<label class="screen-reader-text" for="lforms-builder-name">' . esc_html__( 'Form name', 'logical-forms' ) . '</label><input id="lforms-builder-name" class="lforms-form-header-title" type="text" maxlength="255" value="' . esc_attr( $form['title'] ) . '" data-builder-title>';
		} else {
			echo '<strong class="lforms-form-header-title" data-general-title title="' . esc_attr( $form['title'] ) . '">' . esc_html( $form['title'] ) . '</strong>';
		}
		?>
	</div>
	<nav class="lforms-form-header-tabs" aria-label="<?php esc_attr_e( 'Form pages', 'logical-forms' ); ?>">
		<?php foreach ( $pages as $key => $item ) : ?>
			<a href="<?php echo esc_url( $item['url'] ); ?>"<?php echo $page === $key ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $item['label'] ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="lforms-form-header-actions">
		<?php call_user_func( $actions ); ?>
		<?php if ( 'build' === $page ) : ?>
			<a class="lforms-form-header-close" href="<?php echo esc_url( FormsScreen::list_url() ); ?>" aria-label="<?php esc_attr_e( 'Close form', 'logical-forms' ); ?>" title="<?php esc_attr_e( 'Back to forms', 'logical-forms' ); ?>"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg></a>
		<?php endif; ?>
	</div>
</header>
