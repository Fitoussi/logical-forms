<?php
/**
 * Official cards, licensed installation and native plugin activation.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\AddOns\Catalog;
use LogicalForms\AddOns\Installer;
use LogicalForms\AddOns\Inventory;
use LogicalForms\AddOns\StoreCatalog;
use LogicalForms\Licensing\LicenseManager;
use LogicalForms\Licensing\LicenseUIHelper;
use OddlyLogical\Licensing\Compatibility\WPGeo\HostedInstallation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Browse local inventory without requiring a store connection.
 */
final class AddOnsPage {

	/**
	 * Native suite widget and its guarded SDK actions.
	 *
	 * @var LicenseUIHelper|null
	 */
	private ?LicenseUIHelper $license = null;

	/**
	 * Register signed-in actions after SDK election, before AJAX dispatch.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( null === $this->license && class_exists( 'OddlyLogical\\Licensing\\LicenseUIHelper' ) ) {
			$this->license = new LicenseUIHelper();
		}

		add_action( 'wp_ajax_lforms_manage_addon', [ $this, 'ajax_change' ] );
		add_action( 'wp_ajax_lforms_refresh_addons', [ $this, 'ajax_refresh' ] );
	}

	/**
	 * Canonical page destination, independent of external return URLs.
	 *
	 * @return string Native admin URL.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=logical-forms-addons' );
	}

	/**
	 * Keep every license link on the same Add-ons screen.
	 *
	 * @return string Local widget anchor.
	 */
	public static function license_url(): string {
		return self::url() . '#logical-forms-license';
	}

	/**
	 * Prepare cards or process the explicit native plugin-state POST.
	 *
	 * @return array Prepared framework state.
	 */
	public function load(): array {
		$error   = null;
		$handoff = null;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Fixed request method; change_state() validates controls and nonce.
		if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- change_state() verifies the exact operation/add-on nonce before writing.
			$result = $this->change_state( wp_unslash( $_POST ) );

			if ( is_array( $result ) && isset( $result['handoff'] ) ) {
				$handoff = $result['handoff'];
			} elseif ( ! is_wp_error( $result ) ) {
				wp_safe_redirect( self::url(), 303 );
				exit;
			}

			$error = is_wp_error( $result ) ? $result : null;
		}

		$this->register();

		if ( null !== $this->license ) {
			$this->license->enqueue_assets();
		}

