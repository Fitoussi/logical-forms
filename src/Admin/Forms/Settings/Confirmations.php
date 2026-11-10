<?php
/**
 * Native default-confirmation editor over the shared Actions API.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\API;
use LogicalForms\Admin\Forms\Header;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Entries\Storage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own transport/feedback, not provider behavior or form persistence.
 */
final class Confirmations {

	/**
	 * Link to the dedicated form-owned settings area.
	 *
	 * @param int             $id Form identity.
	 * @param int|string|null $confirmation Instance ID or new draft.
	 *
	 * @return string Local editor URL.
	 */
	public static function url( int $id, int|string|null $confirmation = null ): string {
		$url = add_query_arg( 'section', 'confirmations', FormSettings::url( $id ) );
		return null === $confirmation ? $url : add_query_arg( 'confirmation', $confirmation, $url );
	}

	/**
	 * Validate native identity, complete marker and mode-specific posted values.
	 *
	 * @param array $input Unslashed native POST.
	 * @param int   $id URL form target.
	 * @param int   $action_id URL-resolved default action target.
	 *
	 * @return array|\WP_Error Shared mutation envelope.
	 */
	public function process( array $input, int $id, int $action_id ) {
		$command  = $input['command'] ?? 'update';
		$commands = [ 'add', 'update', 'toggle', 'delete', 'up', 'down' ];

		if (
			! current_user_can( 'manage_options' )
			|| ( $input['form_id'] ?? null ) !== (string) $id
			|| ( $input['action_id'] ?? null ) !== (string) $action_id
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( $input['nonce'], 'lforms_confirmation:' . $id . ':' . $action_id )
			|| ! in_array( $command, $commands, true )
		) {
			return Storage::error( 'logical_forms_confirmation_forbidden', __( 'This confirmation request could not be verified. Reload before saving.', 'logical-forms' ), 403 );
		}

		$allowed_input_keys = [
			'form_id',
			'action_id',
			'nonce',
			'version',
			'settings',
			'complete',
			'command',
			'name',
			'enabled',
			'conditional_logic',
		];

		if (
			array_diff( array_keys( $input ), $allowed_input_keys )
			|| '1' !== ( $input['complete'] ?? null )
			|| ! is_string( $input['version'] ?? null )
			|| ! ctype_digit( $input['version'] )
			|| (int) $input['version'] < 1
		) {
			return Storage::error( 'logical_forms_confirmation_input', __( 'The confirmation request is incomplete. Nothing was saved.', 'logical-forms' ), 400 );
		}

		$list_commands = [ 'toggle', 'delete', 'up', 'down' ];

		if ( in_array( $command, $list_commands, true ) ) {
			$form = API::get_form( $id );
			$item = is_wp_error( $form ) ? null : $form['definition']['actions']['items'][ $action_id ] ?? null;

			if ( ! $item || 'confirmations' !== $item['area'] ) {
				return Storage::error( 'logical_forms_confirmation_input', __( 'Choose an existing confirmation.', 'logical-forms' ), 400 );
			}

			if ( 'delete' === $command ) {
				return API::delete_form_action( $id, $action_id, (int) $input['version'] );
			}

			if ( 'toggle' === $command ) {
				return API::update_form_action( $id, $action_id, [ 'enabled' => ! $item['enabled'] ], (int) $input['version'] );
			}

			$order       = $form['definition']['actions']['order']['confirmations'];
			$position    = array_search( $action_id, $order, true );
			$destination = $position + ( 'up' === $command ? -1 : 1 );

			if ( $action_id === $form['definition']['actions']['default_confirmation_id'] || $destination < 0 || $destination >= count( $order ) - 1 ) {
				return Storage::error( 'logical_forms_action_order', __( 'Keep the default confirmation last.', 'logical-forms' ), 400 );
			}

			$neighbor              = $order[ $destination ];
			$order[ $destination ] = $action_id;
			$order[ $position ]    = $neighbor;
			$result                = API::reorder_form_actions( $id, 'confirmations', $order, (int) $input['version'] );
			return is_wp_error( $result ) ? $result : [
				'form'      => $result,
				'action_id' => $action_id,
			];
		}

		if ( ! is_array( $input['settings'] ?? null ) ) {
			return Storage::error( 'logical_forms_confirmation_input', __( 'Complete the confirmation settings.', 'logical-forms' ), 400 );
		}

		$settings = $input['settings'];
		$mode     = $settings['mode'] ?? null;

		if ( 'message' === $mode ) {
			$keys = [
				'mode',
				'format',
				'message',
			];
		} elseif ( 'page' === $mode ) {
			$keys = [
				'mode',
				'page_id',
			];
		} elseif ( 'redirect' === $mode ) {
			$keys = [
				'mode',
				'url',
			];
		} else {
			$keys = [];
		}

		$fields = $action_id ? \LogicalForms\Loader::actions()->fields( $id, $action_id ) : \LogicalForms\Loader::actions()->type_fields( $id, 'confirmation' );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		if ( ! $keys || array_diff( $keys, array_keys( $settings ) ) ) {
			return Storage::error( 'logical_forms_confirmation_input', __( 'Check the confirmation settings.', 'logical-forms' ), 400 );
		}

		if ( 'message' !== $mode ) {
			$keys[] = 'query_parameters';
		}

		// Keep additional declared settings while discarding inactive core-mode inputs.
		$core_keys = [
			'mode',
			'format',
			'message',
			'page_id',
			'url',
			'query_parameters',
		];

		foreach ( $core_keys as $key ) {
			if ( ! in_array( $key, $keys, true ) ) {
				unset( $settings[ $key ] );
			}
		}

		$settings = SettingControls::submitted( $settings, $fields );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$configuration = [ 'settings' => $settings ];

		if ( array_key_exists( 'name', $input ) ) {
			$configuration['name']    = $input['name'];
			$configuration['enabled'] = isset( $input['enabled'] );
		}

		if ( array_key_exists( 'conditional_logic', $input ) ) {
			$configuration['conditional_logic'] = is_string( $input['conditional_logic'] ) ? json_decode( $input['conditional_logic'], true ) : $input['conditional_logic'];
		}

		if ( 'add' === $command && 0 === $action_id ) {
			return API::add_form_action( $id, [ 'type' => 'confirmation' ] + $configuration, (int) $input['version'] );
		}

		return API::update_form_action(
			$id,
			$action_id,
			$configuration,
			(int) $input['version']
		);
	}

