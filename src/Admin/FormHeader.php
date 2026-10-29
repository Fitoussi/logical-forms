<?php
/**
 * Shared presentation for the selected form's working pages.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render navigation without owning any page's save or management lifecycle.
 */
final class FormHeader {

	/**
	 * Enqueue the product-owned header only for an authorized form page.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/css/form-header.min.css';
		wp_enqueue_style( 'lforms-form-header', LFORMS_URL . $file, [], (string) filemtime( LFORMS_PATH . $file ) );
	}

	/**
	 * Render common identity/navigation and the caller's existing action controls.
	 *
	 * @param array    $form Authorized saved form.
	 * @param string   $page Current build, settings or entries page.
	 * @param callable $actions Trusted page-owned action renderer.
	 *
	 * @return void
	 */
	public static function render( array $form, string $page, callable $actions ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Page and actions are used by the included template.
		$pages = [
			'build'    => [
				'label' => __( 'Build', 'logical-forms' ),
				'url'   => FormsScreen::editor_url( $form['id'] ),
			],
			'settings' => [
				'label' => __( 'Settings', 'logical-forms' ),
				'url'   => FormSettings::url( $form['id'] ),
			],
			'entries'  => [
				'label' => __( 'Entries', 'logical-forms' ),
				'url'   => Entries\Screen::form_url( $form['id'] ),
			],
		];
		require LFORMS_PATH . 'templates/admin/form-header.php';
	}
}
