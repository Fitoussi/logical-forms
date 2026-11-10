<?php
/**
 * Protected Entries routing, query context and native management commands.
 *
 * @package LogicalForms\Admin\Entries
 */

namespace LogicalForms\Admin\Entries;

use LogicalForms\API;
use LogicalForms\Admin\Forms\Header as FormHeader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt the existing entry API without another persistence or field value-edit route.
 */
final class Screen {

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
		add_action(
			'admin_post_lforms_entries',
			[
				$this,
				'handle',
			]
		);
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
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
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

		$fields = [];

		foreach ( $form['definition']['fields'] as $id => $field ) {
			if ( ! \LogicalForms\Loader::fields()?->get( $field['type'] )?->is_display_only() ) {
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
	 *
	 * @return array|\WP_Error Native query arguments.
	 */
	public static function query_args( array $state, ?array $form, ?array $search_fields = null ) {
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

		if (
			$state['field']
			&& ( ! isset( $form['definition']['fields'][ $state['field'] ] ) || \LogicalForms\Loader::fields()?->get( $form['definition']['fields'][ $state['field'] ]['type'] )?->is_display_only() )
		) {
			return self::invalid();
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

		$filtered = Display::filter( 'logical_forms_admin_entries_query_args', $args, $state['form_id'], self::context( $state ) );

		if ( ! is_array( $filtered ) ) {
			return self::invalid();
		}

		// Form scope and full/summary projection belong to the authorized screen.
		$filtered['form_id'] = $args['form_id'];
		$filtered['include'] = $args['include'];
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
		$input = wp_unslash( $_GET );
		$state = self::state( $input );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$id = self::integer( $input['entry_id'] ?? 0, true );

		if ( null === $id || isset( $input['edit'] ) || isset( $input['field_values'] ) ) {
			return self::invalid();
		}

		$entry = $id ? API::get_entry( $id ) : null;

		if ( is_wp_error( $entry ) ) {
			return $entry;
		}

		$form = $entry ? API::get_form( $entry['form_id'] ) : ( $state['form_id'] ? API::get_form( $state['form_id'] ) : null );

		if ( is_wp_error( $form ) || ( $entry && $state['form_id'] && $entry['form_id'] !== $state['form_id'] ) ) {
			return is_wp_error( $form ) ? $form : self::invalid();
		}

		$list_form = $state['form_id'] ? $form : null;
		$args      = self::query_args( $state, $list_form );
		$result    = is_wp_error( $args ) ? $args : API::query_entries( $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$context      = self::context( $state, $entry ? 'detail' : 'list' );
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

		Display::action( 'logical_forms_entry_admin_load', $entry ? $entry['form_id'] : $state['form_id'], $context );
		return [
			'data' => compact( 'state', 'entry', 'form', 'result', 'context', 'feedback', 'filters_open' ),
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
			echo '<div class="logical-forms-entries-feedback" role="status" data-entry-result="' . esc_attr( wp_json_encode( $data['feedback'] ) ) . '"><p>' . esc_html( $data['feedback']['message'] ) . '</p>';

			foreach ( $data['feedback']['failures'] ?? [] as $failure ) {
				echo '<p>' . esc_html( '#' . $failure['id'] . ': ' . $failure['message'] ) . '</p>';
			}

			echo '</div>';
		}

		if ( $data['entry'] ) {
			( new Detail( $this->display ) )->render( $data );
		} else {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
			$table = new ListTable( $data, $this->display );
			$table->prepare_items();
			Display::action( 'logical_forms_entry_list_before', $data['state']['form_id'], $data['context'] );
			$table->render();
			Display::action( 'logical_forms_entry_list_after', $data['state']['form_id'], $data['context'] );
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

		if ( ! current_user_can( 'manage_options' ) || ! in_array( $command, $allowed_commands, true ) || ! wp_verify_nonce( $nonce, 'lforms_entry_' . $command . '_' . $id . '_' . $version ) ) {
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
		$allowed              = Display::filter( 'logical_forms_entry_admin_action_validation', true, $entry['form_id'], $command, $entry, $context );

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
		$allowed_input_keys = [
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
		];

		if ( ! current_user_can( 'manage_options' ) || array_diff( array_keys( $input ), $allowed_input_keys ) ) {
			return self::invalid();
		}

		$state  = isset( $input['list_state'] ) && is_string( $input['list_state'] ) ? json_decode( $input['list_state'], true ) : null;
		$state  = is_array( $state ) ? self::state( $state ) : self::invalid();
		$detail = self::integer( $input['detail'] ?? 0, true );

		if ( is_wp_error( $state ) || null === $detail ) {
			return self::invalid();
		}

		if ( 'columns' === ( $input['command'] ?? '' ) ) {
			$nonce = $input['_wpnonce'] ?? '';
			$form  = API::get_form( $state['form_id'] );
			$ids   = is_array( $input['columns'] ?? [] ) ? array_map( [ self::class, 'integer' ], $input['columns'] ?? [] ) : null;

			if (
				! is_string( $nonce )
				|| ! wp_verify_nonce( $nonce, 'lforms_entry_columns_' . $state['form_id'] )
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

		if ( isset( $input['single'] ) && is_string( $input['single'] ) ) {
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
				|| ! wp_verify_nonce( $nonce, 'lforms_entries_bulk' )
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

		return compact( 'state', 'detail', 'succeeded', 'failures' ) + [
			'message'   => sprintf( /* translators: 1: Success count, 2: Failure count. */ _n( '%1$d entry updated; %2$d failed.', '%1$d entries updated; %2$d failed.', count( $succeeded ), 'logical-forms' ), count( $succeeded ), count( $failures ) ),
			'operation' => $command,
		];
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
		$result = $this->process( wp_unslash( $_POST ) );

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[ 'response' => 400 ]
			);
		}

		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'lforms_entries_' . get_current_user_id() . '_' . $token, $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( add_query_arg( 'receipt', $token, self::url( $result['state'], $result['detail'] ) ), 303 );
		exit;
	}
}
