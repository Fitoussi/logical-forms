<?php
/**
 * Default native editor for a declared form settings tab.
 *
 * Included by FormSettings::render() for its fixed native settings template.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $data Prepared form, tab, sections, draft values, errors and held version.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Header as FormHeader;
use LogicalForms\Admin\SettingControls;
use LogicalForms\Forms\SettingsRegistry;
use LogicalForms\Retention\Policy as RetentionPolicy;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form           = $data['form'];
$tab_details    = $data['tab'];
$tab_slug       = $data['section'];
$values         = $data['values'];
$settings_error = $data['error'];
$has_draft      = (bool) $settings_error || isset( $data['retention_preview'] );
$error_data     = $settings_error ? ( $settings_error->get_error_data() ?? [] ) : [];
$error_owner    = $error_data['settings_owner'] ?? '';
$control_errors = $error_data['settings'] ?? $error_data['fields'] ?? [];
$url            = FormSettings::url( $form['id'], $tab_slug );
$strings        = [
	'saved'   => __( 'Changes saved', 'logical-forms' ),
	'unsaved' => __( 'Unsaved changes', 'logical-forms' ),
	'saving'  => __( 'Saving…', 'logical-forms' ),
] + ( $tab_details['sections']['details']['fields']['status']['status_help'] ?? [] );

if ( $settings_error && 'logical_forms_title_invalid' === $settings_error->get_error_code() ) {
	$control_errors['title'] = $settings_error->get_error_message();
}
?>
<form class="logical-forms-general" method="post" action="<?php echo esc_url( $url ); ?>" data-settings-section="<?php echo esc_attr( $tab_slug ); ?>" data-general-settings data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $has_draft ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="section" value="<?php echo esc_attr( $tab_slug ); ?>">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>">
	<input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_' . $tab_slug . ':' . $form['id'], 'nonce', false ); ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $settings_error, $form, $data ): void {
			?>
			<div class="logical-forms-general-actions">
				<?php FormHeader::save_status( $data['saved'], (bool) $settings_error ); ?>
				<?php FormHeader::publishing_actions( $form ); ?>
				<?php FormHeader::save_button(); ?>
			</div>
			<?php
		},
		$tab_slug
	);
	?>
	<div class="logical-forms-general-layout">
		<?php FormSettings::sidebar( $form['id'], $tab_slug ); ?>
		<div class="logical-forms-general-main">
			<?php
			$heading = [
				'title'       => $tab_details['heading'] ?? $tab_details['title'],
				'description' => $tab_details['description'],
				'help_links'  => $tab_details['help_links'] ?? [],
			];
			require __DIR__ . '/form-settings-heading.php';

			if ( $settings_error ) {
				$ui->notice( $settings_error->get_error_message(), 'error' );
				echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Reload saved settings', 'logical-forms' ) . '</a></p>';
			}

			if ( 'general' === $tab_slug ) {
				do_action( 'logical_forms_form_settings_before', $form, $ui );
			}
			?>
			<div class="logical-forms-general-sections">
				<?php
				foreach ( $data['sections'] as $group => $section ) {
					$heading_id = $ui->id( $tab_slug . '-section-' . $group );
					echo '<section class="logical-forms-general-section" aria-labelledby="' . esc_attr( $heading_id ) . '"><h2 id="' . esc_attr( $heading_id ) . '">' . esc_html( $section['title'] ) . '</h2><div>';

					if ( 'general' === $tab_slug ) {
						do_action( 'logical_forms_form_settings_section_before', $group, $form, $ui );
					}

					foreach ( $section['fields'] as $key => $field ) {
						$owner = $field['owner'] ?? '';
						$name  = $key;
						$value = $values[ $key ] ?? null;

						if ( '' !== $owner ) {
							$name  = 'settings[' . $owner . '][' . $key . ']';
							$value = $values[ $owner ][ $key ] ?? $field['default'];
						} elseif ( empty( $field['form_record'] ) ) {
							$name = 'settings[' . $key . ']';
						}

						$control_id = $tab_slug . '-' . $key;
						$args       = [
							'id'          => $ui->id( $control_id ),
							'name'        => $name,
							'label'       => $field['label'],
							'description' => '' === $owner && 'status' === $key ? ( $strings[ $value ] ?? $strings['inactive'] ) : ( $field['description'] ?? '' ),
							'value'       => $value,
							'error'       => $owner === $error_owner ? ( $control_errors[ $key ] ?? '' ) : '',
						];
						$toggle_key = $field['show_when_checked'] ?? '';
						$toggle     = is_string( $toggle_key ) ? ( $section['fields'][ $toggle_key ] ?? [] ) : [];

						if ( '' === $args['error'] && 'toggle' === ( $toggle['type'] ?? '' ) && ( $toggle['owner'] ?? '' ) === $owner ) {
							$args['visible_when'] = [
								'field'    => $ui->id( $tab_slug . '-' . $toggle_key ),
								'operator' => 'checked',
							];
						}

						if ( isset( $field['choices_callback'] ) ) {
							$options          = SettingsRegistry::choices( $field, $form );
							$available        = is_wp_error( $options ) ? [] : $options;
							$empty_label      = $field['empty_option_label'] ?? ( $available ? __( 'None', 'logical-forms' ) : __( 'No choices available', 'logical-forms' ) );
							$field['options'] = [ $field['default'] => $empty_label ] + $available;

							if ( ( is_string( $value ) || is_int( $value ) ) && ! array_key_exists( $value, $field['options'] ) ) {
								/* translators: %s: Saved setting value. */
								$field['options'][ $value ] = sprintf( __( 'Unavailable selection (%s)', 'logical-forms' ), $value );
								$args['description']        = __( 'Choose an available option or clear the selection.', 'logical-forms' );
							}

							if ( is_wp_error( $options ) ) {
								$args['description'] = $options->get_error_message();
							}
						}

						$context = [
							'surface' => 'form-settings',
							'form'    => $form,
						];

						if ( isset( $data['raw_controls'][ $owner ][ $key ] ) ) {
							$context['posted'] = true;
						}

						SettingControls::render( $ui, $args, $field, $context );
					}

					if ( 'general' === $tab_slug ) {
						do_action( 'logical_forms_form_settings_section_after', $group, $form, $ui );
					}

					echo '</div></section>';
				}

				if ( 'privacy' === $tab_slug ) {
					RetentionPolicy::render( $form, $data['retention_preview'] ?? null );
				}
				?>
			</div>
			<?php
			if ( 'general' === $tab_slug ) {
				do_action( 'logical_forms_form_settings_after', $form, $ui );
			}
			?>
		</div>
	</div>
	<input type="hidden" name="complete" value="1">
</form>
