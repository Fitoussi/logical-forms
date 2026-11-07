<?php
/**
 * Route the Forms list, builder and per-form settings.
 *
 * @package LogicalForms\Admin\Forms
 */

namespace LogicalForms\Admin\Forms;

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Admin\Forms\Builder\FormBuilder;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Forms\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Use the same screen to load and render the Forms view.
 */
final class Workspace {

	/**
	 * Screen selected for the current view.
	 *
	 * @var Screen|FormBuilder|FormSettings|Confirmations|Notifications|null
	 */
	private Screen|FormBuilder|FormSettings|Confirmations|Notifications|null $screen = null;

	/**
	 * Receive the Forms list and builder from the plugin bootstrap.
	 *
	 * @param Screen|null      $list_screen Forms list.
	 * @param FormBuilder|null $builder Saved-form builder.
	 */
	public function __construct( private ?Screen $list_screen = null, private ?FormBuilder $builder = null ) {
	}

	/**
	 * Load the requested Forms screen through its existing request handler.
	 *
	 * @return array|\WP_Error Screen data or a load error.
	 */
	public function load() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The builder validates the requested form.
		$is_builder = isset( $_GET['form_id'] );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Compare a fixed route; each screen verifies its own writes.
		if ( 'settings' === ( $_GET['view'] ?? '' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- Only built-in and registered section keys are accepted.
			$section      = $_GET['section'] ?? '';
			$this->screen = $this->settings_screen( $section );
		} elseif ( $is_builder ) {
			$this->screen = $this->builder;
		} else {
			$this->screen = $this->list_screen;
		}

		if ( null === $this->screen ) {
			$message = $is_builder ? __( 'The form builder is unavailable.', 'logical-forms' ) : __( 'Forms are unavailable.', 'logical-forms' );
			return new \WP_Error( 'logical_forms_unavailable', $message );
		}

		$loaded = $this->screen->load();

		if ( ! $this->screen instanceof Screen && ! is_wp_error( $loaded ) ) {
			$loaded['presentation'] = [
				'header_style'   => 'none',
				'render_heading' => false,
				'navigation'     => [ 'children' => 'horizontal' ],
			];

			if ( $this->screen instanceof Confirmations ) {
				$loaded['data']['section'] = 'confirmations';
			} elseif ( $this->screen instanceof Notifications ) {
				$loaded['data']['section'] = 'notifications';
			}
		}

		return $loaded;
	}

	/**
	 * Render the screen chosen during load.
	 *
	 * @param array    $view Loaded shell view.
	 * @param Controls $ui Shared dashboard controls.
	 *
	 * @return void
	 */
	public function render( array $view, Controls $ui ): void {
		if ( $this->screen instanceof Screen || $this->screen instanceof FormBuilder ) {
			$this->screen->render( $view );
		} elseif ( null !== $this->screen ) {
			$this->screen->render( $view, $ui );
		}
	}

	/**
	 * Resolve a built-in or registered settings section.
	 *
	 * @param mixed $section Requested section key.
	 *
	 * @return FormSettings|Confirmations|Notifications Settings screen.
	 */
	private function settings_screen( $section ): FormSettings|Confirmations|Notifications {
		if ( 'confirmations' === $section ) {
			return new Confirmations();
		}

		if ( 'notifications' === $section ) {
			return new Notifications();
		}

		if ( 'appearance' === $section || ( is_string( $section ) && SettingsRegistry::get( $section ) ) ) {
			return new FormSettings( $section );
		}

		return new FormSettings();
	}
}
