<?php
/**
 * Protected Entries routing, query context and native management commands.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\Http\RequestFields;
use LogicalForms\API;
use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Export\Entries as EntryExporter;
use LogicalForms\Loader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt the existing entry API without another persistence or field value-edit route.
 */
final class Screen {

	/**
	 * Owned controls for native entry commands.
	 *
	 * @var string[]
	 */
	private const COMMAND_KEYS = [
		'action',
		'list_state',
		'detail',
		'single',
		'command',
		'command2',
		'selected',
		'proof',
		'_wpnonce',
		'_wp_http_referer',
		'confirm_delete',
		'columns',
		'opened',
	];

	/**
	 * Shared read-only field formatting.
	 *
	 * @var Display
	 */
	private Display $display;

	/**
	 * Receive shared field presentation.
	 *
	 * @param Display $display Field display adapter.
	 */
	public function __construct( Display $display ) {
		$this->display = $display;
	}

	/**
	 * Register the native POST adapter independently of page rendering.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'admin_post_lforms_entry_csv', [ $this, 'download_csv' ] );
		add_action( 'admin_post_lforms_entry_note', [ Notes::class, 'handle' ] );
		add_action( 'admin_post_lforms_entry_activity_delete', [ Activity::class, 'handle_delete' ] );
		add_action(
			'admin_post_lforms_entries',
			[
				$this,
				'handle',
			]
		);
	}

	/**
	 * Download exactly the entry selected on the detail screen.
	 *
	 * @return void
	 */
	public function download_csv(): void {
		$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );
		$nonce  = RequestFields::post_nonce();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Strict integer validation and entry-bound proof below.
		$id = self::integer( wp_unslash( $_POST['entry_id'] ?? '' ) );

		if ( 'POST' !== $method || ! current_user_can( 'manage_options' ) || ! $id || ! wp_verify_nonce( $nonce, 'lforms_entry_csv_' . $id ) ) {
			wp_die( esc_html__( 'This entry export could not be verified.', 'logical-forms' ), '', [ 'response' => 403 ] );
		}

		$entry = API::get_entry( $id );

		if ( is_wp_error( $entry ) ) {
			wp_die( esc_html( $entry->get_error_message() ), '', [ 'response' => (int) ( $entry->get_error_data()['status'] ?? 400 ) ] );
		}

