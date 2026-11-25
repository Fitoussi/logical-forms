<?php
/**
 * General site settings and the Add-ons navigation link.
 *
 * @package LogicalForms\Admin\Settings
 */

namespace LogicalForms\Admin\Settings;

use LogicalForms\Admin\AddOnsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Preserve the General route while licensing is managed on Add-ons.
 */
final class GeneralTab {

	/**
	 * Load General presentation without saving, checking or exporting credentials.
	 *
	 * @return array Empty native tab state.
	 */
	public function load(): array {
		Page::enqueue();

		return [];
	}

	/**
	 * Link to the combined license and add-on management screen.
	 *
	 * @return void
	 */
	public function render(): void {
		echo '<section class="logical-forms-plugin-settings logical-forms-general-settings" aria-label="' . esc_attr__( 'General', 'logical-forms' ) . '">';
		echo '<h2 class="logical-forms-plugin-title">' . esc_html__( 'General', 'logical-forms' ) . '</h2>';
		echo '<p>' . esc_html__( 'Manage your Logical Forms license and official add-ons together on the Add-ons page.', 'logical-forms' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( AddOnsPage::url() ) . '">' . esc_html__( 'Open Add-ons', 'logical-forms' ) . '</a></p></section>';
	}
}
