<?php
/**
 * Native commands for the shared action list.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Render guarded list commands on the owning settings screen.
 */
final class ActionList {

	/**
	 * Render one keyboard-operable native POST command.
	 *
	 * @param array  $data Prepared settings screen.
	 * @param array  $item Action identity and state.
	 * @param string $command Page command.
	 * @param string $label Accessible action label.
	 * @param string $icon Optional shared icon key.
	 *
	 * @return void
	 */
	public static function command( array $data, array $item, string $command, string $label, string $icon = '' ): void {
		$toggle = 'toggle' === $command;
		?>
		<form method="post" class="logical-forms-action-command" action="<?php echo esc_url( $data['list_url'] ); ?>" data-notification-operation="<?php echo esc_attr( $command ); ?>" data-form-id="<?php echo esc_attr( $data['form']['id'] ); ?>" data-action-id="<?php echo esc_attr( $item['id'] ); ?>">
			<?php ActionSettings::command_fields( $data, $item['id'], $command ); ?>
			<input type="hidden" name="complete" value="1">
			<button type="submit" name="command" value="<?php echo esc_attr( $command ); ?>" class="<?php echo $toggle ? 'logical-forms-action-toggle' : 'logical-forms-action-icon'; ?>" aria-label="<?php echo esc_attr( $label ); ?>" title="<?php echo esc_attr( $label ); ?>"
				<?php if ( $toggle ) : ?>
					role="switch" aria-checked="<?php echo $item['enabled'] ? 'true' : 'false'; ?>"
				<?php endif; ?>
			>
				<?php if ( $icon ) : ?>
					<?php echo Icons::render( 'logical-forms-icon-' . $icon ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped icon markup. ?>
				<?php endif; ?>
			</button>
		</form>
		<?php
	}
}
