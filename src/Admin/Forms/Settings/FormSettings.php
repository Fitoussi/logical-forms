<?php
/**
 * Native General, Appearance and extension settings for a saved form.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\Http\RequestFields;
use LogicalForms\Admin\ProPreview;
use LogicalForms\AddOns\Catalog;

use LogicalForms\API;
use LogicalForms\Admin\Forms\Screen;
use LogicalForms\Admin\Forms\Header;
use LogicalForms\Admin\MergeTags;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Entries\Storage;
use LogicalForms\Forms\Settings;
use LogicalForms\Forms\Appearance;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Retention\Policy as RetentionPolicy;
use LogicalForms\UI\Icons;
use LogicalForms\Admin\Dashboard\UI\Controls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapt guarded native requests and shared controls to the versioned Forms API.
 */
final class FormSettings {

	/**
	 * Settings destination chosen by the page router.
	 *
	 * @var string
	 */
	private string $section;

	/**
	 * Select one native settings editor while retaining the shared save lifecycle.
	 *
	 * @param string $section Settings destination chosen by the page router.
	 */
	public function __construct( string $section = 'general' ) {
		$this->section = $section;
	}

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
		Icons::enqueue();
		$icons     = [
			'general'       => 'settings',
			'appearance'    => 'sliders',
			'availability'  => 'clock',
			'confirmations' => 'check',
			'notifications' => 'mail',
		];
		$pages     = [
			'appearance'    => [ __( 'Appearance', 'logical-forms' ), self::url( $id, 'appearance' ) ],
			'confirmations' => [ __( 'Confirmations', 'logical-forms' ), Confirmations::url( $id ) ],
			'notifications' => [ __( 'Notifications', 'logical-forms' ), Notifications::url( $id ) ],
		];
		$positions = [
			'appearance'    => 20,
			'confirmations' => 30,
			'notifications' => 40,
		];
		$tabs      = SettingsRegistry::all();

		foreach ( $tabs as $slug => $tab ) {
			if ( current_user_can( $tab['capability'] ) ) {
				$pages[ $slug ]     = [ $tab['title'], self::url( $id, $slug ) ];
				$positions[ $slug ] = $tab['position'];
			}
		}

		asort( $positions, SORT_NUMERIC );
		$integration_pages = [];
		echo '<nav class="logical-forms-general-sidebar" aria-label="' . esc_attr__( 'Form settings sections', 'logical-forms' ) . '">';

		foreach ( array_keys( $positions ) as $key ) {
			if ( ! empty( $tabs[ $key ]['action_type'] ) ) {
				$integration_pages[ $key ] = $pages[ $key ];
				continue;
			}

			$page = $pages[ $key ];
			$icon = isset( $icons[ $key ] ) ? 'logical-forms-icon-' . $icons[ $key ] : ( $tabs[ $key ]['icon'] ?? 'logical-forms-icon-settings' );
			echo '<a href="' . esc_url( $page[1] ) . '"' . ( $key === $current ? ' aria-current="page"' : '' ) . '>' . Icons::render( $icon ) . '<span>' . esc_html( $page[0] ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons escapes class names and owns decorative markup.
		}

		$previews = ProPreview::promotional_extensions();
		$catalog  = Catalog::all();

		if ( $integration_pages ) {
			echo '<p class="logical-forms-settings-group-label">' . esc_html__( 'Integrations', 'logical-forms' ) . '</p>';
		}

		foreach ( $integration_pages as $key => $page ) {
			$icon = $tabs[ $key ]['icon'] ?? 'logical-forms-icon-settings';
			echo '<a href="' . esc_url( $page[1] ) . '"' . ( $key === $current ? ' aria-current="page"' : '' ) . '>' . Icons::render( $icon ) . '<span>' . esc_html( $page[0] ) . '</span></a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped decorative icon.
		}

		if ( $previews ) {
			echo '<p class="logical-forms-settings-group-label">' . esc_html__( 'Additional add-ons', 'logical-forms' ) . '</p>';
		}

		foreach ( $previews as $key => $preview ) {
			$label = 'frontend_editing' === $key ? __( 'Entry Editing', 'logical-forms' ) : $preview['label'];
			self::extension_preview( $key, $label, $preview, $catalog );
		}

		echo '</nav>';
	}

