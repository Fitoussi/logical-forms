<?php
/**
 * Native Forms list presentation using prepared, authorized screen data.
 *
 * @package LogicalForms\Admin\Forms
 */

namespace LogicalForms\Admin\Forms;

use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Entries\Screen as EntriesScreen;
use LogicalForms\Frontend\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render columns, selection and navigation; Screen owns all mutations.
 */
final class ListTable extends \WP_List_Table {

	/**
	 * Bounded list result and validated navigation state.
	 *
	 * @var array
	 */
	private array $data;

	/**
	 * Receive the existing screen result without querying in individual cells.
	 *
	 * @param array $data Prepared list data.
	 */
	public function __construct( array $data ) {
		$this->data = $data;
		parent::__construct(
			[
				'singular' => 'form',
				'plural'   => 'forms',
				'ajax'     => false,
			]
		);
	}

	/**
	 * Declare the primary column, items and pagination totals.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$this->items           = $this->data['items'];
		$this->_column_headers = [ $this->get_columns(), [], [], 'title' ];
		$this->set_pagination_args(
			[
				'total_items' => $this->data['total'],
				'per_page'    => $this->data['per_page'],
			]
		);
	}

	/**
	 * Expose the four existing columns and native select-all control.
	 *
	 * @return array Column labels.
	 */
	public function get_columns() {
		return [
			'cb'      => '<input type="checkbox">',
			'title'   => __( 'Form', 'logical-forms' ),
			'status'  => __( 'Status', 'logical-forms' ),
			'id'      => __( 'ID', 'logical-forms' ),
			'entries' => __( 'Entries', 'logical-forms' ),
		];
	}

	/**
	 * Keep the existing Forms-specific styling hook without striped rows.
	 *
	 * @return array Native and product table classes.
	 */
	protected function get_table_classes() {
		return [ 'widefat', 'fixed', 'logical-forms-forms-table' ];
	}

	/**
	 * Use validated list state instead of WordPress's generic paged parameter.
	 *
	 * @return int Current list page.
	 */
	public function get_pagenum() {
		return $this->data['state']['lf_page'];
	}

