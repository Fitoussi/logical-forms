<?php
/**
 * Builder-owned fixed choices interface and translated labels.
 *
 * @package LogicalForms\Admin\Forms\Builder
 */

namespace LogicalForms\Admin\Forms\Builder;

use LogicalForms\Admin\SettingControls;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keep repeatable controls outside the generic Settings framework.
 */
final class ChoicesEditor {

	/**
	 * Render the fixed sidebar and dialogs; JavaScript manages their choice rows.
	 *
	 * @param string $field_id Current instance.
	 * @param string $error Current configuration feedback.
	 * @param array  $option Choices setting declaration.
	 * @param array  $defaults_attributes Native default-selector attributes.
	 * @param int    $count Initial choice count; local edits update this summary.
	 * @param array  $choices Current choices for image thumbnail hydration.
	 *
	 * @return void
	 */
	public static function render( string $field_id, string $error = '', array $option = [], array $defaults_attributes = [], int $count = 0, array $choices = [] ): void {
		$markup = '<div class="logical-forms-choices-editor" data-choices-editor data-choice-field="' . esc_attr( $field_id ) . '"><noscript>' . esc_html__( 'Use the form builder with JavaScript to edit choices.', 'logical-forms' ) . '</noscript></div>';
		$tag    = new \WP_HTML_Tag_Processor( $markup );
		$tag->next_tag( 'DIV' );
		$attributes           = SettingControls::attributes( $option['attributes'] ?? [] );
		$container_attributes = [
			'title',
			'tabindex',
		];

		foreach ( $attributes as $name => $value ) {
			$value = is_bool( $value ) ? ( $value ? 'true' : 'false' ) : $value;

			if ( 'class' === $name ) {
				$tag->set_attribute( 'class', 'logical-forms-choices-editor ' . (string) $value );
			} elseif ( in_array( $name, $container_attributes, true ) || preg_match( '/^(?:data|aria)-/', $name ) ) {
				$tag->set_attribute( $name, $value );
			}
		}

		$tag->set_attribute( 'data-choice-default-attributes', wp_json_encode( SettingControls::attributes( $defaults_attributes ) ) );

		if ( 'true' === ( $attributes['data-choice-images'] ?? '' ) ) {
			$sources = [];

			foreach ( $choices as $choice ) {
				$image_id = $choice['image_id'] ?? 0;
				$url      = $image_id ? wp_get_attachment_image_url( $image_id, 'medium' ) : false;

				if ( $url ) {
					$sources[ $image_id ] = $url;
				}
			}

			$tag->set_attribute( 'data-choice-image-sources', wp_json_encode( $sources ) );
		}

		$markup = $tag->get_updated_html();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static mount and Tag Processor attribute escaping.
		echo substr( $markup, 0, -6 );
		$strings     = self::strings();
		$count_label = sprintf( 1 === $count ? $strings['countOne'] : $strings['countMany'], number_format_i18n( $count ) );
		ob_start();
		try {
			require LFORMS_PATH . 'templates/admin/choices-editor.php';
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		/**
		 * Filter the fixed choices interface before its local JavaScript hydration.
		 *
		 * @param string $html Escaped sidebar/dialog markup. Retain the data-choice hooks.
		 * @param string $field_id Field identity.
		 * @param array  $option Choices setting declaration.
		 */
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped template; trusted presentation filter.
		echo apply_filters( 'logical_forms_choices_editor_html', $html, $field_id, $option );

		if ( '' !== ( $option['description'] ?? '' ) ) {
			echo '<p class="logical-forms-choice-description">' . esc_html( $option['description'] ) . '</p>';
		}

		if ( '' !== $error ) {
			echo '<p class="logical-forms-builder-option-error" role="alert">' . esc_html( $error ) . '</p>';
		}

		echo '</div>';
	}

	/**
	 * Supply one translated vocabulary for the sidebar summary and modal editor.
	 *
	 * @return array Editor labels.
	 */
	public static function strings(): array {
		return [
			'title'        => __( 'Choices', 'logical-forms' ),
			'label'        => __( 'Label', 'logical-forms' ),
			'value'        => __( 'Value', 'logical-forms' ),
			'default'      => __( 'Default choice', 'logical-forms' ),
			'values'       => __( 'Show values', 'logical-forms' ),
			'valueHelp'    => __( 'Labels can change independently. Changing a saved value does not change existing entry values.', 'logical-forms' ),
			'add'          => __( 'Add choice', 'logical-forms' ),
			'addAfter'     => __( 'Add choice below', 'logical-forms' ),
			'remove'       => __( 'Remove choice', 'logical-forms' ),
			'move'         => __( 'Drag to reorder. Alt + Up or Down also moves this choice.', 'logical-forms' ),
			'clear'        => __( 'Clear defaults', 'logical-forms' ),
			'bulk'         => __( 'Bulk add', 'logical-forms' ),
			'bulkHelp'     => __( 'One choice per line. Use Label || value for a separate saved value, or just a label. New choices are appended.', 'logical-forms' ),
			'presets'      => __( 'Add predefined choices', 'logical-forms' ),
			'manage'       => __( 'Manage choices', 'logical-forms' ),
			/* translators: %s: number of choices. */
			'countOne'     => __( '%s choice', 'logical-forms' ),
			/* translators: %s: number of choices. */
			'countMany'    => __( '%s choices', 'logical-forms' ),
			'done'         => __( 'Done', 'logical-forms' ),
			'close'        => __( 'Close', 'logical-forms' ),
			'search'       => __( 'Search choices', 'logical-forms' ),
			'category'     => __( 'Preset', 'logical-forms' ),
			'all'          => __( 'Select shown', 'logical-forms' ),
			'none'         => __( 'Deselect all', 'logical-forms' ),
			'present'      => __( 'Already present', 'logical-forms' ),
			'conflict'     => __( 'Different saved value', 'logical-forms' ),
			'conflictHelp' => __( 'Deselect choices marked Different saved value, or rename the matching existing choices before adding.', 'logical-forms' ),
			'empty'        => __( 'No choices match your search.', 'logical-forms' ),
			'added'        => __( 'Choices added. Save the form to keep them.', 'logical-forms' ),
			'duplicates'   => __( 'Choices with values already present were skipped.', 'logical-forms' ),
			'changed'      => __( 'Choice order updated.', 'logical-forms' ),
			'limit'        => __( 'The draft could not accept these choices.', 'logical-forms' ),
			'image'        => __( 'Choose image', 'logical-forms' ),
			'replaceImage' => __( 'Replace image', 'logical-forms' ),
			'removeImage'  => __( 'Remove image', 'logical-forms' ),
		];
	}
}
