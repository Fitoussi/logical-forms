<?php
/**
 * Forms listing and guarded native lifecycle commands.
 *
 * @package LogicalForms\Admin\Forms
 */

namespace LogicalForms\Admin\Forms;

use LogicalForms\API;
use LogicalForms\Database\Installer;
use LogicalForms\Forms;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present saved forms without turning navigation into write operations.
 */
final class Screen {

	/**
	 * Owned controls for a single form command.
	 *
	 * @var string[]
	 */
	private const COMMAND_KEYS = [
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

	/**
	 * Owned controls for bulk form commands.
	 *
	 * @var string[]
	 */
	private const BULK_KEYS = [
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

	/**
	 * Owned controls for confirmed form deletion.
	 *
	 * @var string[]
	 */
	private const DELETE_KEYS = [
		'action',
		'token',
		'_wpnonce',
	];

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
		add_action( 'admin_post_lforms_manage_form', [ $this, 'handle' ] );
		add_action( 'admin_post_lforms_bulk_forms', [ $this, 'handle_bulk' ] );
		add_action( 'admin_post_lforms_delete_forms', [ $this, 'handle_delete' ] );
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
			'lf_delete',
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
		$keys = [
			'lf_view',
			'lf_search',
			'lf_page',
			'lf_delete',
			'lf_receipt',
		];
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Inert list state and user-bound tokens are validated below.
		$input = wp_unslash( array_intersect_key( $_GET, array_flip( $keys ) ) );
		$state = self::state( $input );

		if ( is_wp_error( $state ) ) {
			return $state;
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		wp_enqueue_style( 'logical-forms-forms', LFORMS_URL . 'build/css/forms.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/forms.min.css' ) );
		wp_enqueue_script( 'common' );

		if ( isset( $input['lf_delete'] ) ) {
			$deletion = $this->deletion_request( $input['lf_delete'] );

			if ( is_wp_error( $deletion ) ) {
				return $deletion;
			}

			return [ 'data' => $deletion + [ 'token' => $input['lf_delete'] ] ];
		}

		wp_enqueue_script( 'logical-forms-forms', LFORMS_URL . 'build/js/forms.min.js', [], (string) filemtime( LFORMS_PATH . 'build/js/forms.min.js' ), true );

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

		return [
			'data' => $result + compact( 'state', 'counts', 'entry_counts', 'feedback' ),
		];
	}

	/**
	 * List the bulk commands available in the current view.
	 *
	 * @param string $view List view.
	 *
	 * @return array Command labels keyed by command.
	 */
	public static function bulk_actions_for( string $view ): array {
		if ( 'trash' === $view ) {
			return [
				'restore' => __( 'Restore', 'logical-forms' ),
				'delete'  => __( 'Delete permanently', 'logical-forms' ),
			];
		}

		return [
			'activate'   => __( 'Activate', 'logical-forms' ),
			'deactivate' => __( 'Deactivate', 'logical-forms' ),
			'trash'      => __( 'Move to trash', 'logical-forms' ),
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
		$allowed_input_keys = self::COMMAND_KEYS;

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
			'delete',
			'activate',
			'deactivate',
		];

		if (
			is_wp_error( $state )
			|| ! in_array( $command, $allowed_commands, true )
			|| ( ! is_int( $id ) && ! is_string( $id ) )
			|| ( ! is_int( $version ) && ! is_string( $version ) )
			|| false === filter_var( $id, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] )
			|| false === filter_var( $version, FILTER_VALIDATE_INT, [ 'options' => [ 'min_range' => 1 ] ] )
			|| ! is_string( $nonce )
			|| ! wp_verify_nonce( sanitize_text_field( $nonce ), 'lforms_form_' . $command . '_' . $id . '_' . $version )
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

		$trash_command = 'restore' === $command || 'delete' === $command;
		$is_trashed    = 'trash' === $form['status'];

		if ( $trash_command !== $is_trashed || ( 'delete' === $command && 'trash' !== $state['lf_view'] ) ) {
			return self::invalid();
		}

		if ( 'delete' === $command ) {
			$target = $this->deletion_target( $form );

			if ( is_wp_error( $target ) ) {
				return $target;
			}

			return [
				'state'   => $state,
				'targets' => [ $target ],
			];
		}

		$statuses = [
			'activate'   => 'active',
			'deactivate' => 'inactive',
			'restore'    => 'inactive',
			'trash'      => 'trash',
		];
		$skipped  = isset( $statuses[ $command ] ) && $statuses[ $command ] === $form['status'];

		if ( 'duplicate' === $command ) {
			$result = $this->forms->duplicate( $form );
		} elseif ( $skipped ) {
			$result = $form;
		} else {
			$result = $this->forms->update( $form['id'], [ 'status' => $statuses[ $command ] ], $form['version'] );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( 'duplicate' === $command ) {
			$message = empty( $result['definition']['actions']['order']['integrations'] )
				? __( 'Form duplicated.', 'logical-forms' )
				: __( 'Form duplicated. Review and enable its integration actions before use.', 'logical-forms' );
		} elseif ( $skipped ) {
			$message = __( 'Form already has the requested status.', 'logical-forms' );
		} elseif ( 'activate' === $command ) {
			$message = __( 'Form activated.', 'logical-forms' );
		} elseif ( 'deactivate' === $command ) {
			$message = __( 'Form deactivated.', 'logical-forms' );
		} elseif ( 'restore' === $command ) {
			$message = __( 'Form restored as inactive.', 'logical-forms' );
		} else {
			$message = __( 'Form moved to trash. Saved entries are retained.', 'logical-forms' );
		}

		return [
			'state'      => $state,
			'created_id' => 'duplicate' === $command ? $result['id'] : 0,
			'skipped'    => $skipped,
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
		$unexpected_keys = array_diff( array_keys( $_POST ), self::COMMAND_KEYS );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native processor verifies proof and permissions before any command.
		$input  = wp_unslash( array_intersect_key( $_POST, array_flip( self::COMMAND_KEYS ) ) );
		$result = $unexpected_keys ? self::invalid() : $this->process( $input );

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[ 'response' => 'logical_forms_conflict' === $result->get_error_code() ? 409 : 400 ]
			);
		}

		if ( isset( $result['targets'] ) ) {
			$this->redirect_result( $result, 'lf_delete' );
		}

		if ( $result['created_id'] ) {
			wp_safe_redirect( self::editor_url( $result['created_id'] ), 303 );
			exit;
		}

		$this->redirect_result( $result, 'lf_receipt' );
	}

	/**
	 * Apply a bounded selection through the existing single-form lifecycle operation.
	 *
	 * @param array $input Unslashed native bulk input.
	 *
	 * @return array|\WP_Error Per-form outcomes and validated return state.
	 */
	public function process_bulk( array $input ) {
		$allowed_keys = self::BULK_KEYS;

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
			|| ! wp_verify_nonce( sanitize_text_field( $nonce ), 'lforms_forms_bulk' )
			|| ! is_string( $command )
			|| ! isset( self::bulk_actions_for( $state['lf_view'] )[ $command ] )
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
			$row    = is_array( $proofs ) && isset( $parts[0] ) ? ( $proofs[ $parts[0] ] ?? null ) : null;
			$proof  = is_array( $row ) ? ( $row[ $command ] ?? null ) : null;

			if (
				2 !== count( $parts )
				|| ! ctype_digit( $parts[0] )
				|| ! ctype_digit( $parts[1] )
				|| (int) $parts[0] < 1
				|| (int) $parts[1] < 1
				|| isset( $targets[ $parts[0] ] )
				|| ! is_string( $proof )
				|| ! wp_verify_nonce( sanitize_text_field( $proof ), 'lforms_form_' . $command . '_' . $parts[0] . '_' . $parts[1] )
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
		$skipped   = [];
		$deletion  = [];

		foreach ( $targets as $id => $target ) {
			$result = $this->process( $state + $target + [ 'command' => $command ] );

			if ( is_wp_error( $result ) ) {
				$failures[] = [
					'id'      => (int) $id,
					'message' => $result->get_error_message(),
				];
			} elseif ( 'delete' === $command ) {
				$deletion[] = $result['targets'][0];
			} elseif ( $result['skipped'] ) {
				$skipped[] = (int) $id;
			} else {
				$succeeded[] = (int) $id;
			}
		}

		if ( 'delete' === $command ) {
			if ( $failures ) {
				return [
					'state'    => $state,
					'failures' => $failures,
					'message'  => __( 'The selection changed. Review the forms in Trash before trying again.', 'logical-forms' ),
				];
			}

			return [
				'state'   => $state,
				'targets' => $deletion,
			];
		}

		$count = count( $succeeded );

		if ( 'activate' === $command ) {
			/* translators: %s: Number of forms activated. */
			$message = sprintf( _n( '%s form activated.', '%s forms activated.', $count, 'logical-forms' ), number_format_i18n( $count ) );
		} elseif ( 'deactivate' === $command ) {
			/* translators: %s: Number of forms deactivated. */
			$message = sprintf( _n( '%s form deactivated.', '%s forms deactivated.', $count, 'logical-forms' ), number_format_i18n( $count ) );
		} elseif ( 'restore' === $command ) {
			/* translators: %s: Number of forms restored. */
			$message = sprintf( _n( '%s form restored as inactive.', '%s forms restored as inactive.', $count, 'logical-forms' ), number_format_i18n( $count ) );
		} else {
			/* translators: %s: Number of forms moved to trash. */
			$message = sprintf( _n( '%s form moved to trash. Saved entries are retained.', '%s forms moved to trash. Saved entries are retained.', $count, 'logical-forms' ), number_format_i18n( $count ) );
		}

		if ( $skipped ) {
			$unchanged = count( $skipped );
			/* translators: %s: Number of forms already in the requested status. */
			$message .= ' ' . sprintf( _n( '%s form already had the requested status.', '%s forms already had the requested status.', $unchanged, 'logical-forms' ), number_format_i18n( $unchanged ) );
		}

		if ( $failures ) {
			$message .= ' ' . __( 'Some forms could not be updated. Review the details and reload before trying again.', 'logical-forms' );
		}

		return compact( 'state', 'succeeded', 'skipped', 'failures', 'message' );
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
		$unexpected_keys = array_diff( array_keys( $_POST ), self::BULK_KEYS );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native processor verifies proof and permissions before any command.
		$input  = wp_unslash( array_intersect_key( $_POST, array_flip( self::BULK_KEYS ) ) );
		$result = $unexpected_keys ? self::invalid() : $this->process_bulk( $input );

		if ( is_wp_error( $result ) ) {
			if ( 'logical_forms_forms_selection' !== $result->get_error_code() ) {
				wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => 400 ] );
			}

			$result = [
				'state'   => self::state( $input ),
				'message' => $result->get_error_message(),
			];
		}

		$this->redirect_result( $result, isset( $result['targets'] ) ? 'lf_delete' : 'lf_receipt' );
	}

