<?php
/**
 * Read-only field values and extensible entry detail panels.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Forms\Layout;
use LogicalForms\Loader;
use LogicalForms\API;
use LogicalForms\Admin\ProPreview;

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
		$entry   = $data['entry'];
		$form    = $data['form'];
		$context = $data['context'];
		$boxes   = [
			'field_values'  => [
				'title'    => __( 'Field values', 'logical-forms' ),
				'context'  => 'normal',
				'priority' => 'high',
				'callback' => [
					$this,
					'render_field_values',
				],
			],
			'notifications' => [
				'title'    => __( 'Notifications', 'logical-forms' ),
				'context'  => 'normal',
				'priority' => 'default',
				'callback' => [
					ActionRuns::class,
					'render',
				],
			],
			'notes'         => [
				'title'    => __( 'Internal notes', 'logical-forms' ),
				'context'  => 'normal',
				'priority' => 'default',
				'callback' => [
					Notes::class,
					'render',
				],
			],
			'activity'      => [
				'title'    => __( 'Activity', 'logical-forms' ),
				'context'  => 'normal',
				'priority' => 'default',
				'callback' => [
					Activity::class,
					'render',
				],
			],
			'information'   => [
				'title'    => __( 'Entry details', 'logical-forms' ),
				'context'  => 'side',
				'priority' => 'high',
				'callback' => [
					$this,
					'information',
				],
			],
			'actions'       => [
				'title'    => __( 'Actions', 'logical-forms' ),
				'context'  => 'side',
				'priority' => 'default',
				'callback' => [
					$this,
					'actions',
				],
			],
		];
		/**
		 * Filter native detail boxes before count and descriptor validation.
		 *
		 * Hooks: logical_forms_entry_detail_meta_boxes and
		 * logical_forms_entry_detail_meta_boxes_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $boxes Detail box descriptors.
		 * @param array $entry Current entry.
		 * @param array $form Owning form.
		 * @param array $context Authorized navigation context.
		 */
		$filtered           = Display::apply_filters( 'logical_forms_entry_detail_meta_boxes', $boxes, $form['id'], $entry, $form, $context );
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

		/**
		 * Render before the authorized entry detail heading and content.
		 *
		 * Hooks: logical_forms_entry_detail_before and
		 * logical_forms_entry_detail_before_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $entry Current entry.
		 * @param array $form Owning form.
		 * @param array $context Authorized navigation context.
		 */
		Display::do_action( 'logical_forms_entry_detail_before', $form['id'], $entry, $form, $context );
		echo '<div class="logical-forms-entry-heading"><a class="logical-forms-entry-back" href="' . esc_url( Screen::url( $data['state'] ) ) . '">← ' . esc_html__( 'Back to entries', 'logical-forms' ) . '</a><div class="logical-forms-entry-title-row"><h2>' . esc_html( '#' . $entry['id'] . ' · ' . $form['title'] ) . '</h2>';
		$this->navigation( $data );
		echo '</div></div>';
		$receipt = ActionRuns::receipt( $entry );

		if ( $receipt ) {
			$message = $receipt['message'] ?? __( 'Action command completed. Review its current status below.', 'logical-forms' );
			$style   = empty( $receipt['failed'] ) ? 'success' : 'error';
			$role    = empty( $receipt['failed'] ) ? 'status' : 'alert';
			echo '<div class="logical-forms-entries-feedback logical-forms-notice logical-forms-notice--' . esc_attr( $style ) . '" role="' . esc_attr( $role ) . '" data-action-run-result="' . esc_attr( wp_json_encode( $receipt ) ) . '"><p>' . esc_html( $message ) . '</p></div>';
		}

		echo '<div class="logical-forms-entry-detail"><div>';
		do_meta_boxes( $screen, 'normal', null );
		echo '</div><aside>';
		do_meta_boxes( $screen, 'side', null );
		echo '</aside></div>';
		/**
		 * Render after the authorized entry detail boxes.
		 *
		 * Hooks: logical_forms_entry_detail_after and
		 * logical_forms_entry_detail_after_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $entry Current entry.
		 * @param array $form Owning form.
		 * @param array $context Authorized navigation context.
		 */
		Display::do_action( 'logical_forms_entry_detail_after', $form['id'], $entry, $form, $context );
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
				$args            = Screen::query_args( $state, $state['form_id'] ? $data['form'] : null, null, $data['entry'] );
				$page            = is_wp_error( $args ) ? $args : API::query_entries( $args );

				if ( ! is_wp_error( $page ) && $page['items'] ) {
					$neighbor = -1 === $step ? end( $page['items'] ) : $page['items'][0];

					if ( 1 === $step && isset( $args['include_read_entry'] ) ) {
						// The current entry drops out of the next detail's unread results.
						$state['paged'] -= 1;
					}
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
		echo '<label class="logical-forms-entry-empty-toggle"><input type="checkbox" data-show-empty> ' . esc_html__( 'Show empty fields', 'logical-forms' ) . '</label>';
		$this->render_values( $entry, $form, $context );
		echo '<p class="logical-forms-entry-empty-summary">' . esc_html__( 'This entry has no filled fields.', 'logical-forms' ) . '</p>';
	}

	/**
	 * Render one authorized entry as a standalone browser print document.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Owning form.
	 * @param array $context Validated navigation and print surface.
	 *
	 * @return void
	 */
	public function render_print( array $entry, array $form, array $context ): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Referrer-Policy: no-referrer' );

		/* translators: %s: Entry number. */
		$entry_number = sprintf( __( 'Entry #%d', 'logical-forms' ), $entry['id'] );
		$back         = Screen::url( $context['list'], $entry['id'] );
		$style        = 'build/css/entry-print.min.css';
		$script       = 'build/js/entry-print.min.js';
		wp_register_style( 'logical-forms-entry-print', LFORMS_URL . $style, [], (string) filemtime( LFORMS_PATH . $style ) );
		wp_register_script( 'logical-forms-entry-print', LFORMS_URL . $script, [], (string) filemtime( LFORMS_PATH . $script ), true );
		?>
		<!doctype html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<title><?php echo esc_html( $form['title'] . ' · ' . $entry_number ); ?></title>
			<?php wp_print_styles( 'logical-forms-entry-print' ); ?>
		</head>
		<body class="logical-forms-entry-print">
			<div class="logical-forms-entry-print-controls">
				<a href="<?php echo esc_url( $back ); ?>"><?php esc_html_e( 'Back to entry', 'logical-forms' ); ?></a>
				<label><input type="checkbox" data-show-empty> <?php esc_html_e( 'Show empty values', 'logical-forms' ); ?></label>
				<button type="button" data-print-entry hidden><?php esc_html_e( 'Print', 'logical-forms' ); ?></button>
			</div>
			<main class="logical-forms-entry-print-sheet">
				<header>
					<h1><?php echo esc_html( $form['title'] ); ?></h1>
					<p><?php echo esc_html( $entry_number ); ?></p>
					<?php $this->render_information( self::entry_dates( $entry ) ); ?>
				</header>
				<?php $this->render_values( $entry, $form, $context ); ?>
				<p class="logical-forms-entry-print-empty"><?php esc_html_e( 'This entry has no values to print.', 'logical-forms' ); ?></p>
			</main>
			<?php wp_print_scripts( 'logical-forms-entry-print' ); ?>
		</body>
		</html>
		<?php
	}

	/**
	 * Render saved values in form order on the detail and print surfaces.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Owning form.
	 * @param array $context Bounded surface.
	 *
	 * @return void
	 */
	private function render_values( array $entry, array $form, array $context ): void {
		echo '<dl class="logical-forms-entry-values">';
		$ids      = [];
		$print    = 'print' === ( $context['surface'] ?? '' );
		$registry = Loader::fields();

		foreach ( $form['definition']['layout']['rows'] as $row ) {
			$ids = array_merge( $ids, $row['fields'] );
		}

		foreach ( array_unique( array_merge( $ids, array_keys( $form['definition']['fields'] ) ) ) as $id ) {
			$field  = $form['definition']['fields'][ $id ];
			$parent = Layout::parent( $form['definition']['layout'], (int) $id );

			if ( null !== $parent && 'repeater' === $form['definition']['fields'][ $parent ]['type'] && ! array_key_exists( $id, $entry['field_values'] ) ) {
				continue;
			}

			$provider = null !== $registry ? $registry->get( $field['type'] ) : null;

			if ( null !== $provider && $provider->is_display_only() ) {
				continue;
			}

			$present = array_key_exists( $id, $entry['field_values'] );
			$value   = $entry['field_values'][ $id ] ?? '';
			$empty   = ! $present || $this->display->is_empty( $value, $field, $form, (int) $id, $print );
			echo '<div class="logical-forms-entry-value"' . ( $empty ? ' data-empty-value' : '' ) . '><dt>' . esc_html( $this->display->label( $field, '#' . $id ) ) . '</dt><dd>';

			if ( $empty ) {
				echo '<span class="logical-forms-entry-muted">' . esc_html( $present ? __( 'Empty value', 'logical-forms' ) : __( 'No value stored', 'logical-forms' ) ) . '</span>';
			} else {
				echo $this->display->value( $value, $field, $entry, $form, array_replace( $context, [ 'field_id' => $id ] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Passive HTML allowlist in shared formatter.
			}

			echo '</dd></div>';
		}

		echo '</dl>';
	}

	/**
	 * Show saved metadata and guarded management actions together.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Authorized list context.
	 *
	 * @return void
	 */
	public function information( array $entry, array $form, array $context ): void {
		$user     = $entry['user_id'] ? get_userdata( $entry['user_id'] ) : false;
		$statuses = [
			'accepted' => __( 'Inbox', 'logical-forms' ),
			'spam'     => __( 'Spam', 'logical-forms' ),
			'trash'    => __( 'Trash', 'logical-forms' ),
		];
		$values   = self::entry_dates( $entry ) + [
			__( 'Status', 'logical-forms' )     => $statuses[ $entry['status'] ],
			__( 'Read state', 'logical-forms' ) => $entry['is_read'] ? __( 'Read', 'logical-forms' ) : __( 'Unread', 'logical-forms' ),
			__( 'Account', 'logical-forms' )    => $user ? $user->display_name : __( 'Visitor', 'logical-forms' ),
			__( 'Origin', 'logical-forms' )     => 'api' === $entry['origin'] ? __( 'API', 'logical-forms' ) : __( 'Form submission', 'logical-forms' ),
		];
		echo '<div class="logical-forms-entry-information-header"><h2 class="hndle">' . esc_html__( 'Entry details', 'logical-forms' ) . '</h2>';
		$this->edit_action( $entry, $form, $context );
		echo '</div>';
		$this->render_information( $values );
		$this->management( $entry, $context );
	}

	/**
	 * Render the current entry's print and export buttons.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Authorized list context.
	 *
	 * @return void
	 */
	public function actions( array $entry, array $form, array $context ): void {
		$print_url = add_query_arg( 'print_entry', '1', Screen::url( $context['list'], $entry['id'] ) );
		echo '<div class="logical-forms-entry-actions">';

		/**
		 * Render additional buttons in the authorized entry Actions card.
		 *
		 * Hooks: logical_forms_entry_detail_actions and
		 * logical_forms_entry_detail_actions_{$form_id}; global first.
		 *
		 * @param array $entry Current entry.
		 * @param array $form Owning form.
		 * @param array $context Entries navigation context.
		 */
		Display::do_action( 'logical_forms_entry_detail_actions', $form['id'], $entry, $form, $context );
		echo '<a class="button logical-forms-entry-print-link" href="' . esc_url( $print_url ) . '">' . esc_html__( 'Print entry', 'logical-forms' ) . '</a>';
		echo '<form class="logical-forms-entry-csv" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="lforms_entry_csv"><input type="hidden" name="entry_id" value="' . esc_attr( (string) $entry['id'] ) . '">';
		wp_nonce_field( 'lforms_entry_csv_' . $entry['id'], '_wpnonce', false );
		echo '<button class="button" type="submit">' . esc_html__( 'Download CSV', 'logical-forms' ) . '</button></form></div>';
	}

	/**
	 * Render the entry editor control beside the Entry details card title.
	 *
	 * @param array $entry Saved entry.
	 * @param array $form Current form.
	 * @param array $context Authorized list context.
	 * @return void
	 */
	private function edit_action( array $entry, array $form, array $context ): void {
		if ( ! current_user_can( 'manage_options' ) || 'trash' === $entry['status'] || 'trash' === $form['status'] ) {
			return;
		}

		if ( apply_filters( 'logical_forms_entry_editor_available', false ) ) {
			/**
			 * Render the editor control only after capability, status and editor-availability guards.
			 *
			 * Hooks: logical_forms_entry_detail_edit_action and
			 * logical_forms_entry_detail_edit_action_{$form_id}; global first.
			 * Scoped runs for nonzero form IDs only.
			 *
			 * @param array $entry Current entry.
			 * @param array $form Owning form.
			 * @param array $context Authorized navigation context.
			 */
			Display::do_action( 'logical_forms_entry_detail_edit_action', $form['id'], $entry, $form, $context );
			return;
		}

		echo '<a class="button" href="' . esc_url( ProPreview::action()['url'] ) . '" data-logical-forms-modal="pro-entry_edit" aria-haspopup="dialog" aria-controls="logical-forms-modal">' . esc_html__( 'Edit entry', 'logical-forms' ) . ' <span class="logical-forms-entry-pro-badge">' . esc_html__( 'Pro', 'logical-forms' ) . '</span></a>';
	}

	/**
	 * Format the timestamps shared by entry details and print.
	 *
	 * @param array $entry Saved entry.
	 *
	 * @return array Localized labels and dates.
	 */
	private static function entry_dates( array $entry ): array {
		$values = [ __( 'Submitted', 'logical-forms' ) => Display::date( $entry['created_at'] ) ];

		if ( $entry['updated_at'] !== $entry['created_at'] ) {
			$values[ __( 'Last updated', 'logical-forms' ) ] = Display::date( $entry['updated_at'] );
		}

		return $values;
	}

	/**
	 * Render a description list of entry metadata.
	 *
	 * @param array $values Labels and corresponding plain text values.
	 *
	 * @return void
	 */
	private function render_information( array $values ): void {
		echo '<dl class="logical-forms-entry-information">';

		foreach ( $values as $label => $value ) {
			echo '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $value ) . '</dd>';
		}

		echo '</dl>';
	}

	/**
	 * Render the native entry status and lifecycle commands.
	 *
	 * @param array $entry Saved entry.
	 * @param array $context Authorized list context.
	 *
	 * @return void
	 */
	private function management( array $entry, array $context ): void {
		echo '<form class="logical-forms-entry-management" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-entry-command>';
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
		$first    = array_key_first( $commands );

		foreach ( $commands as $command => $label ) {
			echo '<p>';

			if ( $command !== $first ) {
				echo '<span class="logical-forms-entry-command-separator" aria-hidden="true">·</span>';
			}

			echo Screen::button( $command, $entry, $label ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native command markup.
		}

		if ( 'trash' === $entry['status'] ) {
			echo '<label class="logical-forms-entry-confirm"><input type="checkbox" name="confirm_delete" value="yes"> ' . esc_html__( 'I confirm permanent deletion. This cannot be undone.', 'logical-forms' ) . '</label>';
		}

		echo '</form>';
	}
}
