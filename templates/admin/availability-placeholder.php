<?php
/**
 * Locked Availability controls for Free.
 *
 * Included by AvailabilitySettings::render_placeholder() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var array $form Authorized saved form.
 * @var array $tab Availability declaration including its sections and fields.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\Forms\Settings\AvailabilitySettings;
use LogicalForms\Admin\ProPreview;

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
				<a href="<?php echo esc_url( ProPreview::action()['url'] ); ?>" data-logical-forms-modal="<?php echo esc_attr( 'pro-' . $key ); ?>" aria-haspopup="dialog" aria-controls="logical-forms-modal" aria-describedby="<?php echo esc_attr( $heading_id ); ?>">
					<span class="logical-forms-pro-preview-checkbox" aria-hidden="true"></span>
					<span><?php echo esc_html( $toggle['label'] ); ?></span>
					<span class="logical-forms-locked-option-pro"><?php esc_html_e( 'Pro', 'logical-forms' ); ?></span>
					<?php if ( $saved ) : ?>
						<span class="logical-forms-locked-option-saved"><?php esc_html_e( 'Saved · Inactive', 'logical-forms' ); ?></span>
					<?php endif; ?>
				</a>
			</div>
		</section>
	<?php endforeach; ?>
</div>
