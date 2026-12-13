<?php
/**
 * Explicit form retention settings and read-only candidate previews.
 *
 * @package LogicalForms\Retention
 */

namespace LogicalForms\Retention;

use LogicalForms\Database\Installer;
use LogicalForms\Privacy\Settings;
use LogicalForms\Settings\Schema;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep policy in the native versioned Privacy settings owner.
 */
final class Policy {

	/**
	 * Register one shared bounded-days rule for form and add-on settings.
	 *
	 * @return void
	 */
	public static function register(): void {
		Schema::register_rule( 'retention_days', [ self::class, 'days_declaration' ], [ self::class, 'days_value' ] );
	}

	/**
	 * Describe retention controls without enabling cleanup on existing forms.
	 *
	 * @return array Native field declarations.
	 */
	public static function fields(): array {
		return [
			'retention'      => [
				'type'        => 'select',
				'value_type'  => 'string',
				'label'       => __( 'Entry retention', 'logical-forms' ),
				'default'     => 'keep',
				'options'     => [
					'keep'   => __( 'Keep indefinitely', 'logical-forms' ),
					'trash'  => __( 'Move to Trash automatically', 'logical-forms' ),
					'delete' => __( 'Permanently delete automatically', 'logical-forms' ),
				],
				'description' => __( 'Applies to existing and new entries, including spam and test/API entries. Pending account work and unfinished or uncertain actions are deferred. Trash is reversible and is not automatically emptied. Permanent deletion removes owned entry data/files and source-linked edit/My Posts links; native accounts, posts, copied media, locations and remote content remain.', 'logical-forms' ),
			],
			'retention_days' => self::days_field( 90 ),
		];
	}

	/**
	 * Describe a bounded native integer control.
	 *
	 * @param int $default_days Suggested days while policy remains disabled.
	 * @return array Control declaration.
	 */
	public static function days_field( int $default_days ): array {
		return [
			'type'        => 'number',
			'value_type'  => 'integer',
			'label'       => __( 'After how many days?', 'logical-forms' ),
			'description' => __( 'Enter 1–36500 days. Entry age uses its original submission date. Daily cleanup runs when WordPress cron is available; this is a minimum age, not an exact deletion time.', 'logical-forms' ),
			'default'     => $default_days,
			'attributes'  => [
				'min'  => 1,
				'max'  => 36500,
				'step' => 1,
			],
			'rules'       => [ 'retention_days' => true ],
		];
	}

	/**
	 * Validate the shared days declaration.
	 *
	 * @param mixed $arguments Rule arguments.
	 * @param array $option Native declaration.
	 * @return bool Whether declared correctly.
	 */
	public static function days_declaration( $arguments, array $option ): bool {
		return true === $arguments && 'integer' === $option['value_type'];
	}

	/**
	 * Validate native days on UI, API and settings transfer paths.
	 *
	 * @param mixed $value Native value.
	 * @return true|\WP_Error Rule outcome.
	 */
	public static function days_value( $value ) {
		return is_int( $value ) && $value >= 1 && $value <= 36500 ? true : new \WP_Error( 'logical_forms_retention_days', __( 'Enter a retention period between 1 and 36500 days.', 'logical-forms' ) );
	}

	/**
	 * Check the complete effective form policy.
	 *
	 * @param array $policy Effective Privacy values.
	 * @return true|\WP_Error Policy outcome.
	 */
	public static function validate( array $policy ) {
		$modes = [ 'keep', 'trash', 'delete' ];

		if ( ! in_array( $policy['retention'], $modes, true ) ) {
			return new \WP_Error( 'logical_forms_retention_policy', __( 'Choose a valid entry retention policy.', 'logical-forms' ) );
		}

		return self::days_value( $policy['retention_days'] );
	}

	/**
	 * Count age-rule candidates without changing any settings or data.
	 *
	 * @param array $form Current form with candidate Privacy values.
	 * @return array|\WP_Error Safe count and selected policy.
	 */
	public static function preview( array $form ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return new \WP_Error( 'logical_forms_retention_forbidden', __( 'You cannot preview retention.', 'logical-forms' ) );
		}

		$policy = Settings::values( $form );

		if ( ! $policy ) {
			return new \WP_Error( 'logical_forms_retention_policy', __( 'The retention policy could not be validated.', 'logical-forms' ) );
		}

		global $wpdb;
		$where = 'trash' === $policy['retention'] ? " AND status<>'trash' AND retention_trashed=0" : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared identity/cutoff; optional clause is a fixed literal.
		$count = $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE form_id=%d AND created_at<%s', Installer::entries_table(), $form['id'], gmdate( 'Y-m-d H:i:s', time() - $policy['retention_days'] * DAY_IN_SECONDS ) ) . $where );

		if ( $wpdb->last_error ) {
			return new \WP_Error( 'logical_forms_retention_preview', __( 'Retention candidates could not be counted. Nothing was saved.', 'logical-forms' ) );
		}

		return [
			'count' => (int) $count,
			'mode'  => $policy['retention'],
			'days'  => $policy['retention_days'],
		];
	}

	/**
	 * Render candidate preview and the most recent bounded cleanup receipt.
	 *
	 * @param array      $form Current saved form.
	 * @param array|null $preview Optional unsaved native preview result.
	 * @return void
	 */
	public static function render( array $form, ?array $preview = null ): void {
		echo '<section class="logical-forms-general-section"><h2>' . esc_html__( 'Retention preview and status', 'logical-forms' ) . '</h2><div>';
		echo '<p><button type="submit" class="logical-forms-retention-preview" name="retention_preview" value="1">' . esc_html__( 'Preview retention', 'logical-forms' ) . '</button></p>';

		if ( null !== $preview ) {
			/* translators: 1: candidate count, 2: retention days. */
			echo '<p role="status">' . esc_html( sprintf( __( '%1$d entries meet the %2$d-day age rule. Nothing was saved. Pending or uncertain work is rechecked and deferred during cleanup.', 'logical-forms' ), $preview['count'], $preview['days'] ) ) . '</p>';

			if ( 'keep' === $preview['mode'] ) {
				echo '<p>' . esc_html__( 'Keep indefinitely is selected, so these entries will remain.', 'logical-forms' ) . '</p>';
			}
		}

		$status = get_option( 'lforms_retention_form_' . $form['id'], [] );
		Runner::render_status( $status );

		if ( get_option( 'lforms_retention_error', [] ) ) {
			echo '<p role="alert">' . esc_html__( 'The last retention batch was interrupted or could not access its storage. Check cron and integration availability; unfinished work is rechecked on the next scheduled run.', 'logical-forms' ) . '</p>';
		}

		$files = get_option( 'lforms_retention_files', [] );

		if ( ! empty( $files['files_pending'] ) ) {
			/* translators: %d: original files awaiting verified cleanup. */
			echo '<p>' . esc_html( sprintf( __( '%d original files remain pending verified cleanup in the most recent file batch. Check filesystem permissions and retained references.', 'logical-forms' ), $files['files_pending'] ) ) . '</p>';
		}

		echo '</div></section>';
	}
}
