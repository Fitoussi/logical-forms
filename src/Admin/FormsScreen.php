<?php
/**
 * Forms listing and guarded native lifecycle commands.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Forms;
use LogicalForms\API;
use LogicalForms\Admin\Forms\ListTable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present saved forms without turning navigation into write operations.
 */
final class FormsScreen {

	/**
	 * Shared page size for Forms queries and bulk selections.
	 *
	 * @var int
	 */
	private const PER_PAGE = 20;

	/**
	 * Authorized form operations.
	 *
	 * @var Forms
	 */
	private Forms $forms;

	/**
	 * Receive the shared form service.
	 *
	 * @param Forms $forms Form operations.
	 */
	public function __construct( Forms $forms ) {
		$this->forms = $forms;
	}

	/**
	 * Register separate nonce-protected native commands.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action(
			'admin_post_lforms_manage_form',
			[
				$this,
				'handle',
			]
		);
		add_action( 'admin_post_lforms_bulk_forms', [ $this, 'handle_bulk' ] );
	}

	/**
	 * Build an editor link with an existing numeric identity.
	 *
	 * @param int $id Form identity.
	 *
	 * @return string Local administrative URL.
	 */
	public static function editor_url( int $id ): string {
		return add_query_arg(
			[
				'page'    => 'logical-forms-forms',
				'form_id' => $id,
			],
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Build list URLs without carrying editor identities or write parameters.
	 *
	 * @param array $args Known list/navigation parameters.
	 *
	 * @return string Local administrative URL.
	 */
	public static function list_url( array $args = [] ): string {
		$navigation_parameters = [
			'lf_view',
			'lf_search',
			'lf_page',
			'lf_receipt',
		];

		return add_query_arg(
			[
				'page' => 'logical-forms-forms',
			] + array_intersect_key( $args, array_flip( $navigation_parameters ) ),
			admin_url( 'admin.php' )
		);
	}

	/**
	 * Parse bounded inert list state without accepting write instructions.
	 *
	 * @param array $input Unslashed input.
	 *
	 * @return array|\WP_Error Prepared list state.
	 */
	public static function state( array $input ) {
		$status          = $input['lf_view'] ?? 'all';
		$search          = $input['lf_search'] ?? '';
		$page            = $input['lf_page'] ?? 1;
		$allowed_status  = [
			'all',
			'active',
			'inactive',
			'trash',
		];
		$page_validation = [
			'options' => [
				'min_range' => 1,
				'max_range' => 1000000,
			],
		];

		if (
			! in_array( $status, $allowed_status, true )
			|| ! is_string( $search )
			|| strlen( $search ) > 500
			|| sanitize_text_field( $search ) !== $search
			|| ( ! is_string( $page ) && ! is_int( $page ) )
			|| false === filter_var( $page, FILTER_VALIDATE_INT, $page_validation )
		) {
			return self::invalid();
		}

		return [
			'lf_view'   => $status,
			'lf_search' => $search,
			'lf_page'   => (int) $page,
		];
	}

	/**
	 * Return a safe argument failure.
	 *
	 * @return \WP_Error Invalid request.
	 */
	private static function invalid(): \WP_Error {
		return new \WP_Error( 'logical_forms_forms_request', __( 'This form request is invalid. Reload and try again.', 'logical-forms' ) );
	}

	/**
	 * Prepare list results, status counts and current-page accepted-entry counts.
	 *
	 * @return array|\WP_Error Shell data or failure.
	 */
	public function load() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Inert navigation; state validates native shape and allowed values.
		$input = wp_unslash( $_GET );
		$state = self::state( $input );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		$result = $this->forms->query(
			[
				'page'     => $state['lf_page'],
				'per_page' => self::PER_PAGE,
				'search'   => $state['lf_search'],
				'status'   => $state['lf_view'],
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		// Removing the last item on a page returns the visitor to the last available page.
		$last_page = max( 1, (int) ceil( $result['total'] / $result['per_page'] ) );

		if ( $state['lf_page'] > $last_page ) {
			$state['lf_page'] = $last_page;
			$result           = $this->forms->query(
				[
					'page'     => $last_page,
					'per_page' => self::PER_PAGE,
					'search'   => $state['lf_search'],
					'status'   => $state['lf_view'],
				]
			);

			if ( is_wp_error( $result ) ) {
				return $result;
			}
		}

		$counts   = [];
		$status_2 = [
			'all',
			'active',
			'inactive',
			'trash',
		];

		foreach ( $status_2 as $status ) {
			$count = $this->forms->query(
				[
					'per_page' => 1,
					'search'   => $state['lf_search'],
					'status'   => $status,
				]
			);

			if ( is_wp_error( $count ) ) {
				return $count;
			}

			$counts[ $status ] = $count['total'];
		}

		$entry_counts = [];

		foreach ( $result['items'] as $form ) {
			$count                       = API::query_entries(
				[
					'form_id'  => $form['id'],
					'per_page' => 1,
				]
			);
			$entry_counts[ $form['id'] ] = is_wp_error( $count ) ? null : $count['total'];
		}

		$feedback = false;
		$receipt  = $input['lf_receipt'] ?? '';

		if ( is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt ) ) {
			$key      = 'lforms_forms_' . get_current_user_id() . '_' . $receipt;
			$feedback = get_transient( $key );
			delete_transient( $key );
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		wp_enqueue_style( 'lforms-forms', LFORMS_URL . 'build/css/forms.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/forms.min.css' ) );
		wp_enqueue_script( 'common' );
		return [
			'data' => $result + compact( 'state', 'counts', 'entry_counts', 'feedback' ),
		];
	}

	/**
	 * Process only basic form lifecycle/copy requests with a held source version.
	 *
	 * @param array $input Unslashed native input.
	 *
	 * @return array|\WP_Error Result and safe return state.
	 */
	public function process( array $input ) {
		$allowed_input_keys = [
			'action',
			'command',
			'form_id',
			'version',
			'_wpnonce',
			'_wp_http_referer',
			'lf_view',
			'lf_search',
			'lf_page',
		];

		if ( ! current_user_can( 'manage_options' ) || array_diff( array_keys( $input ), $allowed_input_keys ) ) {
			return self::invalid();
		}

		$state            = self::state( $input );
		$command          = $input['command'] ?? '';
		$id               = $input['form_id'] ?? null;
		$version          = $input['version'] ?? null;
		$nonce            = $input['_wpnonce'] ?? '';
		$allowed_commands = [
			'duplicate',
			'trash',
			'restore',
		];

		if (
			is_wp_error( $state )
			|| ! in_array( $command, $allowed_commands, true )
			|| ( ! is_int( $id ) && ! is_string( $id ) )
			|| ( ! is_int( $version ) && ! is_string( $version ) )
			|| false === filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] )
			|| false === filter_var( $version, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] )
			|| ! is_string( $nonce )
			|| ! wp_verify_nonce( $nonce, 'lforms_form_' . $command . '_' . $id . '_' . $version )
		) {
			return self::invalid();
		}

