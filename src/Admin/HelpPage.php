<?php
/**
 * Permanent getting-started, documentation and support page.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Settings\SiteTabs;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Present useful destinations without reading credentials or performing setup.
 */
final class HelpPage {

	/**
	 * Build the canonical local Help destination.
	 *
	 * @return string Administrative URL.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=logical-forms-help' );
	}

	/**
	 * Prepare fixed guide links and request-local integration availability.
	 *
	 * @return array|\WP_Error Page data or permission error.
	 */
	public function load() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_help_access', __( 'You cannot access this page.', 'logical-forms' ), [ 'status' => 403 ] );
		}

		add_filter( 'admin_body_class', [ $this, 'body_class' ] );
		$stylesheet = 'build/css/help.min.css';
		wp_enqueue_style( 'logical-forms-help', LFORMS_URL . $stylesheet, [], (string) filemtime( LFORMS_PATH . $stylesheet ) );
		$steps  = [
			[
				'title'       => __( 'Choose a starting point', 'logical-forms' ),
				'description' => __( 'Use the Contact starter, browse templates, or start with a blank form.', 'logical-forms' ),
				'guide'       => [
					'label' => __( 'Creating a form', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/create-a-form-from-a-starter/',
				],
			],
			[
				'title'       => __( 'Customize and test it', 'logical-forms' ),
				'description' => __( 'Edit the fields and notification recipient. A test submission in Preview creates a real entry.', 'logical-forms' ),
				'guide'       => [
					'label' => __( 'Testing your form', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/test-a-form/',
				],
			],
			[
				'title'       => __( 'Add it to a page', 'logical-forms' ),
				'description' => __( 'Choose a page with Embed or copy the shortcode. View submissions under Entries.', 'logical-forms' ),
				'guide'       => [
					'label' => __( 'Embedding a form', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/embed-a-form/',
				],
			],
		];
		$guides = [
			[
				'title'       => __( 'Email delivery', 'logical-forms' ),
				'description' => __( 'Choose how notification emails are sent and check that they arrive.', 'logical-forms' ),
				'icon'        => 'mail',
				'guide'       => [
					'label' => __( 'Email setup guide', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/email-sending-settings/',
				],
			],
			[
				'title'       => __( 'Spam protection', 'logical-forms' ),
				'description' => __( 'Get Turnstile keys and add CAPTCHA protection to your forms.', 'logical-forms' ),
				'icon'        => 'check',
				'guide'       => [
					'label' => __( 'Set up Turnstile', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/captcha-settings/#keys',
				],
			],
		];
		$tabs   = SiteTabs::all();

		if ( isset( $tabs['helpscout'] ) && SiteTabs::can_manage( 'helpscout' ) ) {
			$guides[] = [
				'title'       => __( 'Help Scout', 'logical-forms' ),
				'description' => __( 'Connect your account and send form requests to your inbox.', 'logical-forms' ),
				'icon'        => 'mail',
				'guide'       => [
					'label' => __( 'Connect Help Scout', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/help-scout-addon/#connection',
				],
			];
		}

		$resources = [
			[
				'label' => __( 'Configure notifications', 'logical-forms' ),
				'url'   => 'https://logicalforms.io/docs/form-notifications/',
			],
			[
				'label' => __( 'Configure confirmations', 'logical-forms' ),
				'url'   => 'https://logicalforms.io/docs/form-confirmations/',
			],
			[
				'label' => __( 'View and manage entries', 'logical-forms' ),
				'url'   => 'https://logicalforms.io/docs/find-and-filter-entries/',
			],
			[
				'label' => __( 'Customize form appearance', 'logical-forms' ),
				'url'   => 'https://logicalforms.io/docs/form-appearance/',
			],
			[
				'label' => __( 'Work with conditional logic', 'logical-forms' ),
				'url'   => 'https://logicalforms.io/docs/field-conditions/',
			],
		];

		return [
			'data'         => compact( 'steps', 'guides', 'resources' ),
			'presentation' => [ 'render_heading' => false ],
		];
	}

	/**
	 * Keep the cream page presentation scoped to Help.
	 *
	 * @param string $classes Existing admin classes.
	 *
	 * @return string Classes with the Help scope.
	 */
	public function body_class( string $classes ): string {
		return $classes . ' logical-forms-help-screen';
	}

	/**
	 * Render the product-owned page inside the existing dashboard shell.
	 *
	 * @param array $view Prepared framework view.
	 *
	 * @return void
	 */
	public function render( array $view ): void {
		$data = $view['data'];
		require LFORMS_PATH . 'templates/admin/help.php';
	}
}