	/**
	 * Show an unavailable extension without registering a fake tab or action.
	 *
	 * @param string $key Preview identity.
	 * @param string $label Navigation label.
	 * @param array  $preview Reviewed extension presentation.
	 * @param array  $catalog Bundled official marketing destinations.
	 * @return void
	 */
	private static function extension_preview( string $key, string $label, array $preview, array $catalog ): void {
		$action = ProPreview::action( $preview['addon'] );
		$state  = isset( $action['title'] ) ? 'manage' : 'upsell';
		echo '<a class="logical-forms-addon-preview--' . esc_attr( $state ) . '" href="' . esc_url( $action['url'] ) . '" data-logical-forms-modal="addon-' . esc_attr( $key ) . '" aria-haspopup="dialog" aria-controls="logical-forms-modal">';
		echo Icons::render( $catalog[ $preview['addon'] ]['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped decorative icon, matching the official add-on card.
		echo '<span>' . esc_html( $label ) . '</span><span class="screen-reader-text"> — ' . esc_html( $action['label'] ) . '</span></a>';
	}

	/**
	 * Prepare the current form and retain failed input without refreshing its version.
	 *
	 * @return array|\WP_Error Shell data or protected read failure.
	 */
	public function load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return Storage::error( 'logical_forms_forbidden', __( 'You cannot manage forms.', 'logical-forms' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Protected read; POST is verified in process().
		$requested = RequestFields::query_text( 'form_id' );
		$id        = ctype_digit( $requested ) ? (int) $requested : 0;
		$form      = API::get_form( $id );
		$tab       = SettingsRegistry::get( $this->section );

		if ( 'notifications' === $this->section ) {
			$tab = Notifications::screen();
		} elseif ( 'confirmations' === $this->section ) {
			$tab = Confirmations::screen();
		}

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		if ( 'trash' === $form['status'] ) {
			return new \WP_Error( 'logical_forms_settings_trash', __( 'Restore this form before editing its settings.', 'logical-forms' ) );
		}

		if ( $tab && ! current_user_can( $tab['capability'] ) ) {
			return new \WP_Error( 'logical_forms_settings_forbidden', __( 'You cannot access these form settings.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		if ( isset( $tab['render'] ) ) {
			$data = [
				'section' => $this->section,
				'form'    => $form,
				'tab'     => $tab,
			];

			if ( isset( $tab['action_type'] ) ) {
				$data = ( new ActionSettings() )->load( $data );
			}

			add_filter( 'admin_body_class', [ $this, 'body_class' ] );
			$stylesheet = 'build/css/form-settings.min.css';
			wp_enqueue_style( 'logical-forms-form-settings', LFORMS_URL . $stylesheet, [], LFORMS_VERSION . '-' . filemtime( LFORMS_PATH . $stylesheet ) );
			Header::enqueue();

			if ( 'notifications' === $this->section ) {
				Notifications::enqueue();
			} elseif ( 'confirmations' === $this->section ) {
				Confirmations::enqueue();
			} elseif ( ! empty( $data['item'] ) ) {
				SettingControls::enqueue();

				if ( ! empty( $tab['merge_tags'] ) ) {
					MergeTags::enqueue_action_picker();
				}
			}

			return [ 'data' => $data ];
		}

		$settings = Settings::prepare_saved( $form['definition']['settings'] );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		$data_values = [
			'title'  => $form['title'],
			'status' => $form['status'],
		];
		$data        = [
			'appearance_settings' => 'appearance' === $this->section,
			'tab'                 => $tab,
			'sections'            => $tab ? SettingsRegistry::sections( $tab ) : [],
			'section'             => $this->section,
			'form'                => $form,
			'values'              => array_merge( $data_values, $settings ),
			'held_version'        => $form['version'],
			'error'               => null,
			'saved'               => false,
		];

		if ( 'appearance' === $this->section ) {
			$data['values'] = $settings['appearance'];
		}

		if ( 'POST' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			$keys = [
				'form_id',
				'nonce',
				'version',
				'complete',
				'settings',
				'retention_preview',
				'title',
				'status',
			];

			foreach ( $data['sections'] as $section ) {
				foreach ( $section['fields'] as $key => $field ) {
					if ( ! empty( $field['form_record'] ) && ! isset( $field['owner'] ) ) {
						$keys[] = $key;
					}
				}
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Exact target/version/nonce checked by process().
			$post   = wp_unslash( array_intersect_key( $_POST, array_flip( $keys ) ) );
			$result = $this->process( $post, $id );

			if ( ! is_wp_error( $result ) && isset( $result['retention_preview'] ) ) {
				$data['retention_preview'] = $result['retention_preview'];
				$data['values']['privacy'] = $result['privacy'];
			} elseif ( ! is_wp_error( $result ) ) {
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
			} else {
				$data['error'] = $result;
				$raw           = is_array( $post['settings'] ?? null ) ? $post['settings'] : [];
				$raw['title']  = $post['title'] ?? $form['title'];
				$raw['status'] = $post['status'] ?? $form['status'];

				foreach ( $data['values'] as $key => $value ) {
					if ( array_key_exists( $key, $raw ) && is_string( $raw[ $key ] ) ) {
						$data['values'][ $key ] = is_bool( $value ) ? '1' === $raw[ $key ] : $raw[ $key ];
					}
				}

				foreach ( $data['sections'] as $section ) {
					foreach ( $section['fields'] as $key => $field ) {
						if ( isset( $field['owner'] ) ) {
							$raw_value = $raw[ $field['owner'] ][ $key ] ?? null;

							if ( is_string( $raw_value ) ) {
								$data['values'][ $field['owner'] ][ $key ]       = $raw_value;
								$data['raw_controls'][ $field['owner'] ][ $key ] = $raw_value;
							}
						}
					}
				}

				$data['held_version'] = isset( $post['version'] ) && is_string( $post['version'] ) && ctype_digit( $post['version'] ) ? (int) $post['version'] : 0;
			}
		} else {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Receipt is user/form/version-bound and never performs a form write.
			$receipt = RequestFields::query_text( 'settings_receipt' );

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
			|| ! wp_verify_nonce( sanitize_text_field( $input['nonce'] ), 'lforms_' . $this->section . ':' . $id )
			|| $target !== $submitted_target
		) {
			return new \WP_Error( 'logical_forms_settings_forbidden', __( 'This settings request could not be verified. Reload before trying again.', 'logical-forms' ) );
		}

		$settings = $input['settings'] ?? [];
		$version  = $input['version'] ?? null;

		if ( '1' !== ( $input['complete'] ?? null ) || ! is_array( $settings ) || ! is_string( $version ) || ! ctype_digit( $version ) || (int) $version < 1 ) {
			return self::invalid_input();
		}

		if ( 'appearance' === $this->section ) {
			$fields = Appearance::fields();

			if ( array_diff_key( $fields, $settings ) || array_diff_key( $settings, $fields ) ) {
				return self::invalid_input();
			}

			foreach ( $fields as $key => $field ) {
				if ( isset( $field['min'] ) && is_string( $settings[ $key ] ) && ctype_digit( $settings[ $key ] ) && strlen( $settings[ $key ] ) <= 4 ) {
					$settings[ $key ] = (int) $settings[ $key ];
				}
			}

			$settings = Appearance::prepare( $settings );
			return is_wp_error( $settings ) ? $settings : API::update_form_settings( $id, [ 'settings' => [ 'appearance' => $settings ] ], (int) $version );
		}

		$tab = SettingsRegistry::get( $this->section );

		if ( ! $tab || ! current_user_can( $tab['capability'] ) ) {
			return new \WP_Error( 'logical_forms_settings_forbidden', __( 'You cannot change these form settings.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		if ( isset( $tab['render'] ) ) {
			return self::invalid_input();
		}

		$patch = $this->settings_patch( $input, SettingsRegistry::sections( $tab ), $id );

		if ( ! is_wp_error( $patch ) && 'privacy' === $this->section && '1' === ( $input['retention_preview'] ?? '' ) ) {
			$form = API::get_form( $id );

			if ( is_wp_error( $form ) || (int) $version !== $form['version'] || 'trash' === $form['status'] ) {
				return new \WP_Error( 'logical_forms_retention_conflict', __( 'The form changed. Reload it before previewing retention.', 'logical-forms' ) );
			}

			$form['definition']['settings'] = array_replace( $form['definition']['settings'], $patch['settings'] );
			$preview                        = RetentionPolicy::preview( $form );
			return is_wp_error( $preview ) ? $preview : [
				'retention_preview' => $preview,
				'privacy'           => $patch['settings']['privacy'],
			];
		}

		return is_wp_error( $patch ) ? $patch : API::update_form_settings( $id, $patch, (int) $version );
	}

	/**
	 * Decode the controls shown on this tab into a single versioned update.
	 *
	 * @param array $input Unslashed request.
	 * @param array $sections Editable sections.
	 * @param int   $id Form identity.
	 *
	 * @return array|\WP_Error Native settings patch.
	 */
	private function settings_patch( array $input, array $sections, int $id ) {
		$direct_fields  = [];
		$grouped_fields = [];
		$patch          = [];
		$settings       = $input['settings'] ?? [];

		foreach ( $sections as $section ) {
			foreach ( $section['fields'] as $key => $field ) {
				if ( isset( $field['owner'] ) ) {
					$grouped_fields[ $field['owner'] ][ $key ] = $field;
				} elseif ( ! empty( $field['form_record'] ) ) {
					if ( ! is_string( $input[ $key ] ?? null ) ) {
						return self::invalid_input();
					}

					$patch[ $key ] = $input[ $key ];
				} else {
					$direct_fields[ $key ] = $field;
				}
			}
		}

		$expected = $direct_fields + $grouped_fields;

		if ( array_diff_key( $expected, $settings ) || array_diff_key( $settings, $expected ) ) {
			return self::invalid_input();
		}

		$groups   = array_intersect_key( $settings, $grouped_fields );
		$settings = SettingControls::submitted( array_intersect_key( $settings, $direct_fields ), $direct_fields );

		if ( is_wp_error( $settings ) ) {
			return $settings;
		}

		if ( $grouped_fields ) {
			$form = API::get_form( $id );

			if ( is_wp_error( $form ) ) {
				return $form;
			}

			foreach ( $grouped_fields as $owner => $fields ) {
				$raw = $groups[ $owner ];

				if ( ! is_array( $raw ) || array_diff_key( $fields, $raw ) || array_diff_key( $raw, $fields ) ) {
					return self::invalid_input();
				}

				$stored = $form['definition']['settings'][ $owner ] ?? [];

				foreach ( $stored as $key => $value ) {
					if ( isset( $fields[ $key ] ) ) {
						$fields[ $key ]['saved_value'] = $value;
					}
				}

				$values = SettingControls::submitted( $raw, $fields );

				if ( ! is_wp_error( $values ) ) {
					$valid = SettingsRegistry::validate_choices( $values, $fields, $form );

					if ( is_wp_error( $valid ) ) {
						$values = $valid;
					}
				}

				if ( is_wp_error( $values ) ) {
					$data                   = $values->get_error_data() ?? [];
					$data['settings_owner'] = $owner;
					$values->add_data( $data );
					return $values;
				}

				$settings[ $owner ] = array_replace( $stored, $values );
			}
		}

		$patch['settings'] = $settings;
		return $patch;
	}

	/**
	 * Return a consistent error for a malformed settings request.
	 *
	 * @return \WP_Error Request failure.
	 */
	private static function invalid_input(): \WP_Error {
		return new \WP_Error( 'logical_forms_settings_input', __( 'The settings request is incomplete. Nothing was saved.', 'logical-forms' ) );
	}

	/**
	 * Add the existing form-settings presentation scope.
	 *
	 * @param string $classes Existing admin body classes.
	 *
	 * @return string Classes including the form-settings scope.
	 */
	public function body_class( $classes ): string {
		return $classes . ' logical-forms-form-settings-screen' . ( 'general' === $this->section ? ' logical-forms-form-general-screen' : '' );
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

		if ( isset( $data['tab']['render'] ) ) {
			require LFORMS_PATH . 'templates/admin/form-settings-screen.php';
			return;
		}

		$template = $data['appearance_settings'] ? 'appearance' : 'form-settings-tab';

		require LFORMS_PATH . 'templates/admin/' . $template . '.php';
	}
}