		$exporter = new EntryExporter( Loader::forms(), Loader::entries(), Loader::fields() );
		$result   = $exporter->download(
			[
				'form_id' => $entry['form_id'],
				'args'    => [
					'query' => [
						'id_after'   => $id - 1,
						'id_through' => $id,
						'status'     => 'all',
						'is_test'    => $entry['is_test'],
					],
				],
			]
		);
		wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => 400 ] );
	}

	/**
	 * Return a local route with only validated context keys.
	 *
	 * @param array $state Prepared list context.
	 * @param int   $entry_id Optional detail identity.
	 *
	 * @return string Local Entries URL.
	 */
	public static function url( array $state = [], int $entry_id = 0 ): string {
		$query_parameters = [
			'form_id',
			'context',
			'view',
			'paged',
			'per_page',
			'orderby',
			'order',
			'search',
			'field',
			'compare',
			'after',
			'before',
		];
		$args             = array_intersect_key( $state, array_flip( $query_parameters ) );
		$args['page']     = 'logical-forms-entries';

		if ( $entry_id ) {
			$args['entry_id'] = $entry_id;
		} elseif ( isset( $args['order'] ) ) {
			// WP_List_Table uses lowercase directions to toggle the current column.
			$args['order'] = strtolower( $args['order'] );
		}

		// Encode new values once so the Equals operator and literal search characters survive navigation.
		return add_query_arg( rawurlencode_deep( $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * Link from a form's workspace without changing the global Entries picker.
	 *
	 * @param int $form_id Saved form identity.
	 *
	 * @return string Contextual Entries URL.
	 */
	public static function form_url( int $form_id ): string {
		return self::url(
			[
				'form_id' => $form_id,
				'context' => 'form',
			]
		);
	}

	/**
	 * Reject malformed IDs instead of coercing negative or decimal values.
	 *
	 * @param mixed $value Candidate positive integer.
	 * @param bool  $zero Permit zero for optional identities.
	 *
	 * @return int|null Integer or invalid.
	 */
	public static function integer( $value, bool $zero = false ): ?int {
		$min = $zero ? 0 : 1;
		return ( is_int( $value ) || is_string( $value ) ) && preg_match( '/^\d+$/D', (string) $value ) && false !== filter_var(
			$value,
			FILTER_VALIDATE_INT,
			[
				'options' => [
					'min_range' => $min,
				],
			]
		) ? (int) $value : null;
	}

	/**
	 * Parse inert navigation state; all domain query options remain validated.
	 *
	 * @param array $input Unslashed request values.
	 *
	 * @return array|\WP_Error Bounded list context.
	 */
	public static function state( array $input ) {
		$state        = [
			'form_id'  => 0,
			'context'  => '',
			'view'     => 'inbox',
			'paged'    => 1,
			'per_page' => 20,
			'orderby'  => 'created_at',
			'order'    => 'DESC',
			'search'   => '',
			'field'    => 0,
			'compare'  => 'contains',
			'after'    => '',
			'before'   => '',
		];
		$allowed_keys = [
			'form_id',
			'field',
		];

		foreach ( $state as $key => $default ) {
			$value = $input[ $key ] ?? $default;

			if ( is_int( $default ) ) {
				$value = self::integer(
					$value,
					in_array( $key, $allowed_keys, true )
				);
			} elseif ( ! is_string( $value ) ) {
				return self::invalid();
			}

			if ( null === $value ) {
				return self::invalid();
			}

			$state[ $key ] = $value;
		}

		// Normalize native table links before validating the query direction.
		$state['order'] = strtoupper( $state['order'] );

		// Choice controls are a GET-form adapter; links and commands retain only search.
		if ( '=' === $state['compare'] && $state['field'] && isset( $input['search_choice'], $input['choice_field'] ) ) {
			$choice_field = self::integer( $input['choice_field'], true );
			$choice       = $input['search_choice'];

			if ( null === $choice_field || ! is_string( $choice ) ) {
				return self::invalid();
			}

			if ( $choice_field === $state['field'] ) {
				if ( str_starts_with( $choice, 'value:' ) ) {
					$state['search'] = substr( $choice, 6 );
				} elseif ( '' === $choice ) {
					$state['search'] = '';
				} elseif ( 'custom' !== $choice ) {
					return self::invalid();
				}
			}
		}

		$allowed_contexts     = [
			'',
			'form',
		];
		$allowed_views        = [
			'inbox',
			'unread',
			'spam',
			'trash',
		];
		$allowed_order_fields = [
			'id',
			'created_at',
			'updated_at',
		];
		$allowed_orders       = [
			'ASC',
			'DESC',
		];
		$allowed_compares     = [
			'=',
			'starts_with',
			'contains',
		];

		if (
			! in_array( $state['context'], $allowed_contexts, true )
			|| ( 'form' === $state['context'] && ! $state['form_id'] )
			|| $state['paged'] > 1000000
			|| $state['per_page'] > 100
			|| strlen( $state['search'] ) > 500
			|| sanitize_text_field( $state['search'] ) !== $state['search']
			|| ! in_array( $state['view'], $allowed_views, true )
			|| ! in_array( $state['orderby'], $allowed_order_fields, true )
			|| ! in_array( $state['order'], $allowed_orders, true )
			|| ! in_array( $state['compare'], $allowed_compares, true )
			|| ( ! $state['form_id'] && ( '' !== $state['search'] || $state['field'] ) )
		) {
			return self::invalid();
		}

		$keys = [
			'after',
			'before',
		];

		foreach ( $keys as $key ) {
			if ( '' === $state[ $key ] ) {
				continue;
			}

			$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $state[ $key ], wp_timezone() );

			if ( ! $date || $date->format( 'Y-m-d' ) !== $state[ $key ] ) {
				return self::invalid();
			}
		}

		return $state['after'] && $state['before'] && $state['after'] > $state['before'] ? self::invalid() : $state;
	}

	/**
	 * Supply a controlled, translatable argument failure.
	 *
	 * @return \WP_Error Invalid request.
	 */
	public static function invalid(): \WP_Error {
		return new \WP_Error( 'logical_forms_entries_request', __( 'This Entries request is invalid. Reload the page and try again.', 'logical-forms' ) );
	}

	/**
	 * Supply the bounded extension context without raw requests or credentials.
	 *
	 * @param array  $state Validated navigation.
	 * @param string $surface List/detail/action surface.
	 *
	 * @return array Public extension context.
	 */
	public static function context( array $state, string $surface = 'list' ): array {
		return [
			'screen'  => 'logical-forms-entries',
			'surface' => $surface,
			'list'    => $state,
		];
	}

	/**
	 * Resolve current summary fields, independently of form edit versions.
	 *
	 * @param array|null $form Selected form.
	 *
	 * @return array Selected numeric field IDs.
	 */
	public static function columns( ?array $form ): array {
		if ( ! $form ) {
			return [];
		}

		$fields   = [];
		$registry = Loader::fields();

		foreach ( $form['definition']['fields'] as $id => $field ) {
			$provider = null !== $registry ? $registry->get( $field['type'] ) : null;

			if ( null === $provider || ! $provider->is_display_only() ) {
				$fields[] = $id;
			}
		}

		$saved = get_user_meta( get_current_user_id(), 'lforms_entry_columns_' . $form['id'], true );
		return is_array( $saved ) ? array_values( array_intersect( $fields, $saved ) ) : array_slice( $fields, 0, 3 );
	}

	/**
	 * Translate list controls into supported domain query arguments.
	 *
	 * @param array      $state Validated list state.
	 * @param array|null $form Selected form.
	 * @param array|null $search_fields Optional fixed summary-search identities for export.
	 * @param array|null $entry Entry being viewed in the list context.
	 *
	 * @return array|\WP_Error Native query arguments.
	 */
	public static function query_args( array $state, ?array $form, ?array $search_fields = null, ?array $entry = null ) {
		$allowed_views_2 = [
			'inbox',
			'unread',
		];
		$args            = [
			'form_id'  => $state['form_id'] ? $state['form_id'] : null,
			'status'   => in_array( $state['view'], $allowed_views_2, true ) ? 'accepted' : $state['view'],
			'is_read'  => 'unread' === $state['view'] ? false : null,
			'page'     => $state['paged'],
			'per_page' => $state['per_page'],
			'orderby'  => $state['orderby'],
			'order'    => $state['order'],
			'include'  => $form ? 'full' : 'summary',
		];
		$query_keys      = [
			'after'  => 'created_after',
			'before' => 'created_before',
		];

		foreach ( $query_keys as $key => $query_key ) {
			if ( $state[ $key ] ) {
				$date               = new \DateTimeImmutable( $state[ $key ], wp_timezone() );
				$args[ $query_key ] = ( 'before' === $key ? $date->modify( '+1 day' ) : $date )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
			}
		}

		if ( $state['field'] ) {
			$field = $form['definition']['fields'][ $state['field'] ] ?? null;

			if ( null === $field ) {
				return self::invalid();
			}

			$registry = Loader::fields();
			$provider = null !== $registry ? $registry->get( $field['type'] ) : null;

			if ( null !== $provider && $provider->is_display_only() ) {
				return self::invalid();
			}
		}

		if ( '' !== $state['search'] ) {
			$ids = $state['field'] ? [
				$state['field'],
			] : ( $search_fields ?? self::columns( $form ) );

			if ( ! $ids ) {
				return self::invalid();
			}

			$clauses = [];

			foreach ( $ids as $key => $id ) {
				$clauses[ $key ] = [
					'field'   => $id,
					'compare' => $state['compare'],
					'value'   => $state['search'],
				];
			}

			$args['field_query'] = [
				'relation' => 'OR',
				'clauses'  => $clauses,
			];
		}

		/**
		 * Filter list query arguments before validation; protected form and projection stay fixed.
		 *
		 * Hooks: logical_forms_admin_entries_query_args and
		 * logical_forms_admin_entries_query_args_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $args Query arguments.
		 * @param array $context Authorized list context.
		 */
		$filtered = Display::apply_filters( 'logical_forms_admin_entries_query_args', $args, $state['form_id'], self::context( $state ) );

		if ( ! is_array( $filtered ) ) {
			return self::invalid();
		}

		// Form scope and full/summary projection belong to the authorized screen.
		$filtered['form_id'] = $args['form_id'];
		$filtered['include'] = $args['include'];

		if ( false === ( $filtered['is_read'] ?? null ) && ! empty( $entry['is_read'] ) ) {
			$filtered['include_read_entry'] = $entry['id'];
		}

		return $filtered;
	}

	/**
	 * Prepare the screen before the shared shell outputs anything.
	 *
	 * @return array|\WP_Error Shell data or controlled failure.
	 */
	public function load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_forbidden', __( 'You cannot view entries.', 'logical-forms' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation; writes have a separate POST adapter.
		$keys = [
			'form_id',
			'context',
			'view',
			'paged',
			'per_page',
			'orderby',
			'order',
			'search',
			'field',
			'compare',
			'after',
			'before',
			'search_choice',
			'choice_field',
			'entry_id',
			'print_entry',
			'entry_view',
			'refresh_filters',
			'receipt',
			'edit',
			'field_values',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Inert navigation and flags are validated before protected reads.
		$input = wp_unslash( array_intersect_key( $_GET, array_flip( $keys ) ) );
		$state = self::state( $input );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$id = self::integer( $input['entry_id'] ?? 0, true );

		if ( null === $id || isset( $input['edit'] ) || isset( $input['field_values'] ) ) {
			return self::invalid();
		}

		$print = array_key_exists( 'print_entry', $input );

		if ( $print ) {
			$method = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) );

			if ( ! $id || '1' !== $input['print_entry'] || 'GET' !== $method ) {
				return self::invalid();
			}
		}

		$entry = $id ? API::get_entry( $id ) : null;

		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		$form = $entry ? API::get_form( $entry['form_id'] ) : ( $state['form_id'] ? API::get_form( $state['form_id'] ) : null );

		if ( is_wp_error( $form ) || ( $entry && $state['form_id'] && $entry['form_id'] !== $state['form_id'] ) ) {
			return is_wp_error( $form ) ? $form : self::invalid();
		}

		if ( $print ) {
			( new Detail( $this->display ) )->render_print( $entry, $form, self::context( $state, 'print' ) );
			exit;
		}

		$context     = self::context( $state, $entry ? 'detail' : 'list' );
		$detail_view = null;
		$view_name   = $input['entry_view'] ?? '';

		if ( isset( $input['entry_view'] ) ) {
			if ( ! $entry || ! is_string( $view_name ) || ! preg_match( '/^[a-z][a-z0-9_-]*$/D', $view_name ) ) {
				return self::invalid();
			}

			/**
			 * Prepare an alternate authorized entry view before admin output.
			 *
			 * Hooks: logical_forms_entry_detail_view and
			 * logical_forms_entry_detail_view_{$form_id}; global first.
			 *
			 * @param callable|null $detail_view Prepared renderer.
			 * @param string $view_name Requested view key.
			 * @param array $entry Current entry.
			 * @param array $form Owning form.
			 * @param array $context Entries navigation context.
			 */
			$detail_view = Display::apply_filters( 'logical_forms_entry_detail_view', null, $form['id'], $view_name, $entry, $form, $context );

			if ( is_wp_error( $detail_view ) || ! is_callable( $detail_view ) ) {
				return is_wp_error( $detail_view ) ? $detail_view : self::invalid();
			}
		}

		$list_form = $state['form_id'] ? $form : null;
		$result    = null;

		if ( null === $detail_view ) {
			$args   = self::query_args( $state, $list_form, null, $entry );
			$result = is_wp_error( $args ) ? $args : API::query_entries( $args );

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$filters_open = '1' === ( $input['refresh_filters'] ?? '' );
		$feedback     = null;
		$receipt      = $input['receipt'] ?? '';

		if ( is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt ) ) {
			$feedback = get_transient( 'lforms_entries_' . get_current_user_id() . '_' . $receipt );
			delete_transient( 'lforms_entries_' . get_current_user_id() . '_' . $receipt );
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );

		if ( ! $entry ) {
			add_filter( 'admin_body_class', [ $this, 'list_body_class' ] );
		} else {
			add_filter( 'admin_body_class', [ $this, 'detail_body_class' ] );
		}

		wp_enqueue_style( 'logical-forms-entries', LFORMS_URL . 'build/css/entries.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/entries.min.css' ) );
		wp_enqueue_script( 'logical-forms-entries', LFORMS_URL . 'build/js/entries.min.js', [ 'jquery' ], (string) filemtime( LFORMS_PATH . 'build/js/entries.min.js' ), true );

		if ( $form ) {
			FormHeader::enqueue();
			add_filter( 'admin_body_class', [ $this, 'form_body_class' ] );
		}

		/**
		 * Prepare assets after authorized screen preparation and enqueueing, before output.
		 *
		 * Hooks: logical_forms_entry_admin_load and
		 * logical_forms_entry_admin_load_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param array $context Authorized screen context.
		 */
		Display::do_action( 'logical_forms_entry_admin_load', $entry ? $entry['form_id'] : $state['form_id'], $context );
		return [
			'data' => compact( 'state', 'entry', 'form', 'result', 'context', 'feedback', 'filters_open', 'detail_view' ),
		];
	}

	/**
	 * Add the existing management presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the management scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' logical-forms-management-screen';
	}

	/**
	 * Scope the list layout without changing entry detail screens.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the entry list scope.
	 */
	public function list_body_class( $classes ): string {
		return $classes . ' logical-forms-entries-list-screen';
	}

	/**
	 * Scope entry detail presentation without changing other admin pages.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the entry detail scope.
	 */
	public function detail_body_class( $classes ): string {
		return $classes . ' logical-forms-entries-detail-screen';
	}

	/**
	 * Add the existing form-specific Entries presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the form-specific Entries scope.
	 */
	public function form_body_class( $classes ): string {
		return $classes . ' logical-forms-form-entries-screen';
	}

	/**
	 * Render one authorized page inside the unchanged shared shell.
	 *
	 * @param array $view Shell view.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
		$data = $view['data'];
		echo '<div class="logical-forms-entries" data-entries-root data-entry-id="' . esc_attr( (string) ( $data['entry']['id'] ?? 0 ) ) . '" data-confirm-delete-message="' . esc_attr__( 'Check the confirmation box before deleting entries permanently.', 'logical-forms' ) . '">';

		if ( $data['form'] ) {
			FormHeader::render(
				$data['form'],
				'entries',
				static function () use ( $data ): void {
					if ( 'trash' !== $data['form']['status'] ) {
						FormHeader::publishing_actions( $data['form'] );
					}
				}
			);

			if ( $data['entry'] ) {
				echo '<h1 class="screen-reader-text">' . esc_html__( 'Form entries', 'logical-forms' ) . '</h1>';
			}
		}

		echo '<div class="logical-forms-entry-content">';

		if ( $data['feedback'] ) {
			$feedback = $data['feedback'];
			$style    = 'success';
			$role     = 'status';

			if ( $feedback['failures'] ) {
				$style = $feedback['succeeded'] ? 'warning' : 'error';
				$role  = 'alert';
			}

			echo '<div class="logical-forms-entries-feedback logical-forms-notice logical-forms-notice--' . esc_attr( $style ) . '" role="' . esc_attr( $role ) . '" data-entry-result="' . esc_attr( wp_json_encode( $feedback ) ) . '"><p>' . esc_html( $feedback['message'] ) . '</p>';

			if ( ! empty( $feedback['bulk'] ) ) {
				foreach ( $feedback['failures'] as $failure ) {
					echo '<p>' . esc_html( '#' . $failure['id'] . ': ' . $failure['message'] ) . '</p>';
				}
			}

			echo '</div>';
		}

		if ( $data['detail_view'] ) {
			$data['detail_view']();
		} elseif ( $data['entry'] ) {
			$entry = $data['entry'];

			if ( ! $data['feedback'] && ! $entry['is_read'] && 'trash' !== $entry['status'] && ! ActionRuns::receipt( $entry ) ) {
				echo '<form hidden method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-entry-command data-entry-mark-read>';
				self::hidden( $data['state'], $entry['id'] );
				echo '<input type="hidden" name="opened" value="1">';
				echo self::button( 'read', $entry, __( 'Mark read', 'logical-forms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped native command markup.
				echo '</form>';
			}

			( new Detail( $this->display ) )->render( $data );
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
			$table = new ListTable( $data, $this->display );
			$table->prepare_items();
			/**
			 * Render immediately before the authorized entries table.
			 *
			 * Hooks: logical_forms_entry_list_before and
			 * logical_forms_entry_list_before_{$form_id}; global first.
			 * Scoped runs for nonzero form IDs only.
			 *
			 * @param array $context Authorized list context.
			 */
			Display::do_action( 'logical_forms_entry_list_before', $data['state']['form_id'], $data['context'] );
			$table->render();
			/**
			 * Render immediately after the authorized entries table.
			 *
			 * Hooks: logical_forms_entry_list_after and
			 * logical_forms_entry_list_after_{$form_id}; global first.
			 * Scoped runs for nonzero form IDs only.
			 *
			 * @param array $context Authorized list context.
			 */
			Display::do_action( 'logical_forms_entry_list_after', $data['state']['form_id'], $data['context'] );
		}

		echo '</div></div>';
	}

	/**
	 * Render a version-bound single action inside an existing POST form.
	 *
	 * @param string $command Allowlisted management operation.
	 * @param array  $entry Saved entry.
	 * @param string $label Button text.
	 *
	 * @return string Escaped native button.
	 */
	public static function button( string $command, array $entry, string $label ): string {
		$value = implode(
			':',
			[
				$command,
				$entry['id'],
				$entry['version'],
				wp_create_nonce( 'lforms_entry_' . $command . '_' . $entry['id'] . '_' . $entry['version'] ),
			]
		);
		return '<button class="button-link" type="submit" name="single" value="' . esc_attr( $value ) . '"' . ( 'delete' === $command ? ' data-entry-delete' : '' ) . '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Carry only validated list state through native POST/redirect.
	 *
	 * @param array $state Validated list state.
	 * @param int   $detail Detail route to retain, or zero.
	 *
	 * @return void
	 */
	public static function hidden( array $state, int $detail = 0 ): void {
		echo '<input type="hidden" name="action" value="lforms_entries"><input type="hidden" name="list_state" value="' . esc_attr( wp_json_encode( $state ) ) . '"><input type="hidden" name="detail" value="' . esc_attr( (string) $detail ) . '">';
	}

	/**
	 * Verify and perform one basic command; never accept submitted field values.
	 *
	 * @param string $command Operation.
	 * @param int    $id Entry ID.
	 * @param int    $version Held entry version.
	 * @param string $nonce Target and command bound proof.
	 * @param array  $state Validated screen context.
	 *
	 * @return array|true|\WP_Error Existing API result.
	 */
	public function perform( string $command, int $id, int $version, string $nonce, array $state ) {
		$allowed_commands = [
			'read',
			'unread',
			'trash',
			'restore',
			'restore_spam',
			'spam',
			'inbox',
			'delete',
		];

		if (
			! current_user_can( 'manage_options' )
			|| ! in_array( $command, $allowed_commands, true )
			|| ! wp_verify_nonce( sanitize_text_field( $nonce ), 'lforms_entry_' . $command . '_' . $id . '_' . $version )
		) {
			return self::invalid();
		}

		$entry = API::get_entry( $id );

		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		if ( $entry['version'] !== $version || ( $state['form_id'] && $state['form_id'] !== $entry['form_id'] ) ) {
			return new \WP_Error( 'logical_forms_entry_conflict', __( 'This entry changed. Reload before trying again.', 'logical-forms' ) );
		}

		$context              = self::context( $state, 'action' );
		$context['operation'] = $command;
		/**
		 * Validate an authorized command before writes; only true permits the operation.
		 *
		 * Hooks: logical_forms_entry_admin_action_validation and
		 * logical_forms_entry_admin_action_validation_{$form_id}; global first.
		 * Scoped runs for nonzero form IDs only.
		 *
		 * @param bool|\WP_Error $allowed Validation decision.
		 * @param string $command Native command.
		 * @param array $entry Current entry.
		 * @param array $context Authorized command context.
		 */
		$allowed = Display::apply_filters( 'logical_forms_entry_admin_action_validation', true, $entry['form_id'], $command, $entry, $context );

		if ( true !== $allowed ) {
			return is_wp_error( $allowed ) ? $allowed : self::invalid();
		}

		$allowed_commands_2 = [
			'restore',
			'restore_spam',
		];

		if ( in_array( $command, $allowed_commands_2, true ) ) {
			return API::restore_entry( $id, 'restore' === $command ? 'accepted' : 'spam', $version );
		}

		if ( 'delete' === $command ) {
			return 'trash' === $entry['status'] ? API::delete_entry( $id, $version ) : self::invalid();
		}

		if ( 'trash' === $entry['status'] ) {
			return self::invalid();
		}

		if ( 'trash' === $command ) {
			return API::trash_entry( $id, $version );
		}

		$allowed_commands_3 = [
			'read',
			'unread',
		];

		return API::update_entry(
			$id,
			in_array( $command, $allowed_commands_3, true ) ? [
				'is_read' => 'read' === $command,
			] : [
				'status' => 'spam' === $command ? 'spam' : 'accepted',
			],
			$version
		);
	}

	/**
	 * Validate native POST input and return verified result feedback.
	 *
	 * @param array $input Unslashed input.
	 *
	 * @return array|\WP_Error Receipt data and safe return state.
	 */
	public function process( array $input ) {
		$allowed_input_keys = self::COMMAND_KEYS;

		if ( ! current_user_can( 'manage_options' ) || array_diff( array_keys( $input ), $allowed_input_keys ) ) {
			return self::invalid();
		}

		$state  = isset( $input['list_state'] ) && is_string( $input['list_state'] ) ? json_decode( $input['list_state'], true ) : null;
		$state  = is_array( $state ) ? self::state( $state ) : self::invalid();
		$detail = self::integer( $input['detail'] ?? 0, true );

		if ( is_wp_error( $state ) || null === $detail ) {
			return self::invalid();
		}

		$opened = array_key_exists( 'opened', $input );

		if ( $opened && ( '1' !== $input['opened'] || ! $detail || ! is_string( $input['single'] ?? null ) || isset( $input['command'] ) ) ) {
			return self::invalid();
		}

		if ( 'columns' === ( $input['command'] ?? '' ) ) {
			$nonce = $input['_wpnonce'] ?? '';
			$form  = API::get_form( $state['form_id'] );
			$ids   = is_array( $input['columns'] ?? [] ) ? array_map( [ self::class, 'integer' ], $input['columns'] ?? [] ) : null;

			if (
				! is_string( $nonce )
				|| ! wp_verify_nonce( sanitize_text_field( $nonce ), 'lforms_entry_columns_' . $state['form_id'] )
				|| is_wp_error( $form )
				|| ! is_array( $ids )
				|| count( $ids ) > 3
				|| in_array( null, $ids, true )
				|| array_diff( $ids, array_keys( $form['definition']['fields'] ) )
			) {
				return self::invalid();
			}

			update_user_meta( get_current_user_id(), 'lforms_entry_columns_' . $form['id'], array_values( array_unique( $ids ) ) );
			return compact( 'state', 'detail' ) + [
				'message'   => __( 'Entry columns saved.', 'logical-forms' ),
				'succeeded' => [],
				'failures'  => [],
			];
		}

		$targets = [];
		$command = '';
		$bulk    = ! isset( $input['single'] ) || ! is_string( $input['single'] );

		if ( ! $bulk ) {
			$parts = explode( ':', $input['single'] );

			if ( 4 !== count( $parts ) || null === self::integer( $parts[1] ) || null === self::integer( $parts[2] ) ) {
				return self::invalid();
			}

			$command   = $parts[0];
			$targets[] = [
				'id'      => (int) $parts[1],
				'version' => (int) $parts[2],
				'nonce'   => $parts[3],
			];
		} else {
			$command  = '-1' !== ( $input['command'] ?? '-1' ) ? ( $input['command'] ?? '' ) : ( $input['command2'] ?? '' );
			$nonce    = $input['_wpnonce'] ?? '';
			$selected = $input['selected'] ?? [];

			if (
				! is_string( $command )
				|| ! is_string( $nonce )
				|| ! wp_verify_nonce( sanitize_text_field( $nonce ), 'lforms_entries_bulk' )
				|| ! is_array( $selected )
				|| ! array_is_list( $selected )
				|| ! $selected
				|| count( $selected ) > 100
				|| ! is_array( $input['proof'] ?? null )
			) {
				return self::invalid();
			}

			foreach ( array_unique( $selected, SORT_REGULAR ) as $target ) {
				$parts = is_string( $target ) ? explode( ':', $target ) : [];

				if ( 2 !== count( $parts ) || null === self::integer( $parts[0] ) || null === self::integer( $parts[1] ) ) {
					return self::invalid();
				}

				$id     = (int) $parts[0];
				$proofs = $input['proof'][ $id ] ?? null;
				$proof  = is_array( $proofs ) ? ( $proofs[ $command ] ?? null ) : null;

				if ( ! is_string( $proof ) ) {
					return self::invalid();
				}

				$targets[] = [
					'id'      => $id,
					'version' => (int) $parts[1],
					'nonce'   => $proof,
				];
			}
		}

		$allowed_commands_4 = [
			'read',
			'unread',
			'trash',
			'restore',
			'restore_spam',
			'spam',
			'inbox',
			'delete',
		];

		if ( ! in_array( $command, $allowed_commands_4, true ) ) {
			return self::invalid();
		}

		if ( $opened && ( 'read' !== $command || $targets[0]['id'] !== $detail ) ) {
			return self::invalid();
		}

		if ( 'delete' === $command && 'yes' !== ( $input['confirm_delete'] ?? '' ) ) {
			return new \WP_Error( 'logical_forms_entry_confirmation', __( 'Confirm permanent deletion before continuing.', 'logical-forms' ) );
		}

		$succeeded = [];
		$failures  = [];

		foreach ( $targets as $target ) {
			$result = $this->perform( $command, $target['id'], $target['version'], $target['nonce'], $state );

			if ( is_wp_error( $result ) ) {
				$failures[] = [
					'id'      => $target['id'],
					'version' => $target['version'],
					'code'    => $result->get_error_code(),
					'message' => $result->get_error_message(),
				];
			} else {
				$succeeded[] = $target['id'];
			}
		}

		if ( 'delete' === $command && in_array( $detail, $succeeded, true ) ) {
			$detail = 0;
		}

		return compact( 'state', 'detail', 'succeeded', 'failures', 'opened', 'bulk' ) + [
			'message'   => self::command_message( $command, $bulk, count( $succeeded ), $failures ),
			'operation' => $command,
		];
	}

	/**
	 * Describe a single command or summarize a bulk operation.
	 *
	 * @param string $command Verified management command.
	 * @param bool   $bulk Whether the command was submitted in bulk.
	 * @param int    $updated Number of successful operations.
	 * @param array  $failures Verified failure details.
	 *
	 * @return string Result message.
	 */
	private static function command_message( string $command, bool $bulk, int $updated, array $failures ): string {
		if ( ! $bulk ) {
			$messages = [
				'read'         => __( 'Entry marked as read.', 'logical-forms' ),
				'unread'       => __( 'Entry marked as unread.', 'logical-forms' ),
				'trash'        => __( 'Entry moved to Trash.', 'logical-forms' ),
				'restore'      => __( 'Entry restored to Inbox.', 'logical-forms' ),
				'restore_spam' => __( 'Entry restored to Spam.', 'logical-forms' ),
				'spam'         => __( 'Entry marked as spam.', 'logical-forms' ),
				'inbox'        => __( 'Entry moved to Inbox.', 'logical-forms' ),
				'delete'       => __( 'Entry permanently deleted.', 'logical-forms' ),
			];
			return $failures ? $failures[0]['message'] : $messages[ $command ];
		}

		if ( ! $failures ) {
			/* translators: %d: Number of updated entries. */
			return sprintf( _n( '%d entry updated.', '%d entries updated.', $updated, 'logical-forms' ), $updated );
		}

		/* translators: 1: Success count, 2: Failure count. */
		return sprintf( _n( '%1$d entry updated; %2$d failed.', '%1$d entries updated; %2$d failed.', $updated, 'logical-forms' ), $updated, count( $failures ) );
	}

	/**
	 * Execute a guarded POST and redirect with a user-bound, short-lived receipt.
	 *
	 * @return void
	 */
	public function handle(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die(
				esc_html__( 'Use a POST request for entry management.', 'logical-forms' ),
				'',
				[ 'response' => 405 ]
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process verifies native shape, operation/entry-bound nonces and capabilities before every write.
		$unexpected_keys = array_diff( array_keys( $_POST ), self::COMMAND_KEYS );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native processor verifies proof and permissions before any command.
		$input  = wp_unslash( array_intersect_key( $_POST, array_flip( self::COMMAND_KEYS ) ) );
		$result = $unexpected_keys ? self::invalid() : $this->process( $input );

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[ 'response' => 400 ]
			);
		}

		$url = self::url( $result['state'], $result['detail'] );

		if ( ! empty( $result['opened'] ) && ! $result['failures'] ) {
			wp_safe_redirect( $url, 303 );
			exit;
		}

		self::redirect_with_feedback( $url, $result );
	}

	/**
	 * Return to Entries with feedback scoped to the current user.
	 *
	 * @param string $url Validated Entries URL.
	 * @param array  $result Message, successful IDs and failures.
	 *
	 * @return void
	 */
	public static function redirect_with_feedback( string $url, array $result ): void {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'lforms_entries_' . get_current_user_id() . '_' . $token, $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'receipt', $token, $url ), 303 );
		exit;
	}
}
