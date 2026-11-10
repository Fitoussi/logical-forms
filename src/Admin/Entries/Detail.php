<?php
/**
 * Read-only field values and extensible entry detail panels.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render current field labels without editing or revalidating saved field values.
 */
final class Detail {

	/**
	 * Shared field formatter.
	 *
	 * @var Display
	 */
	private Display $display;

	/**
	 * Receive field presentation.
	 *
	 * @param Display $display Formatter.
	 */
	public function __construct( Display $display ) {
		$this->display = $display;
	}

	/**
	 * Output a controlled list/detail context with normal and sidebar meta boxes.
	 *
	 * @param array $data Authorized screen data.
	 *
	 * @return void
	 */
	public function render( array $data ): void {
		$entry              = $data['entry'];
		$form               = $data['form'];
		$context            = $data['context'];
		$boxes              = [
			'field_values' => [
				'title'    => __( 'Submitted field values', 'logical-forms' ),
				'context'  => 'normal',
				'priority' => 'high',
				'callback' => [
					$this,
					'render_field_values',
				],
			],
			'information'  => [
				'title'    => __( 'Entry information', 'logical-forms' ),
				'context'  => 'side',
				'priority' => 'high',
				'callback' => [
					$this,
					'information',
				],
			],
			'actions'      => [
				'title'    => __( 'Manage entry', 'logical-forms' ),
				'context'  => 'side',
				'priority' => 'default',
				'callback' => [
					$this,
					'management',
				],
			],
		];
		$filtered           = Display::filter( 'logical_forms_entry_detail_meta_boxes', $boxes, $form['id'], $entry, $form, $context );
		$boxes              = is_array( $filtered ) && count( $filtered ) <= 30 ? $filtered : $boxes;
		$screen             = 'logical-forms-entry-detail';
		$allowed_contexts   = [
			'normal',
			'side',
		];
		$allowed_priorities = [
			'high',
			'core',
			'default',
			'low',
		];

		foreach ( $boxes as $id => $box ) {
			if (
				! is_string( $id )
				|| ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $id )
				|| ! is_array( $box )
				|| ! is_string( $box['title'] ?? null )
				|| ! is_callable( $box['callback'] ?? null )
				|| ! in_array( $box['context'] ?? '', $allowed_contexts, true )
				|| ! in_array( $box['priority'] ?? '', $allowed_priorities, true )
			) {
				continue;
			}

			add_meta_box(
				'logical-forms-entry-' . $id,
				esc_html( $box['title'] ),
				static function () use ( $box, $entry, $form, $context ) {
					call_user_func( $box['callback'], $entry, $form, $context );
				},
				$screen,
				$box['context'],
				$box['priority']
			);
		}

