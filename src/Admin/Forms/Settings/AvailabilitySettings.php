<?php
/**
 * Shared declarations and the locked Availability preview.
 *
 * @package LogicalForms
 */

namespace LogicalForms\Admin\Forms\Settings;

use LogicalForms\Admin\Dashboard\UI\Controls;
use LogicalForms\Forms\SettingsRegistry;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep the Free and Pro screens aligned.
 */
final class AvailabilitySettings {

	/**
	 * Settings registry owner and saved group.
	 *
	 * @var string
	 */
	public const OWNER = 'lforms_availability';

	/**
	 * Describe the same controls in both editions.
	 *
	 * @return array Availability tab.
	 */
	public static function tab(): array {
		$date            = [
			'type'       => 'lforms_availability_datetime',
			'value_type' => 'string',
			'default'    => '',
			'max_bytes'  => 32,
		];
		$message         = [
			'type'       => 'textarea',
			'value_type' => 'string',
			'default'    => '',
			'max_bytes'  => 4000,
		];
		$toggle          = [
			'type'       => 'toggle',
			'value_type' => 'boolean',
			'default'    => false,
		];
		$schedule_fields = [ 'show_when_checked' => 'schedule_enabled' ];
		$cap_fields      = [ 'show_when_checked' => 'cap_enabled' ];

		return [
			'title'       => __( 'Availability', 'logical-forms' ),
			'description' => __( 'Set when this form can accept submissions.', 'logical-forms' ),
			'help_links'  => [
				[
					'label' => __( 'Schedule and submission limits', 'logical-forms' ),
					'url'   => 'https://logicalforms.io/docs/form-availability/',
				],
			],
			'position'    => 25,
			'sections'    => [
				'schedule' => [
					'title'  => __( 'Schedule', 'logical-forms' ),
					'fields' => [
						'schedule_enabled' => [ 'label' => __( 'Enable schedule', 'logical-forms' ) ] + $toggle,
						'opens_at'         => [
							'label'       => __( 'Opens at', 'logical-forms' ),
							/* translators: %s: WordPress site timezone. */
							'description' => sprintf( __( 'Site timezone: %s. Leave blank to open immediately.', 'logical-forms' ), wp_timezone_string() ),
						] + $date + $schedule_fields,
						'closes_at'        => [
							'label'       => __( 'Closes at', 'logical-forms' ),
							'description' => __( 'Leave blank to keep the form open after it starts.', 'logical-forms' ),
						] + $date + $schedule_fields,
						'pending_message'  => [ 'label' => __( 'Message before opening', 'logical-forms' ) ] + $message + $schedule_fields,
						'closed_message'   => [ 'label' => __( 'Message after closing', 'logical-forms' ) ] + $message + $schedule_fields,
					],
				],
				'cap'      => [
					'title'  => __( 'Total submission cap', 'logical-forms' ),
					'fields' => [
						'cap_enabled' => [ 'label' => __( 'Enable total submission cap', 'logical-forms' ) ] + $toggle,
						'cap'         => [
							'label'       => __( 'Maximum submissions', 'logical-forms' ),
							'description' => __( 'Counts accepted public submissions, including existing entries.', 'logical-forms' ),
							'type'        => 'number',
							'value_type'  => 'string',
							'default'     => '',
							'max_bytes'   => 19,
							'attributes'  => [
								'min'  => 1,
								'step' => 1,
							],
						] + $cap_fields,
						'cap_message' => [ 'label' => __( 'Message when the cap is reached', 'logical-forms' ) ] + $message + $cap_fields,
					],
				],
			],
		];
	}

	/**
	 * Leave the editable tab to the registered Pro provider.
	 *
	 * @return void
	 */
	public static function register_placeholder(): void {
		if ( SettingsRegistry::get( 'availability' ) ) {
			return;
		}

		$tab = self::tab();
		unset( $tab['sections'] );
		$tab['render'] = [ self::class, 'render_placeholder' ];
		SettingsRegistry::register_screen( 'availability', $tab );
	}

	/**
	 * Render the disabled toggles and Pro notices.
	 *
	 * @param array    $form Saved form.
	 * @param Controls $ui Scoped settings controls.
	 * @return void
	 */
	public static function render_placeholder( array $form, Controls $ui ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Used in the template.
		$tab = self::tab();
		require LFORMS_PATH . 'templates/admin/availability-placeholder.php';
	}

	/**
	 * Render a native local date/time input from its saved UTC instant.
	 *
	 * @param array $args Shared field arguments.
	 * @param array $option Registered declaration.
	 * @param array $context Form settings control context.
	 * @return string Escaped control markup.
	 */
	public static function render_datetime( array $args, array $option, array $context ): string { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Shared control signature.

		if ( empty( $context['posted'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', (string) $args['value'] ) ) {
			$instant       = \DateTimeImmutable::createFromFormat( '!Y-m-d\TH:i:s\Z', $args['value'], new \DateTimeZone( 'UTC' ) );
			$args['value'] = $instant && $instant->format( 'Y-m-d\TH:i:s\Z' ) === $args['value'] ? $instant->setTimezone( wp_timezone() )->format( 'Y-m-d\TH:i:s' ) : '';
		}

		ob_start();
		$context['ui']->field( $args, [ self::class, 'datetime_input' ] );
		return (string) ob_get_clean();
	}

	/**
	 * Emit a labeled native input using the shared renderer's attributes.
	 *
	 * @param array $control Prepared field arguments.
	 * @return void
	 */
	public static function datetime_input( array $control ): void {
		?>
		<input type="datetime-local" step="1" id="<?php echo esc_attr( $control['id'] ); ?>" name="<?php echo esc_attr( $control['name'] ); ?>" value="<?php echo esc_attr( (string) $control['value'] ); ?>"<?php disabled( ! empty( $control['attributes']['disabled'] ) ); ?>
			<?php if ( isset( $control['attributes']['aria-describedby'] ) ) : ?>
				aria-describedby="<?php echo esc_attr( $control['attributes']['aria-describedby'] ); ?>"
			<?php endif; ?>
			<?php if ( '' !== $control['error'] ) : ?>
				aria-invalid="true"
			<?php endif; ?>
		>
		<?php
	}
}
