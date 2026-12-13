<?php
/**
 * Site settings controls declared by an extension.
 *
 * Included by Settings Page::render_site_settings() in its method-local scope.
 * Variables belong to that renderer invocation, not the global symbol table.
 *
 * @var string $slug Validated registered settings-tab key.
 * @var array $tab Registered title, description, links and field declarations.
 * @var array $view Prepared values, validation messages and credential-presence metadata.
 * @var object $ui Scoped Dashboard UI Controls instance.
 *
 * @package LogicalForms\Admin
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Method-scoped template locals; audited callers and inputs are documented above.

use LogicalForms\Admin\SettingControls;
use LogicalForms\Admin\HelpLinks;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$section_id = $ui->id( 'extension-' . $slug );
$clear      = $view['values']['_clear'] ?? [];
?>
<section class="logical-forms-plugin-settings logical-forms-site-extension-settings">
	<h2 class="logical-forms-plugin-title"><?php echo esc_html( $tab['title'] ); ?></h2>
	<?php if ( '' !== $tab['description'] ) : ?>
		<p><?php echo esc_html( $tab['description'] ); ?></p>
	<?php endif; ?>
	<?php HelpLinks::render( $tab['help_links'] ); ?>
	<?php if ( $tab['fields'] ) : ?>
	<div class="logical-forms-plugin-sections">
		<section class="logical-forms-plugin-section" aria-labelledby="<?php echo esc_attr( $section_id ); ?>">
			<h3 id="<?php echo esc_attr( $section_id ); ?>"><?php esc_html_e( 'Configuration', 'logical-forms' ); ?></h3>
			<div>
				<?php
				foreach ( $tab['fields'] as $key => $field ) {
					$value = $view['values'][ $key ] ?? ( isset( $view['error'] ) && ( 'checkbox' === $field['type'] || 'toggle' === $field['type'] ) ? false : $field['default'] );
					$args  = [
						'id'          => $ui->id( 'extension-' . $slug . '-' . $key ),
						'name'        => 'settings[' . $key . ']',
						'label'       => $field['label'],
						'description' => $field['description'],
						'value'       => $value,
						'error'       => $view['errors'][ $key ] ?? '',
					];

					if ( 'password' !== $field['type'] ) {
						SettingControls::render( $ui, $args, $field, [ 'surface' => 'site-settings' ] );
						continue;
					}

					$args['type']       = 'password';
					$args['value']      = '';
					$args['error']      = $args['error'] ? __( 'Check this credential and enter it again.', 'logical-forms' ) : '';
					$args['tooltip']    = $field['tooltip'];
					$args['attributes'] = SettingControls::attributes( $field['attributes'], [ 'autocomplete' => 'new-password' ] );
					unset( $args['attributes']['required'] );

					if ( ! empty( $view['data']['saved_credentials'][ $key ] ) ) {
						/* translators: %s: Credential field label. */
						$saved                             = sprintf( __( '%s saved. Enter a new value to replace it.', 'logical-forms' ), $field['label'] );
						$args['description']               = trim( $args['description'] . ' ' . $saved );
						$args['attributes']['placeholder'] = '••••••••';
					}

					$ui->input( $args );
					$ui->checkbox(
						[
							'id'              => $args['id'] . '-clear',
							'name'            => 'settings[_clear][' . $key . ']',
							'unchecked_value' => null,
							/* translators: %s: Credential field label. */
							'label'           => sprintf( __( 'Remove saved credential (%s)', 'logical-forms' ), $field['label'] ),
							'value'           => '1',
							'checked'         => is_array( $clear ) && '1' === ( $clear[ $key ] ?? null ),
						]
					);
				}
				?>
			</div>
		</section>
	</div>
	<?php endif; ?>
</section>
