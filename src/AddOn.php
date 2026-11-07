<?php
/**
 * Register an add-on's settings and assets.
 *
 * @package LogicalForms
 */

namespace LogicalForms;

use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Use the existing settings registries and asset hooks from one add-on.
 */
abstract class AddOn {

	/**
	 * Identify this add-on in the settings registries.
	 *
	 * @return string Stable, prefixed settings slug.
	 */
	abstract protected function slug(): string;

	/**
	 * Declare the site settings tab.
	 *
	 * @return array Site tab declaration or an empty array.
	 */
	protected function site_settings(): array {
		return [];
	}

	/**
	 * Declare settings for individual forms.
	 *
	 * @return array Form settings declarations keyed by tab slug.
	 */
	protected function form_settings(): array {
		return [];
	}

	/**
	 * Declare scripts keyed by WordPress asset handle.
	 *
	 * @return array Script declarations with an enqueue callback for each handle.
	 */
	protected function scripts(): array {
		return [];
	}

	/**
	 * Declare styles keyed by WordPress asset handle.
	 *
	 * @return array Style declarations with an enqueue callback for each handle.
	 */
	protected function styles(): array {
		return [];
	}

	/**
	 * Register one add-on instance during Logical Forms initialization.
	 *
	 * @param AddOn $addon Add-on supplying settings and assets.
	 *
	 * @return true|\WP_Error Registration outcome. The settings registries accept declarations independently.
	 */
	final public static function register( AddOn $addon ): true|\WP_Error {
		$slug          = $addon->slug();
		$site_settings = $addon->site_settings();
		$form_settings = $addon->form_settings();
		$site          = $site_settings ? SiteTabs::register( $slug, $site_settings ) : true;
		$form          = $form_settings ? SettingsRegistry::register( $slug, $form_settings ) : true;

		if ( is_wp_error( $site ) ) {
			if ( is_wp_error( $form ) ) {
				$site->merge_from( $form );
			}

			return $site;
		}

		if ( is_wp_error( $form ) ) {
			return $form;
		}

		add_action( 'logical_forms_enqueue_form_assets', [ $addon, 'enqueue_form_assets' ], 10, 2 );
		add_action( 'logical_forms_admin_enqueue_assets', [ $addon, 'enqueue_admin_assets' ] );

		return true;
	}

	/**
	 * Enqueue assets for a rendered public form or saved Preview.
	 *
	 * @param array $form Public form configuration.
	 * @param array $context Rendering surface and saved-preview flag.
	 *
	 * @return void
	 */
	final public function enqueue_form_assets( array $form, array $context ): void {
		$context['form']    = $form;
		$context['form_id'] = $form['id'];
		$this->enqueue_assets( $context );
	}

	/**
	 * Enqueue assets for the resolved Logical Forms admin screen.
	 *
	 * @param array $context Admin screen context.
	 *
	 * @return void
	 */
	final public function enqueue_admin_assets( array $context ): void {
		$context['surface'] = 'admin';
		$this->enqueue_assets( $context );
	}

	/**
	 * Queue matching declarations using WordPress handles and dependencies.
	 *
	 * @param array $context Form or admin screen context.
	 *
	 * @return void
	 */
	private function enqueue_assets( array $context ): void {
		foreach ( $this->scripts() as $handle => $script ) {
			if ( is_callable( $script['enqueue'] ?? null ) && $script['enqueue']( $context ) ) {
				wp_enqueue_script( $handle, $script['src'], $script['deps'] ?? [], $script['version'] ?? false, $script['in_footer'] ?? true );
			}
		}

		foreach ( $this->styles() as $handle => $style ) {
			if ( is_callable( $style['enqueue'] ?? null ) && $style['enqueue']( $context ) ) {
				wp_enqueue_style( $handle, $style['src'], $style['deps'] ?? [], $style['version'] ?? false, $style['media'] ?? 'all' );
			}
		}
	}
}
