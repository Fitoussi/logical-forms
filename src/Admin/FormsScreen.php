<?php
/**
 * Forms listing and guarded native creation/lifecycle commands.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Forms;
use LogicalForms\API;
use LogicalForms\Frontend\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present saved forms without turning navigation into write operations.
 */
final class FormsScreen {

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
			'admin_post_lforms_create_form',
			[
				$this,
				'create',
			]
		);
		add_action(
			'admin_post_lforms_manage_form',
			[
				$this,
				'handle',
			]
		);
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
			'lf_new',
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
				'per_page' => 20,
				'search'   => $state['lf_search'],
				'status'   => $state['lf_view'],
			]
		);

		if ( is_wp_error( $result ) ) {
			return $result;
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

		$new = '1' === ( $input['lf_new'] ?? '' );
		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		wp_enqueue_style( 'lforms-forms', LFORMS_URL . 'build/css/forms.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/forms.min.css' ) );
		return [
			'data' => $result + compact( 'state', 'counts', 'entry_counts', 'feedback', 'new' ),
		];
	}

	/**
	 * Execute explicit creation, then redirect to the saved empty form.
	 *
	 * @return void
	 */
	public function create(): void {
		if ( ! current_user_can( 'manage_options' ) || 'POST' !== sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			wp_die(
				esc_html__( 'You cannot create this form.', 'logical-forms' ),
				'',
				[
					'response' => 403,
				]
			);
		}

		check_admin_referer( 'lforms_create_form', 'lforms_create_nonce' );
		$title = isset( $_POST['title'] ) && is_string( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$form  = $this->forms->create(
			[
				'title' => $title,
			]
		);

		if ( is_wp_error( $form ) ) {
			wp_die(
				esc_html( $form->get_error_message() ),
				'',
				[
					'response' => 400,
				]
			);
		}

		wp_safe_redirect( self::editor_url( $form['id'] ), 303 );
		exit;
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
				[
					'response' => 405,
				]
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- process checks capability, exact shape, target/action nonce and held version before writes.
		$result = $this->process( wp_unslash( $_POST ) );

		if ( is_wp_error( $result ) ) {
			wp_die(
				esc_html( $result->get_error_message() ),
				'',
				[
					'response' => 'logical_forms_conflict' === $result->get_error_code() ? 409 : 400,
				]
			);
		}

		if ( $result['created_id'] ) {
			wp_safe_redirect( self::editor_url( $result['created_id'] ), 303 );
		} else {
			$token = bin2hex( random_bytes( 16 ) );
			set_transient( 'lforms_forms_' . get_current_user_id() . '_' . $token, $result['message'], 5 * MINUTE_IN_SECONDS );
			wp_safe_redirect(
				self::list_url(
					$result['state'] + [
						'lf_receipt' => $token,
					]
				),
				303
			);
		}

		exit;
	}

	/**
	 * Render one native version-bound command without a GET mutation.
	 *
	 * @param string $command Supported operation.
	 * @param array  $form Saved form metadata.
	 * @param array  $state Prepared list state.
	 * @param string $label Command label.
	 *
	 * @return void
	 */
	public static function command( string $command, array $form, array $state, string $label ): void {
		echo '<form class="lforms-form-command" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="lforms_manage_form"><input type="hidden" name="command" value="' . esc_attr( $command ) . '"><input type="hidden" name="form_id" value="' . esc_attr( (string) $form['id'] ) . '"><input type="hidden" name="version" value="' . esc_attr( (string) $form['version'] ) . '">';
		wp_nonce_field( 'lforms_form_' . $command . '_' . $form['id'] . '_' . $form['version'] );

		foreach ( $state as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}

		echo '<button class="button-link ' . ( 'trash' === $command ? 'lforms-form-trash' : '' ) . '" type="submit">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Render available form-owned destinations and guarded commands.
	 *
	 * @param array $form Saved form metadata.
	 * @param array $state Prepared list state.
	 *
	 * @return void
	 */
	public static function actions( array $form, array $state ): void {
		$defaults            = 'trash' === $form['status'] ? [
			'restore' => [
				'label'   => __( 'Restore as inactive', 'logical-forms' ),
				'command' => 'restore',
			],
		] : [
			'edit'     => [
				'label' => __( 'Edit', 'logical-forms' ),
				'url'   => self::editor_url( $form['id'] ),
			],
			'settings' => [
				'label' => __( 'Settings', 'logical-forms' ),
				'url'   => FormSettings::url( $form['id'] ),
			],
		];
		$defaults['entries'] = [
			'label' => __( 'Entries', 'logical-forms' ),
			'url'   => Entries\Screen::form_url( $form['id'] ),
		];

		if ( 'trash' !== $form['status'] ) {
			$defaults['preview']   = [
				'label'   => __( 'Preview', 'logical-forms' ),
				'url'     => Controller::preview_url( $form['id'] ),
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

		$filtered = apply_filters( 'logical_forms_form_row_actions', $defaults, $form, $state );
		$filtered = is_array( $filtered ) && count( $filtered ) <= 20 ? $filtered : $defaults;
		echo '<div class="lforms-form-actions">';
		$first = true;

		foreach ( $filtered as $key => $action ) {
			// Core command proofs stay core-owned; extension additions are passive links.
			$action = $defaults[ $key ] ?? $action;

			if ( ! is_array( $action ) || ! is_string( $action['label'] ?? null ) ) {
				continue;
			}

			if ( ! $first ) {
				echo '<span class="lforms-form-action-separator" aria-hidden="true">|</span>';
			}

			$first = false;

			if ( isset( $defaults[ $key ]['command'] ) ) {
				self::command( $action['command'], $form, $state, $action['label'] );
			} elseif ( ! empty( $action['disabled'] ) ) {
				echo '<span aria-disabled="true" title="' . esc_attr__( 'Form settings will be available in a later update.', 'logical-forms' ) . '">' . esc_html( $action['label'] ) . '</span>';
			} elseif ( is_string( $action['url'] ?? null ) ) {
				echo '<a href="' . esc_url( $action['url'] ) . '"' . ( ! empty( $action['new_tab'] ) ? ' target="_blank" rel="noopener"' : '' ) . '>' . esc_html( $action['label'] ) . '</a>';
			}
		}

		echo '</div>';
	}

	/**
	 * Add the existing management presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the management scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' lforms-management-screen';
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
		do_action( 'logical_forms_forms_list_before', $data['state'] );
		require LFORMS_PATH . 'templates/admin/forms-list.php';
		do_action( 'logical_forms_forms_list_after', $data['state'] );
	}
}
