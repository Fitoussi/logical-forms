<?php
/**
 * Adapt the shared license widget for the Logical Forms suite.
 *
 * @package LogicalForms\Licensing
 */

namespace LogicalForms\Licensing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Reuse SDK rendering and guarded AJAX with no connected-account presentation.
 */
final class LicenseUIHelper extends \OddlyLogical\Licensing\LicenseUIHelper {

	/**
	 * Use the single suite manager for rendering and every SDK AJAX command.
	 *
	 * @var string
	 */
	protected const MANAGER_CLASS = LicenseManager::class;

	/**
	 * Assets are explicitly enqueued only when the General tab is loaded.
	 *
	 * @return void
	 */
	protected function register_hooks() {
	}

	/**
	 * Keep the widget visible but non-interactive before the suite is configured.
	 *
	 * @param array $args SDK presentation arguments.
	 * @return string Native widget HTML.
	 */
	public function get_license_block( $args = [] ) {
		$html = parent::get_license_block( $args );

		if ( ! $this->manager->configured() ) {
			return '<fieldset class="logical-forms-license-unavailable" disabled>' . $html . '</fieldset>';
		}

		return $html;
	}

	/**
	 * Explain one suite key without implying Free or existing features are locked.
	 *
	 * @return array SDK status messages.
	 */
	public function get_status_messages() {
		$messages             = parent::get_status_messages();
		$messages['inactive'] = $this->manager->configured()
			? __( 'Enter your Logical Forms license key for access to all official add-on downloads, updates and support. Your forms and installed add-ons remain available without an active license.', 'logical-forms' )
			: __( 'License activation is not available yet. Your forms and installed add-ons remain available.', 'logical-forms' );
		$messages['valid']    = __( 'Your Logical Forms license is active for this site.', 'logical-forms' );
		$messages['expired']  = __( 'Your license has expired. Renew it for add-on downloads, updates and support. Your forms and installed add-ons remain available.', 'logical-forms' );
		return $messages;
	}

	/**
	 * Suppress Connect prompts even when another product loads Connect.
	 *
	 * @param array $license_data Current native license record.
	 * @return string Empty presentation.
	 */
	protected function get_connected_account_prompt( $license_data ) {
		return '';
	}

	/**
	 * Keep shared account feedback from appearing in the suite widget.
	 *
	 * @return string Empty presentation.
	 */
	protected function get_account_notice() {
		return '';
	}
}
