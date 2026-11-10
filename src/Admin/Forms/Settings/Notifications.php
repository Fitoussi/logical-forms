<?php
/**
 * Separate Notifications settings area over shared versioned action APIs.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\API;
use LogicalForms\Admin\Forms\Header;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Actions\Providers\Email;
use LogicalForms\Entries\Storage;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep native POST/no-JavaScript administration separate from delivery work.
 */
final class Notifications {

	/**
	 * Build a form-specific list or editor destination.
	 *
	 * @param int             $form_id Form identity.
	 * @param int|string|null $id Instance ID or new draft.
	 *
	 * @return string Protected settings URL.
	 */
	public static function url( int $form_id, int|string|null $id = null ): string {
		$url = add_query_arg( 'section', 'notifications', FormSettings::url( $form_id ) );
		return null === $id ? $url : add_query_arg( 'notification', $id, $url );
	}

	/**
	 * Verify a complete mode-specific native command before using domain APIs.
	 *
	 * @param array $input Unslashed native request.
	 * @param int   $form_id Current URL target.
	 *
	 * @return array|\WP_Error Mutation receipt.
	 */
	public function process( array $input, int $form_id ) {
		$command            = $input['command'] ?? '';
		$id                 = $input['action_id'] ?? '';
		$version            = $input['version'] ?? '';
		$allowed_commands   = [
			'add',
			'update',
			'delete',
			'toggle',
		];
		$allowed_input_keys = [
			'nonce',
			'form_id',
			'action_id',
			'version',
			'command',
			'name',
			'enabled',
			'settings',
			'complete',
			'conditional_logic',
		];

		if (
			! current_user_can( 'manage_options' )
			|| ! is_string( $input['nonce'] ?? null )
			|| ! is_string( $id )
			|| ! ctype_digit( $id )
			|| ! is_string( $version )
			|| ! ctype_digit( $version )
			|| (int) $version < 1
			|| ( $input['form_id'] ?? null ) !== (string) $form_id
			|| '1' !== ( $input['complete'] ?? null )
			|| ! in_array( $command, $allowed_commands, true )
			|| ! wp_verify_nonce( $input['nonce'], 'lforms_notification:' . $form_id . ':' . $id . ':' . $command )
			|| array_diff( array_keys( $input ), $allowed_input_keys )
		) {
			return Storage::error( 'logical_forms_notification_request', __( 'This notification request could not be verified. Reload before saving.', 'logical-forms' ), 403 );
		}

		$allowed_commands_2 = [
			'delete',
			'toggle',
		];

		if ( in_array( $command, $allowed_commands_2, true ) ) {
			$item = API::get_form_action( $form_id, (int) $id );

			if ( is_wp_error( $item ) || 'notifications' !== $item['area'] ) {
				return Storage::error( 'logical_forms_notification_request', __( 'Choose an existing notification.', 'logical-forms' ), 400 );
			}

			return 'delete' === $command ? API::delete_form_action( $form_id, (int) $id, (int) $version ) : API::update_form_action(
				$form_id,
				(int) $id,
				[
					'enabled' => ! $item['enabled'],
				],
				(int) $version
			);
		}

		$fields = \LogicalForms\Loader::actions()->type_fields( $form_id, 'email' );

		if ( is_wp_error( $fields ) ) {
			return $fields;
		}

		if (
			! is_string( $input['name'] ?? null )
			|| ! is_array( $input['settings'] ?? null )
			|| ( isset( $input['enabled'] ) && '1' !== $input['enabled'] )
			|| array_diff_key( ( new Email() )->defaults(), $input['settings'] )
		) {
			return Storage::error( 'logical_forms_notification_input', __( 'Complete the notification settings before saving.', 'logical-forms' ), 400 );
		}

		$settings = SettingControls::submitted( $input['settings'], $fields );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$settings      = array_replace( ( new Email() )->defaults(), $settings );
		$configuration = [
			'name'     => $input['name'],
			'enabled'  => isset( $input['enabled'] ),
			'settings' => $settings,
		];

		if ( array_key_exists( 'conditional_logic', $input ) ) {
			$configuration['conditional_logic'] = is_string( $input['conditional_logic'] ) ? json_decode( $input['conditional_logic'], true ) : $input['conditional_logic'];
		}

		if ( 'add' === $command && 0 === (int) $id ) {
			return API::add_form_action(
				$form_id,
				[
					'type' => 'email',
				] + $configuration,
				(int) $version
			);
		}

		$item = API::get_form_action( $form_id, (int) $id );
		return is_wp_error( $item ) || 'email' !== $item['type'] ? Storage::error( 'logical_forms_notification_input', __( 'Choose an Email notification.', 'logical-forms' ), 400 ) : API::update_form_action( $form_id, (int) $id, $configuration, (int) $version );
	}

	/**
	 * Load only protected data and retain failed values with their original version.
	 *
	 * @return array|\WP_Error Shared page view.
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
			return is_wp_error( $form ) ? $form : Storage::error( 'logical_forms_notification_trash', __( 'Restore the form before editing notifications.', 'logical-forms' ), 400 );
		}

		$id      = $query['notification'] ?? null;
		$editing = null !== $id;
		$item    = [
			'id'       => 0,
			'type'     => 'email',
			'area'     => 'notifications',
			'name'     => __( 'Email notification', 'logical-forms' ),
			'enabled'  => true,
			'settings' => ( new Email() )->defaults(),
		];

		if ( $editing && 'new' !== $id ) {
			if ( ! is_string( $id ) || ! ctype_digit( $id ) ) {
				return Storage::error( 'logical_forms_notification_not_found', __( 'Notification not found.', 'logical-forms' ), 404 );
			}

			$item = API::get_form_action( $form_id, (int) $id );

			if ( is_wp_error( $item ) || 'notifications' !== $item['area'] || 'email' !== $item['type'] ) {
				return Storage::error( 'logical_forms_notification_not_found', __( 'This notification editor is unavailable. Its saved configuration was retained.', 'logical-forms' ), 404 );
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
			$result = $this->process( $input, $form_id );

			if ( ! is_wp_error( $result ) ) {
				$receipt = bin2hex( random_bytes( 16 ) );
				set_transient(
					'lforms_notification_' . hash( 'sha256', $receipt ),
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
				];

				wp_safe_redirect(
					add_query_arg(
						'notification_receipt',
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

		$receipt = $query['notification_receipt'] ?? '';

		if ( ! $data['error'] && is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt ) ) {
			$proof = get_transient( 'lforms_notification_' . hash( 'sha256', $receipt ) );

			if ( $proof && get_current_user_id() === $proof['user'] && $proof['form'] === $form_id && $proof['version'] === $form['version'] ) {
				$data['saved']   = true;
				$data['receipt'] = [
					'operation' => $proof['operation'],
					'actionId'  => $proof['action_id'],
					'formId'    => $form_id,
					'version'   => $proof['version'],
					'area'      => 'notifications',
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
			'logical-forms-notifications',
			LFORMS_URL . 'build/js/notifications.min.js',
			[
				'editor',
				'quicktags',
				'logical-forms-setting-controls',
			],
			(string) filemtime( LFORMS_PATH . 'build/js/notifications.min.js' ),
			true
		);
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
	 * Render through existing controls and the minimal form shell.
	 *
	 * @param array    $view Native page data.
	 * @param Controls $ui Shared controls consumed by the template.
	 *
	 * @return void
	 */
	public function render( array $view, Controls $ui ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Consumed by the included native template.
		$data = $view['data'];
		require LFORMS_PATH . 'templates/admin/notifications.php';
	}
}
