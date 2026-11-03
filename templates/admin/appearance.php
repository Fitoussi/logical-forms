<?php
/**
 * Form-wide Appearance controls and an isolated, read-only live preview.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\FormSettings;
use LogicalForms\Admin\FormHeader;
use LogicalForms\Forms\Appearance;
use LogicalForms\Frontend\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form           = $data['form'];
$values         = $data['values'];
$settings_error = $data['error'];
$messages       = is_wp_error( $settings_error ) ? ( $settings_error->get_error_data()['settings'] ?? [] ) : [];
$groups         = [
	'preset'  => __( 'Preset', 'logical-forms' ),
	'sizing'  => __( 'Typography & controls', 'logical-forms' ),
	'spacing' => __( 'Spacing & width', 'logical-forms' ),
	'colors'  => __( 'Colors', 'logical-forms' ),
	'buttons' => __( 'Buttons', 'logical-forms' ),
];
$strings        = [
	'saved'   => __( 'All changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
];
?>
<form class="lforms-general lforms-appearance" method="post" action="<?php echo esc_url( FormSettings::url( $form['id'], 'appearance' ) ); ?>" data-general-settings data-appearance-settings data-settings-section="appearance" data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $settings_error ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="section" value="appearance">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>">
	<input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_appearance:' . $form['id'], 'nonce', false ); ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $form, $settings_error ): void {
			echo '<div class="lforms-general-actions"><span data-general-save-state role="status" aria-live="polite">' . esc_html( $settings_error ? __( 'Unsaved changes', 'logical-forms' ) : __( 'All changes saved', 'logical-forms' ) ) . '</span>';
			echo '<a class="lforms-general-preview" href="' . esc_url( Controller::preview_url( $form['id'] ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Preview form', 'logical-forms' ) . '</a>';
			echo '<button type="submit" class="lforms-general-save">' . esc_html__( 'Save changes', 'logical-forms' ) . '</button></div>';
		}
	);
	?>
	<div class="lforms-general-layout">
		<?php FormSettings::sidebar( $form['id'], 'appearance' ); ?>
		<div class="lforms-general-main">
			<h1><?php esc_html_e( 'Appearance', 'logical-forms' ); ?></h1>
			<p class="lforms-general-description"><?php esc_html_e( 'Choose a starting style for this form. Blank overrides use the preset; fonts inherit your site’s font family. Field widths stay in the builder grid.', 'logical-forms' ); ?></p>
			<?php
			if ( $settings_error ) {
				$ui->notice( $settings_error->get_error_message(), 'error' );
			}
			?>
			<div class="lforms-appearance-workspace">
			<div>
			<div class="lforms-appearance-controls">
				<?php foreach ( $groups as $group => $group_title ) : ?>
				<section class="lforms-general-section" aria-labelledby="<?php echo esc_attr( $ui->id( 'appearance-' . $group ) ); ?>">
					<h2 id="<?php echo esc_attr( $ui->id( 'appearance-' . $group ) ); ?>"><?php echo esc_html( $group_title ); ?></h2>
					<div class="lforms-appearance-grid">
					<?php
					foreach ( Appearance::fields() as $key => $field ) {
						if ( $group !== $field['group'] ) {
							continue;
						}

						$args = [
							'id'         => $ui->id( 'appearance-' . $key ),
							'name'       => 'settings[' . $key . ']',
							'label'      => $field['label'],
							'value'      => $values[ $key ],
							'error'      => $messages[ $key ] ?? '',
							'attributes' => [ 'data-appearance-key' => $key ],
						];

						if ( isset( $field['options'] ) ) {
							$args['options'] = $field['options'];
							$ui->select( $args );
						} elseif ( isset( $field['min'] ) ) {
							$args['type']        = 'number';
							$args['attributes'] += [
								'min'         => $field['min'],
								'max'         => $field['max'],
								'step'        => 1,
								'placeholder' => __( 'Use preset', 'logical-forms' ),
							];
							$ui->input( $args );
						} else {
							echo '<div class="lforms-appearance-color">';
							$args['attributes'] += [
								'pattern'     => '#[a-fA-F0-9]{6}',
								'maxlength'   => 7,
								'placeholder' => __( 'Use preset', 'logical-forms' ),
							];
							$ui->input( $args );
							echo '<input type="color" value="' . esc_attr( preg_match( '/^#[a-f0-9]{6}$/iD', (string) $values[ $key ] ) ? $values[ $key ] : '#ffffff' ) . '" data-appearance-color="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $field['label'] ) . '">';
							echo '</div>';
						}
					}
					?>
					</div>
				</section>
				<?php endforeach; ?>
			</div>
			<button type="button" class="button" data-appearance-reset hidden><?php esc_html_e( 'Reset overrides to preset', 'logical-forms' ); ?></button>
			<p class="lforms-general-description"><?php esc_html_e( 'Changing the preset keeps explicit overrides. Clear a value or reset overrides to use preset defaults. Ensure custom colors have readable contrast.', 'logical-forms' ); ?></p>
			</div>
			<section class="lforms-appearance-preview" aria-labelledby="lforms-appearance-preview-title">
				<h2 id="lforms-appearance-preview-title"><?php esc_html_e( 'Form preview', 'logical-forms' ); ?></h2>
				<p><?php esc_html_e( 'Style changes preview locally. Save changes to apply them to embedded forms. The preview uses the preview document’s font family.', 'logical-forms' ); ?></p>
				<iframe src="<?php echo esc_url( Controller::preview_url( $form['id'] ) ); ?>" title="<?php esc_attr_e( 'Read-only form appearance preview', 'logical-forms' ); ?>" data-appearance-preview></iframe>
			</section>
			</div>
		</div>
	</div>
	<input type="hidden" name="complete" value="1">
</form>
