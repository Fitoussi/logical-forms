<?php
/**
 * Compact Forms list, local status navigation and explicit Add New form.
 *
 * Included by Forms Screen::render() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared counts, filter state and command feedback.
 * @var object $table Prepared Forms ListTable instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\NewForm;
use LogicalForms\Admin\HelpPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$state = $data['state'];
?>
<div id="logical-forms-forms-list" class="logical-forms-forms">
	<div class="logical-forms-forms-heading">
		<h1><?php esc_html_e( 'Forms', 'logical-forms' ); ?></h1>
		<a class="button button-primary logical-forms-button" href="<?php echo esc_url( NewForm::url() ); ?>"><?php esc_html_e( '+ Add form', 'logical-forms' ); ?></a>
		<a class="logical-forms-getting-started" href="<?php echo esc_url( HelpPage::url() . '#logical-forms-help-getting-started' ); ?>"><?php esc_html_e( 'Getting started', 'logical-forms' ); ?></a>
	</div>
	<?php if ( $data['feedback'] ) : ?>
	<div class="logical-forms-forms-feedback" role="status">
		<p><?php echo esc_html( $data['feedback']['message'] ); ?></p>
		<?php foreach ( $data['feedback']['failures'] ?? [] as $failure ) : ?>
			<p><?php echo esc_html( '#' . $failure['id'] . ': ' . $failure['message'] ); ?></p>
		<?php endforeach; ?>
	</div>
	<?php endif; ?>
	<div class="logical-forms-forms-toolbar">
		<nav class="logical-forms-forms-views" aria-label="<?php esc_attr_e( 'Form views', 'logical-forms' ); ?>">
			<?php
			$form_view_labels = [
				'all'      => __( 'All', 'logical-forms' ),
				'active'   => __( 'Active', 'logical-forms' ),
				'inactive' => __( 'Inactive', 'logical-forms' ),
				'trash'    => __( 'Trash', 'logical-forms' ),
			];

			foreach ( $form_view_labels as $form_view => $label ) {
				$url_values = [
					'lf_view' => $form_view,
					'lf_page' => 1,
				];
				$url        = FormsScreen::list_url(
					array_replace( $state, $url_values )
				);
				echo '<a href="' . esc_url( $url ) . '"' . ( $form_view === $state['lf_view'] ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span>' . esc_html( (string) $data['counts'][ $form_view ] ) . '</span></a>';
			}
			?>
		</nav>
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="logical-forms-forms-search">
			<input type="hidden" name="page" value="logical-forms-forms"><input type="hidden" name="lf_view" value="<?php echo esc_attr( $state['lf_view'] ); ?>">
			<label class="screen-reader-text" for="logical-forms-form-search"><?php esc_html_e( 'Search forms', 'logical-forms' ); ?></label><input type="search" id="logical-forms-form-search" name="lf_search" value="<?php echo esc_attr( $state['lf_search'] ); ?>" placeholder="<?php esc_attr_e( 'Search forms', 'logical-forms' ); ?>"><button type="submit" class="button logical-forms-button"><?php esc_html_e( 'Search', 'logical-forms' ); ?></button>
		</form>
	</div>
	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="logical-forms-forms-bulk">
		<input type="hidden" name="action" value="lforms_bulk_forms">
		<?php
		wp_nonce_field( 'lforms_forms_bulk', '_wpnonce', false );

		foreach ( $state as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}

		$table->display();
		?>
	</form>
	<?php $table->render_commands(); ?>
</div>