	/**
	 * Load the protected form and handle native saves without a second endpoint.
	 *
	 * @return array|\WP_Error Shared shell data.
	 */
	public function load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot manage forms.', 'logical-forms' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing; process() independently verifies POST.
		$query   = wp_unslash( $_GET );
		$form_id = isset( $query['form_id'] ) && is_string( $query['form_id'] ) && ctype_digit( $query['form_id'] ) ? (int) $query['form_id'] : 0;
		$form    = API::get_form( $form_id );

		if ( is_wp_error( $form ) || 'trash' === $form['status'] ) {
			return is_wp_error( $form ) ? $form : Storage::error( 'logical_forms_confirmation_trash', __( 'Restore the form before editing confirmations.', 'logical-forms' ), 400 );
		}

		$id      = $query['confirmation'] ?? null;
		$editing = null !== $id;
		$item    = [
			'id'       => 0,
			'type'     => 'confirmation',
			'area'     => 'confirmations',
			'name'     => __( 'Confirmation', 'logical-forms' ),
			'enabled'  => false,
			'settings' => ( new \LogicalForms\Actions\Providers\Confirmation() )->defaults(),
		];

		if ( $editing && 'new' !== $id ) {
			if ( ! is_string( $id ) || ! ctype_digit( $id ) ) {
				return Storage::error( 'logical_forms_confirmation_not_found', __( 'Confirmation not found.', 'logical-forms' ), 404 );
			}

			$item = API::get_form_action( $form_id, (int) $id );

			if ( is_wp_error( $item ) || 'confirmations' !== $item['area'] || 'confirmation' !== $item['type'] ) {
				return Storage::error( 'logical_forms_confirmation_not_found', __( 'This confirmation editor is unavailable. Its saved configuration was retained.', 'logical-forms' ), 404 );
			}

			if ( '1' === ( $query['duplicate'] ?? null ) ) {
				$item['id']      = 0;
				$item['enabled'] = false;
				$item['name']   .= ' ' . __( '(copy)', 'logical-forms' );
			}
		}

