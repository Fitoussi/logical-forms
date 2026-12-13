<?php
/**
 * Familiar WordPress entry list using the existing bounded query API.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\API;
use LogicalForms\Forms\Layout;
use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present a prepared page; request mutations live exclusively in Screen.
 */
final class ListTable extends \WP_List_Table {

	/**
	 * Prepared authorized screen data.
	 *
	 * @var array
	 */
	private array $data;

	/**
	 * Shared field formatter.
	 *
	 * @var Display
	 */
	private Display $formatter;

	/**
	 * Current column declarations.
	 *
	 * @var array
	 */
	private array $declarations = [];

	/**
	 * Cached owning form titles for the global metadata list.
	 *
	 * @var array
	 */
	private array $form_titles = [];

	/**
	 * Receive the page result rather than querying once per field cell.
	 *
	 * @param array   $data Prepared screen data.
	 * @param Display $formatter Shared formatter.
	 */
	public function __construct( array $data, Display $formatter ) {
		$this->data      = $data;
		$this->formatter = $formatter;
		parent::__construct(
			[
				'singular' => 'entry',
				'plural'   => 'entries',
				'ajax'     => false,
			]
		);
	}

	/**
	 * Prepare validated column declarations and pagination without writing.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$columns = [
			'cb' => [
				'label' => '<input type="checkbox">',
			],
			'id' => [
				'label' => __( 'Entry', 'logical-forms' ),
			],
		];
		$form    = $this->data['form'];

		if ( $form ) {
			foreach ( Screen::columns( $form ) as $id ) {
				$columns[ 'field_' . $id ] = [
					'label' => $this->formatter->label( $form['definition']['fields'][ $id ], '#' . $id ),
				];
			}
		} else {
			$columns['form'] = [
				'label' => __( 'Form', 'logical-forms' ),
			];
		}

		$columns['created_at'] = [
			'label' => __( 'Submitted', 'logical-forms' ),
		];
		$columns['status']     = [
			'label' => __( 'Status', 'logical-forms' ),
		];
		/**
		 * Filter list columns before count and descriptor validation.
		 *
		 * Hooks: logical_forms_entry_list_columns and
		 * logical_forms_entry_list_columns_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $columns Column descriptors.
		 * @param array|null $form Selected form, or null across forms.
		 * @param array $context Authorized list context.
		 */
		$filtered = Display::apply_filters( 'logical_forms_entry_list_columns', $columns, $form['id'] ?? 0, $form, $this->data['context'] );

		if ( is_array( $filtered ) && count( $filtered ) <= 25 ) {
			foreach ( $filtered as $key => $column ) {
				if (
					! is_string( $key )
					|| ! preg_match( '/^[a-z][a-z0-9_]*$/D', $key )
					|| ! is_array( $column )
					|| ! is_string( $column['label'] ?? null )
					|| ( ! isset( $columns[ $key ] ) && ! is_callable( $column['callback'] ?? null ) )
					|| ( isset( $column['callback'] ) && ! is_callable( $column['callback'] ) )
				) {
					continue;
				}

				$this->declarations[ $key ] = $column;
			}
		}

