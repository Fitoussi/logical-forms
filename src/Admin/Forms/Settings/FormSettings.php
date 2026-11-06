<?php
/**
 * Native General, Appearance and extension settings for a saved form.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\API;
use LogicalForms\Admin\Forms\Screen;
use LogicalForms\Admin\Forms\Header;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Forms\Settings;
use LogicalForms\Forms\Appearance;
use LogicalForms\Forms\SettingsTabs;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt guarded native requests and shared controls to the versioned Forms API.
 */
final class FormSettings {

	/**
	 * Select one native settings editor while retaining the shared save lifecycle.
	 *
	 * @param string $section Settings destination chosen by the page router.
	 */
	public function __construct( private string $section = 'general' ) {
	}

	/**
	 * Page-owned settings; submit configuration is edited in the builder.
	 *
	 * @var array
	 */
	private const SETTINGS = [
		'description',
		'show_title',
		'show_description',
		'honeypot',
		'require_login',
		'login_message',
		'submission_method',
		'description_position',
		'validation_position',
		'sub_label_position',
		'form_class',
	];

	/**
	 * Build a form-owned destination within the existing Forms menu.
	 *
	 * @param int    $id Form identity.
	 * @param string $section Settings destination.
	 *
	 * @return string General Settings URL.
	 */
	public static function url( int $id, string $section = 'general' ): string {
		$url = add_query_arg( 'view', 'settings', Screen::editor_url( $id ) );
		return 'general' === $section ? $url : add_query_arg( 'section', $section, $url );
	}

