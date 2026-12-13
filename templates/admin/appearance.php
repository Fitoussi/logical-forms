<?php
/**
 * Form-wide Appearance controls and an isolated, read-only live preview.
 *
 * Included by FormSettings::render() for its fixed appearance template.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared form, appearance values, errors, saved state and held version.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Forms\Appearance;
use LogicalForms\Frontend\Controller;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form           = $data['form'];
$values         = $data['values'];
$settings_error = $data['error'];
$messages       = is_wp_error( $settings_error ) ? ( $settings_error->get_error_data()['settings'] ?? [] ) : [];
$fields         = Appearance::fields();
$expanded       = [ 'sizing' => true ];
$groups         = [
	'preset'  => __( 'Preset', 'logical-forms' ),
	'sizing'  => __( 'Typography & controls', 'logical-forms' ),
	'spacing' => __( 'Spacing & width', 'logical-forms' ),
	'colors'  => __( 'Colors', 'logical-forms' ),
	'buttons' => __( 'Buttons', 'logical-forms' ),
];
$strings        = [
	'saved'   => __( 'Changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
];

// Keep rejected controls visible when PHP returns an invalid draft.
foreach ( $messages as $key => $message ) {
	if ( isset( $fields[ $key ] ) ) {
		$expanded[ $fields[ $key ]['group'] ] = true;
	}
}
?>
<form class="logical-forms-general logical-forms-appearance" method="post" action="<?php echo esc_url( FormSettings::url( $form['id'], 'appearance' ) ); ?>" data-general-settings data-appearance-settings data-settings-section="appearance" data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $settings_error ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="section" value="appearance">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>">
	<input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_appearance:' . $form['id'], 'nonce', false ); ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $form, $settings_error, $data ): void {
			echo '<div class="logical-forms-general-actions">';
			FormHeader::save_status( $data['saved'], (bool) $settings_error );
			FormHeader::publishing_actions( $form );
			FormHeader::save_button();
			echo '</div>';
		},
		'appearance'
	);
	?>
	<div class="logical-forms-general-layout">
		<?php FormSettings::sidebar( $form['id'], 'appearance' ); ?>
		<div class="logical-forms-general-main">
			<?php
			$heading = [
				'title'       => __( 'Appearance', 'logical-forms' ),
				'description' => __( 'Choose a starting style for this form. Blank overrides use the preset; fonts inherit your site’s font family. Field widths stay in the builder grid.', 'logical-forms' ),
			];
			require __DIR__ . '/form-settings-heading.php';

			if ( $settings_error ) {
				$ui->notice( $settings_error->get_error_message(), 'error' );
			}
			?>
			<div class="logical-forms-appearance-workspace">
			<div>
			<div class="logical-forms-appearance-controls">
				<?php
				foreach ( $groups as $group => $group_title ) :
					$group_id = $ui->id( 'appearance-' . $group );

					if ( 'preset' === $group ) {
						echo '<section class="logical-forms-general-section logical-forms-appearance-preset" aria-labelledby="' . esc_attr( $group_id ) . '"><h2 id="' . esc_attr( $group_id ) . '">' . esc_html( $group_title ) . '</h2>';
					} else {
						echo '<details class="logical-forms-appearance-group"' . ( isset( $expanded[ $group ] ) ? ' open' : '' ) . '><summary id="' . esc_attr( $group_id ) . '">' . esc_html( $group_title ) . '</summary>';
					}
					?>
					<div class="logical-forms-appearance-grid">
					<?php
					foreach ( $fields as $key => $field ) {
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
							echo '<div class="logical-forms-appearance-color">';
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
					<?php
					echo 'preset' === $group ? '</section>' : '</details>';
				endforeach;
				?>
			</div>
			<button type="button" class="button" data-appearance-reset hidden><?php esc_html_e( 'Reset overrides to preset', 'logical-forms' ); ?></button>
			<p class="logical-forms-general-description"><?php esc_html_e( 'Changing the preset keeps explicit overrides. Clear a value or reset overrides to use preset defaults. Ensure custom colors have readable contrast.', 'logical-forms' ); ?></p>
			</div>
			<section class="logical-forms-appearance-preview" aria-labelledby="logical-forms-appearance-preview-title">
				<h2 id="logical-forms-appearance-preview-title"><?php esc_html_e( 'Form preview', 'logical-forms' ); ?></h2>
				<p><?php esc_html_e( 'Preview updates as you edit. Save changes to apply.', 'logical-forms' ); ?></p>
				<iframe src="<?php echo esc_url( Controller::preview_url( $form['id'], true ) ); ?>" title="<?php esc_attr_e( 'Read-only form appearance preview', 'logical-forms' ); ?>" data-appearance-preview></iframe>
			</section>
			</div>
		</div>
	</div>
	<input type="hidden" name="complete" value="1">
</form>
