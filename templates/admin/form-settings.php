<?php
/**
 * Reviewed General Settings surface; business validation lives outside this view.
 *
 * @package LogicalForms\Admin
 */

use LogicalForms\Admin\Forms\Settings\FormSettings;
use LogicalForms\Admin\Forms\Screen as FormsScreen;
use LogicalForms\Admin\Forms\Header as FormHeader;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form           = $data['form'];
$values         = $data['values'];
$settings_error = $data['error'];
$control_errors = is_wp_error( $settings_error ) ? ( $settings_error->get_error_data()['settings'] ?? [] ) : [];
$groups         = [
	'details'    => [
		'title'  => __( 'Form details', 'logical-forms' ),
		'fields' => [
			'title'       => __( 'Form name', 'logical-forms' ),
			'description' => __( 'Description', 'logical-forms' ),
			'status'      => __( 'Status', 'logical-forms' ),
		],
	],
	'display'    => [
		'title'  => __( 'Display', 'logical-forms' ),
		'fields' => [
			'show_title'       => __( 'Show form title', 'logical-forms' ),
			'show_description' => __( 'Show form description', 'logical-forms' ),
		],
	],
	'layout'     => [
		'title'  => __( 'Layout', 'logical-forms' ),
		'fields' => [
			'description_position' => __( 'Field description placement', 'logical-forms' ),
			'validation_position'  => __( 'Validation message placement', 'logical-forms' ),
			'sub_label_position'   => __( 'Sub-label placement', 'logical-forms' ),
		],
	],
	'access'     => [
		'title'  => __( 'Access', 'logical-forms' ),
		'fields' => [
			'require_login' => __( 'Require login', 'logical-forms' ),
			'login_message' => __( 'Logged-out message', 'logical-forms' ),
		],
	],
	'spam'       => [
		'title'  => __( 'Spam protection', 'logical-forms' ),
		'fields' => [ 'honeypot' => __( 'Enable honeypot protection', 'logical-forms' ) ],
	],
	'submission' => [
		'title'  => __( 'Submission', 'logical-forms' ),
		'fields' => [ 'submission_method' => __( 'Submission method', 'logical-forms' ) ],
	],
	'advanced'   => [
		'title'  => __( 'CSS classes', 'logical-forms' ),
		'fields' => [
			'form_class' => __( 'Form CSS classes', 'logical-forms' ),
		],
	],
];
$strings        = [
	'saved'    => __( 'Changes saved', 'logical-forms' ),
	'unsaved'  => __( 'Unsaved changes', 'logical-forms' ),
	'saving'   => __( 'Saving…', 'logical-forms' ),
	'active'   => __( 'Active forms accept new submissions.', 'logical-forms' ),
	'inactive' => __( 'Inactive forms do not accept new submissions.', 'logical-forms' ),
];

if ( $settings_error && 'logical_forms_title_invalid' === $settings_error->get_error_code() ) {
	$control_errors['title'] = $settings_error->get_error_message();
}
?>
<form class="lforms-general" method="post" action="<?php echo esc_url( FormSettings::url( $form['id'] ) ); ?>" data-settings-section="general" data-general-settings data-form-id="<?php echo esc_attr( (string) $form['id'] ); ?>" data-saved="<?php echo $data['saved'] ? 'true' : 'false'; ?>" data-has-error="<?php echo $settings_error ? 'true' : 'false'; ?>" data-strings="<?php echo esc_attr( wp_json_encode( $strings ) ); ?>">
	<input type="hidden" name="section" value="general">
	<input type="hidden" name="form_id" value="<?php echo esc_attr( (string) $form['id'] ); ?>">
	<input type="hidden" name="version" value="<?php echo esc_attr( (string) $data['held_version'] ); ?>">
	<?php wp_nonce_field( 'lforms_general:' . $form['id'], 'nonce', false ); ?>
	<?php
	FormHeader::render(
		$form,
		'settings',
		static function () use ( $settings_error, $form, $data ): void {
			?>
			<div class="lforms-general-actions">
				<?php FormHeader::save_status( $data['saved'], (bool) $settings_error ); ?>
				<?php FormHeader::publishing_actions( $form ); ?>
				<?php FormHeader::save_button(); ?>
			</div>
			<?php
		}
	);
	?>
	<div class="lforms-general-layout">
		<?php FormSettings::sidebar( $form['id'], 'general' ); ?>
		<div class="lforms-general-main">
			<?php
			$heading = [
				'title'       => __( 'General settings', 'logical-forms' ),
				'description' => __( 'Manage form details and display.', 'logical-forms' ),
			];
			require __DIR__ . '/form-settings-heading.php';

			if ( $settings_error ) {
				$ui->notice( $settings_error->get_error_message(), 'error' );
				echo '<p><a href="' . esc_url( FormSettings::url( $form['id'] ) ) . '">' . esc_html__( 'Reload saved settings', 'logical-forms' ) . '</a></p>';
			}

			do_action( 'logical_forms_form_settings_before', $form, $ui );
			?>
			<div class="lforms-general-sections">
				<?php
				foreach ( $groups as $group => $section ) {
					echo '<section class="lforms-general-section" aria-labelledby="' . esc_attr( $ui->id( 'general-' . $group ) ) . '"><h2 id="' . esc_attr( $ui->id( 'general-' . $group ) ) . '">' . esc_html( $section['title'] ) . '</h2><div>';

					do_action( 'logical_forms_form_settings_section_before', $group, $form, $ui );
					$this->render_fields( $ui, $section['fields'], $values, $control_errors );
					do_action( 'logical_forms_form_settings_section_after', $group, $form, $ui );
					echo '</div></section>';
				}
				?>
			</div>
			<?php do_action( 'logical_forms_form_settings_after', $form, $ui ); ?>
		</div>
	</div>
	<input type="hidden" name="complete" value="1">
</form>
