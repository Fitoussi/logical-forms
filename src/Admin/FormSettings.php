<?php
/**
 * Form-specific General Settings outside the reusable Settings folder.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\API;
use LogicalForms\Forms\Settings;
use LogicalForms\Admin\Settings\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt guarded native requests and shared controls to the versioned Forms API.
 */
final class FormSettings {

	/**
	 * Page-owned settings; submit configuration is edited in the builder.
	 *
	 * @var array
	 */
	private const SETTINGS = [
		'description',
		'show_title',
		'show_description',
		'form_class',
	];

	/**
	 * Build a form-owned destination within the existing Forms menu.
	 *
	 * @param int $id Form identity.
	 *
	 * @return string General Settings URL.
	 */
	public static function url( int $id ): string {
		return add_query_arg( 'view', 'settings', FormsScreen::editor_url( $id ) );
	}

	/**
	 * Prepare the current form and retain failed input without refreshing its version.
	 *
	 * @return array|\WP_Error Shell data or protected read failure.
	 */
	public function load() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Protected read; POST is verified in process().
		$requested = isset( $_GET['form_id'] ) && is_string( $_GET['form_id'] ) ? sanitize_text_field( wp_unslash( $_GET['form_id'] ) ) : '';
		$id        = ctype_digit( $requested ) ? (int) $requested : 0;
		$form      = API::get_form( $id );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] ) {
			return new \WP_Error( 'logical_forms_settings_trash', __( 'Restore this form before editing its settings.', 'logical-forms' ) );
		}

		$settings = Settings::prepare( $form['definition']['settings'] );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$data_values = [
			'title'  => $form['title'],
			'status' => $form['status'],
		];
		$data        = [
			'general_settings' => true,
			'form'             => $form,
			'values'           => array_merge( $data_values, $settings ),
			'held_version'     => $form['version'],
			'error'            => null,
			'saved'            => false,
		];

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Exact target/version/nonce checked by process().
			$post   = wp_unslash( $_POST );
			$result = $this->process( $post, $id );

			if ( ! is_wp_error( $result ) ) {
				$receipt = bin2hex( random_bytes( 16 ) );
				set_transient(
					'lforms_general_' . hash( 'sha256', $receipt ),
					[
						'user'    => get_current_user_id(),
						'form_id' => $id,
						'version' => $result['version'],
					],
					MINUTE_IN_SECONDS
				);
				wp_safe_redirect( add_query_arg( 'settings_receipt', $receipt, self::url( $id ) ), 303 );
				exit;
			}

			$data['error'] = $result;
			$raw           = is_array( $post['settings'] ?? null ) ? $post['settings'] : [];
			$raw['title']  = $post['title'] ?? $form['title'];
			$raw['status'] = $post['status'] ?? $form['status'];

			foreach ( $data['values'] as $key => $value ) {
				if ( array_key_exists( $key, $raw ) && is_string( $raw[ $key ] ) ) {
					$data['values'][ $key ] = is_bool( $value ) ? '1' === $raw[ $key ] : $raw[ $key ];
				}
			}

			$data['held_version'] = isset( $post['version'] ) && is_string( $post['version'] ) && ctype_digit( $post['version'] ) ? (int) $post['version'] : 0;
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Receipt is user/form/version-bound and never performs a form write.
			$receipt = isset( $_GET['settings_receipt'] ) && is_string( $_GET['settings_receipt'] ) ? sanitize_text_field( wp_unslash( $_GET['settings_receipt'] ) ) : '';

			if ( is_string( $receipt ) && preg_match( '/^[a-f0-9]{32}$/D', $receipt ) ) {
				$key   = 'lforms_general_' . hash( 'sha256', $receipt );
				$saved = get_transient( $key );

				if ( is_array( $saved ) && get_current_user_id() === $saved['user'] && $saved['form_id'] === $id && $saved['version'] === $form['version'] ) {
					$data['saved'] = true;
					delete_transient( $key );
				}
			}
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );

		$kinds = [
			'css' => 'style',
			'js'  => 'script',
		];

		foreach ( $kinds as $extension => $kind ) {
			$file    = 'build/' . $extension . '/form-settings.min.' . $extension;
			$version = LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file );

			if ( 'style' === $kind ) {
				wp_enqueue_style( 'logical-forms-form-settings', LFORMS_URL . $file, [], $version );
			} else {
				wp_enqueue_script( 'logical-forms-form-settings', LFORMS_URL . $file, [], $version, true );
			}
		}

		FormHeader::enqueue();

		return [
			'data' => $data,
		];
	}

	/**
	 * Verify browser shape, capability, form/section nonce and held version.
	 *
	 * @param array $input Unslashed native POST.
	 * @param int   $id URL target, independent of submitted identity.
	 *
	 * @return array|\WP_Error Complete saved form or failure.
	 */
	public function process( array $input, int $id ) {
		$target           = (string) $id;
		$submitted_target = $input['form_id'] ?? null;

		if ( ! current_user_can( 'manage_options' ) || ! is_string( $input['nonce'] ?? null ) || ! wp_verify_nonce( $input['nonce'], 'lforms_general:' . $id ) || $target !== $submitted_target ) {
			return new \WP_Error( 'logical_forms_settings_forbidden', __( 'This settings request could not be verified. Reload before trying again.', 'logical-forms' ) );
		}

		$settings = $input['settings'] ?? null;

		if (
			'1' !== ( $input['complete'] ?? null )
			|| ! is_array( $settings )
			|| ! is_string( $input['version'] ?? null )
			|| ! ctype_digit( $input['version'] )
			|| (int) $input['version'] < 1
			|| array_diff_key( array_flip( self::SETTINGS ), $settings )
			|| array_diff_key( $settings, array_flip( self::SETTINGS ) )
		) {
			return new \WP_Error( 'logical_forms_settings_input', __( 'The settings request is incomplete. Nothing was saved.', 'logical-forms' ) );
		}

		$keys           = [
			'show_title',
			'show_description',
		];
		$allowed_values = [
			'0',
			'1',
		];

		foreach ( $keys as $key ) {
			if ( ! in_array( $settings[ $key ], $allowed_values, true ) ) {
				return new \WP_Error( 'logical_forms_settings_input', __( 'Invalid visibility settings. Nothing was saved.', 'logical-forms' ) );
			}

			$settings[ $key ] = '1' === $settings[ $key ];
		}

		return API::update_form_settings(
			$id,
			[
				'title'    => $input['title'] ?? null,
				'status'   => $input['status'] ?? null,
				'settings' => $settings,
			],
			(int) $input['version']
		);
	}

	/**
	 * Add the existing form-settings presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the form-settings scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' lforms-form-settings-screen';
	}

	/**
	 * Render the reviewed layout using the existing shared Controls API.
	 *
	 * @param array    $view Shared shell view.
	 * @param Controls $ui Host control scope.
	 *
	 * @return void
	 */
	public function render( array $view, Controls $ui ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Controls are used by the included template.
		$data = $view['data'];
		require LFORMS_PATH . 'templates/admin/form-settings.php';
	}

	/**
	 * Render product-owned control declarations through shared Settings/UI.
	 *
	 * @param Controls $ui Existing host scope.
	 * @param array    $fields Setting IDs and translated labels.
	 * @param array    $values Current or retained submitted values.
	 * @param array    $messages Keyed validation errors.
	 *
	 * @return void
	 */
	public function render_fields( Controls $ui, array $fields, array $values, array $messages ): void {
		$allowed_keys = [
			'title',
			'status',
		];

		foreach ( $fields as $key => $label ) {
			$args = [
				'id'    => $ui->id( 'general-' . $key ),
				'name'  => in_array( $key, $allowed_keys, true ) ? $key : 'settings[' . $key . ']',
				'label' => $label,
				'value' => $values[ $key ],
				'error' => $messages[ $key ] ?? '',
			];

			if ( 'status' === $key ) {
				$args['options']     = [
					'active'   => __( 'Active', 'logical-forms' ),
					'inactive' => __( 'Inactive', 'logical-forms' ),
				];
				$args['description'] = 'active' === $values['status'] ? __( 'Active forms accept new submissions.', 'logical-forms' ) : __( 'Inactive forms do not accept new submissions.', 'logical-forms' );
				$ui->select( $args );
			} elseif ( Settings::choices( $key ) ) {
				$args['options'] = Settings::choices( $key );
				$ui->select( $args );
			} elseif ( str_starts_with( $key, 'show_' ) ) {
				$args['value']   = '1';
				$args['checked'] = true === $values[ $key ];
				$ui->checkbox( $args );
			} elseif ( 'description' === $key ) {
				$args['attributes'] = [
					'rows'      => 3,
					'maxlength' => 10000,
				];
				$ui->textarea( $args );
			} else {
				$args['attributes'] = [
					'maxlength' => str_ends_with( $key, '_class' ) ? 1024 : 255,
					'required'  => ! str_ends_with( $key, '_class' ),
				];

				if ( 'processing_label' === $key ) {
					$args['description'] = __( 'Shown while the form is being submitted.', 'logical-forms' );
				} elseif ( 'form_class' === $key ) {
					$args['description'] = __( 'Separate multiple class names with spaces.', 'logical-forms' );
				}

				$ui->input( $args );
			}
		}
	}
}