		$form = $this->forms->get( (int) $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( $form['version'] !== (int) $version ) {
			return new \WP_Error( 'logical_forms_conflict', __( 'This form changed. Reload before trying again.', 'logical-forms' ) );
		}

		if ( ( 'restore' === $command ) !== ( 'trash' === $form['status'] ) ) {
			return self::invalid();
		}

		if ( 'duplicate' === $command ) {
			$result = $this->forms->create(
				[
					'title'      => mb_substr( $form['title'], 0, 240 ) . __( ' (copy)', 'logical-forms' ),
					'status'     => 'inactive',
					'definition' => $form['definition'],
				]
			);
		} else {
			$result = $this->forms->update(
				$form['id'],
				[
					'status' => 'restore' === $command ? 'inactive' : 'trash',
				],
				$form['version']
			);
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( 'duplicate' === $command ) {
			$message = __( 'Form duplicated.', 'logical-forms' );
		} elseif ( 'restore' === $command ) {
			$message = __( 'Form restored as inactive.', 'logical-forms' );
		} else {
			$message = __( 'Form moved to trash. Saved entries are retained.', 'logical-forms' );
		}

		return [
			'state'      => $state,
			'created_id' => 'duplicate' === $command ? $result['id'] : 0,
			'message'    => $message,
		];
	}

	/**
	 * Execute a native POST, then redirect with user-bound feedback.
	 *
	 * @return void
	 */
	public function handle(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die(
				esc_html__( 'Use a POST request to manage forms.', 'logical-forms' ),
				'',
				[ 'response' => 405 ]
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process checks capability, exact shape, target/action nonce and held version before writes.
		$result = $this->process( wp_unslash( $_POST ) );

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[ 'response' => 'logical_forms_conflict' === $result->get_error_code() ? 409 : 400 ]
			);
		}

		if ( $result['created_id'] ) {
			wp_safe_redirect( self::editor_url( $result['created_id'] ), 303 );
		} else {
			$token = bin2hex( random_bytes( 16 ) );
			set_transient( 'lforms_forms_' . get_current_user_id() . '_' . $token, [ 'message' => $result['message'] ], 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect(
				self::list_url(
					$result['state'] + [ 'lf_receipt' => $token ]
				),
				303
			);
		}

		exit;
	}

	/**
	 * Apply a bounded selection through the existing single-form lifecycle operation.
	 *
	 * @param array $input Unslashed native bulk input.
	 *
	 * @return array|\WP_Error Per-form outcomes and validated return state.
	 */
	public function process_bulk( array $input ) {
		$allowed_keys = [
			'action',
			'command',
			'command2',
			'bulk_position',
			'selected',
			'proof',
			'_wpnonce',
			'_wp_http_referer',
			'lf_view',
			'lf_search',
			'lf_page',
		];

		if ( ! current_user_can( 'manage_options' ) || array_diff( array_keys( $input ), $allowed_keys ) ) {
			return self::invalid();
		}

		$state     = self::state( $input );
		$nonce     = $input['_wpnonce'] ?? '';
		$position  = $input['bulk_position'] ?? 'top';
		$command   = $input[ 'bottom' === $position ? 'command2' : 'command' ] ?? '';
		$selected  = $input['selected'] ?? [];
		$positions = [
			'top',
			'bottom',
		];

		if (
			is_wp_error( $state )
			|| ! in_array( $position, $positions, true )
			|| ! is_string( $nonce )
			|| ! wp_verify_nonce( $nonce, 'lforms_forms_bulk' )
			|| ( 'trash' === $state['lf_view'] ? 'restore' : 'trash' ) !== $command
			|| ! is_array( $selected )
			|| ! array_is_list( $selected )
			|| count( $selected ) > self::PER_PAGE
		) {
			return self::invalid();
		}

		if ( ! $selected ) {
			return new \WP_Error( 'logical_forms_forms_selection', __( 'Select at least one form.', 'logical-forms' ) );
		}

		$targets = [];

		foreach ( $selected as $target ) {
			$parts  = is_string( $target ) ? explode( ':', $target ) : [];
			$proofs = $input['proof'] ?? [];
			$proof  = is_array( $proofs ) && isset( $parts[0] ) ? ( $proofs[ $parts[0] ] ?? null ) : null;

			if (
				2 !== count( $parts )
				|| ! ctype_digit( $parts[0] )
				|| ! ctype_digit( $parts[1] )
				|| (int) $parts[0] < 1
				|| (int) $parts[1] < 1
				|| isset( $targets[ $parts[0] ] )
				|| ! is_string( $proof )
				|| ! wp_verify_nonce( $proof, 'lforms_form_' . $command . '_' . $parts[0] . '_' . $parts[1] )
			) {
				return self::invalid();
			}

			$targets[ $parts[0] ] = [
				'form_id'  => $parts[0],
				'version'  => $parts[1],
				'_wpnonce' => $proof,
			];
		}

		$succeeded = [];
		$failures  = [];

		foreach ( $targets as $id => $target ) {
			$result = $this->process( $state + $target + [ 'command' => $command ] );

			if ( is_wp_error( $result ) ) {
				$failures[] = [
					'id'      => (int) $id,
					'message' => $result->get_error_message(),
				];
			} else {
				$succeeded[] = (int) $id;
			}
		}

		$count = count( $succeeded );

		if ( 'restore' === $command ) {
			/* translators: %s: Number of forms restored. */
			$message = sprintf( _n( '%s form restored as inactive.', '%s forms restored as inactive.', $count, 'logical-forms' ), number_format_i18n( $count ) );
		} else {
			/* translators: %s: Number of forms moved to trash. */
			$message = sprintf( _n( '%s form moved to trash. Saved entries are retained.', '%s forms moved to trash. Saved entries are retained.', $count, 'logical-forms' ), number_format_i18n( $count ) );
		}

		if ( $failures ) {
			$message .= ' ' . __( 'Some forms could not be updated. Review the details and reload before trying again.', 'logical-forms' );
		}

		return compact( 'state', 'succeeded', 'failures', 'message' );
	}

	/**
	 * Handle bulk POST commands and return to the same filtered list.
	 *
	 * @return void
	 */
	public function handle_bulk(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Use a POST request to manage forms.', 'logical-forms' ), '', [ 'response' => 405 ] );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process_bulk validates permissions, nonces, shape and held versions before writes.
		$input  = wp_unslash( $_POST );
		$result = $this->process_bulk( $input );

		if ( is_wp_error( $result ) ) {
			if ( 'logical_forms_forms_selection' !== $result->get_error_code() ) {
				wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => 400 ] );
			}

			$result = [
				'state'   => self::state( $input ),
				'message' => $result->get_error_message(),
			];
		}

		$token = bin2hex( random_bytes( 16 ) );
		set_transient( 'lforms_forms_' . get_current_user_id() . '_' . $token, $result, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( self::list_url( $result['state'] + [ 'lf_receipt' => $token ] ), 303 );
		exit;
	}

	/**
	 * Add the existing management presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the management scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' lforms-management-screen lforms-forms-list-screen';
	}

	/**
	 * Render product-owned forms UI inside the shared page shell.
	 *
	 * @param array $view Shared shell data.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
		$data = $view['data'];
		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		$table = new ListTable( $data );
		$table->prepare_items();
		do_action( 'logical_forms_forms_list_before', $data['state'] );
		require LFORMS_PATH . 'templates/admin/forms-list.php';
		do_action( 'logical_forms_forms_list_after', $data['state'] );
	}
}
