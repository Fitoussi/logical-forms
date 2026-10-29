<?php
/**
 * Compact Forms list, local status navigation and explicit Add New form.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\FormsScreen;
use LogicalForms\Admin\Entries\Screen as EntriesScreen;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$state = $data['state'];
?>
<div class="lforms-forms">
	<?php if ( $data['feedback'] ) : ?>
	<p class="lforms-forms-feedback" role="status"><?php echo esc_html( $data['feedback'] ); ?></p>
	<?php endif; ?>
	<?php if ( $data['new'] ) : ?>
	<section class="lforms-panel lforms-forms-new" aria-labelledby="lforms-new-heading">
		<h2 id="lforms-new-heading"><?php esc_html_e( 'New form', 'logical-forms' ); ?></h2>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="lforms-forms-create">
			<input type="hidden" name="action" value="lforms_create_form">
			<?php wp_nonce_field( 'lforms_create_form', 'lforms_create_nonce' ); ?>
			<label for="lforms-new-form-title"><?php esc_html_e( 'Form name', 'logical-forms' ); ?></label>
			<input id="lforms-new-form-title" name="title" type="text" required maxlength="255" placeholder="<?php esc_attr_e( 'Untitled form', 'logical-forms' ); ?>">
			<button type="submit" class="button button-primary lforms-button"><?php esc_html_e( 'Create form', 'logical-forms' ); ?></button>
			<a href="<?php echo esc_url( FormsScreen::list_url( $state ) ); ?>"><?php esc_html_e( 'Cancel', 'logical-forms' ); ?></a>
		</form>
	</section>
	<?php endif; ?>
	<div class="lforms-forms-toolbar">
		<nav class="lforms-forms-views" aria-label="<?php esc_attr_e( 'Form views', 'logical-forms' ); ?>">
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
		<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="lforms-forms-search">
			<input type="hidden" name="page" value="logical-forms-forms"><input type="hidden" name="lf_view" value="<?php echo esc_attr( $state['lf_view'] ); ?>">
			<label class="screen-reader-text" for="lforms-form-search"><?php esc_html_e( 'Search forms', 'logical-forms' ); ?></label><input type="search" id="lforms-form-search" name="lf_search" value="<?php echo esc_attr( $state['lf_search'] ); ?>" placeholder="<?php esc_attr_e( 'Search forms', 'logical-forms' ); ?>"><button type="submit" class="button lforms-button"><?php esc_html_e( 'Search', 'logical-forms' ); ?></button>
		</form>
	</div>
	<div class="lforms-forms-table-wrap">
	<table class="widefat striped lforms-forms-table"><thead><tr><th scope="col"><?php esc_html_e( 'Form', 'logical-forms' ); ?></th><th scope="col"><?php esc_html_e( 'Status', 'logical-forms' ); ?></th><th scope="col"><?php esc_html_e( 'ID', 'logical-forms' ); ?></th><th scope="col"><?php esc_html_e( 'Entries', 'logical-forms' ); ?></th></tr></thead><tbody>
		<?php
		foreach ( $data['items'] as $form ) {
			$status_labels = [
				'active'   => __( 'Active', 'logical-forms' ),
				'inactive' => __( 'Inactive', 'logical-forms' ),
				'trash'    => __( 'Trash', 'logical-forms' ),
			];
			$status_label  = $status_labels[ $form['status'] ];
			$entries_url   = EntriesScreen::url(
				[
					'form_id' => $form['id'],
				]
			);
			?>
			<tr data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>"><td>
				<?php
				if ( 'trash' === $form['status'] ) {
					echo '<strong>' . esc_html( $form['title'] ) . '</strong>';
				} else {
					echo '<a class="lforms-form-title" href="' . esc_url( FormsScreen::editor_url( $form['id'] ) ) . '">' . esc_html( $form['title'] ) . '</a>';
				}
				?>
				<?php FormsScreen::actions( $form, $state ); ?>
			</td><td><?php echo esc_html( $status_label ); ?></td><td><?php echo esc_html( (string) $form['id'] ); ?></td><td>
				<?php
				if ( null === $data['entry_counts'][ $form['id'] ] ) {
					echo '<span aria-label="' . esc_attr__( 'Entry count unavailable', 'logical-forms' ) . '">—</span>';
				} else {
					$entry_label = sprintf( /* translators: %s: Form title. */ __( 'View entries for %s', 'logical-forms' ), $form['title'] );
					echo '<a aria-label="' . esc_attr( $entry_label ) . '" href="' . esc_url( $entries_url ) . '">' . esc_html( (string) $data['entry_counts'][ $form['id'] ] ) . '</a>';
				}
				?>
			</td></tr>
			<?php
		}

		if ( ! $data['items'] ) {
			?>
			<tr><td colspan="4"><?php esc_html_e( 'No forms found.', 'logical-forms' ); ?></td></tr>
			<?php
		}
		?>
	</tbody></table>
	</div>
	<div class="lforms-forms-pagination">
		<?php
		$step_labels = [
			-1 => __( 'Previous', 'logical-forms' ),
			1  => __( 'Next', 'logical-forms' ),
		];

		foreach ( $step_labels as $step => $label ) {
			$page_number = $data['page'] + $step;

			if ( $page_number < 1 || ( $page_number - 1 ) * $data['per_page'] >= $data['total'] ) {
				continue;
			}

			echo '<a class="button lforms-button" href="' . esc_url(
				FormsScreen::list_url(
					array_replace(
						$state,
						[ 'lf_page' => $page_number ]
					)
				)
			) . '">' . esc_html( $label ) . '</a>';
		}
		?>
	</div>
</div>
