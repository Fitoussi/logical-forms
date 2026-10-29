<?php
/**
 * Native default-confirmation editor over the shared Actions API.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\API;
use LogicalForms\Admin\Settings\UI\Controls;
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
	 * @param int $id Form identity.
	 *
	 * @return string Local editor URL.
	 */
	public static function url( int $id ): string {
		return add_query_arg( 'section', 'confirmations', FormSettings::url( $id ) );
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
		if (
			! current_user_can( 'manage_options' )
			|| ( $input['form_id'] ?? null ) !== (string) $id
			|| ( $input['action_id'] ?? null ) !== (string) $action_id
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( $input['nonce'], 'lforms_confirmation:' . $id . ':' . $action_id )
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
		];

		if (
			array_diff( array_keys( $input ), $allowed_input_keys )
			|| '1' !== ( $input['complete'] ?? null )
			|| ! is_string( $input['version'] ?? null )
			|| ! ctype_digit( $input['version'] )
			|| (int) $input['version'] < 1
			|| ! is_array( $input['settings'] ?? null )
		) {
			return Storage::error( 'logical_forms_confirmation_input', __( 'The confirmation request is incomplete. Nothing was saved.', 'logical-forms' ), 400 );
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

		$allowed_settings_keys = [
			'mode',
			'format',
			'message',
			'page_id',
			'url',
			'query_parameters',
		];

		if (
			! $keys
			|| array_diff( array_keys( $settings ), $allowed_settings_keys )
			|| array_diff( $keys, array_keys( $settings ) )
			|| count( array_filter( $settings, 'is_string' ) ) !== count( $settings )
		) {
			return Storage::error( 'logical_forms_confirmation_input', __( 'Check the confirmation settings.', 'logical-forms' ), 400 );
		}

		if ( 'message' !== $settings['mode'] ) {
			$keys[] = 'query_parameters';
		}

		$settings = array_intersect_key( $settings, array_flip( $keys ) );

		if ( 'page' === $settings['mode'] ) {
			if ( ! ctype_digit( $settings['page_id'] ) || (int) $settings['page_id'] < 1 ) {
				return Storage::error( 'logical_forms_confirmation_input', __( 'Choose a published page.', 'logical-forms' ), 400 );
			}

			$settings['page_id'] = (int) $settings['page_id'];
		}

		return API::update_form_action(
			$id,
			$action_id,
			[
				'settings' => $settings,
			],
			(int) $input['version']
		);
	}

	/**
	 * Load the protected form and handle native saves without a second endpoint.
	 *
	 * @return array|\WP_Error Shared shell data.
	 */
	public function load() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Inert routing; process verifies POST target and proof.
		$requested = isset( $_GET['form_id'] ) && is_string( $_GET['form_id'] ) ? sanitize_text_field( wp_unslash( $_GET['form_id'] ) ) : '';
		$id        = ctype_digit( $requested ) ? (int) $requested : 0;
		$form      = API::get_form( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] ) {
			return Storage::error( 'logical_forms_confirmation_trash', __( 'Restore the form before editing confirmations.', 'logical-forms' ), 400 );
		}

		$action_id   = $form['definition']['actions']['default_confirmation_id'];
		$item        = $form['definition']['actions']['items'][ $action_id ];
		$data_values = [
			'mode'             => 'message',
			'format'           => 'text',
			'message'          => '',
			'page_id'          => '',
			'url'              => '',
			'query_parameters' => '',
		];
		$data        = [
			'confirmation_settings' => true,
			'form'                  => $form,
			'action'                => $item,
			'values'                => array_replace( $data_values, $item['settings'] ),
			'held_version'          => $form['version'],
			'error'                 => null,
			'saved'                 => false,
		];

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Native proof verified in process before calling shared APIs.
			$post   = wp_unslash( $_POST );
			$result = $this->process( $post, $id, $action_id );

			if ( ! is_wp_error( $result ) ) {
				$receipt = bin2hex( random_bytes( 16 ) );
				set_transient(
					'lforms_confirmation_' . hash( 'sha256', $receipt ),
					[
						'user'      => get_current_user_id(),
						'form_id'   => $id,
						'action_id' => $action_id,
						'version'   => $result['form']['version'],
					],
					5 * MINUTE_IN_SECONDS
				);
				wp_safe_redirect( add_query_arg( 'confirmation_receipt', $receipt, self::url( $id ) ), 303 );
				exit;
			}

			$data['error'] = $result;
			$raw           = is_array( $post['settings'] ?? null ) ? $post['settings'] : [];

			foreach ( $data['values'] as $key => $value ) {
				if ( is_string( $raw[ $key ] ?? null ) ) {
					$data['values'][ $key ] = $raw[ $key ];
				}
			}

			$data['held_version'] = is_string( $post['version'] ?? null ) && ctype_digit( $post['version'] ) ? (int) $post['version'] : 0;
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- User/form/action/version-bound receipt performs no configuration write.
			$receipt = isset( $_GET['confirmation_receipt'] ) && is_string( $_GET['confirmation_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['confirmation_receipt'] ) ) : '';

			if ( is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt ) ) {
				$key   = 'lforms_confirmation_' . hash( 'sha256', $receipt );
				$saved = get_transient( $key );

				if (
					is_array( $saved )
					&& ( $saved['user'] ?? null ) === get_current_user_id()
					&& ( $saved['form_id'] ?? null ) === $id
					&& ( $saved['action_id'] ?? null ) === $action_id
					&& ( $saved['version'] ?? null ) === $form['version']
				) {
					$data['saved'] = true;
					delete_transient( $key );
				}
			}
		}

		$data['editor_message'] = 'text' === $data['values']['format'] ? wpautop( esc_html( $data['values']['message'] ) ) : $data['values']['message'];
		wp_enqueue_editor();
		wp_enqueue_media();
		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		wp_enqueue_style( 'logical-forms-form-settings', LFORMS_URL . 'build/css/form-settings.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/form-settings.min.css' ) );
		wp_enqueue_script(
			'lforms-confirmations',
			LFORMS_URL . 'build/js/confirmations.min.js',
			[
				'editor',
				'quicktags',
			],
			(string) filemtime( LFORMS_PATH . 'build/js/confirmations.min.js' ),
			true
		);
		FormHeader::enqueue();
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
		return $classes . ' lforms-form-settings-screen';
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