		$data = [
			'form'         => $form,
			'item'         => $item,
			'editing'      => $editing,
			'held_version' => $form['version'],
			'error'        => null,
			'saved'        => false,
			'receipt'      => [],
		];

		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Fixed method comparison; process() verifies the command nonce.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Exact operation/target/version/nonce checked by process().
			$input  = wp_unslash( $_POST );
			$result = $this->process( $input, $form_id, is_string( $input['action_id'] ?? null ) && ctype_digit( $input['action_id'] ) ? (int) $input['action_id'] : -1 );

			if ( ! is_wp_error( $result ) ) {
				$receipt = bin2hex( random_bytes( 16 ) );
				set_transient(
					'lforms_confirmation_' . hash( 'sha256', $receipt ),
					[
						'user'      => get_current_user_id(),
						'form'      => $form_id,
						'version'   => $result['form']['version'],
						'operation' => $input['command'],
						'action_id' => $result['action_id'],
					],
					MINUTE_IN_SECONDS
				);
				$allowed_commands_3 = [
					'delete',
					'toggle',
					'up',
					'down',
				];

				wp_safe_redirect(
					add_query_arg(
						'confirmation_receipt',
						$receipt,
						self::url(
							$form_id,
							in_array( $input['command'], $allowed_commands_3, true ) ? null : $result['action_id']
						)
					),
					303
				);
				exit;
			}

			$data['error']        = $result;
			$data['held_version'] = is_string( $input['version'] ?? null ) && ctype_digit( $input['version'] ) ? (int) $input['version'] : $form['version'];

			if ( is_array( $input['settings'] ?? null ) ) {
				foreach ( $item['settings'] as $key => $default ) {
					$data['item']['settings'][ $key ] = is_string( $input['settings'][ $key ] ?? null ) ? $input['settings'][ $key ] : $default;
				}

				$data['item']['name']    = is_string( $input['name'] ?? null ) ? $input['name'] : $item['name'];
				$data['item']['enabled'] = isset( $input['enabled'] );

				if ( is_string( $input['conditional_logic'] ?? null ) ) {
					$logic = json_decode( $input['conditional_logic'], true );

					if ( ! is_wp_error( \LogicalForms\Actions\Action::prepare_conditions( $logic ) ) ) {
						$data['item']['conditional_logic'] = $logic;
					}
				}
			}
		}

		$receipt = $query['confirmation_receipt'] ?? '';

		if ( ! $data['error'] && is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt ) ) {
			$proof = get_transient( 'lforms_confirmation_' . hash( 'sha256', $receipt ) );

			if ( $proof && get_current_user_id() === $proof['user'] && $proof['form'] === $form_id && $proof['version'] === $form['version'] ) {
				$data['saved']   = true;
				$data['receipt'] = [
					'operation' => $proof['operation'],
					'actionId'  => $proof['action_id'],
					'formId'    => $form_id,
					'version'   => $proof['version'],
					'area'      => 'confirmations',
				];
			}
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		wp_enqueue_editor();
		wp_enqueue_media();
		wp_enqueue_style( 'logical-forms-form-settings', LFORMS_URL . 'build/css/form-settings.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/form-settings.min.css' ) );
		SettingControls::enqueue();
		\LogicalForms\UI\Icons::enqueue();
		wp_enqueue_script(
			'logical-forms-confirmations',
			LFORMS_URL . 'build/js/confirmations.min.js',
			[
				'editor',
				'quicktags',
				'logical-forms-setting-controls',
			],
			(string) filemtime( LFORMS_PATH . 'build/js/confirmations.min.js' ),
			true
		);
		$data['action']         = $data['item'];
		$data['values']         = array_replace( ( new \LogicalForms\Actions\Providers\Confirmation() )->defaults(), $data['item']['settings'] );
		$data['editor_message'] = 'text' === ( $data['values']['format'] ?? 'html' ) ? wpautop( esc_html( $data['values']['message'] ?? '' ) ) : ( $data['values']['message'] ?? '' );
		Header::enqueue();
		return [
			'data' => $data,
		];
	}

	/**
	 * Add the form-settings screen class through a named WordPress callback.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes with the form-settings presentation scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' logical-forms-form-settings-screen';
	}

	/**
	 * Render the page through existing Controls with shared provider declarations.
	 *
	 * @param array    $view Prepared data.
	 * @param Controls $ui Existing UI controls.
	 *
	 * @return void
	 */
	public function render( array $view, Controls $ui ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Template owns the Controls calls.
		$data = $view['data'];
		require LFORMS_PATH . 'templates/admin/confirmations.php';
	}
}
