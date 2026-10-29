<?php
/**
 * Product-owned merge-tag picker for a WordPress editor or textarea.
 *
 * @package LogicalForms\Admin
 */

namespace LogicalForms\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Share presentation without introducing a second tag syntax or execution engine.
 */
final class MergeTags {

	/**
	 * Render supported tags from current form configuration, never submitted answers.
	 *
	 * @param array  $form Protected form context.
	 * @param string $editor_id Target editor/textarea identity.
	 *
	 * @param bool   $all_fields Include the email-body aggregate tag.
	 *
	 * @return void
	 */
	public static function render( array $form, string $editor_id, bool $all_fields = false ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter -- Target identity is consumed by the included template.
		$groups = [
			__( 'Form', 'logical-forms' )   => [
				[
					'label' => __( 'Form title', 'logical-forms' ),
					'value' => '{form_title}',
				],
			],
			__( 'Entry', 'logical-forms' )  => [
				[
					'label' => __( 'Entry ID', 'logical-forms' ),
					'value' => '{entry_id}',
				],
			],
			__( 'Fields', 'logical-forms' ) => [],
		];

		if ( $all_fields ) {
			$groups[ __( 'Entry', 'logical-forms' ) ][] = [
				'label' => __( 'All fields', 'logical-forms' ),
				'value' => '{all_fields}',
			];
		}

		foreach ( $form['definition']['fields'] as $id => $field ) {
			$groups[ __( 'Fields', 'logical-forms' ) ][] = [
				'label' => ( $field['settings']['label'] ?? __( 'Field', 'logical-forms' ) ) . ' (#' . $id . ')',
				'value' => '{field:' . $id . '}',
			];
		}

		require LFORMS_PATH . 'templates/admin/merge-tags.php';
	}
}