		wp_enqueue_style( 'logical-forms-addons', LFORMS_URL . 'build/css/addons.min.css', [], (string) filemtime( LFORMS_PATH . 'build/css/addons.min.css' ) );
		wp_enqueue_script( 'logical-forms-addons', LFORMS_URL . 'build/js/addons.min.js', [ 'jquery' ], (string) filemtime( LFORMS_PATH . 'build/js/addons.min.js' ), true );
		wp_localize_script(
			'logical-forms-addons',
			'logicalFormsAddons',
			[
				'url'          => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'lforms_refresh_addons' ),
				'busy'         => __( 'Please wait…', 'logical-forms' ),
				'busy_labels'  => [
					'install'          => __( 'Installing…', 'logical-forms' ),
					'complete_install' => __( 'Installing…', 'logical-forms' ),
					'activate'         => __( 'Activating…', 'logical-forms' ),
					'deactivate'       => __( 'Deactivating…', 'logical-forms' ),
				],
				'failed'       => __( 'The request could not be completed. Reload Add-ons to check its status before trying again.', 'logical-forms' ),
				'license_busy' => __( 'Wait for the license update to finish before changing an add-on.', 'logical-forms' ),
				'reload'       => __( 'Reload Add-ons', 'logical-forms' ),
			]
		);
		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		$data            = $this->data( $error );
		$data['handoff'] = $handoff;
		return [ 'data' => $data ];
	}

	/**
	 * Read current cards without processing a write or enqueuing page assets.
	 *
	 * @param \WP_Error|null $error Native operation failure.
	 * @return array Current, locally authoritative page state.
	 */
	public function data( ?\WP_Error $error = null ): array {
		$manager = class_exists( 'OddlyLogical\\Licensing\\LicenseManagerBase' ) ? new LicenseManager() : null;
		$license = null !== $manager ? $manager->catalog_status() : 'unavailable';
		$key     = null !== $manager ? $manager->get_license_key() : '';
		$catalog = StoreCatalog::read();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only navigation result. It never authorizes or performs an installation or other write.
		$cancelled = isset( $_GET['ollicense_installation_result'] ) && is_string( $_GET['ollicense_installation_result'] ) && 'cancelled' === sanitize_text_field( wp_unslash( $_GET['ollicense_installation_result'] ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only return locator; completion requires its own session-bound POST nonce.
		$intent  = isset( $_GET['ollicense_installation'] ) && is_string( $_GET['ollicense_installation'] ) ? sanitize_text_field( wp_unslash( $_GET['ollicense_installation'] ) ) : '';
		$pending = ! $cancelled && class_exists( HostedInstallation::class ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $intent ) ? ( new HostedInstallation() )->pending( $intent ) : null;

		if ( null !== $pending && ( Inventory::product( $pending['product_id'] )['plugin'] ?? '' ) !== $pending['plugin_basename'] ) {
			$pending = null;
		}

		if ( ! $cancelled && null === $error && '' !== $intent && null === $pending ) {
			$error = new \WP_Error( 'logical_forms_addon_return', __( 'This installation request is no longer available. Check the add-on status below before starting again.', 'logical-forms' ) );
		}

		return [
			'cards'           => $this->cards( is_wp_error( $catalog ) ? StoreCatalog::cached() : $catalog ),
			'license'         => $license,
			'has_license_key' => is_string( $key ) && '' !== trim( $key ),
			'error'           => $error,
			'notice'          => $cancelled ? __( 'Installation cancelled.', 'logical-forms' ) : '',
			'catalog_error'   => is_wp_error( $catalog ) ? $catalog : null,
			'pending'         => $pending,
			'handoff'         => null,
		];
	}

	/**
	 * Reuse the native guarded command and return fresh PHP-rendered cards.
	 *
	 * @return void
	 */
	public function ajax_change(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- change_state() verifies POST, operation-specific nonce, capability and local identity.
		$input  = wp_unslash( $_POST );
		$result = $this->change_state( $input, false );

		if ( is_wp_error( $result ) ) {
			wp_send_json_error( [ 'message' => wp_strip_all_tags( $result->get_error_message() ) ], 400 );
		}

		if ( is_array( $result ) && isset( $result['handoff'] ) ) {
			wp_send_json_success( $result );
		}

		$operation = $input['lforms_addon_action'];
		$messages  = [
			'install'          => __( 'Add-on installed. You can activate it when ready.', 'logical-forms' ),
			'complete_install' => __( 'Add-on installed. You can activate it when ready.', 'logical-forms' ),
			'activate'         => __( 'Add-on activated.', 'logical-forms' ),
			'deactivate'       => __( 'Add-on deactivated.', 'logical-forms' ),
		];
		wp_send_json_success(
			[
				'html'    => $this->cards_html(),
				'message' => $messages[ $operation ],
			]
		);
	}

	/**
	 * Refresh card presentation after native SDK license actions.
	 *
	 * @return void
	 */
	public function ajax_refresh(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- The exact refresh nonce and native capability are verified below.
		$input = wp_unslash( $_POST );
		$nonce = $input['nonce'] ?? null;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Exact method comparison only; nonce type is checked before verification.
		if ( 'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) || ! current_user_can( 'manage_options' ) || ! is_string( $nonce ) || ! wp_verify_nonce( $nonce, 'lforms_refresh_addons' ) ) {
			wp_send_json_error( [ 'message' => __( 'Reload Add-ons to refresh this page.', 'logical-forms' ) ], 403 );
		}

		wp_send_json_success( [ 'html' => $this->cards_html() ] );
	}

	/**
	 * Render only the replaceable cards, keeping typed license input mounted.
	 *
	 * @return string Escaped native card markup.
	 */
	public function cards_html(): string {
		$data = $this->data();
		ob_start();
		require LFORMS_PATH . 'templates/admin/addons-cards.php';
		return ob_get_clean();
	}

	/**
	 * Render the original SDK widget with no additional credential storage.
	 *
	 * @return void
	 */
	public function render_license(): void {
		if ( null === $this->license ) {
			echo '<p>' . esc_html__( 'License management is unavailable. Reinstall the complete Logical Forms package to restore it. Your forms remain available.', 'logical-forms' ) . '</p>';
			return;
		}

		$this->license->render_license_block( [ 'collapsible' => false ] );
	}

	/**
	 * Read native installation state and requirements on this screen only.
	 *
	 * @param array $versions Validated public versions for known add-ons.
	 * @return array Official cards with effective native state.
	 */
	public function cards( array $versions = [] ): array {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$installed = get_plugins();
		$cards     = [];

		foreach ( Inventory::all( $versions ? $versions : StoreCatalog::cached() ) as $slug => $definition ) {
			$plugin  = $definition['plugin'];
			$present = isset( $installed[ $plugin ] );
			$active  = $present && is_plugin_active( $plugin );
			$blocked = null;
			$version = $present ? $installed[ $plugin ]['Version'] : '';
			$latest  = $definition['latest_version'];

			if ( $present ) {
				$blocked = $active ? $this->deactivation_error( $plugin ) : $this->activation_error( $plugin );
			}

			$state          = [
				'plugin'           => $plugin,
				'state'            => $active ? 'active' : ( $present ? 'inactive' : 'missing' ),
				'version'          => $present ? $version : $latest,
				'update_available' => $present && '' !== $latest && version_compare( $latest, $version, '>' ) ? $latest : '',
				'can_install'      => Installer::available() && '' !== $definition['package_id'] && empty( $definition['conflict'] ) && 'logical-forms-all-access' === $definition['license_group'],
				'blocked'          => $blocked,
			];
			$cards[ $slug ] = array_replace( $definition, $state );
		}

		return $cards;
	}

	/**
	 * Install or change a known add-on with native permissions and hooks.
	 *
	 * @param array $input Unslashed native POST controls.
	 * @param bool  $redirect_on_error Whether native activation may set its fatal-error recovery redirect.
	 *
	 * @return true|array|\WP_Error Native operation outcome or first-install handoff.
	 */
	public function change_state( array $input, bool $redirect_on_error = true ) {
		$slug         = $input['lforms_addon'] ?? null;
		$nonce        = $input['lforms_addon_nonce'] ?? null;
		$operation    = $input['lforms_addon_action'] ?? null;
		$intent       = $input['lforms_installation_intent'] ?? '';
		$nonce_action = 'lforms_addon:' . ( is_string( $operation ) ? $operation : '' ) . ':' . ( is_string( $slug ) ? $slug : '' );

		if ( 'complete_install' === $operation && is_string( $intent ) ) {
			$nonce_action .= ':' . $intent;
		}

		$operations = [
			'install',
			'complete_install',
			'activate',
			'deactivate',
		];

		if (
			'POST' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- Exact method comparison only.
			|| ! current_user_can( 'manage_options' )
			|| ! is_string( $slug )
			|| ! is_string( $nonce )
			|| ! is_string( $operation )
			|| ! in_array( $operation, $operations, true )
			|| ! wp_verify_nonce( $nonce, $nonce_action )
		) {
			return new \WP_Error( 'logical_forms_addon_request', __( 'This add-on request could not be verified. Reload the page and try again.', 'logical-forms' ) );
		}

		StoreCatalog::read();
		$plugin = Catalog::plugin( $slug );

		if ( '' === $plugin ) {
			return new \WP_Error( 'logical_forms_addon_unknown', __( 'Choose an official Logical Forms add-on.', 'logical-forms' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/plugin.php';

		if ( 'install' === $operation ) {
			return Installer::install( $slug );
		}

		if ( 'complete_install' === $operation ) {
			return is_string( $intent ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/', $intent ) ? Installer::complete( $slug, $intent )
				: new \WP_Error( 'logical_forms_addon_intent', __( 'This installation request is unavailable. Start again from Add-ons.', 'logical-forms' ) );
		}

		if ( 'deactivate' === $operation ) {
			$error = $this->deactivation_error( $plugin );

			if ( is_wp_error( $error ) ) {
				return $error;
			}

			deactivate_plugins( $plugin, false, false );
			return is_plugin_active( $plugin ) ? new \WP_Error( 'logical_forms_addon_deactivation', __( 'The add-on could not be deactivated. Review its status on the Plugins page.', 'logical-forms' ) ) : true;
		}

		$error = $this->activation_error( $plugin );

		if ( is_wp_error( $error ) ) {
			return $error;
		}

		if ( is_plugin_active( $plugin ) ) {
			return true;
		}

		$result = activate_plugin( $plugin, $redirect_on_error ? self::url() : '' );
		return is_wp_error( $result ) ? $result : true;
	}

	/**
	 * Retain native per-plugin authority and active dependency protection.
	 *
	 * @param string $plugin Canonical allowlisted basename.
	 *
	 * @return \WP_Error|null Why site deactivation is blocked.
	 */
	private function deactivation_error( string $plugin ): ?\WP_Error {
		if ( ! current_user_can( 'deactivate_plugin', $plugin ) ) {
			return new \WP_Error( 'logical_forms_addon_forbidden', __( 'You do not have permission to deactivate this add-on.', 'logical-forms' ) );
		}

		if ( is_plugin_active_for_network( $plugin ) ) {
			return new \WP_Error( 'logical_forms_addon_network', __( 'Manage this network-active add-on from Network Admin.', 'logical-forms' ) );
		}

		foreach ( get_plugins() as $file => $header ) {
			if ( ! is_plugin_active( $file ) ) {
				continue;
			}

			$dependencies = array_map( 'trim', explode( ',', $header['RequiresPlugins'] ) );

			if ( in_array( dirname( $plugin ), $dependencies, true ) ) {
				/* translators: %s: Name of an active dependent plugin. */
				return new \WP_Error( 'logical_forms_addon_dependent', sprintf( __( 'Deactivate %s first because it requires this add-on.', 'logical-forms' ), $header['Name'] ) );
			}
		}

		return null;
	}

	/**
	 * Recheck activation authority, local package and native dependency rules.
	 *
	 * @param string $plugin Canonical allowlisted basename.
	 *
	 * @return \WP_Error|null Why activation is blocked, if anything.
	 */
	private function activation_error( string $plugin ): ?\WP_Error {
		if ( ! current_user_can( 'activate_plugin', $plugin ) ) {
			return new \WP_Error( 'logical_forms_addon_forbidden', __( 'You do not have permission to activate this add-on.', 'logical-forms' ) );
		}

		if ( is_multisite() && is_network_only_plugin( $plugin ) ) {
			return new \WP_Error( 'logical_forms_addon_network', __( 'Activate this add-on from Network Admin.', 'logical-forms' ) );
		}

		$valid = validate_plugin( $plugin );

		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		if ( ! is_readable( WP_PLUGIN_DIR . '/' . dirname( $plugin ) . '/vendor/autoload.php' ) ) {
			return new \WP_Error( 'logical_forms_addon_incomplete', __( 'Reinstall the complete add-on ZIP before activating it.', 'logical-forms' ) );
		}

		$headers = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );

		if ( ! is_wp_version_compatible( $headers['RequiresWP'] ) || ! is_php_version_compatible( $headers['RequiresPHP'] ) ) {
			return new \WP_Error( 'logical_forms_addon_requirements', __( 'Update WordPress or PHP to meet this add-on’s requirements before activating it.', 'logical-forms' ) );
		}

		$installed    = get_plugins();
		$dependencies = explode( ',', $headers['RequiresPlugins'] );

		foreach ( $dependencies as $dependency ) {
			$dependency = trim( $dependency );

			if ( '' === $dependency ) {
				continue;
			}

			$active = false;

			foreach ( $installed as $file => $header ) {
				if ( ( dirname( $file ) === $dependency || $file === $dependency . '.php' ) && is_plugin_active( $file ) ) {
					$active = true;
					break;
				}
			}

			if ( ! $active ) {
				$names = [
					'logical-forms' => 'Logical Forms',
					'geo-my-wp'     => 'GEO my WP',
				];
				/* translators: %s: Required plugin name, or its declared slug when unavailable locally. */
				return new \WP_Error( 'logical_forms_addon_dependency', sprintf( __( 'Requires %s to be installed and active.', 'logical-forms' ), $names[ $dependency ] ?? $dependency ) );
			}
		}

		return null;
	}

	/**
	 * Keep styling on the Add-ons screen.
	 *
	 * @param string $classes Existing body classes.
	 *
	 * @return string Scoped classes.
	 */
	public function body_class( string $classes ): string {
		return $classes . ' logical-forms-addons-screen';
	}

	/**
	 * Render the native license widget and PHP-owned catalog.
	 *
	 * @param array $view Prepared framework state.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
		$data = $view['data'];
		require LFORMS_PATH . 'templates/admin/addons.php';
	}
}