		$this->declarations    = [
			'cb' => $columns['cb'],
			'id' => $columns['id'],
		] + ( $this->declarations ? $this->declarations : $columns );
		$this->items           = $this->data['result']['items'];
		$this->_column_headers = [
			$this->get_columns(),
			[],
			$this->get_sortable_columns(),
			'id',
		];
		$this->set_pagination_args(
			[
				'total_items' => $this->data['result']['total'],
				'per_page'    => $this->data['result']['per_page'],
			]
		);
	}

	/**
	 * Return escaped human-readable table headings.
	 *
	 * @return array Column labels.
	 */
	public function get_columns() {
		$labels = [];

		foreach ( $this->declarations as $key => $column ) {
			$labels[ $key ] = 'cb' === $key ? '<input type="checkbox">' : esc_html( $column['label'] );
		}

		return $labels;
	}

	/**
	 * Restrict sorting to the existing API's indexed header fields.
	 *
	 * @return array Supported sortable columns.
	 */
	protected function get_sortable_columns() {
		return [
			'id'         => [
				'id',
				false,
			],
			'created_at' => [
				'created_at',
				true,
			],
		];
	}

	/**
	 * Declare only supported native bulk operations.
	 *
	 * @return array Command labels.
	 */
	protected function get_bulk_actions() {
		return 'trash' === $this->data['state']['view'] ? [
			'restore'      => __( 'Restore to inbox', 'logical-forms' ),
			'restore_spam' => __( 'Restore to spam', 'logical-forms' ),
			'delete'       => __( 'Delete permanently', 'logical-forms' ),
		] : [
			'read'   => __( 'Mark read', 'logical-forms' ),
			'unread' => __( 'Mark unread', 'logical-forms' ),
			'spam'   => __( 'Mark as spam', 'logical-forms' ),
			'inbox'  => __( 'Move to inbox', 'logical-forms' ),
			'trash'  => __( 'Move to trash', 'logical-forms' ),
		];
	}

	/**
	 * Emit native bulk controls with command names distinct from admin-post action.
	 *
	 * @param string $which Table position.
	 *
	 * @return void
	 */
	protected function bulk_actions( $which = '' ) {
		$name = 'bottom' === $which ? 'command2' : 'command';
		echo '<label class="screen-reader-text" for="' . esc_attr( $name ) . '">' . esc_html__( 'Bulk action', 'logical-forms' ) . '</label><select id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '"><option value="-1">' . esc_html__( 'Bulk actions', 'logical-forms' ) . '</option>';

		foreach ( $this->get_bulk_actions() as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '">' . esc_html( $label ) . '</option>';
		}

		echo '</select><button type="submit" class="button logical-forms-button">' . esc_html__( 'Apply', 'logical-forms' ) . '</button>';
	}

	/**
	 * Keep native navigation separate from WordPress' generic bulk nonce.
	 *
	 * @param string $which Table position.
	 *
	 * @return void
	 */
	protected function display_tablenav( $which ) {
		echo '<div class="tablenav ' . esc_attr( $which ) . '"><div class="actions bulkactions">';
		$this->bulk_actions( $which );
		echo '</div><div class="logical-forms-entry-table-tools">';
		$this->pagination( $which );

		if ( 'top' === $which && $this->data['form'] ) {
			$form             = $this->data['form'];
			$selected_columns = Screen::columns( $form );
			require LFORMS_PATH . 'templates/admin/entries-columns.php';
		}

		echo '</div></div>';
	}

	/**
	 * Render safe navigation links while retaining the count on single-page lists.
	 *
	 * @param string $which Table position.
	 *
	 * @return void
	 */
	protected function pagination( $which ) {
		$total   = $this->data['result']['total'];
		$current = $this->data['state']['paged'];
		$pages   = max( 1, (int) $this->get_pagination_arg( 'total_pages' ) );
		/* translators: %s: Number of entries matching the view and search. */
		$count = sprintf( _n( '%s entry', '%s entries', $total, 'logical-forms' ), number_format_i18n( $total ) );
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
				$url = Screen::url( array_replace( $this->data['state'], [ 'paged' => $link[0] ] ) );
				echo '<a class="' . esc_attr( $key . '-page button logical-forms-button' ) . '" href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $link[1] ) . '">' . esc_html( $link[2] ) . '</a>';
			} else {
				echo '<span class="button disabled" aria-disabled="true" aria-label="' . esc_attr( $link[1] ) . '">' . esc_html( $link[2] ) . '</span>';
			}
		}

		echo '</span></div>';
	}

	/**
	 * Keep checked failures on their original versions until a deliberate reload.
	 *
	 * @param array $item Saved entry.
	 *
	 * @return string Native selection and operation-bound proofs.
	 */
	protected function column_cb( $item ) {
		$version = $item['version'];
		$failed  = false;

		foreach ( $this->data['feedback']['failures'] ?? [] as $failure ) {
			if ( $failure['id'] === $item['id'] ) {
				$version = $failure['version'];
				$failed  = true;
			}
		}

		$html = '<input type="checkbox" name="selected[]" aria-label="' . esc_attr( '#' . $item['id'] ) . '" value="' . esc_attr( $item['id'] . ':' . $version ) . '"' . checked( $failed, true, false ) . '>';

		foreach ( array_keys( $this->get_bulk_actions() ) as $command ) {
			$html .= '<input type="hidden" name="proof[' . esc_attr( (string) $item['id'] ) . '][' . esc_attr( $command ) . ']" value="' . esc_attr( wp_create_nonce( 'lforms_entry_' . $command . '_' . $item['id'] . '_' . $version ) ) . '">';
		}

		return $html;
	}

	/**
	 * Display a stable detail link and guarded row commands.
	 *
	 * @param array $item Saved entry.
	 *
	 * @return string Safe identity/actions markup.
	 */
	protected function column_id( $item ) {
		$form             = $this->data['form'];
		$html             = '<a class="row-title" href="' . esc_url( Screen::url( $this->data['state'], $item['id'] ) ) . '">#' . esc_html( (string) $item['id'] ) . '</a>';
		$actions          = [
			'view' => '<a href="' . esc_url( Screen::url( $this->data['state'], $item['id'] ) ) . '">' . esc_html__( 'View', 'logical-forms' ) . '</a>',
		];
		$command_labels   = [
			'restore'      => __( 'Restore to inbox', 'logical-forms' ),
			'restore_spam' => __( 'Restore to spam', 'logical-forms' ),
			'delete'       => __( 'Delete permanently', 'logical-forms' ),
		];
		$command_labels_2 = [
			$item['is_read'] ? 'unread' : 'read' => $item['is_read'] ? __( 'Mark unread', 'logical-forms' ) : __( 'Mark read', 'logical-forms' ),
			'trash'                              => __( 'Trash', 'logical-forms' ),
		];

		foreach ( 'trash' === $item['status'] ? $command_labels : $command_labels_2 as $command => $label ) {
			$actions[ $command ] = Screen::button( $command, $item, $label );
		}

		/**
		 * Filter row controls before validation; protected native commands cannot be replaced.
		 *
		 * Hooks: logical_forms_entry_row_actions and
		 * logical_forms_entry_row_actions_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $actions Row action descriptors.
		 * @param array $entry Current row.
		 * @param array|null $form Owning form when available.
		 * @param array $context Authorized list context.
		 */
		$filtered = Display::apply_filters( 'logical_forms_entry_row_actions', $actions, $item['form_id'], $item, $form, $this->data['context'] );

		if ( is_array( $filtered ) && count( $filtered ) <= 20 ) {
			foreach ( $filtered as $key => $action ) {
				if ( isset( $actions[ $key ] ) ) {
					continue;
				}

				// New extension actions are passive links. Extensions own their target guards.
				if ( is_array( $action ) && is_string( $action['label'] ?? null ) && is_string( $action['url'] ?? null ) ) {
					$actions[ sanitize_key( $key ) ] = '<a href="' . esc_url( $action['url'] ) . '">' . esc_html( $action['label'] ) . '</a>';
				}
			}

			$actions = array_intersect_key( $actions, $filtered );
		}

		return $html . $this->row_actions( $actions );
	}

	/**
	 * Format values using one full entry per row and passive HTML filtering.
	 *
	 * @param array  $item Saved entry.
	 * @param string $column_name Column identity.
	 *
	 * @return string Safe cell markup.
	 */
	protected function column_default( $item, $column_name ) {
		$form = $this->data['form'];
		$html = '';

		if ( isset( $this->declarations[ $column_name ]['callback'] ) ) {
			$html = call_user_func( $this->declarations[ $column_name ]['callback'], $item, $form, $this->data['context'] );
		} elseif ( str_starts_with( $column_name, 'field_' ) && $form ) {
			$id = (int) substr( $column_name, 6 );

			if ( isset( $form['definition']['fields'][ $id ] ) ) {
				$field  = $form['definition']['fields'][ $id ];
				$parent = Layout::parent( $form['definition']['layout'], $id );
				$value  = null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type']
					? esc_html( Resolver::value( 'field:' . $id, $item, $form ) )
					: $this->formatter->value( $item['field_values'][ $id ] ?? '', $field, $item, $form, array_replace( $this->data['context'], [ 'field_id' => $id ] ) );
				$html   = esc_html( wp_html_excerpt( wp_strip_all_tags( $value ), 160, '…' ) );
			}
		} elseif ( 'created_at' === $column_name ) {
			$html = esc_html( Display::date( $item['created_at'] ) );
		} elseif ( 'status' === $column_name ) {
			$html = esc_html( $item['is_read'] ? __( 'Read', 'logical-forms' ) : __( 'Unread', 'logical-forms' ) );
		} elseif ( 'form' === $column_name ) {
			if ( ! isset( $this->form_titles[ $item['form_id'] ] ) ) {
				$owner                                 = API::get_form( $item['form_id'] );
				$this->form_titles[ $item['form_id'] ] = is_wp_error( $owner ) ? '#' . $item['form_id'] : $owner['title'];
			}

			$html = '<a href="' . esc_url(
				Screen::form_url( $item['form_id'] )
			) . '">' . esc_html( $this->form_titles[ $item['form_id'] ] ) . '</a>';
		}

		/**
		 * Filter built-in cell HTML before passive HTML sanitization and string fallback.
		 *
		 * Hooks: logical_forms_entry_list_cell and
		 * logical_forms_entry_list_cell_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param string $html Formatted cell.
		 * @param string $column_name Column key.
		 * @param array $entry Current row.
		 * @param array|null $form Owning form when available.
		 * @param array $context Authorized list context.
		 */
		$filtered = Display::apply_filters( 'logical_forms_entry_list_cell', $html, $item['form_id'], $column_name, $item, $form, $this->data['context'] );
		return Display::html( is_string( $filtered ) ? $filtered : $html );
	}

	/**
	 * Make unread rows visually distinguishable without color alone.
	 *
	 * @param array $item Entry row.
	 *
	 * @return void
	 */
	public function single_row( $item ) {
		echo '<tr data-entry-id="' . esc_attr( (string) $item['id'] ) . '" class="' . esc_attr( $item['is_read'] ? 'is-read' : 'is-unread' ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * Render filters, list and per-user field-column preferences.
	 *
	 * @return void
	 */
	public function render(): void {
		$state          = $this->data['state'];
		$form           = $this->data['form'];
		$filter_choices = $this->filter_choices();
		$value_choices  = '=' === $state['compare'] ? ( $filter_choices[ $state['field'] ] ?? [] ) : [];
		$choice_value   = '' === $state['search'] ? '' : 'custom';
		$filters_open   = $this->data['filters_open'] ?? false;

		foreach ( $value_choices as $choice ) {
			if ( $choice['value'] === $state['search'] ) {
				$choice_value = 'value:' . $choice['value'];
				break;
			}
		}

		require LFORMS_PATH . 'templates/admin/entries-list.php';
	}

	/**
	 * Reuse configured whole-field choices for the Equals value control.
	 *
	 * @return array Choice labels and saved identities keyed by field ID.
	 */
	private function filter_choices(): array {
		$form     = $this->data['form'];
		$choices  = [];
		$registry = Loader::fields();
		$types    = [
			'choice',
			'multiple',
		];

		foreach ( $form['definition']['fields'] ?? [] as $id => $field ) {
			$provider = null !== $registry ? $registry->create( $id, $field, $form ) : null;

			if ( ! $provider || is_wp_error( $provider ) ) {
				continue;
			}

			$input = $provider->get_condition_inputs()[''] ?? [];

			if ( ! in_array( $input['type'] ?? '', $types, true ) ) {
				continue;
			}

			foreach ( $input['choices'] ?? [] as $choice ) {
				if ( is_array( $choice ) && is_string( $choice['label'] ?? null ) && is_string( $choice['value'] ?? null ) ) {
					$choices[ $id ][] = $choice;
				}
			}
		}

		return $choices;
	}
}