	/**
	 * Hold the exact form and entry count reviewed on the confirmation screen.
	 *
	 * @param array $form Current trash form.
	 *
	 * @return array|\WP_Error Confirmation target or storage failure.
	 */
	private function deletion_target( array $form ) {
		$count = $this->forms->deletion_entry_count( $form['id'] );

		if ( is_wp_error( $count ) ) {
			return $count;
		}

		return [
			'id'      => $form['id'],
			'title'   => $form['title'],
			'version' => $form['version'],
			'entries' => $count,
		];
	}

	/**
	 * Return a user-bound short-lived receipt or deletion request.
	 *
	 * @param array  $result Validated return state and result.
	 * @param string $parameter Receipt or confirmation parameter.
	 *
	 * @return never
	 */
	private function redirect_result( array $result, string $parameter ): void {
		$token  = bin2hex( random_bytes( 16 ) );
		$prefix = 'lf_delete' === $parameter ? 'lforms_forms_delete_' : 'lforms_forms_';
		set_transient( $prefix . get_current_user_id() . '_' . $token, $result, 5 * MINUTE_IN_SECONDS );

		if ( 'lf_delete' === $parameter && 'application/json' === sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ?? '' ) ) ) {
			$deletion = $result + [ 'token' => $token ];
			ob_start();
			require LFORMS_PATH . 'templates/admin/forms-delete.php';
			wp_send_json_success( ob_get_clean() );
		}

		wp_safe_redirect( self::list_url( $result['state'] + [ $parameter => $token ] ), 303 );
		exit;
	}

	/**
	 * Retrieve an administrator's pending deletion request.
	 *
	 * @param mixed $token Submitted opaque request identity.
	 *
	 * @return array|\WP_Error Confirmation data or expired request.
	 */
	private function deletion_request( $token ) {
		if ( ! current_user_can( 'manage_options' ) || ! is_string( $token ) || ! preg_match( '/^[a-f0-9]{32}$/D', $token ) ) {
			return self::invalid();
		}

		$request = get_transient( 'lforms_forms_delete_' . get_current_user_id() . '_' . $token );

		return is_array( $request ) ? $request : new \WP_Error( 'logical_forms_forms_delete_expired', __( 'This deletion request expired. Return to Trash and try again.', 'logical-forms' ) );
	}

	/**
	 * Apply the confirmed deletion through the shared form service.
	 *
	 * @param array $input Unslashed native input.
	 *
	 * @return array|\WP_Error Per-form outcomes or invalid request.
	 */
	public function process_deletion( array $input ) {
		$allowed_keys = self::DELETE_KEYS;
		$token        = $input['token'] ?? '';
		$nonce        = $input['_wpnonce'] ?? '';

		if (
			array_diff( array_keys( $input ), $allowed_keys )
			|| ! is_string( $token )
			|| ! is_string( $nonce )
			|| ! wp_verify_nonce( sanitize_text_field( $nonce ), 'lforms_forms_delete_' . $token )
		) {
			return self::invalid();
		}

		$request = $this->deletion_request( $token );

		if ( is_wp_error( $request ) ) {
			return $request;
		}

		delete_transient( 'lforms_forms_delete_' . get_current_user_id() . '_' . $token );
		$succeeded = [];
		$failures  = [];
		$pending   = false;

		foreach ( $request['targets'] as $target ) {
			$result = $this->forms->delete_trashed( $target['id'], $target['version'], $target['entries'] );

			if ( is_wp_error( $result ) ) {
				$failures[] = [
					'id'      => $target['id'],
					'message' => $result->get_error_message(),
				];
			} else {
				$succeeded[] = $target['id'];
				$pending     = $pending || $result['uploads_pending'];
			}
		}

		$count = count( $succeeded );
		/* translators: %s: Number of forms permanently deleted. */
		$message = sprintf( _n( '%s form permanently deleted.', '%s forms permanently deleted.', $count, 'logical-forms' ), number_format_i18n( $count ) );

		if ( $pending ) {
			$message .= ' ' . __( 'Remaining uploaded files are queued for cleanup.', 'logical-forms' );
		}

		if ( $failures ) {
			$message .= ' ' . __( 'Some forms could not be deleted. Review the details before trying again.', 'logical-forms' );
		}

		$state = $request['state'];
		return compact( 'state', 'succeeded', 'failures', 'message' );
	}

	/**
	 * Accept only the confirmation POST and redirect to Trash with its result.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		if ( 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die( esc_html__( 'Use a POST request to manage forms.', 'logical-forms' ), '', [ 'response' => 405 ] );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process_deletion verifies the nonce, capability and request shape.
		$unexpected_keys = array_diff( array_keys( $_POST ), self::DELETE_KEYS );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The native processor verifies proof and permissions before any command.
		$input  = wp_unslash( array_intersect_key( $_POST, array_flip( self::DELETE_KEYS ) ) );
		$result = $unexpected_keys ? self::invalid() : $this->process_deletion( $input );

		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', [ 'response' => 400 ] );
		}

		$this->redirect_result( $result, 'lf_receipt' );
	}

	/**
	 * Add the existing management presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the management scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' logical-forms-management-screen logical-forms-forms-list-screen';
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

		if ( isset( $data['targets'] ) ) {
			$deletion = $data;
			require LFORMS_PATH . 'templates/admin/forms-delete.php';
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		$table = new ListTable( $data );
		$table->prepare_items();
		do_action( 'logical_forms_forms_list_before', $data['state'] );
		require LFORMS_PATH . 'templates/admin/forms-list.php';
		do_action( 'logical_forms_forms_list_after', $data['state'] );
	}
}
