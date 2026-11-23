<?php
/**
 * Product-owned merge-tag picker for a WordPress editor or textarea.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

use LogicalForms\Loader;
use LogicalForms\MergeTags\Resolver;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share presentation without introducing a second tag syntax or execution engine.
 */
final class MergeTags {

	/**
	 * Load the shared action editor and its merge-tag pickers.
	 *
	 * @return void
	 */
	public static function enqueue_action_picker(): void {
		wp_enqueue_editor();
		$file = 'build/js/action-merge-tags.min.js';
		wp_enqueue_script( 'logical-forms-action-merge-tags', LFORMS_URL . $file, [ 'jquery' ], (string) filemtime( LFORMS_PATH . $file ), true );
	}

	/**
	 * Render supported tags from current form configuration, never submitted field values.
	 *
	 * @param array  $form Protected form context.
	 * @param string $editor_id Target editor/textarea identity.
	 *
	 * @param string $surface Template destination.
	 *
	 * @return void
	 */
	public static function render( array $form, string $editor_id, string $surface = 'confirmation' ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Target identity is consumed by the included template.
		$context  = [ 'surface' => $surface ];
		$tags     = Loader::merge_tags();
		$registry = Loader::fields();
		$groups   = null !== $tags ? $tags->groups( $form, $context ) : [];

		if ( Resolver::supports_summary( $surface ) ) {
			$groups[ __( 'Entry', 'logical-forms' ) ][] = [
				'label' => __( 'All fields', 'logical-forms' ),
				'value' => '{all_fields}',
			];
		}

		foreach ( $form['definition']['fields'] as $id => $field ) {
			$provider = null !== $registry ? $registry->get( $field['type'] ) : null;

			if ( null !== $provider && ( $provider->is_display_only() || $provider->is_sensitive() ) ) {
				continue;
			}

			$label                                       = $field['settings']['admin_label'] ?? '';
			$label                                       = '' !== trim( $label ) ? $label : ( $field['settings']['label'] ?? __( 'Field', 'logical-forms' ) );
			$label                                       = '' !== trim( $label ) ? $label : ( null !== $provider ? $provider->get_title() : __( 'Field', 'logical-forms' ) );
			$groups[ __( 'Fields', 'logical-forms' ) ][] = [
				'label' => $label . ' (#' . $id . ')',
				'value' => '{field:' . $id . '}',
			];

			if ( $provider ) {
				$class    = get_class( $provider );
				$instance = new $class( $id, $field );

				foreach ( $instance->get_inputs() as $key => $input ) {
					if ( ! empty( $input['enabled'] ) ) {
						$groups[ __( 'Fields', 'logical-forms' ) ][] = [
							'label' => $label . ' — ' . $input['label'] . ' (#' . $id . ')',
							'value' => '{field:' . $id . '.' . $key . '}',
						];
					}
				}
			}
		}

		$groups = apply_filters( 'logical_forms_merge_tags', $groups, $form, $context );
		require LFORMS_PATH . 'templates/admin/merge-tags.php';
	}
}