		Display::action( 'logical_forms_entry_detail_before', $form['id'], $entry, $form, $context );
		echo '<div class="logical-forms-entry-heading"><a class="logical-forms-entry-back" href="' . esc_url( Screen::url( $data['state'] ) ) . '">← ' . esc_html__( 'Back to entries', 'logical-forms' ) . '</a><div class="logical-forms-entry-title-row"><h2>' . esc_html( '#' . $entry['id'] . ' · ' . $form['title'] ) . '</h2>';
		$this->navigation( $data );
		echo '</div></div><div class="logical-forms-entry-detail"><div>';
		do_meta_boxes( $screen, 'normal', null );
		echo '</div><aside>';
		do_meta_boxes( $screen, 'side', null );
		echo '</aside></div>';
		Display::action( 'logical_forms_entry_detail_after', $form['id'], $entry, $form, $context );
	}

	/**
	 * Navigate the current filtered result, including adjacent list pages.
	 *
	 * @param array $data Authorized entry and prepared list result.
	 *
	 * @return void
	 */
	private function navigation( array $data ): void {
		$items = $data['result']['items'];
		$index = array_search( $data['entry']['id'], array_column( $items, 'id' ), true );

		if ( false === $index ) {
			return;
		}

		$position    = ( $data['result']['page'] - 1 ) * $data['result']['per_page'] + $index + 1;
		$total       = $data['result']['total'];
		$step_labels = [
			-1 => __( 'Previous entry', 'logical-forms' ),
			1  => __( 'Next entry', 'logical-forms' ),
		];
		echo '<nav class="logical-forms-entry-pagination" aria-label="' . esc_attr__( 'Entry navigation', 'logical-forms' ) . '"><span class="logical-forms-entry-position">';
		/* translators: 1: Current entry position, 2: Total entries in the filtered list. */
		echo esc_html( sprintf( __( 'Entry %1$s of %2$s', 'logical-forms' ), number_format_i18n( $position ), number_format_i18n( $total ) ) );
		echo '</span><span class="logical-forms-entry-steps">';

		foreach ( $step_labels as $step => $label ) {
			$neighbor = $items[ $index + $step ] ?? null;
			$state    = $data['state'];
			$has_step = $position + $step > 0 && $position + $step <= $total;
			$class    = 'logical-forms-entry-step ' . ( -1 === $step ? 'is-previous' : 'is-next' );

			if ( ! $neighbor && $has_step ) {
				$state['paged'] += $step;
				$args            = Screen::query_args( $state, $state['form_id'] ? $data['form'] : null );
				$page            = is_wp_error( $args ) ? $args : \LogicalForms\API::query_entries( $args );

				if ( ! is_wp_error( $page ) && $page['items'] ) {
					$neighbor = -1 === $step ? end( $page['items'] ) : $page['items'][0];
				}
			}

			if ( $neighbor ) {
				echo '<a class="' . esc_attr( $class ) . '" href="' . esc_url( Screen::url( $state, $neighbor['id'] ) ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"><span class="screen-reader-text">' . esc_html( $label ) . '</span></a>';
			} else {
				echo '<span class="' . esc_attr( $class ) . '" aria-disabled="true" aria-label="' . esc_attr( $label ) . '"><span class="screen-reader-text">' . esc_html( $label ) . '</span></span>';
			}
		}

		echo '</span></nav>';
	}

	/**
	 * Display field values in current saved layout order, including empty-state detail.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Bounded surface.
	 *
	 * @return void
	 */
	public function render_field_values( array $entry, array $form, array $context ): void {
		echo '<label class="logical-forms-entry-empty-toggle"><input type="checkbox" data-hide-empty> ' . esc_html__( 'Hide empty values', 'logical-forms' ) . '</label><dl class="logical-forms-entry-values">';
		$ids = [];

		foreach ( $form['definition']['layout']['rows'] as $row ) {
			$ids = array_merge( $ids, $row['fields'] );
		}

		foreach ( array_unique( array_merge( $ids, array_keys( $form['definition']['fields'] ) ) ) as $id ) {
			$field  = $form['definition']['fields'][ $id ];
			$parent = \LogicalForms\Forms\Layout::parent( $form['definition']['layout'], (int) $id );

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] && ! array_key_exists( $id, $entry['field_values'] ) ) {
				continue;
			}

			if ( \LogicalForms\Loader::fields()?->get( $field['type'] )?->is_display_only() ) {
				continue;
			}

			$present = array_key_exists( $id, $entry['field_values'] );
			$value   = $entry['field_values'][ $id ] ?? '';
			$empty   = ! $present || $this->display->is_empty( $value, $field, $form, (int) $id );
			echo '<div class="logical-forms-entry-value"' . ( $empty ? ' data-empty-value' : '' ) . '><dt>' . esc_html( $this->display->label( $field, '#' . $id ) ) . '</dt><dd>';

			if ( $empty ) {
				echo '<span class="logical-forms-entry-muted">' . esc_html( $present ? __( 'Empty value', 'logical-forms' ) : __( 'No value stored', 'logical-forms' ) ) . '</span>';
			} else {
				echo $this->display->value( $value, $field, $entry, $form, array_replace( $context, [ 'field_id' => $id ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Passive HTML allowlist in shared formatter.
			}

			echo '</dd></div>';
		}

		echo '</dl>';
		ActionRuns::render( $entry, $form );
	}

	/**
	 * Show only information actually collected by this plugin.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 *
	 * @return void
	 */
	public function information( array $entry, array $form ): void {
		$user   = $entry['user_id'] ? get_userdata( $entry['user_id'] ) : false;
		$values = [
			__( 'Form', 'logical-forms' )       => $form['title'],
			__( 'Submitted', 'logical-forms' )  => Display::date( $entry['created_at'] ),
			__( 'Status', 'logical-forms' )     => $entry['status'],
			__( 'Read state', 'logical-forms' ) => $entry['is_read'] ? __( 'Read', 'logical-forms' ) : __( 'Unread', 'logical-forms' ),
			__( 'Account', 'logical-forms' )    => $user ? $user->display_name : __( 'Visitor', 'logical-forms' ),
			__( 'Origin', 'logical-forms' )     => $entry['origin'],
		];
		echo '<dl class="logical-forms-entry-information">';

		foreach ( $values as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}

		echo '</dl>';
	}

	/**
	 * Native metadata/lifecycle commands and a restrained Pro explanation.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Authorized list context.
	 *
	 * @return void
	 */
	public function management( array $entry, array $form, array $context ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Stable meta-box extension signature.
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-entry-command>';
		Screen::hidden( $context['list'], $entry['id'] );
		$commands = 'trash' === $entry['status'] ? [
			'restore'      => __( 'Restore to inbox', 'logical-forms' ),
			'restore_spam' => __( 'Restore to spam', 'logical-forms' ),
			'delete'       => __( 'Delete permanently', 'logical-forms' ),
		] : [
			$entry['is_read'] ? 'unread' : 'read'          => $entry['is_read'] ? __( 'Mark unread', 'logical-forms' ) : __( 'Mark read', 'logical-forms' ),
			'spam' === $entry['status'] ? 'inbox' : 'spam' => 'spam' === $entry['status'] ? __( 'Move to inbox', 'logical-forms' ) : __( 'Mark as spam', 'logical-forms' ),
			'trash'                                        => __( 'Move to trash', 'logical-forms' ),
		];

		foreach ( $commands as $command => $label ) {
			echo '<p>' . Screen::button( $command, $entry, $label ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native command markup.
		}

		if ( 'trash' === $entry['status'] ) {
			echo '<label class="logical-forms-entry-confirm"><input type="checkbox" name="confirm_delete" value="yes"> ' . esc_html__( 'I confirm permanent deletion. This cannot be undone.', 'logical-forms' ) . '</label>';
		}

		echo '</form><details class="logical-forms-entry-pro"><summary>' . esc_html__( 'Edit values · Pro', 'logical-forms' ) . '</summary><p>' . esc_html__( 'Editing submitted values in the dashboard and frontend is reserved for Logical Forms Pro.', 'logical-forms' ) . '</p></details>';
	}
}