	/**
	 * Keep native and registered settings destinations consistent across pages.
	 *
	 * @param int    $id Form identity.
	 * @param string $current Selected settings page.
	 *
	 * @return void
	 */
	public static function sidebar( int $id, string $current ): void {
		$pages     = [
			'general'       => [ __( 'General', 'logical-forms' ), self::url( $id ) ],
			'appearance'    => [ __( 'Appearance', 'logical-forms' ), self::url( $id, 'appearance' ) ],
			'confirmations' => [ __( 'Confirmations', 'logical-forms' ), Confirmations::url( $id ) ],
			'notifications' => [ __( 'Notifications', 'logical-forms' ), Notifications::url( $id ) ],
		];
		$positions = [
			'general'       => 10,
			'appearance'    => 20,
			'confirmations' => 30,
			'notifications' => 40,
		];

		foreach ( SettingsTabs::all() as $slug => $tab ) {
			if ( current_user_can( $tab['capability'] ) ) {
				$pages[ $slug ]     = [ $tab['title'], self::url( $id, $slug ) ];
				$positions[ $slug ] = $tab['position'];
			}
		}

		asort( $positions, SORT_NUMERIC );
		echo '<nav class="lforms-general-sidebar" aria-label="' . esc_attr__( 'Form settings sections', 'logical-forms' ) . '">';

		foreach ( array_keys( $positions ) as $key ) {
			$page = $pages[ $key ];
			echo '<a href="' . esc_url( $page[1] ) . '"' . ( $key === $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $page[0] ) . '</a>';
		}

		echo '</nav>';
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
		$tab       = SettingsTabs::get( $this->section );

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] ) {
			return new \WP_Error( 'logical_forms_settings_trash', __( 'Restore this form before editing its settings.', 'logical-forms' ) );
		}

		if ( $tab && ! current_user_can( $tab['capability'] ) ) {
			return new \WP_Error( 'logical_forms_settings_forbidden', __( 'You cannot access these form settings.', 'logical-forms' ), [ 'status' => 403 ] );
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
			'appearance_settings' => 'appearance' === $this->section,
			'extension_tab'       => $tab,
			'section'             => $this->section,
			'form'                => $form,
			'values'              => array_merge( $data_values, $settings ),
			'held_version'        => $form['version'],
			'error'               => null,
			'saved'               => false,
		];

		if ( 'appearance' === $this->section ) {
			$data['values'] = $settings['appearance'];
		} elseif ( $tab ) {
			$data['values'] = [];

			foreach ( $tab['fields'] as $key => $field ) {
				$data['values'][ $key ] = $settings['extensions'][ $this->section ][ $key ] ?? $field['default'];
			}
		}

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
						'section' => $this->section,
					],
					MINUTE_IN_SECONDS
				);
				wp_safe_redirect( add_query_arg( 'settings_receipt', $receipt, self::url( $id, $this->section ) ), 303 );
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

				if (
					is_array( $saved )
					&& get_current_user_id() === $saved['user']
					&& $id === $saved['form_id']
					&& $saved['version'] === $form['version']
					&& ( $saved['section'] ?? '' ) === $this->section
				) {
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
				wp_enqueue_script( 'logical-forms-form-settings', LFORMS_URL . $file, [ 'jquery' ], $version, true );
			}
		}

		Header::enqueue();

		if ( 'appearance' === $this->section ) {
			$file = 'build/js/appearance.min.js';
			wp_enqueue_script( 'logical-forms-appearance', LFORMS_URL . $file, [ 'logical-forms-form-settings' ], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $file ), true );
			wp_localize_script( 'logical-forms-appearance', 'logicalFormsAppearance', [ 'fields' => Appearance::fields() ] );
		}

		return [
			'data' => $data,
		];
	}

	/**
	 * Verify browser shape, capability, section-specific nonce and held version.
	 *
	 * @param array $input Unslashed native POST.
	 * @param int   $id URL target, independent of submitted identity.
	 *
	 * @return array|\WP_Error Complete saved form or failure.
	 */
	public function process( array $input, int $id ) {
		$target           = (string) $id;
		$submitted_target = $input['form_id'] ?? null;

		if (
			! current_user_can( 'manage_options' )
			|| ! is_string( $input['nonce'] ?? null )
			|| ! wp_verify_nonce( $input['nonce'], 'lforms_' . $this->section . ':' . $id )
			|| $target !== $submitted_target
		) {
			return new \WP_Error( 'logical_forms_settings_forbidden', __( 'This settings request could not be verified. Reload before trying again.', 'logical-forms' ) );
		}

		$settings = $input['settings'] ?? null;
		$tab      = SettingsTabs::get( $this->section );
		$keys     = self::SETTINGS;

		if ( $tab ) {
			if ( ! current_user_can( $tab['capability'] ) ) {
				return new \WP_Error( 'logical_forms_settings_forbidden', __( 'You cannot change these form settings.', 'logical-forms' ), [ 'status' => 403 ] );
			}

			$keys = array_keys( $tab['fields'] );
		} elseif ( 'appearance' === $this->section ) {
			$keys = array_keys( Appearance::fields() );
		}

		if (
			'1' !== ( $input['complete'] ?? null )
			|| ! is_array( $settings )
			|| ! is_string( $input['version'] ?? null )
			|| ! ctype_digit( $input['version'] )
			|| (int) $input['version'] < 1
			|| array_diff_key( array_flip( $keys ), $settings )
			|| array_diff_key( $settings, array_flip( $keys ) )
		) {
			return new \WP_Error( 'logical_forms_settings_input', __( 'The settings request is incomplete. Nothing was saved.', 'logical-forms' ) );
		}

		if ( $tab ) {
			$settings = SettingControls::submitted( $settings, $tab['fields'] );

			if ( is_wp_error( $settings ) ) {
				return $settings;
			}

			$patch = [ 'settings' => [ 'extensions' => [ $this->section => $settings ] ] ];
			return API::update_form_settings( $id, $patch, (int) $input['version'] );
		}

		if ( 'appearance' === $this->section ) {
			foreach ( Appearance::fields() as $key => $field ) {
				if ( isset( $field['min'] ) && is_string( $settings[ $key ] ) && ctype_digit( $settings[ $key ] ) && strlen( $settings[ $key ] ) <= 4 ) {
					$settings[ $key ] = (int) $settings[ $key ];
				}
			}

			$settings = Appearance::prepare( $settings );
			return is_wp_error( $settings ) ? $settings : API::update_form_settings( $id, [ 'settings' => [ 'appearance' => $settings ] ], (int) $input['version'] );
		}

		$keys           = [
			'show_title',
			'show_description',
			'honeypot',
			'require_login',
		];
		$allowed_values = [
			'0',
			'1',
		];

		foreach ( $keys as $key ) {
			if ( ! in_array( $settings[ $key ], $allowed_values, true ) ) {
				return new \WP_Error( 'logical_forms_settings_input', __( 'Invalid checkbox settings. Nothing was saved.', 'logical-forms' ) );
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
		return $classes . ' lforms-form-settings-screen' . ( 'general' === $this->section ? ' lforms-form-general-screen' : '' );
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
		$data     = $view['data'];
		$template = ! empty( $data['appearance_settings'] ) ? 'appearance' : 'form-settings';

		if ( ! empty( $data['extension_tab'] ) ) {
			$template = 'form-settings-extension';
		}

		require LFORMS_PATH . 'templates/admin/' . $template . '.php';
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

				if ( 'submission_method' === $key ) {
					$args['tooltip'] = __( 'AJAX and Page reload validate each page on the server before Next. JS navigation changes pages locally and checks server-only rules at final submission, which reloads the page.', 'logical-forms' );
				}

				if ( str_ends_with( $key, '_position' ) ) {
					$args['tooltip'] = __( 'Used by fields set to Inherit from form. You can override placement in each field’s Appearance options.', 'logical-forms' );

					if ( 'sub_label_position' === $key ) {
						$args['tooltip'] .= ' ' . __( 'Time captions default to Below inputs; choose Inherit on the Time field to use this default.', 'logical-forms' );
					}
				}

				$ui->select( $args );
			} elseif ( is_bool( $values[ $key ] ) ) {
				$args['value']   = '1';
				$args['checked'] = true === $values[ $key ];

				if ( 'honeypot' === $key ) {
					$args['description'] = __( 'Use a hidden field to help reject automated submissions.', 'logical-forms' );
				} elseif ( 'require_login' === $key ) {
					$args['description'] = __( 'Any logged-in user can use this form. Logged-out visitors see the message and a login link.', 'logical-forms' );
				}

				$ui->checkbox( $args );
			} elseif ( 'description' === $key || 'login_message' === $key ) {
				$args['attributes'] = [
					'rows'      => 3,
					'maxlength' => 'login_message' === $key ? 1000 : 10000,
				];

				if ( 'login_message' === $key ) {
					$args['description'] = __( 'Plain text. Leave blank to use the default message. A login link is added automatically.', 'logical-forms' );
				}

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
