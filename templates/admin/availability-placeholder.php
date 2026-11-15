<?php
/**
 * Locked Availability controls for Free.
 *
 * @package LogicalForms
 */

use LogicalForms\Admin\Forms\Settings\AvailabilitySettings;
use LogicalForms\Admin\SettingControls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$stored = $form['definition']['settings'][ AvailabilitySettings::OWNER ] ?? [];
?>
<div class="logical-forms-general-sections logical-forms-availability-settings">
	<?php foreach ( $tab['sections'] as $key => $section ) : ?>
		<?php
		$saved      = false;
		$toggle_key = $key . '_enabled';
		$toggle     = $section['fields'][ $toggle_key ];
		$heading_id = $ui->id( 'availability-section-' . $key );
		$notice_id  = $ui->id( 'availability-notice-' . $key );

		foreach ( $section['fields'] as $name => $field ) {
			if ( ( $stored[ $name ] ?? $field['default'] ) !== $field['default'] ) {
				$saved = true;
				break;
			}
		}
		?>
		<section class="logical-forms-general-section" aria-labelledby="<?php echo esc_attr( $heading_id ); ?>">
			<h2 id="<?php echo esc_attr( $heading_id ); ?>"><?php echo esc_html( $section['title'] ); ?></h2>
			<div class="logical-forms-availability-locked">
				<div class="logical-forms-availability-toggle">
					<?php
					$args = [
						'id'              => $ui->id( 'availability-' . $toggle_key ),
						'name'            => $toggle_key,
						'label'           => $toggle['label'],
						'value'           => false,
						'attributes'      => [ 'disabled' => true ],
						'unchecked_value' => null,
					];
					SettingControls::render( $ui, $args, $toggle );
					?>
				</div>
				<details class="logical-forms-availability-pro">
					<summary aria-describedby="<?php echo esc_attr( $heading_id ); ?>" aria-controls="<?php echo esc_attr( $notice_id ); ?>">
						<span class="logical-forms-locked-option-pro"><?php esc_html_e( 'Pro', 'logical-forms' ); ?></span>
						<?php if ( $saved ) : ?>
							<span class="logical-forms-locked-option-saved"><?php esc_html_e( 'Saved · Inactive', 'logical-forms' ); ?></span>
						<?php endif; ?>
					</summary>
				</details>
				<div id="<?php echo esc_attr( $notice_id ); ?>" class="logical-forms-availability-notice">
					<?php $ui->notice( __( 'Activate Logical Forms Pro to use this setting.', 'logical-forms' ) ); ?>
				</div>
			</div>
		</section>
	<?php endforeach; ?>
</div>
