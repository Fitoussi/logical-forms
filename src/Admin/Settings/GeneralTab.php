<?php
/**
 * General site settings and the shared suite-license widget.
 *
 * @package LogicalForms\Admin\Settings
 */

namespace LogicalForms\Admin\Settings;

use LogicalForms\Licensing\LicenseUIHelper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep license actions in the SDK, independently of other Settings saves.
 */
final class GeneralTab {

	/**
	 * Request-owned SDK adapter, available only after runtime election.
	 *
	 * @var LicenseUIHelper|null
	 */
	private ?LicenseUIHelper $license = null;

	/**
	 * Register SDK AJAX before admin-ajax dispatch without requiring Connect.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( null === $this->license && class_exists( 'OddlyLogical\Licensing\LicenseUIHelper' ) ) {
			$this->license = new LicenseUIHelper();
		}
	}

	/**
	 * Load General presentation without saving, checking or exporting credentials.
	 *
	 * @return array Empty native tab state.
	 */
	public function load(): array {
		Page::enqueue();

		if ( null !== $this->license ) {
			$this->license->enqueue_assets();
		}

		return [];
	}

	/**
	 * Render the standard widget without a second Save button or nested form.
	 *
	 * @return void
	 */
	public function render(): void {
		echo '<section class="logical-forms-plugin-settings logical-forms-general-settings" aria-label="' . esc_attr__( 'General', 'logical-forms' ) . '">';
		echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'General', 'logical-forms' ) . '</h2>';
		echo '<div class="logical-forms-plugin-sections"><section id="logical-forms-license" class="logical-forms-plugin-section" aria-labelledby="logical-forms-license-title">';
		echo '<h3 id="logical-forms-license-title">' . esc_html__( 'License', 'logical-forms' ) . '</h3><div>';

		if ( null === $this->license ) {
			echo '<p>' . esc_html__( 'License management is unavailable. Reinstall the complete Logical Forms package to restore it. Your forms remain available.', 'logical-forms' ) . '</p>';
		} else {
			$this->license->render_license_block( [ 'collapsible' => false ] );
		}

		echo '</div></section></div></section>';
	}
}
