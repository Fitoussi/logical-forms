<?php
/**
 * Compact action rows for the two form-owned settings lists.
 *
 * @package LogicalForms\Admin\Forms\Settings
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\Actions\Action;
use LogicalForms\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Presentation only; native commands still use the owning page and versioned API.
 */
final class ActionList {

	/**
	 * Render the saved order, retaining the required default at its protected position.
	 *
	 * @param array  $form Current form.
	 * @param string $area Confirmations or notifications.
	 *
	 * @return void
	 */
	public static function render( array $form, string $area ): void {
		$collection   = $form['definition']['actions'];
		$order        = $collection['order'][ $area ];
		$confirmation = 'confirmations' === $area;
		$page         = $confirmation ? Confirmations::class : Notifications::class;

		foreach ( $order as $position => $id ) {
			$item     = $collection['items'][ $id ];
			$default  = $confirmation && $id === $collection['default_confirmation_id'];
			$logic    = $item['conditional_logic'] ?? Action::condition_defaults();
			$summary  = $default ? __( 'Default · Used when no alternative matches', 'logical-forms' ) : ( $logic['enabled'] ? sprintf( /* translators: %s: rule count. */ _n( 'Conditional · %s rule', 'Conditional · %s rules', count( $logic['rules'] ), 'logical-forms' ), number_format_i18n( count( $logic['rules'] ) ) ) : __( 'Always', 'logical-forms' ) );
			$title_id = 'logical-forms-action-' . $form['id'] . '-' . $id . '-title';

			if ( ! $item['enabled'] ) {
				/* translators: %s: action's condition summary. */
				$summary = sprintf( __( 'Disabled · %s', 'logical-forms' ), $summary );
			}

			echo '<section class="logical-forms-action-row" aria-labelledby="' . esc_attr( $title_id ) . '" data-action-row="' . esc_attr( (string) $id ) . '">';

			if ( $default ) {
				echo '<button type="button" class="logical-forms-action-toggle" role="switch" aria-checked="true" aria-label="' . esc_attr__( 'Default confirmation is always enabled', 'logical-forms' ) . '" disabled></button>';
			} else {
				self::command( $form, $item, 'toggle', $item['enabled'] ? __( 'Disable', 'logical-forms' ) : __( 'Enable', 'logical-forms' ) );
			}

			echo '<div class="logical-forms-action-title"><h2 id="' . esc_attr( $title_id ) . '"><a href="' . esc_url( $page::url( $form['id'], $id ) ) . '">' . esc_html( $item['name'] ) . '</a></h2><span>' . esc_html( $summary ) . '</span></div><div class="logical-forms-action-buttons">';

			if ( $confirmation && ! $default ) {
				if ( $position > 0 ) {
					self::command( $form, $item, 'up', __( 'Move up', 'logical-forms' ), 'arrow-up' );
				}

				if ( $position < count( $order ) - 2 ) {
					self::command( $form, $item, 'down', __( 'Move down', 'logical-forms' ), 'arrow-down' );
				}
			}

			$label = sprintf( /* translators: %s: action name. */ __( 'Duplicate %s', 'logical-forms' ), $item['name'] );
			echo '<a class="logical-forms-action-icon" href="' . esc_url( add_query_arg( 'duplicate', '1', $page::url( $form['id'], $id ) ) ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '" data-notification-duplicate>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped icon markup.
			echo Icons::render( 'logical-forms-icon-duplicate' );
			echo '</a>';

			if ( ! $default ) {
				self::command( $form, $item, 'delete', __( 'Delete', 'logical-forms' ), 'trash' );
			}

			echo '</div></section>';
		}
	}

	/**
	 * Render one keyboard-operable native POST command without nested forms.
	 *
	 * @param array  $form Held form/version.
	 * @param array  $item Action identity and state.
	 * @param string $command Page command.
	 * @param string $label Accessible action label.
	 * @param string $icon Optional shared icon key.
	 *
	 * @return void
	 */
	private static function command( array $form, array $item, string $command, string $label, string $icon = '' ): void {
		$confirmation = 'confirmations' === $item['area'];
		$page         = $confirmation ? Confirmations::class : Notifications::class;
		$prefix       = $confirmation ? 'lforms_confirmation:' : 'lforms_notification:';
		$nonce        = $prefix . $form['id'] . ':' . $item['id'] . ( $confirmation ? '' : ':' . $command );
		$values       = [
			'form_id'   => $form['id'],
			'action_id' => $item['id'],
			'version'   => $form['version'],
			'command'   => $command,
			'complete'  => 1,
		];
		echo '<form method="post" class="logical-forms-action-command" action="' . esc_url( $page::url( $form['id'] ) ) . '" data-notification-operation="' . esc_attr( $command ) . '" data-form-id="' . esc_attr( (string) $form['id'] ) . '" data-action-id="' . esc_attr( (string) $item['id'] ) . '">';

		foreach ( $values as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}

		wp_nonce_field( $nonce, 'nonce', false );
		$label .= ' ' . $item['name'];
		echo '<button type="submit" class="' . esc_attr( 'toggle' === $command ? 'logical-forms-action-toggle' : 'logical-forms-action-icon' ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '"';

		if ( 'toggle' === $command ) {
			echo ' role="switch" aria-checked="' . ( $item['enabled'] ? 'true' : 'false' ) . '"';
		}

		echo '>';

		if ( $icon ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Shared escaped icon markup.
			echo Icons::render( 'logical-forms-icon-' . $icon );
		}

		echo '</button></form>';
	}
}
