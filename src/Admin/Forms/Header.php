<?php
/**
 * Shared presentation for the selected form's working pages.
 *
 * @package LogicalForms\Admin\Forms
 */

namespace LogicalForms\Admin\Forms;

use LogicalForms\API;
use LogicalForms\Admin\Entries\Screen as EntriesScreen;
use LogicalForms\Admin\Forms\Settings\Confirmations;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Settings\Notifications;
use LogicalForms\Frontend\Controller;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render navigation without owning any page's save or management lifecycle.
 */
final class Header {

	/**
	 * Enqueue the product-owned header only for an authorized form page.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		$file = 'build/css/form-header.min.css';
		wp_enqueue_style( 'logical-forms-form-header', LFORMS_URL . $file, [], (string) filemtime( LFORMS_PATH . $file ) );
		$file = 'build/js/form-header.min.js';
		wp_enqueue_script( 'logical-forms-form-header', LFORMS_URL . $file, [ 'jquery' ], (string) filemtime( LFORMS_PATH . $file ), true );
		Icons::enqueue();
		Embed::enqueue();
	}

	/**
	 * Link to the equivalent workspace without another form's action or entry IDs.
	 *
	 * @param int    $id Destination form identity.
	 * @param string $page Current workspace.
	 * @param string $section Current settings section.
	 *
	 * @return string Native destination URL.
	 */
	public static function switch_url( int $id, string $page, string $section = 'general' ): string {
		if ( 'entries' === $page ) {
			return EntriesScreen::form_url( $id );
		}

		if ( 'settings' === $page ) {
			if ( 'confirmations' === $section ) {
				return Confirmations::url( $id );
			} elseif ( 'notifications' === $section ) {
				return Notifications::url( $id );
			}

			return FormSettings::url( $id, $section );
		}

		return Screen::editor_url( $id );
	}

	/**
	 * Render the shared saved-preview link with an accessible icon-only label.
	 *
	 * @param int $id Authorized form identity.
	 *
	 * @return void
	 */
	public static function preview( int $id ): void {
		$label = __( 'Preview saved form (opens in a new tab)', 'logical-forms' );
		echo '<a class="logical-forms-form-header-preview" href="' . esc_url( Controller::preview_url( $id ) ) . '" target="_blank" rel="noopener" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">' . Icons::render( 'logical-forms-icon-preview' ) . '</a>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Icons escapes the shared decorative markup.
	}

	/**
	 * Keep the saved preview and Embed controls together across form workspaces.
	 *
	 * @param array $form Selected saved form.
	 * @return void
	 */
	public static function publishing_actions( array $form ): void {
		self::preview( $form['id'] );

		if ( 'trash' !== $form['status'] ) {
			?>
			<button type="button" class="logical-forms-form-header-embed" data-embed-open aria-haspopup="dialog" aria-controls="logical-forms-embed-dialog"><?php esc_html_e( 'Embed', 'logical-forms' ); ?></button>
			<?php
		}
	}

	/**
	 * Render quiet native feedback from the owning page's verified result.
	 *
	 * @param bool $saved The page verified a successful save receipt.
	 * @param bool $error The page retained a failed settings draft.
	 *
	 * @return void
	 */
	public static function save_status( bool $saved, bool $error ): void {
		$message = $error ? __( 'Unsaved changes', 'logical-forms' ) : ( $saved ? __( 'Changes saved', 'logical-forms' ) : '' );
		echo '<span data-general-save-state data-state="' . ( $error ? 'dirty' : 'saved' ) . '" role="status" aria-live="polite">' . esc_html( $message ) . '</span>';
	}

	/**
	 * Render identical native Save markup without owning its submission behavior.
	 *
	 * @param bool   $disabled Preserve an unavailable provider's disabled Save control.
	 * @param string $form_id Action editor form to submit from outside the form.
	 *
	 * @return void
	 */
	public static function save_button( bool $disabled = false, string $form_id = '' ): void {
		?>
		<button type="submit" class="logical-forms-general-save"<?php disabled( $disabled ); ?>
			<?php if ( '' !== $form_id ) : ?>
				form="<?php echo esc_attr( $form_id ); ?>" name="command" value="save"
			<?php endif; ?>
		><span class="logical-forms-general-save-spinner" aria-hidden="true"></span><span data-general-save-label><?php esc_html_e( 'Save changes', 'logical-forms' ); ?></span></button>
		<?php
	}

	/**
	 * Render common identity/navigation and the caller's existing action controls.
	 *
	 * @param array    $form Authorized saved form.
	 * @param string   $page Current build, settings or entries page.
	 * @param callable $actions Trusted page-owned action renderer.
	 * @param string   $section Current settings section for the form switcher.
	 *
	 * @return void
	 */
	public static function render( array $form, string $page, callable $actions, string $section = 'general' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Page, section and actions are used by the included template.
		$pages   = [
			'build'    => [
				'label' => __( 'Build', 'logical-forms' ),
				'url'   => Screen::editor_url( $form['id'] ),
			],
			'settings' => [
				'label' => __( 'Settings', 'logical-forms' ),
				'url'   => FormSettings::url( $form['id'] ),
			],
			'entries'  => [
				'label' => __( 'Entries', 'logical-forms' ),
				'url'   => EntriesScreen::form_url( $form['id'] ),
			],
		];
		$choices = [];
		$number  = 1;

		// The existing metadata query excludes trash and caps each database page at 100.
		do {
			$result = API::query_forms(
				[
					'page'     => $number,
					'per_page' => 100,
				]
			);

			if ( is_wp_error( $result ) ) {
				break;
			}

			foreach ( $result['items'] as $choice ) {
				$choices[ $choice['id'] ] = $choice['title'];
			}

			++$number;
		} while ( ( $number - 1 ) * 100 < $result['total'] );

		// Retain the authorized current identity, including a trashed entry's form.
		$choices[ $form['id'] ] = $form['title'];
		require LFORMS_PATH . 'templates/admin/form-header.php';
	}
}