	/**
	 * Preserve the row's form identity for extensions and tests.
	 *
	 * @param array $item Saved form.
	 *
	 * @return void
	 */
	public function single_row( $item ) {
		echo '<tr data-form-id="' . esc_attr( (string) $item['id'] ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Bind selection to the displayed version and available bulk operation.
	 *
	 * @param array $item Saved form.
	 *
	 * @return string Escaped checkbox and operation proof.
	 */
	protected function column_cb( $item ) {
		/* translators: %s: Form title. */
		$label = sprintf( __( 'Select %s', 'logical-forms' ), $item['title'] );
		$html  = '<input type="checkbox" name="selected[]" value="' . esc_attr( $item['id'] . ':' . $item['version'] ) . '" aria-label="' . esc_attr( $label ) . '">';

		foreach ( array_keys( $this->get_bulk_actions() ) as $command ) {
			$nonce = wp_create_nonce( 'lforms_form_' . $command . '_' . $item['id'] . '_' . $item['version'] );
			$html .= '<input type="hidden" name="proof[' . esc_attr( (string) $item['id'] ) . '][' . esc_attr( $command ) . ']" value="' . esc_attr( $nonce ) . '">';
		}

		return $html;
	}

	/**
	 * Present the title and the existing filtered row actions.
	 *
	 * @param array $item Saved form.
	 *
	 * @return string Escaped title and native row actions.
	 */
	protected function column_title( $item ) {
		$title               = 'trash' === $item['status']
			? '<strong>' . esc_html( $item['title'] ) . '</strong>'
			: '<a class="logical-forms-form-title" href="' . esc_url( Screen::editor_url( $item['id'] ) ) . '">' . esc_html( $item['title'] ) . '</a>';
		$defaults            = 'trash' === $item['status'] ? [
			'restore' => [
				'label'   => __( 'Restore as inactive', 'logical-forms' ),
				'command' => 'restore',
			],
			'delete'  => [
				'label'   => __( 'Delete permanently', 'logical-forms' ),
				'command' => 'delete',
			],
		] : [
			'edit'     => [
				'label' => __( 'Edit', 'logical-forms' ),
				'url'   => Screen::editor_url( $item['id'] ),
			],
			'settings' => [
				'label' => __( 'Settings', 'logical-forms' ),
				'url'   => FormSettings::url( $item['id'] ),
			],
		];
		$defaults['entries'] = [
			'label' => __( 'Entries', 'logical-forms' ),
			'url'   => EntriesScreen::form_url( $item['id'] ),
		];

		if ( 'trash' !== $item['status'] ) {
			$defaults['preview']   = [
				'label'   => __( 'Preview', 'logical-forms' ),
				'url'     => Controller::preview_url( $item['id'] ),
				'new_tab' => true,
			];
			$defaults['duplicate'] = [
				'label'   => __( 'Duplicate', 'logical-forms' ),
				'command' => 'duplicate',
			];
			$defaults['trash']     = [
				'label'   => __( 'Trash', 'logical-forms' ),
				'command' => 'trash',
			];
		}

		$filtered = apply_filters( 'logical_forms_form_row_actions', $defaults, $item, $this->data['state'] );
		$filtered = is_array( $filtered ) && count( $filtered ) <= 20 ? $filtered : $defaults;
		$actions  = [];

		foreach ( $filtered as $key => $action ) {
			// Extensions can remove core actions or add passive links, not replace command proofs.
			$action = $defaults[ $key ] ?? $action;

			if ( ! is_array( $action ) || ! is_string( $action['label'] ?? null ) ) {
				continue;
			}

			if ( isset( $defaults[ $key ]['command'] ) ) {
				$actions[ $key ] = '<button class="button-link" type="submit" form="logical-forms-form-' . esc_attr( $item['id'] . '-' . $action['command'] ) . '">' . esc_html( $action['label'] ) . '</button>';
			} elseif ( ! empty( $action['disabled'] ) ) {
				$actions[ $key ] = '<span aria-disabled="true">' . esc_html( $action['label'] ) . '</span>';
			} elseif ( is_string( $action['url'] ?? null ) ) {
				$actions[ $key ] = '<a href="' . esc_url( $action['url'] ) . '"' . ( ! empty( $action['new_tab'] ) ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $action['label'] ) . '</a>';
			}
		}

		return $title . $this->row_actions( $actions );
	}

	/**
	 * Present the status as a native switch on non-trashed forms.
	 *
	 * @param array $item Saved form.
	 *
	 * @return string Escaped switch or Trash label.
	 */
	protected function column_status( $item ): string {
		if ( 'trash' === $item['status'] ) {
			return esc_html__( 'Trash', 'logical-forms' );
		}

		$active  = 'active' === $item['status'];
		$command = $active ? 'deactivate' : 'activate';
		$status  = $active ? __( 'Active', 'logical-forms' ) : __( 'Inactive', 'logical-forms' );
		/* translators: %s: Form title. */
		$label = sprintf( __( 'Active status for %s', 'logical-forms' ), $item['title'] );

		return '<button type="submit" class="logical-forms-form-status" role="switch" aria-checked="' . ( $active ? 'true' : 'false' ) . '" aria-label="' . esc_attr( $label ) . '" form="logical-forms-form-' . esc_attr( $item['id'] . '-' . $command ) . '">'
			. '<span class="logical-forms-form-status-track" aria-hidden="true"></span>' . esc_html( $status ) . '</button>';
	}

	/**
	 * Format the identity and existing accepted-entry count.
	 *
	 * @param array  $item Saved form.
	 * @param string $column Column key.
	 *
	 * @return string Escaped cell content.
	 */
	protected function column_default( $item, $column ) {
		if ( 'id' === $column ) {
			return esc_html( (string) $item['id'] );
		}

		if ( 'entries' === $column ) {
			$count = $this->data['entry_counts'][ $item['id'] ];

			if ( null === $count ) {
				return '<span aria-label="' . esc_attr__( 'Entry count unavailable', 'logical-forms' ) . '">—</span>';
			}

			/* translators: %s: Form title. */
			$label = sprintf( __( 'View entries for %s', 'logical-forms' ), $item['title'] );
			return '<a aria-label="' . esc_attr( $label ) . '" href="' . esc_url( EntriesScreen::form_url( $item['id'] ) ) . '">' . esc_html( number_format_i18n( $count ) ) . '</a>';
		}

		return '';
	}

	/**
	 * Explain an empty search or status view.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No forms found.', 'logical-forms' );
	}

	/**
	 * Offer only the reviewed operation for the current status view.
	 *
	 * @return array Bulk operation labels.
	 */
	protected function get_bulk_actions() {
		return Screen::bulk_actions_for( $this->data['state']['lf_view'] );
	}

	/**
	 * Keep command names distinct from admin-post's action and honor the clicked Apply.
	 *
	 * @param string $which Table position.
	 *
	 * @return void
	 */
	protected function bulk_actions( $which = '' ) {
		$name = 'bottom' === $which ? 'command2' : 'command';
		echo '<label class="screen-reader-text" for="forms-' . esc_attr( $name ) . '">' . esc_html__( 'Bulk action', 'logical-forms' ) . '</label>';
		echo '<select id="forms-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"><option value="-1">' . esc_html__( 'Bulk actions', 'logical-forms' ) . '</option>';

		foreach ( $this->get_bulk_actions() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}

		echo '</select><button type="submit" class="button logical-forms-button" name="bulk_position" value="' . esc_attr( $which ) . '">' . esc_html__( 'Apply', 'logical-forms' ) . '</button>';
	}

	/**
	 * Render the same native-style toolbar above and below the table.
	 *
	 * @param string $which Table position.
	 *
	 * @return void
	 */
	protected function display_tablenav( $which ) {
		echo '<div class="tablenav ' . esc_attr( $which ) . '"><div class="actions bulkactions">';
		$this->bulk_actions( $which );
		echo '</div>';
		$this->pagination( $which );
		echo '</div>';
	}

	/**
	 * Keep navigation as safe GET links, separate from the bulk POST and its proofs.
	 *
	 * @param string $which Table position.
	 *
	 * @return void
	 */
	protected function pagination( $which ) {
		$total   = $this->data['total'];
		$current = $this->get_pagenum();
		$pages   = max( 1, (int) $this->get_pagination_arg( 'total_pages' ) );
		/* translators: %s: Number of forms matching the view and search. */
		$count = sprintf( _n( '%s form', '%s forms', $total, 'logical-forms' ), number_format_i18n( $total ) );
		echo '<div class="tablenav-pages"><span class="displaying-num">' . esc_html( $count ) . '</span>';

		if ( $pages < 2 ) {
			echo '</div>';
			return;
		}

		$links = [
			'first' => [ 1, __( 'First page', 'logical-forms' ), '«', $current > 1 ],
			'prev'  => [ $current - 1, __( 'Previous page', 'logical-forms' ), '‹', $current > 1 ],
			'next'  => [ $current + 1, __( 'Next page', 'logical-forms' ), '›', $current < $pages ],
			'last'  => [ $pages, __( 'Last page', 'logical-forms' ), '»', $current < $pages ],
		];
		echo '<span class="pagination-links">';

		foreach ( $links as $key => $link ) {
			if ( 'next' === $key ) {
				/* translators: 1: Current page, 2: Total pages. */
				echo '<span class="paging-input">' . esc_html( sprintf( __( '%1$s of %2$s', 'logical-forms' ), number_format_i18n( $current ), number_format_i18n( $pages ) ) ) . '</span>';
			}

			if ( $link[3] ) {
				$url = Screen::list_url( array_replace( $this->data['state'], [ 'lf_page' => $link[0] ] ) );
				echo '<a class="' . esc_attr( $key . '-page button logical-forms-button' ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $link[1] ) . '">' . esc_html( $link[2] ) . '</a>';
			} else {
				echo '<span class="button disabled" aria-disabled="true" aria-label="' . esc_attr( $link[1] ) . '">' . esc_html( $link[2] ) . '</span>';
			}
		}

		echo '</span></div>';
	}

	/**
	 * Keep individual POST forms outside the bulk form, including without JavaScript.
	 *
	 * @return void
	 */
	public function render_commands(): void {
		foreach ( $this->items as $item ) {
			$commands = 'trash' === $item['status'] ? [ 'restore', 'delete' ] : [ 'duplicate', 'trash', 'active' === $item['status'] ? 'deactivate' : 'activate' ];

			foreach ( $commands as $command ) {
				echo '<form id="logical-forms-form-' . esc_attr( $item['id'] . '-' . $command ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				echo '<input type="hidden" name="action" value="lforms_manage_form"><input type="hidden" name="command" value="' . esc_attr( $command ) . '">';
				echo '<input type="hidden" name="form_id" value="' . esc_attr( (string) $item['id'] ) . '"><input type="hidden" name="version" value="' . esc_attr( (string) $item['version'] ) . '">';
				wp_nonce_field( 'lforms_form_' . $command . '_' . $item['id'] . '_' . $item['version'], '_wpnonce', false );

				foreach ( $this->data['state'] as $key => $value ) {
					echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
				}

				echo '</form>';
			}
		}
	}
}
