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
	 * Assets are explicitly enqueued only when the Add-ons page is loaded.
	 *
	 * @return void
	 */
	protected function register_hooks() {
	}

	/**
	 * Keep optional account rendering and post-action reconciliation disabled.
	 *
	 * @return array Developer-owned manual licensing options.
	 */
	protected function get_widget_options(): array {
		$options                      = parent::get_widget_options();
		$options['connected_account'] = false;
		return $options;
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
	 * Label the approved pass plans when native EDD omits a price-name extension.
	 *
	 * Presentation only: EDD's returned activation allowance remains authoritative.
	 *
	 * @return array Native SDK details with a known plan label when available.
	 */
	public function prepare_license_details() {
		$details  = parent::prepare_license_details();
		$license  = $this->manager->get_license_data();
		$price    = $license['type_id'] ?? null;
		$statuses = [
			'valid',
			'expired',
		];
		$plans    = [
			0 => __( '1 Site', 'logical-forms' ),
			1 => __( '3 Sites', 'logical-forms' ),
			2 => __( '20 Sites', 'logical-forms' ),
		];

		if (
			! empty( $license['type_name'] )
			|| ! in_array( $this->manager->catalog_status(), $statuses, true )
			|| LicenseManager::ITEM_ID !== (int) ( $license['item_id'] ?? 0 )
			|| ( ! is_int( $price ) && ( ! is_string( $price ) || ! ctype_digit( $price ) ) )
		) {
			return $details;
		}

		if ( isset( $plans[ (int) $price ] ) ) {
			$details['plan'] = $plans[ (int) $price ];
		}

		return $details;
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
