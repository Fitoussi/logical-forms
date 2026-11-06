<?php
/**
 * Native settings editor for a registered form extension.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\SettingControls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form           = $data['form'];
$extension_tab  = $data['extension_tab'];
$section        = $data['section'];
$settings_error = $data['error'];
$control_errors = $settings_error ? ( $settings_error->get_error_data()['fields'] ?? [] ) : [];
$url            = FormSettings::url( $form['id'], $section );
$strings        = [
	'saved'   => __( 'Changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
];
?>
<form class="lforms-general" method="post" action="<?php echo esc_url( $url ); ?>" data-general-settings data-settings-section="<?php echo esc_attr( $section ); ?>" data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $settings_error ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>">
	<input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_' . $section . ':' . $form['id'], 'nonce', false ); ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $form, $data, $settings_error ): void {
			?>
			<div class="lforms-general-actions">
				<?php FormHeader::save_status( $data['saved'], (bool) $settings_error ); ?>
				<?php FormHeader::publishing_actions( $form ); ?>
				<?php FormHeader::save_button(); ?>
			</div>
			<?php
		},
		$section
	);
	?>
	<div class="lforms-general-layout">
		<?php FormSettings::sidebar( $form['id'], $section ); ?>
		<div class="lforms-general-main">
			<?php
			$heading = [
				'title'       => $extension_tab['title'],
				'description' => $extension_tab['description'],
			];
			require __DIR__ . '/form-settings-heading.php';

			if ( $settings_error ) {
				$ui->notice( $settings_error->get_error_message(), 'error' );
				echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Reload saved settings', 'logical-forms' ) . '</a></p>';
			}
			?>
			<div class="lforms-general-sections">
				<section class="lforms-general-section" aria-labelledby="lforms-extension-settings-heading">
					<h2 id="lforms-extension-settings-heading"><?php esc_html_e( 'Configuration', 'logical-forms' ); ?></h2>
					<div>
						<?php
						foreach ( $extension_tab['fields'] as $key => $field ) {
							$args = [
								'id'          => $ui->id( $section . '-' . $key ),
								'name'        => 'settings[' . $key . ']',
								'label'       => $field['label'],
								'description' => $field['description'],
								'value'       => $data['values'][ $key ],
								'error'       => $control_errors[ $key ] ?? '',
							];
							SettingControls::render( $ui, $args, $field );
						}
						?>
					</div>
				</section>
			</div>
		</div>
	</div>
	<input type="hidden" name="complete" value="1">
</form>
